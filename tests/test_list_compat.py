"""Regression tests for the WordPress 6.2 / PHP list-key boundary."""
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

from layout_fixture import make_layout, write
from olg.bridge_common import snapshot
from olg.list_compat import (
    HELPER_PATH, GENERATED_CALL_COUNTS, NATIVE_CALL_COUNTS,
    OLD_CALL, NEW_CALL, adapt, dependency_line,
)
from olg.port_registry import PORTS_REGISTRY
from olg.release_policy import REVIEWED_LIST_COMPAT_GENERATED
from olg.shared_assets import rewrite
from olg.source_sync import canonical, Sync, PORTS


class ListCompatibilityTests(unittest.TestCase):
    def test_native_overlay_is_complete(self):
        overlay = PORTS.parent / "wordpress-dev" / "native"
        paths = {p.relative_to(overlay).as_posix() for p in overlay.rglob("*") if p.is_file()}
        self.assertLessEqual(NATIVE_CALL_COUNTS.keys() | {HELPER_PATH}, paths)
        self.assertEqual(sum(NATIVE_CALL_COUNTS.values()), 20)
        self.assertEqual(sum(GENERATED_CALL_COUNTS.values()), 10)
        for rel, count in NATIVE_CALL_COUNTS.items():
            raw = (PORTS / "files" / rel).read_bytes()
            self.assertNotIn(OLD_CALL, raw)
            self.assertEqual(raw.count(NEW_CALL), count)
            self.assertEqual(raw.count(dependency_line(rel)), 1)
            self.assertEqual((overlay / rel).read_bytes(), rewrite(raw, rel))
        self.assertEqual((overlay / HELPER_PATH).read_bytes(), (PORTS / "files" / HELPER_PATH).read_bytes())

    def test_unreviewed_generated_call_sites_fail(self):
        rel, count = next(iter(GENERATED_CALL_COUNTS.items()))
        raw = (PORTS / "files" / rel.removeprefix("generated/")).read_bytes()
        with self.assertRaisesRegex(ValueError, "Unreviewed list-key call sites"):
            adapt(raw + b"\narray_is_list([]);", rel, count)
        with self.assertRaisesRegex(ValueError, "Unreviewed list-key dependency boundary"):
            adapt(raw.replace(b"defined('ABSPATH') || exit;\n", b""), rel, count)

    def test_exact_predecessors_sync_and_repeated_check(self):
        for label, folder in (("Quiz collaboration","source-quiz-collaboration"), ("Syllable","source-syllable")):
            with self.subTest(port=label), tempfile.TemporaryDirectory() as tmp:
                base = Path(tmp)
                source,target,output,ports = [base/p for p in ("moodle","wp","out","ports")]
                port = next(p for p in PORTS_REGISTRY if p.label == label)
                ref = PORTS / folder
                generated = port.generate(lambda rel: (ref/rel).read_bytes())
                c = make_layout(source,target,ports,extra=generated,outputs=dict.fromkeys(generated,port.label))
                for rel in port.sources:
                    data=(ref/rel).read_bytes()
                    write(source,rel,data)
                    c["source"][rel]=canonical(rel,data)
                (ports/"catalog.json").write_text(json.dumps(c), encoding="utf-8")
                expected={}
                for raw in generated:
                    rel="generated/"+raw
                    if rel not in GENERATED_CALL_COUNTS: continue
                    fixed=(target/rel).read_bytes()
                    self.assertEqual(fixed.count(NEW_CALL), GENERATED_CALL_COUNTS[rel])
                    self.assertEqual(fixed.count(dependency_line(rel)),1)
                    prior=fixed.replace(dependency_line(rel),b"").replace(NEW_CALL,OLD_CALL)
                    self.assertEqual(canonical(rel,prior), REVIEWED_LIST_COMPAT_GENERATED[rel])
                    write(target,rel,prior)
                    expected[rel]=fixed
                with patch("olg.source_sync.PORTS_REGISTRY",(port,)):
                    # Missing helper must block instead of attempting native writes.
                    helper=(target/HELPER_PATH).read_bytes()
                    (target/HELPER_PATH).unlink()
                    blocked=Sync(source,target,output,ports=ports).build()
                    self.assertTrue(any(HELPER_PATH in msg for msg in blocked.blockers))
                    self.assertNotIn(HELPER_PATH,blocked.proposed)
                    write(target,HELPER_PATH,helper)
                    # Preserve an unknown change rather than authorizing any
                    # file that merely contains the former function.
                    rel=next(iter(expected))
                    prev=(target/rel).read_bytes()
                    write(target,rel,prev+b"\n// unreviewed local change")
                    blocked=Sync(source,target,output,ports=ports).build()
                    self.assertTrue(any(rel in msg for msg in blocked.blockers))
                    self.assertNotIn(rel,blocked.proposed)
                    write(target,rel,prev)
                    # A prior native file must be merged explicitly.
                    native=next(iter(NATIVE_CALL_COUNTS))
                    native_data=(PORTS/"files"/native).read_bytes()
                    write(target,native,native_data.replace(NEW_CALL,OLD_CALL))
                    blocked=Sync(source,target,output,ports=ports).build()
                    self.assertTrue(any(native in msg for msg in blocked.blockers))
                    self.assertNotIn(native,blocked.proposed)
                    write(target,native,native_data)
                    before=snapshot(source)
                    with patch.object(Sync,"run_checks",lambda *a:None):
                        s=Sync(source,target,output,ports=ports).build().check()
                        self.assertFalse(s.blockers,s.blockers)
                        self.assertEqual(s.proposed,expected)
                        s.apply()
                        again=Sync(source,target,output,ports=ports).build().check()
                    self.assertFalse(again.blockers,again.blockers)
                    self.assertFalse(again.proposed)
                    self.assertEqual(snapshot(source),before)
                    self.assertEqual((target/native).read_bytes(),native_data)

    def test_runtime_php_regression_registered(self):
        import hashlib
        catalog=json.loads((PORTS/"catalog.json").read_bytes())
        rel="tests/list-compat.test.php"
        self.assertEqual(catalog["tests"][rel],hashlib.sha256((PORTS/rel).read_bytes()).hexdigest())
