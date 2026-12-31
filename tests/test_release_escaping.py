"""Regression coverage for the reported escaping errors and safe PWN sync."""
import json
from pathlib import Path
import re
import tempfile
import unittest
from unittest.mock import patch

from layout_fixture import make_layout, write
from olg.bridge_common import snapshot
from olg.port_registry import PORTS_REGISTRY
from olg.pwn_port import OPTIONS_TARGET
from olg.release_policy import REVIEWED_PREVIOUS_GENERATED
from olg.shared_assets import rewrite
from olg.source_sync import canonical, Sync, PORTS

STORE = "admin/includes/class-mmogame-admin-question-editor-store.php"
VIEW = "admin/includes/class-mmogame-learning-dashboard-view.php"
GRADES = "admin/mmogame-admin-grades.php"
DASHBOARD = "admin/mmogame-admin-learning-dashboard.php"
PWN = next(p for p in PORTS_REGISTRY if p.label == "PWN")
PWN_GENERATED = "generated/" + OPTIONS_TARGET
OLD = b"throw new InvalidArgumentException('Invalid PWN option: ' . $key);"
NEW = b"throw new InvalidArgumentException('Invalid PWN option: ' . esc_html( $key ));"


class ReleaseEscapingTests(unittest.TestCase):
    def source(self, path):
        return (PORTS / "files" / path).read_text(encoding="utf-8")

    def test_numeric_fields_have_contextual_escaping(self):
        for path, variable, count in (
            (VIEW, 'gameid', 1), (VIEW, 'period', 1),
            (GRADES, 'id', 3), (GRADES, 'period', 3),
            (DASHBOARD, 'period', 1),
        ):
            src = self.source(path)
            with self.subTest(path=path, variable=variable):
                self.assertEqual(len(re.findall(
                    r'value="\'\s*\.\s*esc_attr\(\s*\(string\)\s*\$'+variable+r'\s*\)', src)), count)
                self.assertNotRegex(src, r'value="\'\s*\.\s*\$'+variable+r'\b')
        self.assertIn("esc_html( (string) $current )", self.source(GRADES))

    def test_rollback_message_literal_and_original_cause_retained(self):
        src = self.source(STORE)
        self.assertIn("$rollback_error = new RuntimeException( 'Rollback failed', 0, $e );", src)
        self.assertIn("throw $rollback_error;", src)
        self.assertNotIn("throw new RuntimeException( 'Rollback failed', 0, $e );", src)
        self.assertIn("throw $e;", src)

    def test_native_overlay_matches_reviewed_layout(self):
        root = PORTS.parent / "wordpress-dev" / "native"
        self.assertLessEqual({STORE, VIEW, GRADES, DASHBOARD},
                             {p.relative_to(root).as_posix() for p in root.rglob("*") if p.is_file()})
        for rel in (STORE, VIEW, GRADES, DASHBOARD):
            self.assertEqual((root / rel).read_bytes(), rewrite((PORTS / "files" / rel).read_bytes(), rel))

    def test_pwn_escaped_in_live_generator(self):
        ref = PORTS / "source-pwn"
        generated = PWN.generate(lambda rel: (ref / rel).read_bytes())
        self.assertIn(NEW, generated[OPTIONS_TARGET])
        self.assertNotIn(OLD, generated[OPTIONS_TARGET])
        self.assertEqual(generated[OPTIONS_TARGET], (PORTS / "files" / OPTIONS_TARGET).read_bytes())


class PwnEscapingMigrationTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        base = Path(self.temp.name)
        self.source, self.target, self.output, self.ports = [base / p for p in ("moodle", "wp", "out", "ports")]
        ref = PORTS / "source-pwn"
        generated = PWN.generate(lambda rel: (ref / rel).read_bytes())
        outputs = dict.fromkeys(generated, PWN.label)
        c = make_layout(self.source, self.target, self.ports, extra=generated, outputs=outputs)
        for rel in PWN.sources:
            data = (ref / rel).read_bytes()
            write(self.source, rel, data)
            c["source"][rel] = canonical(rel, data)
        (self.ports / "catalog.json").write_text(json.dumps(c), encoding="utf-8")
        new = (self.target / PWN_GENERATED).read_bytes()
        old = new.replace(NEW, OLD)
        self.assertEqual(canonical(PWN_GENERATED, old), REVIEWED_PREVIOUS_GENERATED[PWN_GENERATED])
        write(self.target, PWN_GENERATED, old)
        self.expected = new
        p = patch("olg.source_sync.PORTS_REGISTRY", (PWN,))
        p.start()
        self.addCleanup(p.stop)

    def sync(self):
        return Sync(self.source, self.target, self.output, ports=self.ports).build()

    def checked(self):
        with patch.object(Sync, "run_checks", lambda *a: None):
            return self.sync().check()

    def test_known_prior_migrates_without_external_state_and_is_idempotent(self):
        before = snapshot(self.source)
        self.assertFalse(self.output.exists())
        s = self.checked()
        self.assertFalse(s.blockers, s.blockers)
        self.assertEqual(s.proposed, {PWN_GENERATED: self.expected})
        s.apply()
        self.assertEqual(snapshot(self.source), before)
        repeat = self.checked()
        self.assertFalse(repeat.blockers, repeat.blockers)
        self.assertFalse(repeat.proposed)

    def test_unknown_local_change_still_blocks(self):
        target = self.target / PWN_GENERATED
        target.write_bytes(target.read_bytes() + b"\n// Unreviewed local change\n")
        s = self.sync()
        self.assertTrue(any("Unrecognized WordPress changes: "+PWN_GENERATED in b for b in s.blockers))
        self.assertNotIn(PWN_GENERATED, s.proposed)
