"""Greek admin report localization, stable dataset names and protected CSV form."""
import gettext
import io
import json
import re
import unittest

from olg.bridge_common import sha
from olg.mmogame_po import singular_po
from olg.source_sync import PORTS
from olg.source_language import merge_language

TRANSLATION_CALL = re.compile(
    r"""\b(?:__|_e|esc_html__|esc_attr__|esc_html_e|esc_attr_e)\(\s*'((?:\\.|[^'\\])*)'\s*,\s*'octopus-learning-games'"""
)
PLACEHOLDER = re.compile(r"%(?:\d+\$)?[sd]")
REPORT_FILES = (
    "admin/includes/class-mmogame-learning-dashboard-view.php",
    "admin/mmogame-admin-learning-dashboard.php",
    "admin/mmogame-admin-grades.php",
)


class ReportLocalizationTests(unittest.TestCase):
    def setUp(self):
        self.root = PORTS / "files"
        self.languages = self.root / "languages"
        self.catalog = json.loads((PORTS / "catalog.json").read_text(encoding="utf-8"))
        self.report_code = [(self.root / rel).read_text(encoding="utf-8") for rel in REPORT_FILES]
        self.po = singular_po((self.languages / "octopus-learning-games-el.po").read_text(encoding="utf-8-sig"))
        self.pot = singular_po((self.languages / "octopus-learning-games.pot").read_text(encoding="utf-8-sig"))
        with (self.languages / "octopus-learning-games-el.mo").open("rb") as f:
            self.mo = gettext.GNUTranslations(f)

    def test_all_report_strings_in_catalogue_and_binary(self):
        keys = {
            match.group(1).replace("\\'", "'")
            for code in self.report_code
            for match in TRANSLATION_CALL.finditer(code)
        }
        self.assertGreaterEqual(len(keys), 167)
        for key in sorted(keys):
            with self.subTest(key=key):
                self.assertIn(key, self.pot)
                self.assertIn(key, self.po)
                value = self.po[key]
                self.assertRegex(value, r"[Α-Ωα-ωάέήίόύώ]")
                self.assertEqual(value, self.mo.gettext(key))
                self.assertCountEqual(PLACEHOLDER.findall(key), PLACEHOLDER.findall(value))
        # Verify all existing singular PO translations still agree with the MO.
        for key, value in self.po.items():
            if value:
                self.assertEqual(self.mo.gettext(key), value)

    def test_live_moodle_language_sync_preserves_admin_translations(self):
        rel = "lang/el/mmogame.php"
        reference = (PORTS / "source-lang" / rel).read_bytes()
        original = "$string['js_code'] = 'Κωδικός';".encode()
        modified = "$string['js_code'] = 'Κωδικός δοκιμής';".encode()
        self.assertEqual(reference.count(original), 1)
        desired = {
            path.relative_to(self.root).as_posix(): path.read_bytes()
            for path in self.root.rglob("*")
            if path.is_file()
        }
        changed = merge_language(rel, reference, reference.replace(original, modified), desired)
        prefix = "languages/octopus-learning-games-el"
        po = singular_po(changed[prefix + ".po"].decode())
        mo = gettext.GNUTranslations(io.BytesIO(changed[prefix + ".mo"]))
        self.assertEqual(po["js_code"], "Κωδικός δοκιμής")
        self.assertEqual(mo.gettext("js_code"), "Κωδικός δοκιμής")
        for key, value in self.po.items():
            if key != "js_code":
                self.assertEqual(po[key], value)
                self.assertEqual(mo.gettext(key), self.mo.gettext(key))

    def test_shared_dataset_names_without_machine_key_changes(self):
        labels = {}
        for code in (self.report_code[0], self.report_code[2]):
            labels.update(re.findall(r"'([a-z_]+)'\s*=>\s*__\('([^']+)','octopus-learning-games'\)", code))
        report = (self.root / "admin/includes/class-mmogame-admin-research-reports.php").read_text(encoding="utf-8")
        raw = set(re.findall(r"^\s*'([a-z_]+)'\s*=>\s*\[", report, re.M))
        dashboard = (self.root / "admin/includes/class-mmogame-admin-learning-dashboard.php").read_text(encoding="utf-8")
        view_list = re.search(r"public const VIEWS=\[(.*?)\];", dashboard, re.S).group(1)
        views = set(re.findall(r"'([a-z_]+)'", view_list))
        self.assertEqual(len(raw), 23)
        self.assertEqual(len(views), 8)
        self.assertTrue(raw.isdisjoint(views))
        self.assertTrue((raw | views) <= labels.keys())
        self.assertEqual(len({labels[key] for key in raw | views}), 31)

    def test_nonce_protected_full_export_reuses_existing_route(self):
        view, route, grades = self.report_code
        form = view.split("private static function export_form(", 1)[1].split(
            "public static function render(", 1
        )[0]
        self.assertIn('method="post"', form)
        self.assertIn("admin_url('admin-post.php')", form)
        self.assertIn("wp_nonce_field('mmogame_export_research_'.$gameid.'_'.$period,'mmogame_nonce')", form)
        self.assertIn('name="action" value="mmogame_export_research"', form)
        self.assertIn('name="dataset"', form)
        self.assertIn('esc_attr($view)', form)
        self.assertNotIn("olg_analytics_page", form)
        self.assertIn("self::export_form($view,$gameid,$period)", view)
        self.assertIn("MmoGame_Learning_Dashboard_View::render($report,(int)$game->id,$period)", route)
        self.assertLess(route.index("if (empty($report['ok']))"), route.index("MmoGame_Learning_Dashboard_View::render("))
        export = grades.split("function mmogame_export_research_from_request()", 1)[1]
        self.assertLess(export.index("current_user_can"), export.index("check_admin_referer"))
        self.assertLess(export.index("check_admin_referer"), export.index("new MmoGame_Admin_Research_Reports"))
        self.assertIn("$store->research_csv($stream,$game,$period,$dataset)", export)
        self.assertNotIn("$_POST['olg_analytics_page']", export)

    def test_catalogue_and_locale_registration(self):
        plugin = (self.root / "octopus-learning-games.php").read_text(encoding="utf-8")
        self.assertIn("add_action( 'init', 'mmogame_load_plugin_textdomain', 0 );", plugin)
        self.assertIn("load_plugin_textdomain( 'octopus-learning-games', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' )", plugin)
        self.assertEqual(self.catalog["wordpress_version"], "1.12.2")
        self.assertIn("Requires PHP: 8.1", plugin)
        self.assertIn("Requires PHP: 8.1", (self.root / "readme.txt").read_text(encoding="utf-8"))
        for rel in (
            "languages/octopus-learning-games-el.po",
            "languages/octopus-learning-games-el.mo",
            "languages/octopus-learning-games.pot",
            *REPORT_FILES,
            "octopus-learning-games.php",
        ):
            item = self.catalog["files"][rel]
            self.assertEqual(item["sha256"], sha((self.root / rel).read_bytes()))
            self.assertEqual(set(item), {"sha256"})
