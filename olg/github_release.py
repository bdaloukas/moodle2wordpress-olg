"""Maintainer-only, one-commit GitHub source publication from a complete snapshot.

The candidate is copied into a private review directory. Git plumbing stores
exact blob bytes without applying checkout, clean filters or CRLF conversions.
The source installation and the official WordPress SVN repository are untouched.
"""
from __future__ import annotations

import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import sys
import tempfile
import unicodedata
import zipfile

from .bridge_common import PortablePaths, is_link, require_disjoint, sha
from .build_package import BASELINE_HASH

DEFAULT_REPO = "bdaloukas/moodle2wordpress-olg"
DEFAULT_BRANCH = "main"
MAX_FILES = 20000
MAX_BYTES = 256 * 1024 * 1024
MAX_ONE = 50 * 1024 * 1024
BASELINE = "baseline/octopus-learning-games.1.0.3.zip"
ROOT_FILES = frozenset({
    "main.py", "README.md", "CHANGELOG.md", "CONTRIBUTING.md", "SECURITY.md",
    "LICENSE", "LICENSES.md", ".gitignore", ".gitattributes", "config.example.json",
})
ROOT_DIRS = frozenset({"olg", "tests", "ports", "wordpress-dev", "docs", "LICENSES",
                       "baseline", ".github"})
REQUIRED = frozenset({"main.py", "README.md", "LICENSE", ".gitignore", ".gitattributes",
                      "config.example.json", "olg/source_sync.py", "tests/test_main.py",
                      "ports/catalog.json", ".github/workflows/tests.yml", BASELINE})
EXTENSIONS = frozenset({
    ".py", ".php", ".js", ".cjs", ".mjs", ".css", ".md", ".txt", ".json", ".yml",
    ".yaml", ".xml", ".dist", ".cmd", ".bat", ".ps1", ".sh", ".svg", ".jpg",
    ".jpeg", ".png", ".gif", ".webp", ".mp3", ".po", ".pot", ".mo", ".gift",
    ".html", ".toml",
})
BINARIES = frozenset({".jpg", ".jpeg", ".png", ".gif", ".webp", ".mp3", ".mo", ".zip"})
IGNORED_LOCAL = frozenset({"__pycache__", ".pytest_cache", ".mypy_cache", ".ruff_cache",
                           ".venv", "venv", ".coverage", ".ds_store", "thumbs.db"})
PRIVATE = frozenset({"config.json", "wp-config.php", "auth.json", "credentials.json",
                     "secrets.json", "credentials", "secrets", "backup", "backups",
                     "reports", "dist", "node_modules", "svn-config"})
RESERVED = {"CON", "PRN", "AUX", "NUL", "CONIN$", "CONOUT$"} | {
    prefix + x for prefix in ("COM", "LPT") for x in "123456789¹²³"}
# High-signal patterns, NOT a substitute for reviewing sensitive content.
SECRET_PATTERN = re.compile(
    rb"-----BEGIN (?:[A-Z0-9 ]+ )?PRIVATE KEY-----"
    rb"|(?:gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{40,}|AKIA[A-Z0-9]{16})"
    rb"|https?://[^\s/@:]+:[^\s/@]+@(?:github\.com|api\.github\.com)",
    re.I,
)
OID = re.compile(r"[0-9a-f]{40}\Z")
VERSION = re.compile(r'^VERSION\s*=\s*["\'](\d+\.\d+\.\d+)["\']\s*$', re.M)


class GitHubError(RuntimeError):
    pass


def require(condition, message):
    if not condition:
        raise GitHubError(message)


def validate_destination(repo, branch):
    repo = repo or DEFAULT_REPO
    branch = branch or DEFAULT_BRANCH
    require(isinstance(repo, str) and re.fullmatch(r"[A-Za-z0-9][A-Za-z0-9-]{0,38}/[A-Za-z0-9_][A-Za-z0-9_.-]{0,99}", repo)
            and not repo.lower().endswith(".git"), "Use github_repo in OWNER/REPO format (no URL or credentials).")
    # Conservative ref spelling: no options, spaces, reflog syntax or traversal.
    require(isinstance(branch, str) and re.fullmatch(r"[A-Za-z0-9][A-Za-z0-9_./-]{0,99}", branch)
            and all(p and not p.startswith(".") and not p.endswith((".", ".lock"))
                    for p in branch.split("/")) and ".." not in branch,
            "Invalid GitHub branch name.")
    return repo, branch


def remote_url(repo):
    return f"https://github.com/{repo}.git"


def validate_component(part):
    require(part not in ("", ".", "..") and not part.endswith((".", " "))
            and not any(ord(c) < 32 or ord(c) == 127 or c in '<>:"\\|?*' for c in part)
            and part.split(".")[0].upper() not in RESERVED
            and unicodedata.normalize("NFC", part) == part,
            f"Unsafe or non-portable source path component: {part!r}")
    # Disallow NTFS short-name aliases to .git and other metadata paths.
    require(not re.search(r"~[0-9]+(?:\.|$)", part), f"Unsafe short-name alias: {part!r}")


def validate_path(rel, *, directory=False):
    parts = rel.split("/")
    for index, part in enumerate(parts):
        validate_component(part)
        low = part.casefold()
        known_report_tests = "/".join(parts[:index+1]) == "wordpress-dev/tests/wordpress/cases/reports"
        require((low not in PRIVATE or known_report_tests) and low not in IGNORED_LOCAL
                and not low.startswith((".env", ".git/", "secret.", "credential."))
                and not low.endswith((".key", ".pem", ".pfx", ".p12", ".pyc", ".pyo", ".log", ".sql")),
                f"Private or generated path is not publishable: {rel!r}")
        if part.startswith("."):
            require((part == ".github" and part == parts[0])
                    or (len(parts) == 1 and part in (".gitignore", ".gitattributes")),
                    f"Unexpected hidden or metadata path: {rel!r}")
    if len(parts) == 1:
        require(rel in (ROOT_DIRS if directory else ROOT_FILES), f"Unexpected source root: {rel!r}")
    else:
        require(parts[0] in ROOT_DIRS, f"Unexpected source root: {rel!r}")
        if parts[0] == ".github":
            require(parts[1] == "workflows" and (directory or len(parts) == 3 and
                    Path(rel).suffix in (".yml", ".yaml")), f"Unexpected GitHub metadata: {rel!r}")
        if parts[0] == "baseline":
            require(not directory and rel == BASELINE, f"Unexpected baseline member: {rel!r}")
        if not directory and rel != BASELINE:
            require(Path(rel).suffix.lower() in EXTENSIONS or rel in {"ports/multiinput-companion/LICENSE","ports/multiinput-companion/native/MultiInput.cs"}, f"Unreviewed source file type: {rel!r}")
    return rel


def record_path(paths, rel, *, directory=False):
    validate_path(rel, directory=directory)
    paths.add(rel, is_file=not directory)


def inspect_data(rel, data):
    require(len(data) <= MAX_ONE, f"Source file too large: {rel}")
    if rel == BASELINE:
        require(sha(data) == BASELINE_HASH, "Pinned public baseline SHA-256 differs.")
    elif Path(rel).suffix.lower() not in BINARIES:
        require(not SECRET_PATTERN.search(data), f"Potential credential in source file: {rel}")
        require(b"\x00" not in data, f"Unexpected binary bytes in text source: {rel}")
    if rel == "config.example.json":
        try:
            config = json.loads(data)
            # The example is public; do not allow real installation details or
            # credentials in it. Paths and account settings remain null.
            allowed = {"php": {"php", None}, "node": {"node", None}, "git": {"git", None},
                       "gh": {"gh", None}, "github_repo": {DEFAULT_REPO, None},
                       "github_branch": {DEFAULT_BRANCH, None}}
            null_only = {"source", "target", "output", "svn", "svn_username",
                         "svn_work_dir", "github_work_dir"}
            require(isinstance(config, dict) and all(
                (k in allowed and (v is None or isinstance(v, str) and v in allowed[k]))
                or (k in null_only and v is None) for k, v in config.items()),
                "config.example.json must contain only public example values; use config.json locally.")
        except (ValueError, TypeError) as exc:
            raise GitHubError("Invalid public config.example.json") from exc


def file_record(rel, data):
    inspect_data(rel, data)
    return {"sha256": sha(data), "oid": hashlib.sha1(b"blob " + str(len(data)).encode("ascii") + b"\0" + data).hexdigest(),
            "size": len(data)}


def checked_records(records, root):
    require(REQUIRED <= records.keys(), "Incomplete converter snapshot; missing: " + ", ".join(sorted(REQUIRED - records.keys())))
    require(len(records) <= MAX_FILES and sum(r["size"] for r in records.values()) <= MAX_BYTES,
            "Source snapshot exceeds local review limits.")
    require("moodle2wordpress-olg" in (root / "README.md").read_text(encoding="utf-8").lower(),
            "ZIP/directory is not the Moodle to WordPress converter project.")
    match = VERSION.search((root / "olg/source_sync.py").read_text(encoding="utf-8"))
    require(match is not None, "Missing converter version in olg/source_sync.py.")
    return match[1]


def write_candidate(root, rel, data):
    dest = root.joinpath(*rel.split("/"))
    dest.parent.mkdir(parents=True, exist_ok=True)
    with dest.open("xb") as out:
        out.write(data)


def extract_snapshot(zip_path, root):
    """Validate all ZIP names/types before extraction; allow a single wrapper."""
    root.mkdir()
    with zipfile.ZipFile(zip_path) as archive:
        entries = archive.infolist()
        require(0 < len(entries) <= MAX_FILES and sum(i.file_size for i in entries) <= MAX_BYTES,
                "ZIP is empty or exceeds source snapshot limits.")
        raw_names = set()
        parsed = []
        for i in entries:
            raw = i.orig_filename
            require(raw == i.filename and raw not in raw_names and not raw.startswith("/")
                    and "\\" not in raw and not i.flag_bits & 1 and i.file_size <= MAX_ONE,
                    f"Unsafe, encrypted, duplicate or oversized ZIP entry: {raw!r}")
            raw_names.add(raw)
            parts = raw.removesuffix("/").split("/")
            for part in parts:
                validate_component(part)
            kind = stat.S_IFMT(i.external_attr >> 16)
            require(kind in (0, stat.S_IFDIR if i.is_dir() else stat.S_IFREG)
                    and not (i.is_dir() and i.file_size), f"Non-regular ZIP entry: {raw!r}")
            # DOS reparse-point attr may be set by Windows ZIP writers.
            require(not (i.external_attr & 0x400), f"Unexpected reparse-point ZIP entry: {raw!r}")
            parsed.append((i, parts))
        roots = {parts[0] for _, parts in parsed}
        wrapper = next(iter(roots)) if len(roots) == 1 else None
        if wrapper:
            require(wrapper not in ROOT_DIRS and wrapper not in ROOT_FILES and not wrapper.startswith("."),
                    "ZIP must contain the complete project at its root or in one wrapper directory.")
        paths, mappings, records = PortablePaths(), [], {}
        for i, parts in parsed:
            if wrapper:
                parts = parts[1:]
            if not parts:
                require(i.is_dir(), "Invalid ZIP wrapper.")
                continue
            rel = "/".join(parts)
            record_path(paths, rel, directory=i.is_dir())
            if not i.is_dir():
                mappings.append((i, rel))
        # PortablePaths checks case; reject non-NFC above, including the wrapper.
        for i, rel in mappings:
            data = archive.read(i)
            require(len(data) == i.file_size, f"ZIP size mismatch: {rel}")
            records[rel] = file_record(rel, data)
            write_candidate(root, rel, data)
    return records, checked_records(records, root)


def private_copy(zip_path, run_dir):
    zip_path = Path(zip_path).expanduser().resolve()
    require(zip_path.is_file() and zip_path.suffix.lower() == ".zip" and zip_path.stat().st_size <= MAX_BYTES,
            "Select a complete converter ZIP (up to 256 MiB).")
    dest = run_dir / "input.zip"
    with zip_path.open("rb") as src, dest.open("xb") as out:
        data = src.read(MAX_BYTES + 1)
        require(len(data) <= MAX_BYTES, "ZIP grew beyond the size limit.")
        out.write(data)
    return dest


def collect_directory(source, destination=None, *, source_tree=False, selected=None):
    """Copy reviewed project files only, or recheck a private snapshot exactly."""
    records, paths = {}, PortablePaths()
    total = 0
    source = source.resolve()
    require(source.is_dir(), "Source directory does not exist.")
    if destination:
        destination.mkdir()
    def add(rel):
        nonlocal total
        p = source.joinpath(*rel.split("/"))
        # Resolve no parent link; reject junctions and links even if they point inside.
        for parent in (p, *p.parents):
            if parent == source:
                break
            require(not is_link(parent), f"Symbolic link or junction in source: {rel}")
        require(p.is_file() and p.stat().st_size <= MAX_ONE, f"Non-regular or oversized source file: {rel}")
        record_path(paths, rel)
        data = p.read_bytes()
        records[rel] = file_record(rel, data)
        total += len(data)
        require(total <= MAX_BYTES and len(records) <= MAX_FILES, "Source snapshot exceeds review limits.")
        if destination:
            write_candidate(destination, rel, data)
    if selected is not None:
        for rel in selected:
            validate_path(rel)
            p = source.joinpath(*rel.split("/"))
            if not p.exists() and not p.is_symlink():
                continue  # deliberate worktree deletion of tracked file
            add(rel)
    else:
        def walk(folder, prefix=""):
            for p in sorted(folder.iterdir()):
                rel = prefix + p.name
                if source_tree and not prefix and p.name not in ROOT_FILES | ROOT_DIRS:
                    continue
                if source_tree and p.name.casefold() in IGNORED_LOCAL:
                    continue
                require(not is_link(p), f"Symbolic link/junction in source: {rel}")
                if p.is_dir():
                    record_path(paths, rel, directory=True)
                    walk(p, rel + "/")
                else:
                    add(rel)
        walk(source)
    return records, checked_records(records, destination or source)


def find_executable(program, default):
    name = program or default
    resolved = shutil.which(name)
    if resolved is None and Path(name).is_file():
        resolved = str(Path(name).resolve())
    require(resolved, f"{default} executable not found. Install/configure {default}.")
    return resolved


def sanitized_error(data):
    value = data.decode("utf-8", "replace")
    value = re.sub(r"https?://[^\s/]+@", "https://[redacted]@", value)
    value = SECRET_PATTERN.sub(b"[redacted]", value.encode("utf-8")).decode("utf-8")
    return value[-2000:].strip()


def git_environment():
    env = os.environ.copy()
    # Do not let an inherited worktree/index/object override point to a real repo.
    for k in ("GIT_DIR", "GIT_WORK_TREE", "GIT_INDEX_FILE", "GIT_COMMON_DIR",
              "GIT_OBJECT_DIRECTORY", "GIT_ALTERNATE_OBJECT_DIRECTORIES", "GIT_NAMESPACE",
              "GIT_CONFIG", "GIT_CONFIG_COUNT", "GIT_CONFIG_PARAMETERS", "GIT_QUARANTINE_PATH",
              "GIT_PREFIX", "GIT_CEILING_DIRECTORIES", "GIT_TRACE", "GIT_TRACE_PACKET",
              "GIT_TRACE_CURL", "GIT_CURL_VERBOSE", "GIT_TRACE2", "GIT_TRACE2_EVENT", "GIT_TRACE2_PERF"):
        env.pop(k, None)
    env["GIT_TERMINAL_PROMPT"] = "0"  # configure native credential helper once
    return env


class Git:
    def __init__(self, executable=None):
        self.exe = find_executable(executable, "git")

    def command(self, *args):
        return [self.exe, "-c", "core.autocrlf=false", "-c", "push.followTags=false",
                "-c", "push.recurseSubmodules=no", "-c", "remote.origin.mirror=false", *map(str, args)]

    def run(self, *args, cwd=None, data=None, timeout=180, allowed=(0,)):
        # No shell, no token/password options, and no retry of a write.
        p = subprocess.run(self.command(*args), cwd=cwd, input=data if data is not None else b"",
                           capture_output=True, env=git_environment(), timeout=timeout)
        require(p.returncode in allowed, f"Git {args[0]} failed ({p.returncode}): {sanitized_error(p.stderr)}")
        return p.stdout

    def check_url(self, url, cwd):
        effective = self.run("ls-remote", "--get-url", "--", url, cwd=cwd).decode("utf-8").strip()
        require(effective == url, "Git URL rewrite redirects the configured repository; review Git configuration.")

    def head(self, url, branch, *, cwd):
        self.check_url(url, cwd)
        output = self.run("ls-remote", "--refs", "--exit-code", "--", url, f"refs/heads/{branch}", cwd=cwd)
        fields = output.decode("ascii").strip().split("\t")
        require(len(fields) == 2 and OID.fullmatch(fields[0]) and fields[1] == f"refs/heads/{branch}",
                "Remote branch not found or unexpected remote commit format.")
        return fields[0]

    def clone(self, url, branch, folder):
        self.check_url(url, folder.parent)
        self.run("clone", "--no-checkout", "--depth", "1", "--single-branch", "--no-tags",
                 "--branch", branch, "--", url, folder, cwd=folder.parent, timeout=300)
        return self.run("rev-parse", "HEAD", cwd=folder).decode("ascii").strip()

    def tree(self, ref, folder):
        entries = {}
        paths = PortablePaths()
        for row in self.run("ls-tree", "-r", "-z", ref, cwd=folder).split(b"\0"):
            if not row:
                continue
            meta, name = row.split(b"\t", 1)
            mode, kind, oid = meta.decode("ascii").split()
            rel = name.decode("utf-8")
            require(mode in ("100644", "100755") and kind == "blob" and OID.fullmatch(oid),
                    f"Remote includes symlink/submodule/special entry: {rel}")
            record_path(paths, rel)
            entries[rel] = (mode, oid)
        return entries

    def verify_push_destination(self, folder, url):
        self.check_url(url, folder)
        effective = self.run("remote", "get-url", "--push", "--all", "origin", cwd=folder).decode("utf-8").splitlines()
        require(effective == [url], "Git push URL does not match the reviewed repository.")

    def push(self, folder, url, commit, branch):
        self.verify_push_destination(folder, url)
        env = git_environment()
        # Git/GCM or the configured GitHub CLI helper handles credentials itself.
        env.pop("GIT_TERMINAL_PROMPT", None)
        result = subprocess.run(self.command("push", "--porcelain", "--no-follow-tags",
                                             "--recurse-submodules=no", "--", "origin",
                                             f"{commit}:refs/heads/{branch}"),
                                cwd=folder, env=env, timeout=300)
        require(result.returncode == 0, f"Git push returned {result.returncode}.")


def local_selection(git, source):
    """Respect ignore rules and include tracked files or new nonignored files."""
    if not (source / ".git").exists():
        return None
    top = Path(git.run("rev-parse", "--show-toplevel", cwd=source).decode("utf-8").strip()).resolve()
    require(top == source, "The selected source is not the root of its Git repository.")
    raw = git.run("ls-files", "--cached", "--others", "--exclude-standard", "-z", cwd=source)
    return sorted(set(p.decode("utf-8") for p in raw.split(b"\0") if p))


def make_plan(records, old, repo, branch, base, version, message):
    add = sorted(records.keys() - old.keys())
    delete = sorted(old.keys() - records.keys())
    modify = sorted(p for p in records.keys() & old.keys() if records[p]["oid"] != old[p][1])
    plan = {"repository": repo, "branch": branch, "base_commit": base,
            "converter_version": version, "message": message,
            "add": add, "modify": modify, "delete": delete,
            "candidate": records}
    plan["plan_sha256"] = sha(json.dumps(plan, sort_keys=True, ensure_ascii=False).encode("utf-8"))
    return plan


def save_state(run, message):
    (run / "GITHUB-STATUS.txt").write_text(message + "\n", encoding="utf-8")


def show_plan(plan, run):
    (run / "GITHUB-PLAN.json").write_text(json.dumps(plan, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    lines = [f"Repository: {plan['repository']} @ {plan['branch']}",
             f"Base commit: {plan['base_commit']}", f"Converter version: {plan['converter_version']}",
             f"Commit message: {plan['message']}", f"Plan digest: {plan['plan_sha256']}", ""]
    for category in ("add", "modify", "delete"):
        lines += [f"{category.upper()} ({len(plan[category])}):", *plan[category], ""]
    (run / "GITHUB-PLAN.txt").write_text("\n".join(lines), encoding="utf-8")
    # Print the complete path-level diff: especially deletions and workflow edits.
    print("\n".join(lines))
    print("Review directory:", run)


def test_candidate(candidate, run):
    # The user selected this source; do not run it during a passive preview.
    # Python tests execute local trusted project code, not a sandbox.
    env = os.environ.copy()
    env["PYTHONDONTWRITEBYTECODE"] = "1"
    env["PYTHONIOENCODING"] = "utf-8"
    # Avoid injecting modules from an unrelated environment.
    env.pop("PYTHONPATH", None)
    env.pop("PYTHONHOME", None)
    for name in ("GH_TOKEN", "GITHUB_TOKEN", "GH_ENTERPRISE_TOKEN", "GITHUB_ENTERPRISE_TOKEN",
                 "GIT_ASKPASS", "SSH_ASKPASS", "SVN_PASSWORD"):
        env.pop(name, None)
    env["GH_PROMPT_DISABLED"] = "1"
    env["GIT_TERMINAL_PROMPT"] = "0"
    log = run / "GITHUB-TESTS.log"
    print("Running converter regression tests against the private candidate...")
    with log.open("wb") as stream:
        result = subprocess.run([sys.executable, "-B", "-m", "unittest", "discover", "-s", "tests", "-v"],
                                cwd=candidate, env=env, stdout=stream, stderr=subprocess.STDOUT, timeout=900)
    tail = log.read_bytes()[-2000:].decode("utf-8", "replace")
    print(tail)
    require(result.returncode == 0 and re.search(r"Ran [1-9][0-9]* tests? in", tail)
            and re.search(r"^OK(?: \(skipped=\d+\))?\s*$", tail, re.M),
            f"Regression tests did not pass; see {log}.")


def stage_exact_tree(git, wc, candidate, records, old):
    """Construct Git index directly, without filters or unrelated file staging."""
    git.run("read-tree", "--empty", cwd=wc)
    rows, desired = [], {}
    for rel, record in sorted(records.items()):
        mode = old.get(rel, ("100644", ""))[0]
        oid = record["oid"]
        if old.get(rel, ("", ""))[1] != oid:
            data = (candidate / rel).read_bytes()
            require(file_record(rel, data) == record, f"Candidate changed during staging: {rel}")
            actual = git.run("hash-object", "-w", "--no-filters", "--stdin", cwd=wc, data=data).decode("ascii").strip()
            require(actual == oid, f"Git blob differs from reviewed bytes: {rel}")
        desired[rel] = (mode, oid)
        rows.append(f"{mode} {oid}\t{rel}".encode("utf-8") + b"\0")
    git.run("update-index", "-z", "--index-info", cwd=wc, data=b"".join(rows))
    tree = git.run("write-tree", cwd=wc).decode("ascii").strip()
    require(OID.fullmatch(tree) and git.tree(tree, wc) == desired, "Staged Git tree does not match the reviewed files.")
    return tree


def terminal():
    return sys.stdin.isatty() and sys.stdout.isatty() and sys.stderr.isatty()


def run_github(zip_path=None, *, publish=False, source_root, git_executable=None, repo=None,
               branch=None, work_dir=None, message=None, expected_plan=None):
    """Preview or publish from a complete ZIP/current project, with one approval."""
    run, attempted, acknowledged = None, False, False
    try:
        require(not publish or terminal(), "--github-publish requires an interactive terminal.")
        repo, branch = validate_destination(repo, branch)
        require(expected_plan is None or (publish and isinstance(expected_plan, str)
                and re.fullmatch(r"[a-f0-9]{64}", expected_plan)), "Expected a full SHA-256 from the reviewed plan.")
        git = Git(git_executable)
        url = remote_url(repo)
        source = Path(source_root).resolve()
        parent = Path(work_dir or Path.home() / "moodle2wordpress-olg-github-release").expanduser().resolve()
        require_disjoint(source, parent)
        parent.mkdir(parents=True, exist_ok=True)
        run = Path(tempfile.mkdtemp(prefix="github-", dir=parent)).resolve()
        candidate, wc = run / "candidate", run / "git"
        if zip_path:
            records, version = extract_snapshot(private_copy(zip_path, run), candidate)
        else:
            records, version = collect_directory(source, candidate, source_tree=True,
                                                 selected=local_selection(git, source))
        message = message or f"Update converter to {version}"
        require(isinstance(message, str) and 0 < len(message.strip()) <= 200 and
                not any(ord(c) < 32 or ord(c) == 127 for c in message) and
                not SECRET_PATTERN.search(message.encode("utf-8")), "Invalid or potentially sensitive commit message.")
        print("Loading the configured GitHub branch (no checkout or remote write)...")
        base = git.clone(url, branch, wc)
        require(OID.fullmatch(base) and git.head(url, branch, cwd=wc) == base, "Remote changed during clone; retry preview.")
        # Avoid rolling back newer remote work with a stale local Git checkout.
        if not zip_path and (source / ".git").exists():
            local_head = git.run("rev-parse", "HEAD", cwd=source).decode("ascii").strip()
            require(local_head == base, "Local Git HEAD differs from the remote branch. Update your checkout first, or explicitly review a complete ZIP.")
        old = git.tree(base, wc)
        plan = make_plan(records, old, repo, branch, base, version, message)
        show_plan(plan, run)
        require(expected_plan is None or plan["plan_sha256"] == expected_plan,
                "The reviewed plan differs from this candidate or remote branch. Run a fresh preview.")
        if not any(plan[k] for k in ("add", "modify", "delete")):
            save_state(run, "NO CHANGES. No push performed.")
            print("No changes; nothing to publish.")
            return 0
        if not publish:
            save_state(run, "PREVIEW ONLY. No code executed, no remote writes.")
            print("PREVIEW ONLY — review the plan before publishing. ZIP is a complete snapshot; absent files are deletions.")
            return 0
        save_state(run, "REVIEW READY. Trusted candidate will be tested; no remote write.")
        test_candidate(candidate, run)
        actual, _ = collect_directory(candidate)
        require(actual == records, "Candidate changed while running tests; no publication.")
        require(git.head(url, branch, cwd=wc) == base, "Remote branch changed during validation; redo preview.")
        tree = stage_exact_tree(git, wc, candidate, records, old)
        expected = f"PUBLISH {repo}@{branch} {plan['plan_sha256'][:12]}"
        print("Tests passed. Review changed files/deletions and GitHub workflow changes above.")
        save_state(run, f"TESTED AND STAGED. Awaiting confirmation: {expected}")
        if input(f"Type exactly {expected} to push, or anything else to cancel: ").strip() != expected:
            save_state(run, "CANCELLED. No remote writes.")
            print("Cancelled. No remote changes.")
            return 0
        # Independently recheck reviewed bytes, staged tree and remote base.
        require(collect_directory(candidate)[0] == records, "Candidate changed after approval; no push.")
        require(git.run("write-tree", cwd=wc).decode("ascii").strip() == tree, "Staged tree changed after approval; no push.")
        require(git.head(url, branch, cwd=wc) == base, "Remote branch changed before push; no push.")
        commit = git.run("commit-tree", tree, "-p", base, "-m", message, cwd=wc).decode("ascii").strip()
        require(OID.fullmatch(commit) and
                git.run("rev-parse", f"{commit}^", cwd=wc).decode("ascii").strip() == base and
                git.run("rev-parse", f"{commit}^{{tree}}", cwd=wc).decode("ascii").strip() == tree,
                "New commit is not the reviewed fast-forward commit.")
        git.verify_push_destination(wc, url)
        save_state(run, f"PUSH ATTEMPT STARTED. Commit {commit}. Inspect remote before any retry.")
        attempted = True
        git.push(wc, url, commit, branch)
        acknowledged = True
        require(git.head(url, branch, cwd=wc) == commit, "Push acknowledged but remote HEAD did not match; inspect GitHub.")
        save_state(run, f"PUSH VERIFIED. {repo}@{branch} commit {commit}. GitHub Actions not yet verified.")
        print(f"GITHUB PUSH VERIFIED: {commit}\nhttps://github.com/{repo}/commit/{commit}")
        print(f"CI: https://github.com/{repo}/actions — use main.py --github-status to inspect the branch HEAD.")
        return 0
    except (GitHubError, OSError, ValueError, UnicodeError, zipfile.BadZipFile, subprocess.TimeoutExpired,
            EOFError, KeyboardInterrupt) as exc:
        if attempted:
            state = ("PUSH ACKNOWLEDGED, verification incomplete" if acknowledged else "PUSH OUTCOME UNCERTAIN")
            text = f"{state}. Do NOT retry automatically. Inspect GitHub first.\n{exc}"
            code = 3
        else:
            text, code = f"STOPPED before any remote write.\n{exc}", 2
        print(text, file=sys.stderr)
        if run:
            try:
                save_state(run, text)
            except OSError:
                pass
            print("Review directory:", run, file=sys.stderr)
        return code


def gh_json(exe, arguments, cwd):
    env = os.environ.copy()
    env["GH_PROMPT_DISABLED"] = "1"
    env["GH_HOST"] = "github.com"
    p = subprocess.run([exe, *arguments], cwd=cwd, input=b"", capture_output=True, env=env, timeout=60)
    require(p.returncode == 0, f"GitHub CLI failed ({p.returncode}): {sanitized_error(p.stderr)}")
    return json.loads(p.stdout)


def github_status(*, source_root, git_executable=None, gh_executable=None, repo=None, branch=None):
    """Show the exact current branch HEAD's converter workflow and its matrix jobs."""
    try:
        repo, branch = validate_destination(repo, branch)
        source = Path(source_root).resolve()
        git, exe = Git(git_executable), find_executable(gh_executable, "gh")
        head = git.head(remote_url(repo), branch, cwd=source)
        fields = "databaseId,headSha,status,conclusion,url,createdAt,workflowName"
        qualified = f"github.com/{repo}"
        rows = gh_json(exe, ["run", "list", "--repo", qualified, "--branch", branch,
                            "--workflow", "tests.yml", "--commit", head, "--limit", "5", "--json", fields], source)
        require(isinstance(rows, list), "Unexpected GitHub Actions listing.")
        rows = [r for r in rows if isinstance(r, dict) and r.get("headSha") == head]
        if not rows:
            print(f"No converter workflow run found yet for {repo}@{branch} {head}.")
            return 2
        run_id = rows[0].get("databaseId")
        require(isinstance(run_id, int) and not isinstance(run_id, bool) and run_id > 0, "Invalid workflow run ID.")
        detail = gh_json(exe, ["run", "view", str(run_id), "--repo", qualified,
                              "--json", fields + ",jobs"], source)
        require(isinstance(detail, dict) and detail.get("headSha") == head, "Workflow does not match branch HEAD.")
        print(json.dumps(detail, ensure_ascii=False, indent=2))
        if detail.get("status") != "completed":
            return 2
        if detail.get("conclusion") != "success":
            return 1
        jobs = detail.get("jobs")
        expected = {"python-tests (ubuntu-latest)", "python-tests (windows-latest)"}
        passed = {j.get("name") for j in jobs if isinstance(j, dict) and
                  j.get("status") == "completed" and j.get("conclusion") == "success"} if isinstance(jobs, list) else set()
        if not expected <= passed:
            print("Workflow completed, but both expected OS test jobs have not been verified as successful.")
            return 2
        return 0
    except (GitHubError, OSError, ValueError, UnicodeError, subprocess.TimeoutExpired) as exc:
        print(f"GitHub status unavailable: {exc}", file=sys.stderr)
        return 2
