"""WordPress-only artwork rename and author-approved license migration."""
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

from layout_fixture import make_layout, templates, write
from olg.bridge_common import snapshot
from olg.deployment import restore, state_path_for
from olg.ownership import arrange, kind
from olg.port_registry import PORTS_REGISTRY
from olg.release_policy import (ARTWORK_RENAMES, RELICENSED, OLD_URL, NEW_URL,
                                SNAKES_CLIENT, relicense)
from olg.source_sync import canonical, Sync, PORTS

SNAKES = next(p for p in PORTS_REGISTRY if p.label == "Snakes")


class PublicationPolicyTests(unittest.TestCase):
    def test_all_author_headers_in_the_reviewed_reference(self):
        for rel in sorted(RELICENSED):
            raw = (PORTS / "files" / rel.removeprefix("generated/")).read_bytes()
            updated = relicense(rel, raw)
            with self.subTest(path=rel):
                self.assertIn(b"GPL v2 or later", updated)
                self.assertNotIn(b"GPL v3 or later", updated)
                self.assertNotIn(b"either version 3 of the License", updated)
                self.assertIn(b"Vasilis Daloukas", updated)
        self.assertEqual(len(RELICENSED), 26)

    def test_unlisted_and_foreign_copyright(self):
        rel = SNAKES_CLIENT
        raw = (PORTS / "files" / rel.removeprefix("generated/")).read_bytes()
        self.assertEqual(relicense("generated/another.js", raw), raw)
        with self.assertRaisesRegex(ValueError, "Unreviewed copyright"):
            relicense(rel, raw.replace(b"Vasilis Daloukas", b"Another Author"))
        with self.assertRaisesRegex(ValueError, "Unreviewed license header"):
            relicense(rel, raw.replace(b"either version 3 of the License", b"a new license"))

class PublicationMigrationTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        base = Path(self.temp.name).resolve()
        self.source, self.target, self.output, self.ports = [base / p for p in ("moodle", "wp", "out", "ports")]
        ref = PORTS / "source-snakes"
        generated = SNAKES.generate(lambda rel: (ref / rel).read_bytes())
        outputs = {rel: "Snakes" for rel in generated}
        c = make_layout(self.source, self.target, self.ports, extra=generated, outputs=outputs)
        for rel in SNAKES.sources:
            data = (ref / rel).read_bytes()
            write(self.source, rel, data)
            c["source"][rel] = canonical(rel, data)
        (self.ports / "catalog.json").write_text(json.dumps(c), encoding="utf-8")
        legacy, _ = arrange({**templates(), **generated}, outputs, {}, set(), publication=False)
        for rel in snapshot(self.target).keys() - legacy.keys():
            (self.target / rel).unlink()
        for rel, data in legacy.items():
            write(self.target, rel, data)
        p = patch("olg.source_sync.PORTS_REGISTRY", (SNAKES,))
        p.start()
        self.addCleanup(p.stop)

    def sync(self):
        return Sync(self.source, self.target, self.output, ports=self.ports).build()

    def checked(self):
        with patch.object(Sync, "run_checks", lambda *a: None):
            return self.sync().check()

    def test_rename_apply_repeat_restore_without_prior_state(self):
        source_before = snapshot(self.source)
        before = snapshot(self.target)
        s = self.checked()
        self.assertFalse(s.blockers, s.blockers)
        for old, new in ARTWORK_RENAMES.items():
            self.assertIsNone(s.proposed[old])
            self.assertEqual(s.proposed[new], (self.target / old).read_bytes())
        self.assertIn(NEW_URL, s.proposed[SNAKES_CLIENT])
        self.assertNotIn(OLD_URL, s.proposed[SNAKES_CLIENT])
        backup = s.apply()
        self.assertEqual(snapshot(self.source), source_before)
        for old, new in ARTWORK_RENAMES.items():
            self.assertFalse((self.target / old).exists())
            self.assertTrue((self.target / new).exists())
        repeat = self.checked()
        self.assertFalse(repeat.blockers, repeat.blockers)
        self.assertFalse(repeat.proposed)
        restore(backup)
        self.assertEqual(snapshot(self.target), before)

    def test_migration_with_old_managed_state(self):
        self.output.mkdir(exist_ok=True)
        state_path = state_path_for(self.target, self.output)
        old_state = {"target": str(self.target.resolve()), "layout": 4, "assets": {},
                     "managed": {rel: h for rel, h in snapshot(self.target).items() if kind(rel) != "wordpress"}}
        state_path.write_text(json.dumps(old_state), encoding="utf-8")
        s = self.checked()
        self.assertFalse(s.blockers, s.blockers)
        s.apply()
        managed = json.loads(state_path.read_bytes())["managed"]
        for old, new in ARTWORK_RENAMES.items():
            self.assertNotIn(old, managed)
            self.assertIn(new, managed)
        self.assertFalse(self.checked().proposed)

    def test_modified_old_artwork_is_not_deleted(self):
        old = next(iter(ARTWORK_RENAMES))
        write(self.target, old, b"local modification")
        s = self.sync()
        self.assertTrue(any(old in msg for msg in s.blockers))
        self.assertNotIn(old, s.proposed)

    def test_differing_new_destination_blocks_deployment(self):
        new = next(iter(ARTWORK_RENAMES.values()))
        write(self.target, new, b"unexpected existing file")
        before = snapshot(self.target)
        s = self.checked()
        self.assertTrue(any(new in msg for msg in s.blockers))
        with self.assertRaises(RuntimeError):
            s.apply()
        self.assertEqual(snapshot(self.target), before)

    def test_modified_old_client_not_overwritten(self):
        write(self.target, SNAKES_CLIENT, (self.target / SNAKES_CLIENT).read_bytes() + b"\n// local edit")
        self.assertTrue(any(SNAKES_CLIENT in msg for msg in self.sync().blockers))

    def test_existing_identical_new_name_is_safe_to_retain(self):
        old, new = next(iter(ARTWORK_RENAMES.items()))
        write(self.target, new, (self.target / old).read_bytes())
        s = self.checked()
        self.assertFalse(s.blockers, s.blockers)
        self.assertIsNone(s.proposed[old])
        self.assertNotIn(new, s.proposed)
