"""Reproduce the reviewed WordSearch artifacts from the saved Moodle files."""
import json
import unittest
from olg.wordsearch_port import generate, SOURCES, WORD_BANK
from olg.source_sync import PORTS, canonical, SUPPORTED, discover_modes

class TestWordSearchPort(unittest.TestCase):
    def source(self, path): return (PORTS/'source-wordsearch'/path).read_bytes()
    def test_exact_live_mapping(self):
        for rel,data in generate(self.source).items():
            self.assertEqual(data,(PORTS/'files'/rel).read_bytes(),rel)
    def test_source_reference_fingerprints(self):
        catalog=json.loads((PORTS/'catalog.json').read_text(encoding="utf-8"))
        for rel in SOURCES:
            self.assertEqual(canonical(rel,self.source(rel)),catalog['source'][rel],rel)
    def test_modes(self):
        self.assertEqual(discover_modes(PORTS/'source-wordsearch/type/wordsearch'), sorted(SUPPORTED['wordsearch']))
        self.assertEqual(len(SUPPORTED['wordsearch']),7)
    def test_reject_unknown_word_bank_boundary(self):
        with self.assertRaises(ValueError):
            generate(lambda rel:self.source(rel).replace(b'final class word_bank',b'class word_bank') if rel==WORD_BANK else self.source(rel))
    def test_platform_boundary(self):
        files=generate(self.source)
        client=files['type/wordsearch/js/mmogame-wordsearch.js'].decode()
        for expr in ('Ajax.call','M.util.get_string','super.gateOpen','M.cfg.wwwroot'):
            self.assertNotIn(expr,client)
        self.assertIn('window.fetch',client)
        self.assertIn('this.abort?.abort()',client)
        php=files['type/wordsearch/classes/class-mmogame-wordsearch-word-bank.php'].decode()
        self.assertNotIn('mb_strlen',php)
        self.assertIn('MmoGame_WordSearch_Unicode::nfd',php)
