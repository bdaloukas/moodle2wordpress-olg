"""Static checks for the separately executed native WordPress upgrade tests."""
import re
import unittest
import zipfile
from pathlib import Path
from xml.etree import ElementTree

ROOT = Path(__file__).resolve().parents[1]
UPGRADE = ROOT / "wordpress-dev/tests/wordpress/upgrade"
BASELINE = ROOT / "baseline/octopus-learning-games.1.0.3.zip"


class WordPressUpgradeSuiteTests(unittest.TestCase):
    def test_exact_legacy_installer_fixtures(self):
        names = {
            "db/install-main.php": "legacy-main.php",
            "db/install-extra.php": "legacy-extra.php",
            "type/quiz/db/install.php": "legacy-quiz.php",
        }
        with zipfile.ZipFile(BASELINE) as archive:
            for original, fixture in names.items():
                source = archive.read("octopus-learning-games/" + original).decode()
                expected, count = re.subn(
                    r"\bfunction (mmogame_install_tables(?:_extra|_quiz)?)\(",
                    r"function olg_legacy_\1(", source,
                )
                self.assertEqual(count, 1)
                self.assertEqual((UPGRADE / "fixtures" / fixture).read_text(encoding="utf-8"), expected)

    def test_every_legacy_table_has_a_seed_and_valid_column_names(self):
        schema = {}
        required = {}
        for file in (UPGRADE / "fixtures").glob("legacy-*.php"):
            for name, body in re.findall(
                r"CREATE TABLE '\s*\.\s*\$table_(mmogame\w*)\s*\.\s*' \(\s*(.*?)\) ' \.",
                file.read_text(encoding="utf-8"), re.S,
            ):
                required[name] = {
                    line.strip().split()[0] for line in body.splitlines()
                    if " NOT NULL" in line and " DEFAULT " not in line and " AUTO_INCREMENT" not in line
                }
                schema[name] = {
                    m.group(1).lower(): m.group(2).upper()
                    for m in re.finditer(r"^\s*(\w+)\s+(bigint|varchar|longtext|double)\b", body, re.M | re.I)
                }
        self.assertEqual(len(schema), 16)
        suite = (UPGRADE / "cases/SchemaUpgradeTest.php").read_text(encoding="utf-8")
        seeds = re.findall(r"\$this->insert\( '([^']+)', array\((.*?)\) \);", suite, re.S)
        self.assertEqual({name for name, _ in seeds}, set(schema))
        for name, body in seeds:
            with self.subTest(table=name):
                fields = set(re.findall(r"'(\w+)'\s*=>", body))
                self.assertTrue(fields <= schema[name].keys())
                self.assertTrue(required[name] <= fields)
                self.assertIn("'id'=>", body)

    def test_native_callbacks_are_in_historical_order(self):
        suite = (UPGRADE / "cases/SchemaUpgradeTest.php").read_text(encoding="utf-8")
        body = re.search(r"private const STEPS = array\((.*?)\);", suite, re.S).group(1)
        modules = re.findall(r"'(\w+)'", body)
        self.assertEqual(len(modules), 12)
        installer = "\n".join(
            p.read_text(encoding="utf-8") for p in (ROOT / "ports/files").rglob("*.php")
            if p.parent.name == "db"
        )
        for priority, module in enumerate(modules, 1):
            self.assertRegex(installer, rf"add_action\(\s*'admin_init',\s*'mmogame_upgrade_{module}_schema',\s*{priority}\s*\)")
        self.assertIn("1.0.10", suite)
        self.assertIn("MMOGAME_DB_VERSION", suite)

    def test_upgrade_suite_is_separate_and_guarded(self):
        normal = ElementTree.parse(UPGRADE.parent / "phpunit.xml.dist").getroot()
        upgrade = ElementTree.parse(UPGRADE / "phpunit.xml.dist").getroot()
        self.assertEqual(normal.find(".//directory").text, "cases")
        self.assertEqual(upgrade.find(".//directory").text, "cases")
        self.assertEqual(upgrade.attrib["bootstrap"], "bootstrap.php")
        bootstrap = (UPGRADE / "bootstrap.php").read_text(encoding="utf-8")
        self.assertLess(bootstrap.index("OLG_RUN_WP_UPGRADE_TESTS"), bootstrap.index("require_once"))
        runner = (UPGRADE / "run-upgrade-tests.cmd").read_text(encoding="utf-8")
        self.assertIn('if not "%OLG_RUN_WP_UPGRADE_TESTS%"=="1"', runner)
        suite = (UPGRADE / "cases/SchemaUpgradeTest.php").read_text(encoding="utf-8")
        self.assertIn("extends PHPUnit\\Framework\\TestCase", suite)
        self.assertNotIn("extends WP_UnitTestCase", suite)
        self.assertIn("private const PREFIX = 'olgtest_upgrade_'", suite)
        self.assertEqual(len(re.findall(r"public function test_", suite)), 4)
