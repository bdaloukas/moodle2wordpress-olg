"""Contract checks for the opt-in event store, scoped history and adapter wiring."""
import json
import re
import unittest
from olg.source_sync import PORTS
from olg.bridge_common import sha


class LearningEventsTests(unittest.TestCase):
    def setUp(self):
        self.root = PORTS / "files"

    def test_additive_schema(self):
        schema = (self.root / "db/install-learning-events.php").read_text(encoding="utf-8")
        self.assertIn("ENGINE=InnoDB", schema)
        self.assertIn("UNIQUE KEY eventonce (mmogameid,numgame,source_type,memberid,revision,event_index)", schema)
        self.assertIn("mmogame_learning_events_enabled','0'", schema)
        self.assertIn("==='1.0.21'", schema)
        self.assertLess(schema.index("if (mmogame_verify_learning_events_schema())"), schema.index("update_option('mmogame_db_version','1.0.22')"))
        for path in ["db/install.php", "octopus-learning-games.php"]:
            self.assertIn("mmogame_install_tables_learning_events()", (self.root / path).read_text(encoding="utf-8"))
            self.assertIn("mmogame_verify_learning_events_schema()", (self.root / path).read_text(encoding="utf-8"))
        self.assertIn("'mmogame_learning_events'", (self.root / "uninstall.php").read_text(encoding="utf-8"))

    def test_service_and_privacy_wiring(self):
        for kind in ["crossword", "snakes", "syllable", "wordsearch", "pwn", "anagram"]:
            stem = kind if kind != "anagram" else "anagram-shared"
            with self.subTest(kind=kind):
                paths = self.root / f"type/{kind}/classes"
                service = (paths / f"class-mmogame-{stem}-service.php").read_text(encoding="utf-8")
                store = (paths / f"class-mmogame-{stem}-store.php").read_text(encoding="utf-8")
                self.assertIn("->learning_event(", service)
                self.assertIn("->transactional(", service)
                self.assertIn("->erase_event_rows(", store)
        store = (self.root / "classes/local/wordgame/class-mmogame-wordgame-store.php").read_text(encoding="utf-8")
        insert = store.split("$this->insert('_learning_events',[", 1)[1].split("]);", 1)[0]
        self.assertIn("'iscorrect'=>", insert)
        self.assertNotRegex(insert, r"attemptkey|sessionkey|roundkey|guid|device|nickname|useranswer")
        self.assertIn("erase_learning_history", (self.root / "classes/local/class-mmogame.php").read_text(encoding="utf-8"))

    def test_permission_and_catalog(self):
        admin = (self.root / "admin/mmogame-admin-grades.php").read_text(encoding="utf-8").split("function mmogame_set_learning_events_from_request()", 1)[1]
        self.assertLess(admin.index("current_user_can"), admin.index("check_admin_referer"))
        self.assertLess(admin.index("check_admin_referer"), admin.index("update_option"))
        c = json.loads((PORTS / "catalog.json").read_text(encoding="utf-8"))
        for test in ["learning-events.test.php", "learning-event-capture.php"]:
            p = "tests/" + test
            self.assertEqual(c["tests"][p], sha((PORTS / p).read_bytes()))
