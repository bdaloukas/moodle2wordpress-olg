"""Static cross-file transport contracts, plus runtime tests in ports/tests."""
import json
import re
import unittest
from olg.source_sync import PORTS
from olg.bridge_common import sha
from olg.ownership import kind


class QuizTransportTests(unittest.TestCase):
    def setUp(self):
        self.catalog = json.loads((PORTS / "catalog.json").read_text(encoding="utf-8"))
        self.root = PORTS / "files"
        self.bootstrap = (self.root / "octopus-learning-games.php").read_text(encoding="utf-8")
        self.permission = (self.root / "classes/local/rest/quiz-permission.php").read_text(encoding="utf-8")

    def test_dispatch_and_permission_methods_match(self):
        cases = re.findall(r"case '(mmogame_[a-z_]+)'\s*:", self.bootstrap)
        allowed = re.findall(r"'(mmogame_[a-z_]+)'\s*=>\s*array\(", self.permission)
        self.assertEqual(len(cases), 7)
        self.assertCountEqual(cases, allowed)
        self.assertIn("require_once MMOGAME_DIR . 'classes/local/rest/quiz-permission.php';", self.bootstrap)
        self.assertIn("mmogame_rest_quiz_envelope( $req )", self.bootstrap)
        self.assertIn("mmogame_rest_quiz_envelope( $request )", self.permission)

    def test_php_regression_suite_catalogued(self):
        name = "tests/quiz-permission.test.php"
        self.assertEqual(self.catalog["tests"][name], sha((PORTS / name).read_bytes()))

    def test_release_and_schema(self):
        self.assertEqual(self.catalog["wordpress_version"], "1.12.2")
        self.assertIn("define( 'MMOGAME_VERSION', '1.12.2' );", self.bootstrap)
        self.assertIn("define( 'MMOGAME_DB_VERSION', '1.0.23' );", self.bootstrap)
        for name in ("get-attempt", "get-highscore"):
            rel = f"type/quiz/classes/external/class-mmogame-quiz-{name}.php"
            self.assertNotIn(rel, self.catalog["guards"])
            self.assertEqual(self.catalog["files"][rel]["sha256"], sha((self.root / rel).read_bytes()))


    def test_native_fixes_match_clean_build_references(self):
        fixes = PORTS.parent / "wordpress-dev" / "native"
        expected = {
            "classes/local/selection/class-mmogame-selection.php",
            "type/quiz/classes/local/class-mmogame-quiz-aduel.php",
            "classes/local/class-mmogame.php",
            "admin/includes/class-mmogame-admin-research-reports.php",
            "admin/class-mmogame-gift-importer.php",
            "admin/class-mmogame-gift-exporter.php",
        }
        self.assertLessEqual(expected,
                             {p.relative_to(fixes).as_posix() for p in fixes.rglob("*") if p.is_file()})
        for rel in expected:
            self.assertEqual(kind(rel), "wordpress")
            self.assertEqual((fixes / rel).read_bytes(), (self.root / rel).read_bytes())
            self.assertEqual(self.catalog["files"][rel]["sha256"], sha((fixes / rel).read_bytes()))
        # Selection is still a required native dependency in ordinary sync.
        # Clean builds check the original official dependency before replacing it.
        selection = "classes/local/selection/class-mmogame-selection.php"
        self.assertIn(selection, self.catalog["guards"])
