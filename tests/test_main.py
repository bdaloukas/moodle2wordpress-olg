"""Public CLI and package-layout regression tests."""
import contextlib
import io
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch

import main
from olg.source_sync import VERSION, PORTS

ROOT = Path(main.__file__).resolve().parent


class TestMain(unittest.TestCase):
    def test_one_root_entrypoint(self):
        self.assertEqual({p.name for p in ROOT.glob("*.py")}, {"main.py"})
        self.assertTrue((PORTS / "catalog.json").is_file())
        self.assertEqual(PORTS, ROOT / "ports")

    def test_cli_from_outside_project(self):
        with tempfile.TemporaryDirectory() as folder:
            for flag, text in (("--version", VERSION), ("--help", "main.py")):
                result = subprocess.run(
                    [sys.executable, str(ROOT / "main.py"), flag],
                    cwd=folder, capture_output=True, text=True, check=True,
                )
                self.assertIn(text, result.stdout)

    def test_default_config_is_next_to_main(self):
        with tempfile.TemporaryDirectory() as folder:
            path = Path(folder) / "config.json"
            path.write_text(json.dumps({
                "source": "moodle", "target": "wordpress", "output": "review",
                "php": "php8", "node": "node",
            }), encoding="utf-8")
            with patch.object(main, "CONFIG_PATH", path):
                self.assertEqual(main.load_config(main.parse_arguments([]))["php"], "php8")
                self.assertEqual(
                    main.load_config(main.parse_arguments(["--php", "php84"]))["php"],
                    "php84",
                )

    def test_missing_paths_never_assume_a_windows_installation(self):
        for key in ("source", "target", "output"):
            self.assertIsNone(main.DEFAULTS[key])
        with tempfile.TemporaryDirectory() as folder:
            missing = Path(folder) / "config.json"
            with patch.object(main, "CONFIG_PATH", missing):
                with self.assertRaisesRegex(ValueError, "Provide source"):
                    main.load_config(main.parse_arguments(["--apply"]))
                config = main.load_config(main.parse_arguments([
                    "--apply", "--source", "moodle", "--target", "wordpress",
                    "--output", "review",
                ]))
                self.assertEqual(
                    tuple(config[k] for k in ("source", "target", "output")),
                    ("moodle", "wordpress", "review"),
                )

    def test_missing_explicit_config_fails(self):
        with tempfile.TemporaryDirectory() as folder:
            args = main.parse_arguments(["--config", str(Path(folder) / "missing.json")])
            with self.assertRaises(FileNotFoundError):
                main.load_config(args)

    def test_invalid_config(self):
        with tempfile.TemporaryDirectory() as folder:
            path = Path(folder) / "config.json"
            path.write_text("[]", encoding="utf-8")
            args = main.parse_arguments(["--config", str(path)])
            with self.assertRaises(ValueError):
                main.load_config(args)

    def test_check_default_does_not_apply(self):
        config = dict(zip(main.OPTION_NAMES, ("moodle", "wp", "review", "php", "node")))
        for options in ([], ["--check"]):
            with patch.object(main, "load_config", return_value=config), \
                 patch.object(main, "Sync") as constructor, \
                 contextlib.redirect_stdout(io.StringIO()):
                sync = constructor.return_value
                sync.blockers = []
                sync.report.return_value = {"applied": False}
                self.assertEqual(main.main(options), 0)
                sync.build.assert_called_once()
                sync.build.return_value.check.assert_called_once()
                sync.apply.assert_not_called()

    def test_apply_blocked_never_writes(self):
        config = dict(zip(main.OPTION_NAMES, ("moodle", "wp", "review", "php", "node")))
        with patch.object(main, "load_config", return_value=config), \
             patch.object(main, "Sync") as constructor, \
             contextlib.redirect_stdout(io.StringIO()), \
             contextlib.redirect_stderr(io.StringIO()):
            sync = constructor.return_value
            sync.blockers = ["source conflict"]
            sync.report.return_value = {"applied": False}
            self.assertEqual(main.main(["--apply"]), 1)
            sync.apply.assert_not_called()

    def test_restore_does_not_build(self):
        with patch.object(main, "restore", return_value={"restored": True}) as restore, \
             patch.object(main, "Sync") as constructor, \
             contextlib.redirect_stdout(io.StringIO()):
            self.assertEqual(main.main(["--restore", "backup"]), 0)
            restore.assert_called_once_with(Path("backup"))
            constructor.assert_not_called()
