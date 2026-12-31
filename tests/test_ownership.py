"""Current layout ownership, native preservation and packaging safety."""
import json
import zipfile
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch
from olg.bridge_common import snapshot, sha
from olg.source_sync import Sync, canonical
from olg.ownership import LEGACY_REGISTRY, MARKER, arrange, require_layout, kind
from olg.port_registry import Port
from olg.deployment import restore
from olg.build_package import BASELINE, BASELINE_HASH, extract_baseline, _package_checked
from layout_fixture import make_layout, templates, svg, write


class OwnershipRules(unittest.TestCase):
    def test_folder_only_ownership(self):
        php="type/crossword/classes/grid.php"
        jpg="type/snakes/pix/fidaki.jpg"
        js="type/snakes/js/mmogame-snakes.js"
        assets="assets/icon.svg"
        desired={**templates(),php:b"<?php\nclass Grid {}",jpg:b"image",
                 js:(Path(__file__).resolve().parents[1]/"ports/files"/js).read_bytes(), "admin/native.php":b"<?php // native"}
        tree, relocated = arrange(desired,{php:"Crossword",jpg:"Snakes",js:"Snakes"},{},{assets})
        self.assertIn(b"require_once dirname(__DIR__, 3)",tree[php])
        self.assertIn(b"AUTO-GENERATED",tree["generated/"+php])
        self.assertEqual(tree["shared/type/snakes/pix/snakes.jpg"],b"image")
        self.assertNotIn(jpg,tree)
        self.assertIn(b"'shared/type/snakes/pix/snakes'",tree["generated/"+js])
        self.assertEqual(kind(php),"wordpress")
        self.assertEqual(kind("generated/"+php),"generated")
        self.assertEqual(kind("shared/"+jpg),"shared")
        self.assertEqual(kind("generated/"+js),"generated")
        self.assertEqual(kind("shared/"+assets),"shared")
        self.assertEqual(kind("admin/native.php"),"wordpress")
        self.assertNotIn(LEGACY_REGISTRY,tree)
        self.assertEqual(json.loads(tree[MARKER]),{"schema":4})

    def test_official_baseline(self):
        with tempfile.TemporaryDirectory() as d:
            root=extract_baseline(BASELINE,Path(d))
            self.assertEqual(len(snapshot(root)),177)
            self.assertIn("Version: 1.0.3",(root/"octopus-learning-games.php").read_text(encoding="utf-8"))
            self.assertTrue((root/"licenses/assets.txt").is_file())
            self.assertEqual(sha(BASELINE.read_bytes()),BASELINE_HASH)


class OwnershipIntegration(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        base=Path(self.temp.name)
        self.source,self.target,self.output,self.ports=[base/x for x in ("moodle","wp","out","ports")]
        self.engine="classes/engine.php"
        self.native="admin/native.php"
        self.asset="assets/icon.svg"
        raw=b"<?php\nclass Engine {}"
        c=make_layout(self.source,self.target,self.ports,
                      extra={self.engine:raw,self.native:b"<?php // native"},
                      outputs={self.engine:"Engine"},
                      assets={self.asset:(svg("old"),svg("new"))})
        write(self.source,self.engine,raw)
        c["source"][self.engine]=canonical(self.engine,raw)
        (self.ports/"catalog.json").write_text(json.dumps(c), encoding="utf-8")
        port=Port("Engine",frozenset({self.engine}),lambda read:{self.engine:read(self.engine)},"generated engine")
        p=patch("olg.source_sync.PORTS_REGISTRY",(port,));p.start();self.addCleanup(p.stop)

    def sync(self):
        return Sync(self.source,self.target,self.output,ports=self.ports).build()

    def checked(self):
        with patch.object(Sync,"run_checks",lambda *a:None):return self.sync().check()

    def install(self):
        s=self.checked();self.assertFalse(s.blockers,s.blockers)
        return s.apply()

    def test_sync_rollback_and_repeat_sync(self):
        before=snapshot(self.target)
        backup=self.install()
        s=self.checked()
        self.assertEqual(s.ownership["phase"],"sync")
        self.assertFalse(s.blockers,s.blockers)
        self.assertFalse(s.proposed)
        restore(backup)
        self.assertEqual(snapshot(self.target),before)

    def test_direct_native_edits_preserved(self):
        self.install()
        body=b"<?php // subsequent developer change"
        write(self.target,self.native,body)
        write(self.target,"admin/new.php",b"<?php // entirely new")
        before=snapshot(self.target)
        s=self.checked();self.assertFalse(s.blockers,s.blockers)
        self.assertNotIn(self.native,s.proposed)
        s.apply()
        self.assertEqual(snapshot(self.target),before)

    def test_generated_and_shared_edits_block(self):
        self.install()
        write(self.target,"generated/"+self.engine,b"<?php // hand edit")
        self.assertTrue(any("Unrecognized WordPress changes: generated/" in b for b in self.sync().blockers))
        write(self.target,"shared/"+self.asset,svg("custom"))
        self.assertTrue(any("Unrecognized WordPress changes: shared/" in b for b in self.sync().blockers))

    def test_missing_marker_does_not_restart_migration(self):
        (self.target/MARKER).unlink()
        before=snapshot(self.target)
        with self.assertRaisesRegex(ValueError,"Layout 4 marker missing"):
            self.sync()
        self.assertEqual(snapshot(self.target),before)

    def test_old_registry_requires_old_converter(self):
        (self.target/MARKER).unlink()
        write(self.target,LEGACY_REGISTRY,b'{"schema":3,"exceptions":{}}')
        before=snapshot(self.target)
        with self.assertRaisesRegex(ValueError,"use converter 3.23.0"):
            self.sync()
        self.assertEqual(snapshot(self.target),before)

    def test_new_copy_collision_is_not_overwritten(self):
        self.install()
        rel="assets/new.svg"
        write(self.source,rel,svg("new"))
        write(self.target,"shared/"+rel,svg("new"))
        s=self.sync();self.assertTrue(s.blockers)
        self.assertNotIn("shared/"+rel,s.proposed)

    def test_new_copy_native_path_is_preserved(self):
        self.install()
        rel="assets/new.svg"
        write(self.source,rel,svg("new"))
        write(self.target,rel,svg("native"))
        s=self.checked();self.assertFalse(s.blockers,s.blockers)
        self.assertIn("shared/"+rel,s.proposed)
        self.assertNotIn(rel,s.proposed)
        s.apply()
        self.assertEqual((self.target/rel).read_bytes(),svg("native"))
        self.assertFalse(self.checked().proposed)

    def test_packaging_preserves_local_native_edit(self):
        self.install()
        native=self.target/self.native
        native.write_bytes(b"<?php // local code included in ZIP")
        before=snapshot(self.target)
        s=self.checked()
        result=_package_checked(s,s.report())
        with zipfile.ZipFile(result["package"]) as z:
            self.assertEqual(z.read("octopus-learning-games/"+self.native),native.read_bytes())
        self.assertEqual(snapshot(self.target),before)

    def test_native_tests_preserved_and_excluded_from_release(self):
        self.install()
        write(self.target, "tests/wordpress/cases/SampleTest.php", b"<?php // native test")
        write(self.target, "tests/wordpress/README.md", b"developer instructions")
        before = snapshot(self.target)
        s = self.checked()
        self.assertFalse(s.blockers, s.blockers)
        self.assertFalse(any(p.startswith("tests/") for p in s.proposed))
        result = _package_checked(s, s.report())
        with zipfile.ZipFile(result["package"]) as z:
            self.assertFalse(any(p.startswith("octopus-learning-games/tests/") for p in z.namelist()))
            self.assertEqual(len(z.namelist()), len(before) - 2)
            self.assertEqual(result["package_file_count"], len(z.namelist()))
        self.assertEqual(result["development_files_excluded"], 2)
        self.assertEqual(snapshot(self.target), before)

    def test_development_folder_case_is_portable(self):
        self.install()
        write(self.target, "Tests/README.md", b"developer instructions")
        s = self.checked()
        result = _package_checked(s, s.report())
        with zipfile.ZipFile(result["package"]) as z:
            self.assertNotIn("octopus-learning-games/Tests/README.md", z.namelist())
        self.assertEqual(result["development_files_excluded"], 1)

    def test_only_root_tests_are_excluded(self):
        self.install()
        write(self.target, "type/quiz/tests-not-a-dev-folder.php", b"<?php // native runtime file")
        s = self.checked()
        result = _package_checked(s, s.report())
        with zipfile.ZipFile(result["package"]) as z:
            self.assertIn("octopus-learning-games/type/quiz/tests-not-a-dev-folder.php", z.namelist())
        self.assertEqual(result["development_files_excluded"], 0)

    def test_packaging_refuses_potential_local_secrets(self):
        self.install()
        (self.target/".env").write_text("EXAMPLE=local", encoding="utf-8")
        s=self.checked()
        with self.assertRaisesRegex(ValueError,"Local-only"):
            _package_checked(s,s.report())

    def test_unexpected_reserved_file_blocks(self):
        self.install()
        write(self.target,"generated/untracked.php",b"<?php // unexpected")
        self.assertTrue(any("Unexpected file in reserved folder" in b for b in self.sync().blockers))

    def test_native_version_is_the_candidate(self):
        self.install()
        main=self.target/"octopus-learning-games.php"
        main.write_bytes(main.read_bytes().replace(b"Version: 1.10.5",b"Version: 1.10.6",1))
        s=self.checked()
        self.assertFalse(s.blockers,s.blockers)
        self.assertEqual(s.report()["candidate_wordpress_version"],"1.10.6")
        self.assertNotIn("octopus-learning-games.php",s.proposed)

    def test_native_write_cannot_pass_even_if_injected_in_plan(self):
        s=self.sync()
        before=snapshot(self.target)
        s.proposed[self.native]=b"<?php // unauthorized"
        with patch.object(Sync,"run_checks") as checks:
            s.check()
            checks.assert_not_called()
        self.assertTrue(any("Daily sync cannot write native WordPress paths" in b for b in s.blockers))
        with self.assertRaises(RuntimeError):
            s.apply()
        self.assertEqual(snapshot(self.target),before)

    def test_absent_optional_native_file_is_not_recreated(self):
        self.install()
        (self.target/self.native).unlink()
        s=self.checked()
        self.assertFalse(s.blockers,s.blockers)
        self.assertNotIn(self.native,s.proposed)
