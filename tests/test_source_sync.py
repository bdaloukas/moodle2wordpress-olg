import gettext
import io
import unittest
import tempfile
from pathlib import Path
from unittest.mock import patch
import json
from olg.source_sync import Sync, restore, snapshot, canonical, sha
from olg.source_sync import transplant, validate_js
from olg.source_language import literal_changes, merge_language, mo_update


class TestSourceChanges(unittest.TestCase):
    def test_exact_context(self):
        old="a\nb\nc\nd\ne\nf\ng\nh\ni\n"
        new=old.replace("e\n","E\n")
        adapter="WP wrapper\n"+old+"WP integration\n"
        self.assertEqual(transplant(old,new,adapter),adapter.replace("e\n","E\n"))

    def test_conflict(self):
        old="a\nb\nc\nd\ne\nf\ng\nh\ni\n"
        new=old.replace("e\n","E\n")
        with self.assertRaises(ValueError):
            transplant(old,new,old.replace("e\n","WP reviewed change\n"))
        with self.assertRaises(ValueError):
            transplant(old,new,old+old)
        with self.assertRaises(ValueError):
            validate_js("callExternal('unregistered')","case 'safe':")

    def test_literal_translation(self):
        old=b"<?php\n$string['js_code'] = 'Code';\n"
        new=old.replace(b"'Code'",b"'Game code'")
        self.assertEqual(literal_changes(old,new),{"js_code":("Code","Game code")})
        with self.assertRaises(ValueError):
            literal_changes(old,new+b"run();\n")
        with self.assertRaises(ValueError):
            literal_changes(old,old.replace(b"Code",b"<script>"))
        with self.assertRaises(ValueError):
            literal_changes(old,old+b"$string['new'] = 'New';\n")



class TestFileTransaction(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        base=Path(self.temp.name)
        self.source,self.target,self.output,self.ports=[base/x for x in ("moodle","wp","output","ports")]
        from layout_fixture import make_layout, svg
        self.rel="shared/assets/test.svg"
        self.old=svg("Old")
        self.new=svg("New")
        make_layout(self.source,self.target,self.ports,assets={"assets/test.svg":(self.old,self.new)})

    def sync(self):
        return Sync(self.source,self.target,self.output,ports=self.ports).build()

    def checked(self):
        with patch.object(Sync,"run_checks",lambda *args:None):
            return self.sync().check()

    def test_apply_and_restore(self):
        original=snapshot(self.target)
        s=self.checked()
        self.assertEqual(snapshot(self.target),original)
        backup=s.apply()
        self.assertEqual((self.target/self.rel).read_bytes(),self.new)
        self.assertFalse(self.sync().proposed)
        restore(backup)
        self.assertEqual(snapshot(self.target),original)

    def test_refuse_without_check(self):
        with self.assertRaises(RuntimeError):
            self.sync().apply()

    def test_conflict_after_check(self):
        s=self.checked()
        (self.target/self.rel).write_bytes(b"custom")
        with self.assertRaises(RuntimeError):
            s.apply()
        self.assertEqual((self.target/self.rel).read_bytes(),b"custom")

    def test_target_changes_during_runtime_checks_are_diagnosed(self):
        removed=self.target/"removed.txt"
        removed.write_bytes(b"old")
        stable=self.target/"stable.txt"
        stable.write_bytes(b"stable")
        sync=self.sync()
        def mutate(_,stage):
            (self.target/self.rel).write_bytes(b"live edit")
            (self.target/"new.log").write_bytes(b"external log")
            removed.unlink()
        with patch.object(Sync,"run_checks",mutate):
            sync.check()
        self.assertFalse(sync.checked)
        self.assertIsNone(sync.checked_signature)
        summary=sync.report()
        self.assertEqual(summary["installed_wordpress_version"],"1.11.1")
        self.assertEqual(summary["target_file_count"],len(sync.target_before))
        changes={row["path"]:row for row in summary["input_changes"]}
        self.assertEqual({p:r["status"] for p,r in changes.items()},
                         {self.rel:"modified","new.log":"added","removed.txt":"removed"})
        self.assertTrue(all(r["phase"]=="after runtime checks" for r in changes.values()))
        raw=json.loads((sync.run/"sync-plan.json").read_text(encoding="utf-8"))
        self.assertEqual(raw["input_changes"][0]["after"],sha(b"external log"))
        self.assertIn("added new.log",(sync.run/"REPORT.md").read_text(encoding="utf-8"))
        with self.assertRaises(RuntimeError):
            sync.apply()
        self.assertEqual((self.target/self.rel).read_bytes(),b"live edit")
        self.assertEqual(stable.read_bytes(),b"stable")
        self.assertFalse(removed.exists())

    def test_unchanged_bytes_with_new_mtime_are_not_a_blocker(self):
        import os
        sync=self.sync()
        def touch(_,stage):
            p=self.target/self.rel
            stat=p.stat()
            os.utime(p,ns=(stat.st_atime_ns,stat.st_mtime_ns+2_000_000_000))
        with patch.object(Sync,"run_checks",touch):
            sync.check()
        self.assertTrue(sync.checked,sync.blockers)
        self.assertEqual(sync.report()["input_changes"],[])

    def test_change_before_staging_diagnosed_without_runtime_tests(self):
        sync=self.sync()
        (self.target/"new.txt").write_bytes(b"unexpected")
        with patch.object(Sync,"run_checks") as checks:
            sync.check()
            checks.assert_not_called()
        self.assertFalse(sync.checked)
        self.assertEqual(sync.input_changes[0]["phase"],"before staging")
        self.assertEqual(sync.input_changes[0]["path"],"new.txt")

    def test_apply_still_blocks_post_validation_change(self):
        sync=self.checked()
        (self.target/"new.txt").write_bytes(b"unexpected")
        with self.assertRaisesRegex(RuntimeError,"added: new.txt"):
            sync.apply()
        self.assertEqual(sync.input_changes[0]["phase"],"before deployment or packaging")
        self.assertEqual((self.target/self.rel).read_bytes(),self.old)
        self.assertFalse((sync.run/"backup").exists())

    def test_restore_refuses_later_edit(self):
        b=self.checked().apply()
        (self.target/self.rel).write_bytes(b"later edit")
        with self.assertRaises(ValueError):
            restore(b)
        self.assertEqual((self.target/self.rel).read_bytes(),b"later edit")


if __name__=="__main__":
    unittest.main()
