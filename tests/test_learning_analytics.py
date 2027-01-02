"""Static checks for safely routed within-session analytics and schema scope."""
import json
import re
import unittest
from olg.source_sync import PORTS
from olg.bridge_common import sha


class LearningAnalyticsTests(unittest.TestCase):
    def setUp(self):
        self.root = PORTS / "files"
        self.analytics = (self.root / "admin/includes/class-mmogame-admin-learning-analytics.php").read_text(encoding="utf-8")
        self.report = (self.root / "admin/includes/class-mmogame-admin-research-reports.php").read_text(encoding="utf-8")

    def test_source_columns(self):
        sources = re.findall(r"'(quiz|hangman|anagram)'\s*=>\['(_[a-z_]+)','([^']+)'\]", self.analytics)
        self.assertEqual(len(sources), 3)
        quiz_columns = "id auserid queryid timestart timeanswer timeclose useranswerid useranswer iscorrect tools".split()
        for source, suffix, raw in sources:
            columns = {name.split(" AS ")[0] for name in raw.split(",")}
            if source == "quiz":
                self.assertEqual(columns, set(quiz_columns))
            else:
                install = (self.root / f"type/{source}/db/install.php").read_text(encoding="utf-8")
                self.assertTrue(all(re.search(rf"^\s*{column}\s+(?:bigint|varchar|longtext)", install, re.M | re.I) for column in columns))
            self.assertTrue({"id", "auserid", "queryid", "timeanswer"} <= columns)
            self.assertFalse({"guid", "attemptkey", "sessionkey", "device", "nickname"} & columns)
            self.assertIn(f"'{suffix}'", (self.root / "classes/local/wordgame/class-mmogame-wordgame-store.php").read_text(encoding="utf-8"))
        self.assertIn("WHERE mmogameid=%d AND numgame=%d", self.analytics)
        self.assertIn("(auserid,queryid,timeanswer,id)>(%d,%d,%d,%d)", self.analytics)
        self.assertIn("ORDER BY auserid,queryid,timeanswer,id LIMIT 500", self.analytics)

    def test_dataset_dispatch_and_authorization(self):
        self.assertIn("extends MmoGame_Admin_Event_Analytics", self.report)
        validator = self.report.index("!array_key_exists($period,$periods)")
        dispatch = self.report.index("$this->learning_csv(")
        self.assertLess(validator, dispatch)
        self.assertIn("self::DATASETS", self.report)
        for key in ["learning_player_items", "learning_players", "learning_items", "learning_audit"]:
            self.assertIn(f"'{key}'", self.analytics)
        page = (self.root / "admin/mmogame-admin-grades.php").read_text(encoding="utf-8")
        handler = page.split("function mmogame_export_research_from_request()", 1)[1]
        self.assertLess(handler.index("current_user_can"), handler.index("check_admin_referer"))
        self.assertLess(handler.index("check_admin_referer"), handler.index("$store->locked"))
        self.assertLess(handler.index("$store->locked"), handler.index("research_csv"))
        self.assertLess(handler.index("research_csv"), handler.index("header("))

    def test_known_signal_not_inferred(self):
        rules = (self.root / "type/hangman/classes/class-mmogame-hangman-rules.php").read_text(encoding="utf-8")
        self.assertIn("public const LIMIT = 6;", rules)
        self.assertIn("$errors < 6", self.analytics)
        self.assertIn("($tools & 2)", self.analytics)
        self.assertIn("$p['conflicting_timestamp_groups'] > 0", self.analytics)
        self.assertIn("$valid>=2 && !$ambiguous", self.analytics)
        self.assertIn("$denominator > 0", self.analytics)
        self.assertIn("$source_rows!==$expected", self.analytics)

    def test_catalogue(self):
        catalog = json.loads((PORTS / "catalog.json").read_text(encoding="utf-8"))
        name = "tests/learning-analytics.test.php"
        self.assertEqual(catalog["tests"][name], sha((PORTS / name).read_bytes()))
        self.assertIn("admin/includes/class-mmogame-admin-learning-analytics.php", catalog["files"])
        self.assertEqual(catalog["wordpress_version"], "1.11.1")
