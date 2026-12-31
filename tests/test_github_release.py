"""GitHub source publishing: no test accesses GitHub or production credentials."""
from __future__ import annotations

import contextlib
import io
import json
import os
from pathlib import Path
import shutil
import stat
import subprocess
import tempfile
import unittest
from unittest.mock import patch
import zipfile

import main
from olg import github_release as gh

ROOT = Path(__file__).resolve().parents[1]


def fixture():
    files = {p: b"fixture\n" for p in gh.REQUIRED}
    files.update({
        "README.md": b"# moodle2wordpress-olg\n",
        "main.py": b"print('fixture')\n",
        ".gitattributes": b"* -text\n",
        ".gitignore": b"config.json\n__pycache__/\n*.zip\n!baseline/octopus-learning-games.1.0.3.zip\n",
        "config.example.json": b'{"source": null, "target": null, "github_repo": null}\n',
        "olg/source_sync.py": b'VERSION = "3.44.6"\n',
        "tests/test_main.py": b"import unittest\nclass Test(unittest.TestCase):\n    def test_passes(self): self.assertTrue(True)\n",
        "ports/catalog.json": b"{}\n",
        ".github/workflows/tests.yml": b"name: Regression\n",
        gh.BASELINE: (ROOT / gh.BASELINE).read_bytes(),
    })
    return files


def zip_fixture(path, files, extra=(), wrapper=""):
    prefix = wrapper + "/" if wrapper else ""
    with zipfile.ZipFile(path, "w", compression=zipfile.ZIP_DEFLATED) as z:
        for rel, data in files.items():
            z.writestr(prefix + rel, data)
        for name, data in extra:
            if isinstance(name, str):
                # Preserve raw malformed names also on Windows.
                name = zipfile.ZipInfo(name)
                name.filename = name.orig_filename
            z.writestr(name, data)


class GitHubCliTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name).resolve()
        self.config = self.root / "config.json"
        self.config.write_text(json.dumps({"github_repo": "owner/project", "github_branch": "main",
                                           "github_work_dir": str(self.root / "work"),
                                           "git": "git", "gh": "gh"}), encoding="utf-8")
        self.stack = contextlib.ExitStack()
        self.addCleanup(self.stack.close)
        self.stack.enter_context(contextlib.redirect_stdout(io.StringIO()))
        self.stack.enter_context(contextlib.redirect_stderr(io.StringIO()))

    def test_preview_zip_independent_of_plugin_paths(self):
        with patch.object(main, "run_github", return_value=0) as run, patch.object(main, "Sync") as sync:
            self.assertEqual(main.main(["--config", str(self.config), "--github-preview", "source.zip",
                                        "--github-message", "Review the changes"]), 0)
            self.assertEqual(run.call_args.args, (Path("source.zip"),))
            self.assertFalse(run.call_args.kwargs["publish"])
            self.assertEqual(run.call_args.kwargs["repo"], "owner/project")
            self.assertEqual(run.call_args.kwargs["message"], "Review the changes")
            sync.assert_not_called()

    def test_no_zip_uses_current_source_tree(self):
        with patch.object(main, "run_github", return_value=0) as run:
            self.assertEqual(main.main(["--config", str(self.config), "--github-preview"]), 0)
            self.assertEqual(run.call_args.args, (None,))
            self.assertEqual(run.call_args.kwargs["source_root"], ROOT)

    def test_publish_refuses_noninteractive_before_work(self):
        with patch("sys.stdin.isatty", return_value=False), patch.object(main, "run_github") as run:
            self.assertEqual(main.main(["--github-publish", "source.zip"]), 2)
            run.assert_not_called()

    def test_publish_dispatch_and_status(self):
        with patch("sys.stdin.isatty", return_value=True), patch("sys.stdout.isatty", return_value=True), \
             patch("sys.stderr.isatty", return_value=True), patch.object(main, "run_github", return_value=3) as run:
            self.assertEqual(main.main(["--config", str(self.config), "--github-publish", "source.zip"]), 3)
            self.assertTrue(run.call_args.kwargs["publish"])
        with patch.object(main, "github_status", return_value=2) as status:
            self.assertEqual(main.main(["--config", str(self.config), "--github-status"]), 2)
            self.assertEqual(status.call_args.kwargs["gh_executable"], "gh")
        with self.assertRaises(SystemExit):
            main.parse_arguments(["--github-preview", "--github-plan", "abc"])
        with self.assertRaises(SystemExit):
            main.parse_arguments(["--github-publish", "--publish"])
        with self.assertRaises(SystemExit):
            main.parse_arguments(["--github-status", "--github-message", "invalid"])

    def test_destination_validation(self):
        for repo, branch in (("https://github.com/a/b", "main"), ("owner/repo", "-evil"),
                             ("owner/repo", "refs/../heads"), ("owner/repo", "a.lock"),
                             ("owner/repo", "a/b..c")):
            with self.subTest(repo=repo, branch=branch), self.assertRaises(gh.GitHubError):
                gh.validate_destination(repo, branch)


class SnapshotTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name).resolve()
        self.zip = self.root / "source.zip"
        self.files = fixture()

    def extract(self, extra=(), wrapper=""):
        zip_fixture(self.zip, self.files, extra, wrapper)
        dest = Path(tempfile.mkdtemp(prefix="case-", dir=self.root)) / "candidate"
        return gh.extract_snapshot(self.zip, dest)

    def test_unwrapped_and_wrapped_snapshot(self):
        a, version = self.extract()
        b, _ = self.extract(wrapper="moodle2wordpress-olg-main")
        self.assertEqual(a, b)
        self.assertEqual(version, "3.44.6")
        self.assertEqual(a[gh.BASELINE]["sha256"], gh.BASELINE_HASH)

    def test_unsafe_members_blocked(self):
        for name in ("config.json", "docs/.env", "../escape.py", "docs/a\\escape.py", "docs/CON.txt",
                     "docs/CONIN$.txt", "docs/private.pem", "docs/.git/config", "docs/PROGRA~1.txt",
                     "tests/__pycache__/x.pyc", "readme.md", "main.py/extra.py", "unknown.txt"):
            with self.subTest(name=name), self.assertRaises((gh.GitHubError, ValueError)):
                self.extract([(name, b"forbidden")])
        link = zipfile.ZipInfo("docs/link.txt")
        link.create_system = 3
        link.external_attr = (stat.S_IFLNK | 0o777) << 16
        with self.assertRaises(gh.GitHubError):
            self.extract([(link, b"../secret")])

    def test_secret_and_public_config_guard(self):
        sample = b"gh" + b"p_" + b"A" * 36
        with self.assertRaisesRegex(gh.GitHubError, "Potential credential"):
            self.extract([("docs/secret-test.txt", sample)])
        self.files["config.example.json"] = b'{"source": "C:/private/project"}'
        with self.assertRaisesRegex(gh.GitHubError, "public example values"):
            self.extract()

    def test_incomplete_or_modified_baseline_blocked(self):
        del self.files["tests/test_main.py"]
        with self.assertRaisesRegex(gh.GitHubError, "Incomplete converter snapshot"):
            self.extract()
        self.files = fixture()
        self.files[gh.BASELINE] = b"corrupt"
        with self.assertRaisesRegex(gh.GitHubError, "baseline SHA-256"):
            self.extract()

    def test_source_tree_ignores_local_config_without_copying(self):
        source = self.root / "project"
        for rel, data in self.files.items():
            dest = source / rel
            dest.parent.mkdir(parents=True, exist_ok=True)
            dest.write_bytes(data)
        (source / "config.json").write_text('{"local": true}', encoding="utf-8")
        (source / "olg" / "__pycache__").mkdir()
        (source / "olg" / "__pycache__" / "x.pyc").write_bytes(b"cache")
        dest = self.root / "snapshot"
        records, _ = gh.collect_directory(source, dest, source_tree=True)
        self.assertEqual(set(records), set(self.files))
        self.assertFalse((dest / "config.json").exists())
        self.assertTrue((source / "config.json").exists())


@unittest.skipUnless(shutil.which("git"), "Git executable required for isolated local integration")
class LocalGitHubTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix="olg github ")
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name).resolve()
        self.remote, self.seed = self.root / "remote.git", self.root / "seed"
        self.review, self.source, self.zip = self.root / "review", self.root / "source", self.root / "source.zip"
        self.source.mkdir()
        self.files = fixture()
        self.files["docs/delete-me.txt"] = b"old"
        self.files["docs/keep.txt"] = b"same"
        self.stack = contextlib.ExitStack()
        self.addCleanup(self.stack.close)
        self.stdout = self.stack.enter_context(contextlib.redirect_stdout(io.StringIO()))
        self.stderr = self.stack.enter_context(contextlib.redirect_stderr(io.StringIO()))
        # Never inherit real user credentials, identity, config, or remotes.
        config = self.root / "empty-git-config"
        config.touch()
        self.stack.enter_context(patch.dict(os.environ, {
            "GIT_AUTHOR_NAME": "OLG local test", "GIT_AUTHOR_EMAIL": "test@example.invalid",
            "GIT_COMMITTER_NAME": "OLG local test", "GIT_COMMITTER_EMAIL": "test@example.invalid",
            "GIT_CONFIG_GLOBAL": str(config), "GIT_CONFIG_NOSYSTEM": "1",
        }))
        self.git = gh.Git()
        self.git.run("init", "--bare", "--initial-branch=main", self.remote, cwd=self.root)
        self.git.run("init", "--initial-branch=main", self.seed, cwd=self.root)
        for rel, data in self.files.items():
            p = self.seed / rel
            p.parent.mkdir(parents=True, exist_ok=True)
            p.write_bytes(data)
        self.git.run("add", "--all", cwd=self.seed)
        self.git.run("commit", "-m", "Local seed", cwd=self.seed)
        self.git.run("push", "--", self.remote.as_uri(), "HEAD:refs/heads/main", cwd=self.seed)
        self.base = self.head()
        self.stack.enter_context(patch.object(gh, "remote_url", return_value=self.remote.as_uri()))
        self.stack.enter_context(patch.object(gh, "terminal", return_value=True))
        self.new = self.files.copy()
        del self.new["docs/delete-me.txt"]
        self.new["README.md"] += b"Updated\r\n"
        self.new["docs/new file.txt"] = "Ελληνικά\r\n".encode("utf-8")
        zip_fixture(self.zip, self.new)

    def head(self):
        return self.git.head(self.remote.as_uri(), "main", cwd=self.root)

    def run_release(self, publish=False, expected_plan=None):
        return gh.run_github(self.zip, publish=publish, source_root=self.source,
                             repo="owner/project", branch="main", work_dir=self.review, expected_plan=expected_plan)

    def state(self):
        latest = max(self.review.glob("github-*/GITHUB-STATUS.txt"), key=lambda p: p.stat().st_mtime_ns)
        return latest.read_text(encoding="utf-8")

    @staticmethod
    def approve(prompt):
        # The confirmation is tied to repository, branch and exact plan digest.
        return prompt.split("Type exactly ", 1)[1].split(" to push", 1)[0]

    def test_preview_and_cancel_no_remote_write(self):
        with patch.object(gh, "test_candidate") as test, patch.object(gh.Git, "push") as push:
            self.assertEqual(self.run_release(), 0, self.stderr.getvalue())
            self.assertEqual(self.head(), self.base)
            plan = json.loads(next(self.review.glob("github-*/GITHUB-PLAN.json")).read_bytes())
            self.assertEqual(plan["add"], ["docs/new file.txt"])
            self.assertEqual(plan["modify"], ["README.md"])
            self.assertEqual(plan["delete"], ["docs/delete-me.txt"])
            test.assert_not_called()
            push.assert_not_called()
        with patch("builtins.input", return_value="cancel"), patch.object(gh.Git, "push") as push:
            self.assertEqual(self.run_release(True), 0, self.stderr.getvalue())
            self.assertEqual(self.head(), self.base)
            push.assert_not_called()

    def test_approved_real_single_commit_matches_bytes(self):
        self.assertEqual(self.run_release(), 0, self.stderr.getvalue())
        plan = json.loads(next(self.review.glob("github-*/GITHUB-PLAN.json")).read_bytes())
        with patch("builtins.input", side_effect=self.approve):
            self.assertEqual(self.run_release(True, expected_plan=plan["plan_sha256"]), 0, self.stderr.getvalue())
        new_head = self.head()
        self.assertNotEqual(new_head, self.base)
        self.assertEqual(self.git.run("rev-parse", new_head + "^", cwd=self.remote).decode().strip(), self.base)
        self.assertEqual(set(self.git.tree(new_head, self.remote)), set(self.new))
        for rel, data in self.new.items():
            self.assertEqual(self.git.run("show", new_head + ":" + rel, cwd=self.remote), data)
        self.assertEqual(self.git.run("tag", "--list", cwd=self.remote), b"")
        self.assertIn("PUSH VERIFIED", self.state())
        self.assertTrue((self.seed / "docs/delete-me.txt").exists())

    def test_failed_tests_never_push(self):
        bad = self.new.copy()
        bad["tests/test_main.py"] = b"import unittest\nclass Bad(unittest.TestCase):\n    def test_fail(self): self.fail('failure')\n"
        zip_fixture(self.zip, bad)
        with patch.object(gh.Git, "push") as push, patch("builtins.input") as confirmation:
            self.assertEqual(self.run_release(True), 2)
            push.assert_not_called()
            confirmation.assert_not_called()
        self.assertEqual(self.head(), self.base)

    def test_test_mutation_never_pushes(self):
        def mutate(candidate, run):
            (candidate / "README.md").write_bytes(b"moodle2wordpress-olg altered")
        with patch.object(gh, "test_candidate", side_effect=mutate), patch.object(gh.Git, "push") as push:
            self.assertEqual(self.run_release(True), 2)
            push.assert_not_called()
        self.assertEqual(self.head(), self.base)
        self.assertIn("Candidate changed", self.state())

    def test_reviewed_plan_digest_rejects_changed_snapshot(self):
        self.assertEqual(self.run_release(), 0)
        plan = json.loads(next(self.review.glob("github-*/GITHUB-PLAN.json")).read_bytes())
        self.new["README.md"] += b"different contents"
        zip_fixture(self.zip, self.new)
        with patch.object(gh, "test_candidate") as test, patch.object(gh.Git, "push") as push:
            self.assertEqual(self.run_release(True, expected_plan=plan["plan_sha256"]), 2)
            test.assert_not_called()
            push.assert_not_called()
        self.assertEqual(self.head(), self.base)

    def test_unchanged_snapshot_no_commit(self):
        zip_fixture(self.zip, self.files)
        with patch.object(gh, "test_candidate") as test, patch.object(gh.Git, "push") as push:
            self.assertEqual(self.run_release(True), 0)
            test.assert_not_called()
            push.assert_not_called()
        self.assertEqual(self.head(), self.base)

    def test_remote_change_after_confirmation_blocks_push(self):
        def race(prompt):
            (self.seed / "README.md").write_bytes(b"remote maintainer edit")
            self.git.run("add", "README.md", cwd=self.seed)
            self.git.run("commit", "-m", "Concurrent local edit", cwd=self.seed)
            self.git.run("push", "--", self.remote.as_uri(), "HEAD:refs/heads/main", cwd=self.seed)
            return self.approve(prompt)
        with patch("builtins.input", side_effect=race), patch.object(gh.Git, "push") as push:
            self.assertEqual(self.run_release(True), 2)
            push.assert_not_called()
        self.assertNotEqual(self.base, self.head())
        self.assertIn("Remote branch changed before push", self.state())

    def test_failed_push_is_not_retried(self):
        with patch("builtins.input", side_effect=self.approve), patch.object(gh.Git, "push",
                 side_effect=gh.GitHubError("simulated uncertain write")) as push:
            self.assertEqual(self.run_release(True), 3)
            push.assert_called_once()
        self.assertIn("PUSH OUTCOME UNCERTAIN", self.state())
        self.assertEqual(self.base, self.head())


class StatusTests(unittest.TestCase):
    def test_status_matches_exact_head_and_reports_jobs(self):
        head = "b" * 40
        rows = [{"headSha": "a" * 40, "databaseId": 10}, {"headSha": head, "databaseId": 11}]
        detail = {"headSha": head, "status": "completed", "conclusion": "success",
                  "jobs": [{"name": "python-tests (ubuntu-latest)", "status": "completed", "conclusion": "success"},
                           {"name": "python-tests (windows-latest)", "status": "completed", "conclusion": "success"}]}
        with patch.object(gh, "Git") as git, patch.object(gh, "find_executable", return_value="gh"), \
             patch.object(gh, "gh_json", side_effect=[rows, detail]) as cli, contextlib.redirect_stdout(io.StringIO()):
            git.return_value.head.return_value = head
            self.assertEqual(gh.github_status(source_root=ROOT), 0)
            self.assertIn(head, cli.call_args_list[0].args[1])
            self.assertIn("11", cli.call_args_list[1].args[1])

    def test_no_matching_run_not_success(self):
        with patch.object(gh, "Git") as git, patch.object(gh, "find_executable", return_value="gh"), \
             patch.object(gh, "gh_json", return_value=[]), contextlib.redirect_stdout(io.StringIO()):
            git.return_value.head.return_value = "b" * 40
            self.assertEqual(gh.github_status(source_root=ROOT), 2)

    def test_successful_workflow_missing_windows_is_not_verified(self):
        head = "b" * 40
        rows = [{"headSha": head, "databaseId": 11}]
        detail = {"headSha": head, "status": "completed", "conclusion": "success",
                  "jobs": [{"name": "python-tests (ubuntu-latest)", "status": "completed", "conclusion": "success"}]}
        with patch.object(gh, "Git") as git, patch.object(gh, "find_executable", return_value="gh"), \
             patch.object(gh, "gh_json", side_effect=[rows, detail]), contextlib.redirect_stdout(io.StringIO()):
            git.return_value.head.return_value = head
            self.assertEqual(gh.github_status(source_root=ROOT), 2)
