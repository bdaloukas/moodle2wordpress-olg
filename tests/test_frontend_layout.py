"""Direct final frontend paths; runtime JSON keeps its message content."""
import json
import unittest
from olg import frontend_assets as frontend
from olg.ownership import kind


class FrontendLayout(unittest.TestCase):
    def setUp(self):
        self.script = 'js/mmogame.js'
        self.new = 'generated/' + self.script
        self.catalog = 'languages/test-el-'+frontend.path_hash(self.script)+'.json'
        self.newcatalog = 'languages/test-el-'+frontend.path_hash(self.new)+'.json'
        self.messages = {'source':self.script,'locale_data':{'messages':{'hello':['γειά']}}}
        self.data = {
            self.script:b'const a=1;\n',
            self.catalog:json.dumps(self.messages,ensure_ascii=False).encode(),
            'octopus-learning-games.php':b"<?php $x='js/mmogame.js';",
            'languages/test.pot':b'#: js/mmogame.js:1\nmsgid "js/mmogame.js"\nmsgstr ""\n',
            'type/test/native.js':b'const keep=1;',
        }

    def test_move_catalog_and_reference_only(self):
        moved={}
        frontend.relocate(self.data,{self.script},moved)
        self.assertNotIn(self.script,self.data)
        self.assertNotIn(self.catalog,self.data)
        self.assertEqual(self.data[self.new],b'const a=1;\n')
        self.assertEqual(moved[self.catalog],self.newcatalog)
        v=json.loads(self.data[self.newcatalog])
        self.assertEqual(v['source'],self.new)
        self.assertEqual(v['locale_data'],self.messages['locale_data'])
        self.assertIn(self.new.encode(),self.data['octopus-learning-games.php'])
        self.assertIn(b'msgid "js/mmogame.js"',self.data['languages/test.pot'])
        self.assertIn(b'#: generated/js/mmogame.js:1',self.data['languages/test.pot'])
        self.assertEqual(kind('type/test/native.js'),'wordpress')

    def test_destination_collision(self):
        self.data[self.new]=b'custom'
        with self.assertRaisesRegex(ValueError,'collision'):
            frontend.relocate(self.data,{self.script},{})

    def test_hash_collision(self):
        self.data[self.newcatalog]=b'custom'
        with self.assertRaisesRegex(ValueError,'collision'):
            frontend.relocate(self.data,{self.script},{})
