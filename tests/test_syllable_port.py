"""Reproduce the reviewed Syllable artifacts from the saved Moodle files."""
import json
import unittest
from olg.syllable_port import generate, SOURCES, SEGMENTER
from olg.source_sync import PORTS, canonical, SUPPORTED, discover_modes

class TestSyllablePort(unittest.TestCase):
    def source(self, path): return (PORTS/'source-syllable'/path).read_bytes()
    def test_exact_live_mapping(self):
        for rel,data in generate(self.source).items():
            self.assertEqual(data,(PORTS/'files'/rel).read_bytes(),rel)
    def test_source_reference_fingerprints(self):
        catalog=json.loads((PORTS/'catalog.json').read_text(encoding="utf-8"))
        for rel in SOURCES:
            self.assertEqual(canonical(rel,self.source(rel)),catalog['source'][rel],rel)
    def test_modes(self):
        self.assertEqual(discover_modes(PORTS/'source-syllable/type/syllable'), sorted(SUPPORTED['syllable']))
        self.assertEqual(len(SUPPORTED['syllable']),7)
    def test_reject_unknown_segmenter_boundary(self):
        with self.assertRaises(ValueError):
            generate(lambda rel:self.source(rel).replace(b'final class segmenter',b'class segmenter') if rel==SEGMENTER else self.source(rel))
    def test_platform_boundary(self):
        files=generate(self.source)
        client=files['type/syllable/js/mmogame-syllable.js'].decode()
        for expr in ('Ajax.call','M.util.get_string','super.gateOpen','M.cfg.wwwroot'):
            self.assertNotIn(expr,client)
        self.assertIn('window.fetch',client)
        self.assertIn('this.abort?.abort()',client)
        php=files['type/syllable/classes/class-mmogame-syllable-segmenter.php'].decode()
        self.assertNotIn('mb_strlen',php)
        self.assertIn('MmoGame_Syllable_Unicode::nfc',php)
