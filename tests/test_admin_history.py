import json
import re
import unittest
from olg.source_sync import PORTS
from olg.bridge_common import sha


class AdminHistoryTests(unittest.TestCase):
    def setUp(self):
        self.root = PORTS / "files"
        self.catalog = json.loads((PORTS / "catalog.json").read_text(encoding="utf-8"))
        self.store = (self.root / "classes/local/wordgame/class-mmogame-wordgame-store.php").read_text(encoding="utf-8")
        self.history = (self.root / "admin/includes/class-mmogame-admin-history.php").read_text(encoding="utf-8")
        self.actions = (self.root / "admin/includes/class-mmogame-admin-question-bank-actions-controller.php").read_text(encoding="utf-8")

    def test_inventory_matches_installers(self):
        registry = set(re.findall(r"'(_[a-z_]+)'", self.store.split("const PERIOD_TABLES = array(", 1)[1].split(");", 1)[0]))
        expected = {"_quiz_attempts"}  # Guarded legacy Quiz installer, verified separately by catalog.
        for path in [self.root / "db/install-main.php", self.root / "db/install-learning-events.php", *self.root.glob("type/*/db/install*.php")]:
            source = path.read_text(encoding="utf-8")
            names = dict(re.findall(r"\$(\w+)\s*=\s*\$wpdb->prefix\s*\.\s*['\"]mmogame(_[a-z_]+)['\"]", source))
            for match in re.finditer(r"CREATE TABLE\s+(?:'\s*\.\s*)?\$(\w+)([^;]*?)(?=PRIMARY KEY)", source, re.S):
                if re.search(r"\bnumgame\s+bigint", match[2], re.I) and re.search(r"\bmmogameid\s+bigint", match[2], re.I):
                    expected.add(names[match[1]])
        self.assertEqual(registry, expected)
        self.assertIn("type/quiz/db/install.php", self.catalog["guards"])

    def test_period_changes_one_shared_path(self):
        collab = (self.root / "type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-store.php").read_text(encoding="utf-8")
        self.assertIn("$this->next_period_number( $game )", self.history)
        self.assertIn("$this->append_period( $id, $next )", self.history)
        self.assertIn("$this->next_period_number($g)", collab)
        self.assertIn("$this->append_period((int)$g->id,$next)", collab)
        self.assertIn("unset( $data['numgame'], $data['id'] )", self.history)
        self.assertNotIn("get_next_numgame_for_mmogame", self.actions)

    def test_ui_and_authorized_export_wired(self):
        controller = (self.root / "admin/class-mmogame-admin-question-bank.php").read_text(encoding="utf-8")
        tables = (self.root / "admin/includes/class-mmogame-admin-question-bank-tables-controller.php").read_text(encoding="utf-8")
        grades = (self.root / "admin/mmogame-admin-grades.php").read_text(encoding="utf-8")
        self.assertIn("admin_post_mmogame_export_grades", controller)
        self.assertIn("admin_post_mmogame_disable_main", controller)
        self.assertIn('name="expected_period"', tables)
        self.assertIn('name="numgame" value="new"', tables)
        self.assertNotIn('<select name="numgame"', tables)
        handler = grades.split("function mmogame_export_grades_from_request()", 1)[1]
        self.assertLess(handler.index("current_user_can"), handler.index("check_admin_referer"))
        self.assertLess(handler.index("check_admin_referer"), handler.index("$store->grades"))
        self.assertIn("grade_csv", handler)

    def test_catalogue_and_version(self):
        name = "tests/admin-history.test.php"
        self.assertEqual(self.catalog["tests"][name], sha((PORTS / name).read_bytes()))
        self.assertEqual(self.catalog["wordpress_version"], "1.11.0")
        self.assertIn("admin/mmogame-admin-grades.php", self.catalog["files"])
        self.assertNotIn("admin/mmogame-admin-grades.php", self.catalog["guards"])
