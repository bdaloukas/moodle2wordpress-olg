"""Release regression checks for the reported PCP alternative-function findings."""
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

from layout_fixture import make_layout, write
from olg.bridge_common import snapshot
from olg.port_registry import PORTS_REGISTRY
from olg.list_compat import dependency_line, NEW_CALL, OLD_CALL
from olg.release_policy import REVIEWED_PREVIOUS_GENERATED
from olg.shared_assets import rewrite
from olg.source_sync import canonical, Sync, PORTS

HISTORY = "admin/includes/class-mmogame-admin-history.php"
ANALYTICS = "admin/includes/class-mmogame-admin-learning-analytics.php"
REPORTS = "admin/includes/class-mmogame-admin-research-reports.php"
GRADES = "admin/mmogame-admin-grades.php"
COLLAB = "type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-admin.php"
WORD_BANK = "classes/local/wordgame/class-mmogame-wordgame-bank.php"
ACTIONS = "admin/includes/class-mmogame-admin-question-bank-actions-controller.php"
PAGES = "admin/includes/class-mmogame-admin-question-bank-pages-controller.php"
PRACTICE = "type/quiz/classes/collaboration/mmogame_arguegraph_practice.php"
QUESTION = "type/quiz/classes/collaboration/mmogame_collaborative_question.php"
WORDSEARCH = "type/wordsearch/classes/class-mmogame-wordsearch-word-bank.php"
NATIVE = {HISTORY, ANALYTICS, REPORTS, GRADES, COLLAB, WORD_BANK, ACTIONS, PAGES, "readme.txt"}
GENERATED = {
    PRACTICE: (rb"\wp_rand(0, PHP_INT_MAX)", b"mt_rand(0, PHP_INT_MAX)"),
    QUESTION: (rb"\wp_strip_all_tags($text)", b"strip_tags($text)"),
    WORDSEARCH: (b"wp_strip_all_tags($html)", b"strip_tags($html)"),
}


class ReleasePcpTests(unittest.TestCase):
    def source(self, path):
        return (PORTS / "files" / path).read_text(encoding="utf-8")

    def test_csv_bom_written_with_existing_ascii_header_and_temp_stream_released(self):
        for rel in (HISTORY, ANALYTICS, REPORTS):
            src = self.source(rel)
            self.assertNotIn("fwrite(", src)
            self.assertIn(r"\xEF\xBB\xBF", src)
            self.assertIn("fputcsv(", src)
        for rel in (GRADES, COLLAB):
            src = self.source(rel)
            self.assertNotIn("fclose(", src)
            self.assertIn("php://temp/maxmemory:2097152", src)
            self.assertIn("rewind(", src)
            self.assertIn("unset(", src)
        self.assertIn("false===fputcsv($stream,$row", self.source(COLLAB))

    def test_live_conversion_and_native_strip_tags(self):
        self.assertIn("wp_strip_all_tags(", self.source(WORD_BANK))
        for rel, (new, old) in GENERATED.items():
            raw = (PORTS / "files" / rel).read_bytes()
            self.assertIn(new, raw)
            # Old strip_tags is also a suffix of wp_strip_all_tags only when
            # matching the full function name; compare exact fingerprints below.
            self.assertNotIn(old, raw)

    def test_native_overlay_matches_current_reviewed_layout(self):
        overlay = PORTS.parent / "wordpress-dev" / "native"
        self.assertLessEqual(NATIVE,
                             {p.relative_to(overlay).as_posix() for p in overlay.rglob("*") if p.is_file()})
        for rel in NATIVE:
            self.assertEqual((overlay / rel).read_bytes(), rewrite((PORTS / "files" / rel).read_bytes(), rel))
        self.assertIn("Tested up to: 7.2", self.source("readme.txt"))

    def test_upload_and_nonce_guard_order(self):
        src = self.source(ACTIONS)
        for expected in ("is_uploaded_file($path)", "$size===false", "2097153", "strlen($bytes)>2097152"):
            self.assertIn(expected, src)
        src = self.source(COLLAB)
        self.assertLess(src.index("check_admin_referer('mmogame_collab_"), src.index("$revision=$read($_POST,'revision')"))
        self.assertIn("FILTER_VALIDATE_REGEXP", src)
        self.assertNotIn("absint($_GET", src)

    def test_reviewed_generated_predecessors_sync_without_state(self):
        for label,folder in (("Quiz collaboration","source-quiz-collaboration"),("WordSearch","source-wordsearch")):
            with self.subTest(port=label), tempfile.TemporaryDirectory() as tmp:
                base=Path(tmp)
                source,target,output,ports=[base/p for p in ("moodle","wp","out","ports")]
                port=next(p for p in PORTS_REGISTRY if p.label==label)
                ref=PORTS/folder
                generated=port.generate(lambda rel:(ref/rel).read_bytes())
                outputs=dict.fromkeys(generated,port.label)
                c=make_layout(source,target,ports,extra=generated,outputs=outputs)
                for rel in port.sources:
                    data=(ref/rel).read_bytes()
                    write(source,rel,data)
                    c["source"][rel]=canonical(rel,data)
                (ports/"catalog.json").write_text(json.dumps(c), encoding="utf-8")
                expected={}
                for rel,(new,old) in GENERATED.items():
                    if rel not in generated: continue
                    dest="generated/"+rel
                    fixed=(target/dest).read_bytes()
                    self.assertEqual(fixed.count(new),1)
                    prior=fixed.replace(new,old)
                    if rel == PRACTICE:
                        prior=prior.replace(dependency_line(dest), b"").replace(NEW_CALL, OLD_CALL)
                    self.assertEqual(canonical(dest,prior),REVIEWED_PREVIOUS_GENERATED[dest])
                    write(target,dest,prior)
                    expected[dest]=fixed
                with patch("olg.source_sync.PORTS_REGISTRY",(port,)):
                    # The Quiz port's own source references include the native
                    # language files, so mirror the existing loader refs for it.
                    s=Sync(source,target,output,ports=ports).build()
                    self.assertFalse(s.blockers,s.blockers)
                    self.assertEqual(s.proposed,expected)
                    before=snapshot(source)
                    with patch.object(Sync,"run_checks",lambda *a:None):
                        s.check()
                        s.apply()
                        again=Sync(source,target,output,ports=ports).build().check()
                    self.assertFalse(again.blockers,again.blockers)
                    self.assertFalse(again.proposed)
                    self.assertEqual(snapshot(source),before)
