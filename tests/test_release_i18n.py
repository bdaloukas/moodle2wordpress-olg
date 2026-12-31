"""Regression coverage for the native WordPress Plugin Check I18n findings."""
import gettext
import io
import re
import unittest

from olg import language_catalogs as lang
from olg.shared_assets import rewrite
from olg.source_sync import PORTS

PAGES = "admin/includes/class-mmogame-admin-question-bank-pages-controller.php"
TABLES = "admin/includes/class-mmogame-admin-question-bank-tables-controller.php"
DASHBOARD = "admin/includes/class-mmogame-learning-dashboard-view.php"
GRADES = "admin/mmogame-admin-grades.php"
LABELS = (
    "Target sum", "Tiles per column", "Fall time (milliseconds)",
    "Turn limit (0 = automatic)", "Target points", "Number sequence",
    "Preview next tile", "Two players per gamepad", "Players per screen",
    "Board columns (0 = automatic)", "Fixed sequence", "Random sequence",
)
PLACEHOLDER_CALLS = {
    TABLES: [
        "Checked %1$s questions on this page; %2$s have warnings; %3$s have missing feedback.",
        "Non-empty answers: %1$s/%2$s; full credit: %3$s.",
        "Showing %1$s–%2$s of %3$s matching questions.",
        "Page %1$s of %2$s",
    ],
    DASHBOARD: [
        "%1$s recorded input rows; %2$s result rows.",
        "Showing %1$s–%2$s.",
        "Page %1$s of %2$s",
    ],
    GRADES: [
        "Session %d", "%d recorded events (aggregated)",
        "%d source attempts (aggregated)", "%d source records (expanded)",
        "%d stored records",
    ],
}


class ReleaseI18nTests(unittest.TestCase):
    def source(self, path):
        return (PORTS / "files" / path).read_text(encoding="utf-8")

    def test_pwn_uses_literal_translation_keys_and_escapes_once(self):
        src = self.source(PAGES)
        self.assertNotRegex(src, r"esc_html__\(\s*\$(?:pwn_labels|label)\b")
        for label in (*LABELS, "Yes", "No"):
            self.assertRegex(src, r"__\(\s*'" + re.escape(label) + r"'\s*,\s*'octopus-learning-games'\s*\)")
        self.assertIn("esc_html( $pwn_labels[$pwn_key] )", src)
        self.assertIn("esc_html( $label )", src)
        self.assertIn('esc_attr((string)$value)', src)

    def test_each_reported_placeholder_has_its_own_comment(self):
        for path, messages in PLACEHOLDER_CALLS.items():
            src = self.source(path)
            for msg in messages:
                with self.subTest(path=path, msg=msg):
                    call = r"__\(\s*'" + re.escape(msg) + r"'\s*,\s*'octopus-learning-games'\s*\)"
                    self.assertEqual(len(re.findall(call, src)), 1)
                    self.assertRegex(src, r"/\* translators: [^\n]+ \*/\n[^\n]*" + call)
        self.assertEqual(sum(map(len, PLACEHOLDER_CALLS.values())), 12)

    def test_native_overlay_matches_reviewed_layout(self):
        overlay = PORTS.parent / "wordpress-dev" / "native"
        self.assertLessEqual({PAGES, TABLES, DASHBOARD, GRADES} | lang.INPUTS,
                             {p.relative_to(overlay).as_posix() for p in overlay.rglob("*") if p.is_file()})
        for path in (PAGES, TABLES, DASHBOARD, GRADES):
            expected = rewrite((PORTS / "files" / path).read_bytes(), path)
            self.assertEqual((overlay / path).read_bytes(), expected)

    def test_new_native_messages_compile_and_survive_sync(self):
        overlay = PORTS.parent / "wordpress-dev" / "native"
        native = {p: (overlay / p).read_bytes() for p in lang.INPUTS}
        root = PORTS / "files"
        raw = {p.relative_to(root).as_posix():p.read_bytes() for p in (root / "languages").iterdir()}
        lang.relocate(raw, {}, native)
        clean = {p.relative_to(root).as_posix():p.read_bytes() for p in (root / "languages").iterdir()}
        lang.relocate(clean, {})
        for p in lang.INPUTS:
            self.assertEqual(raw[p], clean[p])
            self.assertEqual(raw["generated/"+p], clean["generated/"+p])
        for loc in lang.LOCALES:
            po = lang.PREFIX + "-" + loc + ".po"
            mo = "generated/" + po[:-3] + ".mo"
            entries = lang.records(native[po])
            catalog = gettext.GNUTranslations(io.BytesIO(raw[mo]))
            for label in LABELS:
                self.assertIn(label, entries)
                self.assertTrue(entries[label][0])
                self.assertEqual(catalog.gettext(label), entries[label][0])
                if loc == "el":
                    self.assertNotEqual(catalog.gettext(label), label)
        self.assertTrue(set(LABELS) <= lang.records(native[lang.PREFIX+".pot"]).keys())
