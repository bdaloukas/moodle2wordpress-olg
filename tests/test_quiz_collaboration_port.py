import json
import unittest
from olg.quiz_collaboration_port import SOURCES,generate,MODE,SELECT,PROVIDER
from olg.source_sync import PORTS,canonical,SUPPORTED
class TestQuizCollaborationPort(unittest.TestCase):
    def source(self,rel): return (PORTS/'source-quiz-collaboration'/rel).read_bytes()
    def test_exact_generated_sources(self):
        for rel,data in generate(self.source).items(): self.assertEqual(data,(PORTS/'files'/rel).read_bytes(),rel)
    def test_fingerprints(self):
        c=json.loads((PORTS/'catalog.json').read_text(encoding="utf-8"))
        for rel in SOURCES: self.assertEqual(canonical(rel,self.source(rel)),c['source'][rel],rel)
    def test_all_modes(self):
        self.assertEqual(set(SUPPORTED['quiz']),{'alone','aduel','split','arguegraph','majority','unanimity'})
    def test_production_registry_change_requires_review(self):
        with self.assertRaises(ValueError):
            generate(lambda rel:self.source(rel).replace(b'singlechoiceonly: true',b'singlechoiceonly: false') if rel==PROVIDER else self.source(rel))
        with self.assertRaises(ValueError):
            generate(lambda rel:self.source(rel)+b"\nif (defined('MMOGAME_COLLABORATION_" b"DEV')) {}" if rel==PROVIDER else self.source(rel))
    def test_matching_drift_produces_draft(self):
        rel=MODE+'mmogame_arguegraph_roster.php'
        result=generate(lambda r:self.source(r).replace(b'MAX_STATIONS = 100',b'MAX_STATIONS = 99') if r==rel else self.source(r))
        self.assertIn(b'MAX_STATIONS = 99',result['type/quiz/classes/collaboration/mmogame_arguegraph_roster.php'])
    def test_pure_selection_no_database_dependency(self):
        generated=generate(self.source)
        for name in ('mmogame_selection','mmogame_selection_irt','mmogame_selection_heuristic'):
            content=generated['type/quiz/classes/collaboration/'+name+'.php']
            self.assertNotIn(b'$DB',content)
            self.assertNotIn(b'$this->',content)
