"""Reproduce the exact reviewed PWN artifacts from the saved Moodle source."""
import json
from pathlib import Path
import unittest
from olg.pwn_port import SOURCES, ENGINE, ENGINE_TARGET, CLIENT_TARGET, generate, convert_engine
from olg.source_sync import PORTS, canonical, SUPPORTED, discover_modes

class TestPwnPort(unittest.TestCase):
    def source(self, path): return (PORTS/"source-pwn"/path).read_bytes()

    def test_exact_live_mapping(self):
        for rel,data in generate(self.source).items():
            self.assertEqual(data,(PORTS/"files"/rel).read_bytes(),rel)

    def test_source_reference_fingerprints(self):
        catalog=json.loads((PORTS/"catalog.json").read_text(encoding="utf-8"))
        for rel in SOURCES:
            self.assertEqual(canonical(rel,self.source(rel)),catalog["source"][rel],rel)

    def test_reject_unknown_php_structure(self):
        with self.assertRaises(ValueError):
            convert_engine(self.source(ENGINE).replace(b"final class engine",b"class engine"))

    def test_discovery_ignores_form_options(self):
        found=discover_modes(PORTS/"source-pwn"/"type"/"pwn")
        self.assertEqual(found,sorted(SUPPORTED["pwn"]))
        self.assertNotIn("height",found)

    def test_sixteen_modes_and_platform_boundary(self):
        self.assertEqual(len(SUPPORTED["pwn"]),16)
        client=generate(self.source)[CLIENT_TARGET].decode()
        self.assertIn("window.MMOGAME.pwn",client)
        self.assertNotIn("Ajax.call",client)
        self.assertNotIn("M.util.get_string",client)
        self.assertNotIn("super.gateOpen",client)
        self.assertIn("this.abort?.abort()",client)
        self.assertIn("window.fetch",client)
        self.assertIn("MmoGame_Pwn_Engine",generate(self.source)[ENGINE_TARGET].decode())
