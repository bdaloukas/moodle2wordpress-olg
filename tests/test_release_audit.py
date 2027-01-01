"""Regression tests for the standalone release ZIP audit and mode inventory."""
from pathlib import Path
import contextlib
import io
import json
import stat
import tempfile
import unittest
import warnings
import zipfile

import main
from olg.release_audit import audit_package, REQUIRED, SECURITY_REQUIRED, PREFIX
from olg.release_policy import ARTWORK_RENAMES, RELICENSED, LICENSE_NEW, NEW_URL, SNAKES_CLIENT

ROOT = Path(__file__).resolve().parents[1]
NATIVE = ROOT / "wordpress-dev/tests/wordpress"


class ReleaseAuditTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.path = Path(self.temp.name) / "octopus-learning-games.1.11.0.zip"
        # Metadata from the real reference, not a second hand-written version.
        files = ROOT / "ports/files"
        self.files = {name: b"fixture" for name in REQUIRED | SECURITY_REQUIRED}
        self.files.update({name: LICENSE_NEW for name in RELICENSED})
        self.files[SNAKES_CLIENT] += b"\n" + NEW_URL
        self.files["licenses/assets.txt"] = b"\n".join(name.encode() for name in ARTWORK_RENAMES.values())
        self.files.update({
            "octopus-learning-games.php": (files / "octopus-learning-games.php").read_bytes(),
            "readme.txt": (files / "readme.txt").read_bytes(),
            "generated/layout.json": b'{"schema":4}',
            "generated/languages/example.json": b"{}",
            "shared/pix/icon.svg": b"<svg/>",
        })

    def make(self, extra=()):
        with zipfile.ZipFile(self.path, "w") as archive:
            for name, value in self.files.items():
                archive.writestr(PREFIX + name, value)
            for name, value in extra:
                if isinstance(name, str):
                    # ZipInfo's constructor normalizes host separators on
                    # Windows. Preserve the deliberately malformed on-disk
                    # spelling so the audit really sees the attack fixture.
                    entry = zipfile.ZipInfo(name)
                    entry.filename = name
                    archive.writestr(entry, value)
                else:
                    archive.writestr(name, value)
        return audit_package(self.path)

    def test_valid_metadata_and_ownership(self):
        result = self.make()
        self.assertEqual(result["blockers"], [])
        self.assertEqual(result["version"], "1.11.0")
        self.assertEqual(result["database_version"], "1.0.23")
        self.assertEqual(result["layout"], {"schema": 4})
        self.assertEqual(result["file_count"], len(self.files))
        self.assertEqual(sum(result["ownership_counts"].values()), len(self.files))
        self.assertEqual(len(result["sha256"]), 64)

    def test_old_artwork_and_license_are_rejected(self):
        old = next(iter(ARTWORK_RENAMES))
        result = self.make([(PREFIX + old, b"old image")])
        self.assertTrue(any("Obsolete Snakes artwork" in b for b in result["blockers"]))
        self.files[SNAKES_CLIENT] = b"GPL v3 or later"
        result = self.make()
        self.assertTrue(any("incorrect reviewed wordpress license" in b.lower() for b in result["blockers"]))
        self.assertTrue(any("Snakes client" in b for b in result["blockers"]))

    def test_mismatch_and_old_layout(self):
        self.files["readme.txt"] = self.files["readme.txt"].replace(b"Stable tag: 1.11.0", b"Stable tag: 1.0.3")
        self.files["generated/layout.json"] = b'{"schema":3}'
        result = self.make()
        self.assertTrue(any("Stable tag" in b for b in result["blockers"]))
        self.assertTrue(any("ownership layout" in b for b in result["blockers"]))

    def test_production_requires_security_files(self):
        rel = "type/quiz/db/install-rate.php"
        del self.files[rel]
        self.assertIn(f"Missing production security file: {rel}", self.make()["blockers"])

    def test_missing_required_files(self):
        del self.files["type/pwn/db/install.php"]
        self.assertIn("Missing runtime file: type/pwn/db/install.php", self.make()["blockers"])

    def test_unadapted_list_key_call_blocks_publication(self):
        rel = "type/example.php"
        self.files[rel] = b"<?php array_is_list([]);"
        self.assertIn(f"Unadapted list-key compatibility call: {rel}", self.make()["blockers"])

    def test_unsafe_and_private_members(self):
        for name in ("../escape.php", "x/../escape.php", "a\\escape.php", "CON.txt",
                     "tests/unit.php", "a/.env.local", "db.sql", "generated-files.json",
                     "wp-config.php", "config.json", ".svn/entries", "foo. "):
            with self.subTest(name=name):
                self.assertTrue(self.make([(PREFIX + name, b"x")])["blockers"])
        self.assertTrue(self.make([("other/plugin.php", b"x")])["blockers"])

    def test_backslash_is_preserved_in_fixture_and_rejected(self):
        raw = PREFIX + "a\\escape.php"
        result = self.make([(raw, b"x")])
        with zipfile.ZipFile(self.path) as archive:
            self.assertIn(raw, [member.orig_filename for member in archive.infolist()])
        self.assertTrue(result["blockers"])
        self.assertTrue(any("ZIP path" in message or "malformed path" in message
                            for message in result["blockers"]))

    def test_case_collisions_and_duplicates(self):
        self.assertTrue(self.make([(PREFIX + "GENERATED/another.js", b"x")])["blockers"])
        self.assertTrue(self.make([(PREFIX + "readme.txt/another", b"x")])["blockers"])
        with warnings.catch_warnings():
            warnings.simplefilter("ignore", UserWarning)
            self.assertTrue(self.make([(PREFIX + "readme.txt", b"duplicate")])["blockers"])

    def test_symbolic_link(self):
        link = zipfile.ZipInfo(PREFIX + "link")
        link.create_system = 3
        link.external_attr = (stat.S_IFLNK | 0o777) << 16
        self.assertTrue(self.make([(link, b"/etc/passwd")])["blockers"])

    def test_corrupt_archive(self):
        self.path.write_bytes(b"not a zip")
        self.assertTrue(audit_package(self.path)["blockers"])

    def test_cli_independent_of_config(self):
        self.make()
        out = io.StringIO()
        with contextlib.redirect_stdout(out):
            self.assertEqual(main.main(["--verify-package", str(self.path), "--config", "nonexistent.json"]), 0)
        self.assertIn("PACKAGE AUDIT COMPLETE", out.getvalue())
        self.path.write_bytes(b"broken")
        with contextlib.redirect_stdout(io.StringIO()):
            self.assertEqual(main.main(["--verify-package", str(self.path)]), 1)


class ReleaseMatrixTests(unittest.TestCase):
    def test_native_matrix_matches_converter(self):
        reference = json.loads((ROOT / "ports/tests/mode-matrix.json").read_text(encoding="utf-8"))
        local = json.loads((NATIVE / "cases/release/mode-matrix.json").read_text(encoding="utf-8"))
        self.assertEqual(reference, local)
        self.assertEqual(sum(map(len, local.values())), 61)
        self.assertEqual(sum(len(m) for t, m in local.items() if t != "quiz"), 55)
        self.assertEqual(len(local["quiz"]), 6)
        suite = (NATIVE / "cases/release/AllModesSmokeTest.php").read_text(encoding="utf-8")
        self.assertIn("@dataProvider non_quiz_modes", suite)
        self.assertIn("extends OLG_StationTestCase", suite)

    def test_release_runner_is_explicit_and_unfiltered(self):
        runner = (NATIVE / "run-release-tests.cmd").read_text(encoding="utf-8")
        self.assertIn('if not "%OLG_RUN_WP_TESTS%"=="1"', runner)
        self.assertIn('if not "%OLG_RUN_WP_UPGRADE_TESTS%"=="1"', runner)
        self.assertIn('if not "%~1"==""', runner)
        self.assertNotIn("%*", runner)
        self.assertLess(runner.index('call "%~dp0run-tests.cmd"'),
                        runner.index('call "%~dp0upgrade\\run-upgrade-tests.cmd"'))
        self.assertEqual(runner.count("if errorlevel 1 exit /b 1"), 2)
