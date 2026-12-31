"""Language ownership, exact runtime semantics and native translation edits."""
import gettext
import io
import json
from pathlib import Path
import unittest

from olg import language_catalogs as lang
from olg.mmogame_po import read_moodle
from olg.source_language import merge_language
from olg.source_sync import PORTS
from olg.ownership import arrange, LAYOUT, MARKER, LEGACY_REGISTRY, require_layout, kind
from olg.bridge_config import JS_MAP


class LanguageLayoutTests(unittest.TestCase):
    def setUp(self):
        self.desired = {p.relative_to(PORTS/"files").as_posix():p.read_bytes()
                        for p in (PORTS/"files").rglob("*") if p.is_file()}
        # Pass only the language files; eliminate unrelated adapter inputs.
        self.catalogs = {p:v for p,v in self.desired.items() if p.startswith("languages/")}
        self.el = lang.PREFIX+"-el.po"
        self.en = lang.PREFIX+"-en_US.po"

    def split(self, data=None, native=None):
        data = dict(data or self.catalogs)
        moved={}
        lang.relocate(data,moved,native)
        self.assertEqual({p for p in data if kind(p)=="wordpress"},lang.INPUTS)
        return data

    def test_exact_moodle_ownership(self):
        for locale,language in (("el","el"),("en_US","en")):
            root=PORTS/"source-lang"
            ref=read_moodle(root/f"type/quiz/lang/{language}/mmogametype_quiz.php")
            ref.update(read_moodle(root/f"lang/{language}/mmogame.php"))
            entries=lang.records(self.catalogs[lang.PREFIX+"-"+locale+".po"])
            self.assertEqual(len(lang.MOODLE_KEYS),30)
            self.assertEqual({k:entries[k][0] for k in lang.MOODLE_KEYS},
                             {k:ref[k] for k in lang.MOODLE_KEYS})

    def test_mo_and_json_values_are_preserved(self):
        data=self.split()
        for rel,old in self.catalogs.items():
            new=data["generated/"+rel]
            if rel.endswith(".mo"):
                a=gettext.GNUTranslations(io.BytesIO(old))
                b=gettext.GNUTranslations(io.BytesIO(new))
                self.assertEqual(a._catalog,b._catalog)
            if rel.endswith(".json"):
                self.assertEqual(json.loads(old),json.loads(new))
        for rel in lang.INPUTS:
            self.assertTrue(lang.MOODLE_KEYS.isdisjoint(lang.records(data[rel])))
            self.assertTrue(lang.MOODLE_KEYS<=lang.records(data["generated/"+rel]).keys())

    def test_native_edit_and_moodle_change_are_independent(self):
        data=self.split()
        native={p:data[p] for p in lang.INPUTS}
        native[self.el]+=b'\nmsgid "New WordPress message"\nmsgstr "Native translation"\n'
        rel="lang/el/mmogame.php"
        reference=(PORTS/"source-lang"/rel).read_bytes()
        modified=reference.replace("$string['js_code'] = 'Κωδικός';".encode(),
                                   "$string['js_code'] = 'Κωδικός δοκιμής';".encode())
        changed=merge_language(rel,reference,modified,self.desired)
        data=self.split({**self.catalogs,**changed},native)
        mo=gettext.GNUTranslations(io.BytesIO(data["generated/"+self.el.removesuffix(".po")+".mo"]))
        self.assertEqual(mo.gettext("New WordPress message"),"Native translation")
        self.assertEqual(mo.gettext("js_code"),"Κωδικός δοκιμής")
        self.assertEqual(data[self.el],native[self.el])
        for rel,blob in data.items():
            if rel.startswith("generated/languages/") and "-el-" in rel and rel.endswith(".json"):
                for messages in json.loads(blob)["locale_data"].values():
                    if "js_code" in messages:
                        self.assertEqual(messages["js_code"],["Κωδικός δοκιμής"])

    def test_native_source_cannot_claim_shared_key(self):
        data=self.split()
        native={p:data[p] for p in lang.INPUTS}
        native[self.el]+=b'\nmsgid "js_code"\nmsgstr "local override"\n'
        with self.assertRaisesRegex(ValueError,"Moodle-owned"):
            self.split(native=native)

    def test_invalid_or_duplicate_po_blocks(self):
        data=self.split()
        for extra in (b'\nmsgid "x"\nmsgstr "a"\n\nmsgid "x"\nmsgstr "b"\n',
                      b'\nmsgctxt "context"\nmsgid "x"\nmsgstr "a"\n',
                      b'\n#, fuzzy\nmsgid "x"\nmsgstr "a"\n'):
            with self.assertRaises(ValueError):
                lang.records(data[self.el]+extra)

    def test_shared_delta_does_not_bypass_generator_output_review(self):
        from tempfile import TemporaryDirectory
        from unittest.mock import patch
        from olg.source_sync import Sync
        from olg.port_registry import Port
        with TemporaryDirectory() as d:
            sync=Sync.__new__(Sync)
            sync.source=sync.run=Path(d)
            sync.notes=[];sync.blockers=[]
            rel="lang/el/mmogame.php"
            dest="generated-test.js"
            before={rel:"old"}
            current={rel:"new"}
            desired={dest:b"unchanged"}
            for output,blocked in ((b"unchanged",False),(b"unexpected change",True)):
                sync.blockers.clear()
                port=Port("Test",frozenset({rel}),lambda read:{dest:output},"verified")
                with patch("olg.source_sync.PORTS_REGISTRY",(port,)):
                    sync.generate_ports(current,before,desired,{rel})
                self.assertEqual(bool(sync.blockers),blocked)
                self.assertEqual(desired[dest],b"unchanged")

    def test_marker_has_no_file_list(self):
        from tempfile import TemporaryDirectory
        with TemporaryDirectory() as d:
            root=Path(d)
            tree,_=arrange(self.catalogs,{}, {},set())
            self.assertNotIn(LEGACY_REGISTRY,tree)
            self.assertEqual(json.loads(tree[MARKER]),{"schema":4})
            (root/"generated").mkdir()
            (root/MARKER).write_bytes(tree[MARKER])
            require_layout(root)
            self.assertEqual(kind(self.el),"wordpress")
            self.assertEqual(kind("generated/"+self.el),"generated")
            (root/LEGACY_REGISTRY).write_text('{"schema":3,"exceptions":{}}', encoding="utf-8")
            with self.assertRaises(ValueError):
                require_layout(root)
