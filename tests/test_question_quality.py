"""Static contracts and SQL semantics for read-only question-quality audit."""
from layout_fixture import official_has
import gettext
import json
import re
import sqlite3
import unittest
from olg.source_sync import PORTS
from olg.bridge_common import sha
from olg.mmogame_po import singular_po
from test_report_localization import TRANSLATION_CALL, PLACEHOLDER

ADMIN = "admin/includes/"
QUALITY = ADMIN + "class-mmogame-admin-question-quality.php"

class QualityTests(unittest.TestCase):
    def setUp(self):
        self.root = PORTS / "files"
        self.code = (self.root / QUALITY).read_text(encoding="utf-8")
        self.list = (self.root / (ADMIN + "class-mmogame-admin-question-list.php")).read_text(encoding="utf-8")
        self.pages = (self.root / (ADMIN + "class-mmogame-admin-question-bank-pages-controller.php")).read_text(encoding="utf-8")
        self.tables = (self.root / (ADMIN + "class-mmogame-admin-question-bank-tables-controller.php")).read_text(encoding="utf-8")

    def test_only_opt_in_page_ids_and_no_writes(self):
        self.assertIn("'question_audit' => 0", self.list)
        self.assertIn("'question_audit' === $key && $value > 1", self.list)
        self.assertIn("if ( 1 === $filters['question_audit'] )", self.list)
        self.assertIn("MmoGame_Admin_Question_Quality::read( $db, $rows )", self.list)
        self.assertIn("MmoGame_Admin_Question_List::PAGE_SIZE", self.code)
        self.assertIn("array_fill( 0, count( $ids ), '?' )", self.code)
        self.assertIn("$db->get_records_sql( $sql, array_keys( $ids ) )", self.code)
        self.assertNotRegex(self.code, r"->(?:insert|update|delete|execute|query)")
        self.assertIn("count( $rows ) !== count( $ids )", self.code)
        self.assertIn("$quality_error = true", self.list)
        self.assertIn("if ( $question_page['quality_error'] )", self.pages)
        self.assertIn('name="question_audit" value="1"', self.pages)
        self.assertIn("null !== $quality", self.tables)
        self.assertIn("No data", self.tables.replace("no data", "No data"))

    def test_sql_fixture_including_zero_answers_partial_negative_and_blank(self):
        # The actual MySQL query is evaluated in a SQLite stand-in, not MySQL.
        prefix = self.code.split("$sql = '", 1)[1].split("' . $placeholders", 1)[0]
        sql = prefix.replace("{mmogame_qb_questions}", "qbank").replace("{mmogame_qb_questions_answers}", "answers")
        sql += "?, ?, ?, ?) GROUP BY q.id"
        d = sqlite3.connect(":memory:")
        self.addCleanup(d.close)
        d.create_function("CHAR_LENGTH", 1, lambda x: None if x is None else len(x))
        d.executescript("""
        CREATE TABLE qbank(id INTEGER PRIMARY KEY,questiontext TEXT,generalfeedback TEXT);
        CREATE TABLE answers(id INTEGER PRIMARY KEY,questionid INTEGER,answertext TEXT,fraction REAL,feedback TEXT);
        INSERT INTO qbank VALUES(1,'Question','Feedback'),(2,'Question',NULL),
           (3,' ',''),(4,'Κείμενο','Ανατροφοδότηση'),(5,'Unselected','Feedback');
        INSERT INTO answers VALUES(1,1,'Yes',1,'Correct'),(2,1,'No',0,'Wrong'),
           (3,1,'Maybe',-0.25,'Wrong'),(4,3,' ',1,'Ignored'),
           (5,3,'A',0.5,''),(6,3,'B',1.2,NULL),
           (7,4,'Λέξη',1,'Σωστό'),(8,5,'Outside',1,NULL);
        """)
        result = {r[0]:r[1:] for r in d.execute(sql, (1,2,3,4))}
        self.assertEqual(result, {
            1:(3,3,1,1,2,0,0,1,1),
            2:(0,0,0,0,0,0,0,0,1),
            3:(3,2,2,0,0,1,2,0,0),
            4:(1,1,1,1,0,0,0,1,1)
        })

    def test_greek_catalogue_and_hash(self):
        keys = set(m.group(1).replace("\\'", "'") for source in (self.code,
            self.pages[self.pages.index('name="question_audit"'):],
            self.tables.split("protected function render_question_quality_summary",1)[1])
            for m in TRANSLATION_CALL.finditer(source))
        po = singular_po((self.root / "languages/octopus-learning-games-el.po").read_text(encoding="utf-8"))
        pot = singular_po((self.root / "languages/octopus-learning-games.pot").read_text(encoding="utf-8"))
        with (self.root / "languages/octopus-learning-games-el.mo").open("rb") as f:
            mo = gettext.GNUTranslations(f)
        for key in keys:
            with self.subTest(key=key):
                self.assertIn(key, pot)
                self.assertRegex(po[key], r"[Α-Ωα-ωάέήίόύώ]")
                self.assertEqual(mo.gettext(key), po[key])
                self.assertCountEqual(PLACEHOLDER.findall(key), PLACEHOLDER.findall(po[key]))
        catalog = json.loads((PORTS / "catalog.json").read_text(encoding="utf-8"))
        self.assertEqual(catalog["files"][QUALITY]["sha256"], sha((self.root / QUALITY).read_bytes()))
        self.assertFalse(official_has(QUALITY))
        self.assertEqual(catalog["wordpress_version"], "1.11.0")
