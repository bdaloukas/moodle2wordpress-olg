from pathlib import Path
import unittest
from olg.crossword_port import convert_grid
from olg.source_sync import PORTS
class TestCrosswordPort(unittest.TestCase):
    def test_explicit_mappings_and_guard(self):
        src=b"""<?php
namespace mmogametype_crossword\\local;
final class grid {
    public function x(){ return mb_str_split($word, 1, 'UTF-8'); }
    public function y(){ return mb_str_split($words[$first], 1, 'UTF-8'); }
    const MAX=word_bank::SIZE;
}
"""
        out=convert_grid(src)
        self.assertIn(b"MmoGame_Crossword_Grid",out)
        self.assertIn(b"MmoGame_Crossword_Bank::letters",out)
        self.assertIn(b"defined( 'ABSPATH' ) || exit;",out)
        self.assertNotIn(b"namespace mmogametype",out)
        self.assertNotIn(b"mb_str_split",out)
        with self.assertRaises(ValueError):
            convert_grid(src.replace(b"class grid", b"class newgrid"))
