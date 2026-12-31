"""Reproduce the candidate's Moodle-derived Anagram building blocks."""
import json
import unittest
from olg.anagram_shared_port import generate, SOURCES, PROVIDER, PUZZLE
from olg.source_sync import PORTS, canonical, SUPPORTED

class TestAnagramSharedPort(unittest.TestCase):
    def source(self, rel):
        return (PORTS/'source-anagram'/rel).read_bytes()
    def test_exact_mapping(self):
        for rel,data in generate(self.source).items():
            self.assertEqual(data,(PORTS/'files'/rel).read_bytes(),rel)
    def test_fingerprints(self):
        catalog=json.loads((PORTS/'catalog.json').read_text(encoding="utf-8"))
        for rel in SOURCES:
            self.assertEqual(canonical(rel,self.source(rel)),catalog['source'][rel],rel)
    def test_modes(self):
        self.assertEqual(set(SUPPORTED['anagram']),{'alone','aduel','split','splitrace','splitcoop','splitrelay','majority','unanimity','splitteamrace'})
        rules=generate(self.source)['type/anagram/classes/class-mmogame-anagram-shared-rules.php'].decode()
        for mode in set(SUPPORTED['anagram'])-{'alone','aduel','split'}:
            self.assertIn(f"'{mode}'=>[{4 if mode=='splitteamrace' else 2},8]",rules)
    def test_reject_changed_bounds(self):
        with self.assertRaises(ValueError):
            generate(lambda rel:self.source(rel).replace(b'array_fill_keys(self::SHARED_MODES, 8)',b'array_fill_keys(self::SHARED_MODES, 9)') if rel==PROVIDER else self.source(rel))
    def test_changed_puzzle_draft(self):
        files=generate(lambda rel:self.source(rel).replace(b'MAX_LENGTH = 100',b'MAX_LENGTH = 99') if rel==PUZZLE else self.source(rel))
        self.assertIn(b'MAX_LENGTH = 99',files['type/anagram/classes/class-mmogame-anagram-shared-puzzle.php'])
