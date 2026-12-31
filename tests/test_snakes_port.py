import json
import unittest
from olg.snakes_port import generate, SOURCES, BOARD
from olg.source_sync import PORTS, canonical, SUPPORTED, discover_modes

class TestSnakesPort(unittest.TestCase):
    def source(self, path): return (PORTS/'source-snakes'/path).read_bytes()
    def test_exact_live_mapping(self):
        for rel,data in generate(self.source).items():
            self.assertEqual(data,(PORTS/'files'/rel).read_bytes(),rel)
    def test_source_reference_fingerprints(self):
        catalog=json.loads((PORTS/'catalog.json').read_text(encoding="utf-8"))
        for rel in SOURCES:
            self.assertEqual(canonical(rel,self.source(rel)),catalog['source'][rel],rel)
    def test_modes(self):
        self.assertEqual(discover_modes(PORTS/'source-snakes/type/snakes'), sorted(SUPPORTED['snakes']))
        self.assertEqual(len(SUPPORTED['snakes']),7)
    def test_reject_unknown_board_boundary(self):
        with self.assertRaises(ValueError):
            generate(lambda rel:self.source(rel).replace(b'final class board',b'class board') if rel==BOARD else self.source(rel))
    def test_platform_boundary(self):
        files=generate(self.source)
        client=files['type/snakes/js/mmogame-snakes.js'].decode()
        for expr in ('Ajax.call','M.util.get_string','super.gateOpen','M.cfg.wwwroot'):
            self.assertNotIn(expr,client)
        self.assertIn('window.fetch',client)
        self.assertIn('this.abort?.abort()',client)
        self.assertNotIn('get_file_storage',files['type/snakes/classes/class-mmogame-snakes-board.php'].decode())
