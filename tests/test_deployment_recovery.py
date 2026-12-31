"""Integration tests of real filesystem transactions on disposable directories.

The PHP/Node gate alone is mocked for these transaction-specific cases. Separate
runtime tests use the actual packaged Node suites; no live WordPress is touched.
"""
import contextlib
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch

from olg.bridge_common import snapshot, sha
from olg.source_sync import Sync, canonical
from olg import deployment
from olg.deployment import pending_backup, restore, state_path_for, target_lock
from olg.port_registry import SUPPORTED, PORTS_REGISTRY

ROOT = Path(__file__).resolve().parent.parent


class DeploymentTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.raw_base = Path(tmp.name)
        base = self.raw_base.resolve()
        self.src, self.target, self.output, self.ports = (
            base / x for x in ("moodle", "wordpress", "output", "ports")
        )
        from layout_fixture import make_layout, svg
        self.main = "shared/assets/z-old.svg"
        self.old = svg("Old")
        self.new = svg("New")
        self.catalog = make_layout(self.src,self.target,self.ports,assets={
            "assets/z-old.svg": (self.old,self.new),
            "assets/new/sub.svg": (None,svg("New file")),
        })
        (self.target / "keep.txt").write_bytes(b"untouched")
        self.original = snapshot(self.target)
        self.state = state_path_for(self.target, self.output)

    def sync(self, output=None):
        return Sync(self.src, self.target, output or self.output, ports=self.ports).build()

    def checked(self):
        with patch.object(Sync, "run_checks", lambda *args: None):
            return self.sync().check()

    def child(self, code, *args):
        return subprocess.run([sys.executable, "-c", code, *map(str,args)],
                              cwd=ROOT, capture_output=True, text=True, timeout=30)

    def crash_apply(self, when):
        result = self.child("""
import os,sys
from pathlib import Path
from unittest.mock import patch
from olg.source_sync import Sync
from olg import deployment
src,target,output,ports,when=sys.argv[1:]
sync=Sync(src,target,output,ports=ports).build()
with patch.object(Sync,'run_checks',lambda *args:None):
    sync.check()
assert not sync.blockers,sync.blockers
real=deployment.atomic_write
def crash_after(path,data,**kwargs):
    real(path,data,**kwargs)
    if when=='file' and path==Path(target).resolve()/'shared/assets/new/sub.svg':
        os._exit(73)
if when=='commit':
    with patch.object(deployment,'_clear_pending',lambda *args:os._exit(73)):
        sync.apply()
else:
    with patch.object(deployment,'atomic_write',crash_after):
        sync.apply()
""", self.src, self.target, self.output, self.ports, when)
        self.assertEqual(result.returncode, 73, result.stderr)
        backup = pending_backup(self.target)
        self.assertIsNotNone(backup)
        return backup

    def test_target_aliases_share_state_and_recovery(self):
        # Windows TemporaryDirectory may expose an 8.3 spelling. Also test
        # an explicit syntactic alias on every host, even if 8.3 is disabled.
        aliases = (self.raw_base / "wordpress",
                   self.target / ".." / self.target.name)
        backup = self.crash_apply("commit")
        for alias in aliases:
            with self.subTest(alias=alias):
                self.assertEqual(alias.resolve(), self.target)
                self.assertEqual(state_path_for(alias, self.output), self.state)
                self.assertEqual(deployment.pending_path(alias), deployment.pending_path(self.target))
                self.assertEqual(deployment.work_path(alias), deployment.work_path(self.target))
                self.assertEqual(pending_backup(alias), backup)
        restore(backup)
        self.assertEqual(snapshot(self.target), self.original)
        self.assertIsNone(pending_backup(self.target))

    def test_interprocess_lock(self):
        with target_lock(self.target):
            result = self.child("""
import sys
from pathlib import Path
from olg.deployment import target_lock
try:
    with target_lock(Path(sys.argv[1])): pass
except RuntimeError:
    sys.exit(12)
""", self.target)
            self.assertEqual(result.returncode, 12, result.stderr)
        with target_lock(self.target):
            pass
        self.assertEqual(snapshot(self.target), self.original)

    def test_process_termination_after_first_file(self):
        backup = self.crash_apply("file")
        self.assertEqual((self.target / self.main).read_bytes(), self.old)
        self.assertTrue((self.target / "shared/assets/new/sub.svg").exists())
        self.assertFalse(self.state.exists())
        # Pending target is recognized even if another output root is used.
        blocked = self.sync(self.output.parent / "other-output")
        self.assertTrue(any("Unfinished deployment" in b for b in blocked.blockers))
        restore(backup)
        self.assertEqual(snapshot(self.target), self.original)
        self.assertFalse(self.state.exists())
        self.assertIsNone(pending_backup(self.target))

    def test_process_termination_before_replacing_plugin_file(self):
        # Terminate within atomic_write, while its fsynced temp file still exists.
        result = self.child("""
import os,sys
from pathlib import Path
from unittest.mock import patch
from olg.source_sync import Sync
src,target,output,ports=sys.argv[1:]
sync=Sync(src,target,output,ports=ports).build()
with patch.object(Sync,'run_checks',lambda *args:None):
    sync.check()
assert not sync.blockers,sync.blockers
real=os.replace
def crash(source,dest):
    if Path(dest)==Path(target).resolve()/'shared/assets/new/sub.svg':
        assert Path(source).parent != Path(dest).parent
        assert Path(source).is_file()
        os._exit(73)
    real(source,dest)
with patch('os.replace',crash):
    sync.apply()
""",self.src,self.target,self.output,self.ports)
        self.assertEqual(result.returncode,73,result.stderr)
        self.assertEqual(snapshot(self.target),self.original)
        work=deployment.work_path(self.target)
        self.assertTrue(list(work.iterdir()))
        restore(pending_backup(self.target))
        self.assertEqual(snapshot(self.target),self.original)
        self.assertFalse(work.exists())
        self.assertIsNone(pending_backup(self.target))

    def test_process_termination_after_commit_manifest(self):
        backup = self.crash_apply("commit")
        self.assertEqual((self.target / self.main).read_bytes(), self.new)
        self.assertTrue(self.state.exists())
        restore(backup)
        self.assertEqual(snapshot(self.target), self.original)
        self.assertIsNone(pending_backup(self.target))

    def test_interrupted_restore_is_resumable(self):
        backup = self.checked().apply()
        result = self.child("""
import os,sys
from pathlib import Path
from unittest.mock import patch
from olg import deployment
real=deployment._write_or_remove
def crash_after(path,data,**kwargs):
    real(path,data,**kwargs)
    os._exit(73)
with patch.object(deployment,'_write_or_remove',crash_after):
    deployment.restore(Path(sys.argv[1]))
""", backup)
        self.assertEqual(result.returncode, 73, result.stderr)
        self.assertEqual(pending_backup(self.target), backup)
        restore(backup)
        self.assertEqual(snapshot(self.target), self.original)
        self.assertFalse(self.state.exists())
        self.assertIsNone(pending_backup(self.target))

    def test_restore_completed_before_marker_cleanup(self):
        backup = self.checked().apply()
        result = self.child("""
import os,sys
from pathlib import Path
from unittest.mock import patch
from olg import deployment
with patch.object(deployment,'_clear_pending',lambda *args:os._exit(73)):
    deployment.restore(Path(sys.argv[1]))
""", backup)
        self.assertEqual(result.returncode, 73, result.stderr)
        self.assertEqual(snapshot(self.target), self.original)
        restore(backup)
        self.assertIsNone(pending_backup(self.target))

    def test_write_failure_automatic_rollback(self):
        sync = self.checked()
        real = deployment.atomic_write
        def fail_after(path,data,**kwargs):
            real(path,data,**kwargs)
            if path == self.target / self.main and data == self.new:
                raise OSError("injected write failure")
        with patch.object(deployment,"atomic_write",fail_after):
            with self.assertRaisesRegex(RuntimeError,"original files and state restored"):
                sync.apply()
        self.assertEqual(snapshot(self.target), self.original)
        self.assertFalse(self.state.exists())
        self.assertIsNone(pending_backup(self.target))

    def test_unknown_edit_during_deployment_never_overwritten(self):
        sync = self.checked()
        real = deployment.atomic_write
        extra = self.target / "keep.txt"
        def inject(path,data,**kwargs):
            real(path,data,**kwargs)
            if path == self.target / self.main and data == self.new:
                extra.write_bytes(b"external edit")
        with patch.object(deployment,"atomic_write",inject):
            with self.assertRaisesRegex(RuntimeError,"automatic rollback could not finish"):
                sync.apply()
        self.assertEqual(extra.read_bytes(),b"external edit")
        backup = pending_backup(self.target)
        with self.assertRaisesRegex(RuntimeError,"Restore interrupted"):
            restore(backup)
        extra.write_bytes(b"untouched")
        restore(backup)
        self.assertEqual(snapshot(self.target),self.original)

    def test_restore_rejects_unmanaged_new_file(self):
        backup = self.checked().apply()
        (self.target / "new-edit.txt").write_bytes(b"user addition")
        with self.assertRaisesRegex(ValueError,"WordPress files changed"):
            restore(backup)
        self.assertEqual((self.target / self.main).read_bytes(),self.new)
        self.assertIsNone(pending_backup(self.target))

    def test_tampered_backup_rejected_before_target_write(self):
        backup = self.checked().apply()
        (backup / "files" / self.main).write_bytes(b"corrupt")
        with self.assertRaisesRegex(ValueError,"Backup corrupt"):
            restore(backup)
        self.assertEqual((self.target / self.main).read_bytes(),self.new)

    def test_legacy_completed_backup_restored(self):
        backup = self.checked().apply()
        m = json.loads((backup / "manifest.json").read_text(encoding="utf-8"))
        m["schema"] = deployment.LEGACY_SCHEMA
        m.pop("tree_before");m.pop("status")
        (backup / "manifest.json").write_text(json.dumps(m), encoding="utf-8")
        restore(backup)
        self.assertEqual(snapshot(self.target),self.original)

    def test_plan_cannot_change_after_validation(self):
        sync = self.checked()
        sync.proposed[self.main] = b"unexpected"
        with self.assertRaisesRegex(RuntimeError,"plan changed"):
            sync.apply()
        self.assertEqual(snapshot(self.target), self.original)

    def test_stage_test_file_mutation_blocks_apply(self):
        sync = self.sync()
        def mutate(self_,stage):
            (stage / "keep.txt").write_bytes(b"test changed the file")
        with patch.object(Sync,"run_checks",mutate):
            sync.check()
        self.assertTrue(any("A staged check modified plugin or test files" in b for b in sync.blockers))
        self.assertEqual(sync.input_changes[0]["path"],"keep.txt")
        self.assertEqual(sync.input_changes[0]["tree"],"Staged candidate")
        self.assertEqual(snapshot(self.target),self.original)

    def test_adapter_mutation_after_check_blocks_apply(self):
        sync = self.checked()
        (self.ports / "files" / "octopus-learning-games.php").write_bytes(b"changed")
        with self.assertRaisesRegex(RuntimeError,"Reviewed adapter/test package changed"):
            sync.apply()
        self.assertEqual(snapshot(self.target),self.original)

    def test_added_case_colliding_directory_blocks_plan(self):
        if os.name == "nt":
            self.skipTest("Distinct-case spellings require a case-sensitive filesystem")
        (self.target / "shared/assets/NEW").mkdir()
        sync = self.sync()
        self.assertTrue(any("collision" in b for b in sync.blockers),sync.blockers)
        self.assertFalse((self.target / "shared/assets/new").exists())

    def test_stage_checks_detect_case_collision_after_plan(self):
        if os.name == "nt":
            self.skipTest("Distinct-case spellings require a case-sensitive filesystem")
        sync = self.checked()
        (self.target / "shared/assets/NEW").mkdir()
        with self.assertRaisesRegex(ValueError,"collision"):
            sync.apply()

    def test_unregistered_test_blocks_before_execution(self):
        (self.ports / "tests").mkdir()
        (self.ports / "tests" / "unknown.test.cjs").write_text("throw Error('must never execute')", encoding="utf-8")
        sync = self.sync().check()
        self.assertTrue(any("Unregistered executable tests" in b for b in sync.blockers))

    def test_unreviewed_moodle_type_blocks_application(self):
        folder = self.src / "type" / "future"
        folder.mkdir()
        (folder / "version.php").write_text("<?php", encoding="utf-8")
        sync = self.sync()
        self.assertIn("Unreviewed Moodle game type: future",sync.blockers)

    def test_relative_pending_target_rejected(self):
        marker = deployment.pending_path(self.target)
        deployment.write_json(marker, {
            "schema": deployment.SCHEMA, "target": ".", "backup": str(self.output),
        })
        with contextlib.chdir(self.target):
            with self.assertRaisesRegex(RuntimeError, "Unrecognized deployment marker"):
                pending_backup(self.target)
        self.assertTrue(marker.exists())

    def test_invalid_state_rejected(self):
        self.output.mkdir()
        self.state.write_text('{"target":"wrong","managed":[]}', encoding="utf-8")
        with self.assertRaisesRegex(ValueError,"Invalid sync state"):
            self.sync()


class RegistryTest(unittest.TestCase):
    def test_mode_matrix_matches_registry(self):
        matrix = json.loads((ROOT / "ports/tests/mode-matrix.json").read_text(encoding="utf-8"))
        self.assertEqual(matrix, SUPPORTED)
        self.assertEqual(sum(map(len,matrix.values())),61)
        self.assertEqual(len(PORTS_REGISTRY),7)


if __name__ == "__main__":
    unittest.main()
