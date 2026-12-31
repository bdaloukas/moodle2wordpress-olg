"""Shared assets in layout 4, exact bytes and deletion-aware backups."""
from pathlib import Path
from tempfile import TemporaryDirectory
import unittest
from unittest.mock import patch
from olg import deployment, shared_assets
from olg.bridge_common import snapshot
from olg.source_sync import Sync
from layout_fixture import make_layout, svg, write


class SharedLayout(unittest.TestCase):
    def setUp(self):
        tmp=TemporaryDirectory();self.addCleanup(tmp.cleanup);root=Path(tmp.name).resolve()
        self.source,self.target,self.output,self.ports=[root/x for x in ('moodle','wp','out','ports')]
        self.rel='assets/avatars/animals/test.svg'
        self.svg=svg("asset")
        make_layout(self.source,self.target,self.ports,assets={self.rel:(self.svg,self.svg)})

    def sync(self):return Sync(self.source,self.target,self.output,ports=self.ports).build()

    def checked(self):
        with patch.object(Sync,'run_checks',lambda *_:None):s=self.sync().check()
        self.assertFalse(s.blockers,s.blockers)
        return s

    def test_exact_bytes_and_new_asset(self):
        write(self.source,"assets/new.svg",self.svg)
        data=self.svg.replace(b"\n",b"\r\n")
        write(self.source,self.rel,data)
        before=snapshot(self.target);s=self.checked()
        self.assertEqual(s.proposed["shared/"+self.rel],data)
        self.assertIn("shared/assets/new.svg",s.proposed)
        backup=s.apply()
        self.assertFalse(self.checked().proposed)
        deployment.restore(backup)
        self.assertEqual(snapshot(self.target),before)

    def test_modified_shared_bytes_block(self):
        write(self.target,"shared/"+self.rel,svg("edited"))
        s=self.sync()
        self.assertTrue(any("Unrecognized WordPress changes: shared/" in b for b in s.blockers))
        self.assertNotIn("shared/"+self.rel,s.proposed)

    def test_removed_source_retains_known_copy(self):
        (self.source/self.rel).unlink()
        s=self.checked()
        self.assertNotIn("shared/"+self.rel,s.proposed)

    def test_removed_source_and_changed_copy_block(self):
        (self.source/self.rel).unlink()
        write(self.target,"shared/"+self.rel,svg("edited"))
        self.assertTrue(any("Missing Moodle asset" in b for b in self.sync().blockers))

    def test_untracked_reserved_destination_blocks(self):
        write(self.source,"assets/new.svg",self.svg)
        write(self.target,"shared/assets/new.svg",self.svg)
        self.assertTrue(any("New shared path already exists" in b for b in self.sync().blockers))

    def test_native_asset_not_retired(self):
        write(self.target,self.rel,svg("native"))
        s=self.checked()
        self.assertFalse(s.proposed)
        self.assertEqual((self.target/self.rel).read_bytes(),svg("native"))

    def test_failure_after_deletion_rolls_back(self):
        # Exercise the unchanged deployment journal's deletion support for
        # restoring existing backups, independent of daily sync planning.
        before=snapshot(self.target);s=self.sync()
        path="shared/"+self.rel
        s.proposed[path]=None
        s.new_state["assets"].pop(self.rel)
        with patch.object(Sync,'run_checks',lambda *_:None):s.check()
        self.assertFalse(s.blockers,s.blockers)
        original=deployment._write_or_remove
        def fail(p,data,**kwargs):
            original(p,data,**kwargs)
            if p==self.target/path and data is None:raise OSError("simulated failure after deletion")
        with patch.object(deployment,'_write_or_remove',fail):
            with self.assertRaisesRegex(RuntimeError,'original files and state restored'):s.apply()
        self.assertEqual(snapshot(self.target),before)
        self.assertIsNone(deployment.pending_backup(self.target))

    def test_rewrite_idempotent_and_preserves_relative_avatar_identifiers(self):
        old=b"const a='assets/avatars/'+id; const b='assets/cutred.svg'; const c='type/quiz/assets/aduel/example1.png';"
        new=shared_assets.rewrite(old,'client.js')
        self.assertIn(b"'shared/assets/avatars/'+id",new)
        self.assertIn(b"'shared/type/quiz/assets/cutred.svg'",new)
        self.assertIn(b"'shared/type/quiz/assets/aduel/example1.png'",new)
        self.assertEqual(shared_assets.rewrite(new,'client.js'),new)
