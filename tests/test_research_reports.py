"""Static contracts against reviewed installers and the admin export boundary."""
import json
import re
import unittest
from olg.source_sync import PORTS
from olg.bridge_common import sha


class ResearchReportsTests(unittest.TestCase):
    def setUp(self):
        self.root = PORTS / "files"
        self.report = (self.root / "admin/includes/class-mmogame-admin-research-reports.php").read_text(encoding="utf-8")
        self.page = (self.root / "admin/mmogame-admin-grades.php").read_text(encoding="utf-8")
        self.catalog = json.loads((PORTS / "catalog.json").read_text(encoding="utf-8"))

    def test_select_columns_exist_in_reviewed_schema(self):
        schemas = {"_quiz_attempts": set(
            "id mmogameid numgame auserid numteam numattempt numqueryround queryid useranswerid "
            "useranswer iscorrect timestart timeclose timeanswer grade theta difficulty tools".split()
        )}
        for path in [self.root / "db/install-main.php", self.root / "db/install-learning-events.php", *self.root.glob("type/*/db/install*.php")]:
            source = path.read_text(encoding="utf-8")
            names = dict(re.findall(r"\$(\w+)\s*=\s*\$wpdb->prefix\s*\.\s*['\"]mmogame(_[a-z_]+)['\"]", source))
            for match in re.finditer(r"CREATE TABLE\s+(?:'\s*\.\s*)?\$(\w+)([^;]*?)(?=PRIMARY KEY)", source, re.S):
                if match[1] in names:
                    schemas[names[match[1]]] = set(re.findall(r"^\s*([a-z][a-z0-9_]*)\s+(?:bigint|int|smallint|tinyint|text|longtext|varchar|char|double|float)\b", match[2], re.M | re.I))
        registry = re.findall(r"'([a-z_]+)'\s*=>\s*\['([a-z*]+)','(_[a-z_]+)','([a-z0-9_ ]+)'", self.report)
        self.assertEqual(len(registry), 23)
        store = (self.root / "classes/local/wordgame/class-mmogame-wordgame-store.php").read_text(encoding="utf-8")
        forbidden = {"attemptkey", "roundkey", "sessionkey", "guid", "device", "device1", "device2", "nickname"}
        self.assertEqual({r[1] for r in registry}, {"*", "quiz", "hangman", "anagram", "crossword", "pwn", "snakes", "syllable", "wordsearch"})
        for key, _, table, columns in registry:
            with self.subTest(dataset=key):
                self.assertIn(f"'{table}'", store)
                self.assertTrue(set(columns.split()) <= schemas[table], (columns, schemas[table]))
                self.assertFalse(forbidden & set(columns.split()))
                self.assertEqual(columns.split()[0], "id")
                self.assertTrue({"id", "mmogameid", "numgame"} <= schemas[table])

    def test_admin_action_is_scoped(self):
        handler = self.page.split("function mmogame_export_research_from_request()", 1)[1]
        self.assertLess(handler.index("current_user_can"), handler.index("check_admin_referer"))
        self.assertLess(handler.index("check_admin_referer"), handler.index("new MmoGame_Admin_Research_Reports"))
        self.assertLess(handler.index("research_csv"), handler.index("header("))
        self.assertIn("$store->locked($id", handler)
        controller = (self.root / "admin/class-mmogame-admin-question-bank.php").read_text(encoding="utf-8")
        self.assertEqual(controller.count("admin_post_mmogame_export_research"), 1)
        self.assertNotIn("admin_post_nopriv_mmogame_export_research", controller)
        self.assertIn("WHERE mmogameid=%d AND numgame=%d AND id>%d ORDER BY id ASC LIMIT 500", self.report)
        self.assertNotIn("SELECT *", self.report)

    def test_catalogue(self):
        for name in ["tests/research-reports.test.php"]:
            self.assertEqual(self.catalog["tests"][name], sha((PORTS / name).read_bytes()))
        self.assertIn("admin/includes/class-mmogame-admin-research-reports.php", self.catalog["files"])
        self.assertEqual(self.catalog["wordpress_version"], "1.10.5")
