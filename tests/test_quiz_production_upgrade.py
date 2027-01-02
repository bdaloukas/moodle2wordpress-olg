"""Normal sync must not silently overwrite the WordPress-owned security adapter."""
import json
from pathlib import Path
import tempfile
import unittest
from layout_fixture import make_layout, write
from olg.source_sync import Sync, PORTS

class QuizProductionUpgrade(unittest.TestCase):
    def test_old_native_or_missing_security_blocks_sync(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp)
            source,target,output,ports=[root/p for p in ('source','target','out','ports')]
            catalog=make_layout(source,target,ports)
            catalog['wordpress_version']='1.11.1'
            (ports/'catalog.json').write_text(json.dumps(catalog),encoding='utf-8')
            def sync(): return Sync(source,target,output,'php','node',ports=ports).build()
            self.assertTrue(any('Merge the reviewed 1.11.0 native files' in b for b in sync().blockers))
            for rel in ('type/quiz/db/install-rate.php','type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-security.php'):
                write(target,rel,(PORTS/'files'/rel).read_bytes())
            self.assertFalse(sync().blockers)
            main=target/'octopus-learning-games.php'
            main.write_bytes(main.read_bytes().replace(b'Version: 1.12.2',b'Version: 1.10.5',1))
            self.assertTrue(any('Merge the reviewed 1.11.0 native files' in b for b in sync().blockers))
