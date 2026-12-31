import json
from pathlib import Path
import tempfile
import unittest
import shutil
import subprocess
import xml.etree.ElementTree as ET

from olg.bridge_common import digest, require_disjoint, safe_path, svg_eol_equal, write_json
from olg.bridge_config import JS_MAP
from olg.audit_files import audit_asset
from olg.mmogame_db import field_sql, parse_xml_tables, render_installer
from olg.mmogame_php import convert_php
from olg.mmogame_js import convert_file, convert_amd_define_to_iife
from olg.mmogame_po import proposals

XML = '''<XMLDB><TABLES><TABLE NAME="mmogame"><FIELDS>
<FIELD NAME="id" TYPE="int" NOTNULL="true" SEQUENCE="true"/>
<FIELD NAME="course" TYPE="int"/>
<FIELD NAME="name" TYPE="char" LENGTH="255"/>
</FIELDS><KEYS><KEY NAME="primary" TYPE="primary" FIELDS="id"/></KEYS>
<INDEXES><INDEX NAME="legacy " UNIQUE="false" FIELDS="course"/></INDEXES>
</TABLE></TABLES></XMLDB>'''
SVG = b'<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>'


class TestPaths(unittest.TestCase):
    def test_paths(self):
        with tempfile.TemporaryDirectory() as temp:
            path = Path(temp)
            self.assertEqual(safe_path(path, "a/b.js"), path.resolve() / "a/b.js")
            for bad in ("../x", "a/../x", "/tmp/x", "a\\b", "C:x", "a//b", "CON.txt", "a."):
                with self.subTest(bad=bad), self.assertRaises(ValueError):
                    safe_path(path, bad)
            with self.assertRaises(ValueError):
                require_disjoint(path, path / "inside")

    def test_symlink(self):
        with tempfile.TemporaryDirectory() as temp:
            p = Path(temp)
            try:
                (p / "alias").symlink_to(p, target_is_directory=True)
            except OSError:
                self.skipTest("symlinks unavailable")
            with self.assertRaises(ValueError):
                safe_path(p, "alias/x")


class TestAssets(unittest.TestCase):
    def test_svg(self):
        with tempfile.TemporaryDirectory() as temp:
            p = Path(temp) / "x.svg"
            p.write_bytes(SVG)
            self.assertEqual(audit_asset(p), [])
            for markup in (b"<svg><script>alert(1)</script></svg>",
                           b'<svg onload="x"/>',
                           b'<svg><image href="https://invalid.example/x"/></svg>',
                           b'<!DOCTYPE svg [<!ENTITY x "x">]><svg/>'):
                p.write_bytes(markup)
                self.assertTrue(audit_asset(p))

    def test_png_signature(self):
        with tempfile.TemporaryDirectory() as temp:
            p = Path(temp) / "x.png"
            p.write_bytes(b"not png")
            self.assertTrue(audit_asset(p))


class TestDatabase(unittest.TestCase):
    def test_xml_filter_and_report(self):
        with tempfile.TemporaryDirectory() as temp:
            p = Path(temp) / "install.xml"
            p.write_text(XML, encoding="utf-8")
            tables, warnings = parse_xml_tables(p)
            self.assertEqual(len(tables), 1)
            self.assertFalse(any("course" in x for x in tables[0]["fields"]))
            self.assertTrue(any("index omitted" in w for w in warnings))
            self.assertTrue(any("whitespace" in w for w in warnings))
            php = render_installer(tables, "mmogame_install_tables")
            self.assertIn("dbDelta( $sql );", php)
            self.assertIn("PRIMARY KEY  (id)", php)
            self.assertNotIn("DROP TABLE", php)

    def test_invalid_type_and_name(self):
        for xml in ('<FIELD NAME="bad name" TYPE="int"/>', '<FIELD NAME="x" TYPE="weird"/>'):
            with self.assertRaises(ValueError):
                field_sql(ET.fromstring(xml))

    def test_decimal(self):
        self.assertIn("decimal(12,3)", field_sql(ET.fromstring('<FIELD NAME="x" TYPE="number" LENGTH="12" DECIMALS="3"/>')))


class TestConversions(unittest.TestCase):
    def test_php_security_retention(self):
        code = """<?php
// copyright (keep)
namespace mod_mmogame\\local;
use mod_mmogame\\local\\legacy_access;
use mod_mmogame\\local\\database\\mmogame_database;
class mmogame {
 function f(mmogame_database $db) {
  require_capability('moodle:access', $ctx);
  $x = rand(1,2);
  return 'mmogame';
 }
}
"""
        out, notes = convert_php(code, "classes/local/mmogame.php")
        self.assertIn("class MmoGame", out)
        self.assertIn("MmoGame_Database $db", out)
        self.assertIn("require_capability", out)
        self.assertIn("legacy_access", out)
        self.assertIn("return 'mmogame'", out)
        self.assertIn("wp_rand(1,2)", out)
        self.assertIn("copyright (keep)", out)
        self.assertTrue(any("Unmapped import" in n for n in notes))

    def test_amd_unknown_not_silently_removed(self):
        code = "define(['unregistered/module'], function(Unknown) { return class X {}; });"
        out, converted = convert_amd_define_to_iife(code)
        self.assertFalse(converted)
        self.assertEqual(out, code)

    @unittest.skipUnless(shutil.which("node"), "Node unavailable")
    def test_js_wrapper_and_parent_in_vm(self):
        js = """// Copyright: keep
define(['mmogametype_quiz/mmogametypequiz'], function(MmoGameTypeQuiz) {
    return class MmoGameTypeQuizAlone extends MmoGameTypeQuiz {
        constructor() { super(); }
    };
});"""
        with tempfile.TemporaryDirectory() as temp:
            path = Path(temp) / "mmogametypequizalone.js"
            path.write_text(js, encoding="utf-8")
            result = convert_file(path)
            self.assertTrue(result["define_converted"])
            self.assertIn("Copyright: keep", path.read_text(encoding="utf-8"))
            self.assertIn("window.wp", path.read_text(encoding="utf-8"))
            subprocess.run(["node", "--check", str(path)], check=True)
            subprocess.run(["node", "-e", """
const vm=require('vm'), fs=require('fs'), assert=require('assert');
const Parent=class {};
const window={MMOGAME:{quiz:{MmoGame_Quiz:Parent}},wp:{i18n:{__:s=>s}}};
vm.runInNewContext(fs.readFileSync(process.argv[1],'utf8'),{window,document:{}});
assert.strictEqual(Object.getPrototypeOf(window.MMOGAME.quiz.MmoGame_Quiz_Alone.prototype),Parent.prototype);
""", str(path)], check=True)

    def test_translations_preserve_existing(self):
        with tempfile.TemporaryDirectory() as temp:
            source, target = Path(temp)/"source", Path(temp)/"target"
            (source/"lang/en").mkdir(parents=True)
            (source/"lang/en/mmogame.php").write_text("<?php\n$string['js_a']='New source';\n$string['js_b']='Added';", encoding="utf-8")
            (target/"languages").mkdir(parents=True)
            existing = 'msgid "js_a"\nmsgstr "Custom"\n'
            (target/"languages/octopus-learning-games-en_US.po").write_text(existing, encoding="utf-8")
            js={"js/mmogame.js":"wp.i18n.__('js_a', 'octopus-learning-games');\nwp.i18n.__('js_b', 'octopus-learning-games');"}
            output={r:v for r,v,_ in proposals(source,target,js)}
            self.assertTrue(output["languages/octopus-learning-games-en_US.po"].startswith(existing))
            self.assertIn('msgid "js_b"', output["languages/octopus-learning-games-en_US.po"])
            jed=json.loads(output["languages/octopus-learning-games-en_US-mmogame-base.json"])
            self.assertEqual(jed["locale_data"]["messages"]["js_a"], ["Custom"])


