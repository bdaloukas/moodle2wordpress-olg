"""Static contracts for the manual editor; runtime mock is packaged separately."""
from layout_fixture import official_has
import gettext
import json
import re
import unittest
from olg.bridge_common import sha
from olg.mmogame_po import singular_po
from olg.source_sync import PORTS
from test_report_localization import TRANSLATION_CALL

ADMIN = "admin/includes/"

class EditorTests(unittest.TestCase):
    def setUp(self):
        self.root = PORTS / "files"
        self.form = (self.root / (ADMIN + "class-mmogame-admin-question-editor.php")).read_text(encoding="utf-8")
        self.store = (self.root / (ADMIN + "class-mmogame-admin-question-editor-store.php")).read_text(encoding="utf-8")
        self.pages = (self.root / (ADMIN + "class-mmogame-admin-question-bank-pages-controller.php")).read_text(encoding="utf-8").split("public function render_questions_page()",1)[1]
        self.actions = (self.root / (ADMIN + "class-mmogame-admin-question-bank-actions-controller.php")).read_text(encoding="utf-8").split("public function save_question_from_request()",1)[1]
        self.base = (self.root / (ADMIN + "class-mmogame-admin-question-bank-base-controller.php")).read_text(encoding="utf-8")
        self.tables = (self.root / (ADMIN + "class-mmogame-admin-question-bank-tables-controller.php")).read_text(encoding="utf-8")

    def test_strict_form_and_full_snapshot(self):
        self.assertIn("! is_string( $input[$key] )", self.form)
        self.assertIn("(string) (int) $value !== $value", self.form)
        self.assertIn("array_keys( $post['answers'] ) !== range( 0, $count - 1 )", self.form)
        self.assertIn("count( $row ) !== 4", self.form)
        self.assertIn("count( $seen ) !== count( $old_rows )", self.form)
        self.assertIn("hash_equals( self::revision( $old, $previous ), $form['token'] )", self.form)
        self.assertIn("ksort( $rows, SORT_NUMERIC )", self.form)
        self.assertIn("! is_finite( (float) $fraction )", self.form)
        self.assertIn("self::MAX_ROWS",self.form)
        self.assertNotIn("replace_answers(", self.actions)

    def test_transaction_engine_and_reference_guards(self):
        self.assertLess(self.store.index("$this->check_engines()"), self.store.index("'START TRANSACTION'"))
        self.assertIn("information_schema.TABLES", self.store)
        self.assertIn("'innodb' !==", self.store)
        self.assertIn("'ROLLBACK'", self.store)
        self.assertLess(self.store.index("'COMMIT'"), self.store.index("wp_cache_delete("))
        self.assertIn("SELECT id FROM %i WHERE queryid=%d LIMIT 1", self.store)
        for t in ("mmogame_quiz_attempts","mmogame_aa_stats","mmogame_as_heuristic","mmogame_as_irt",
                  "mmogame_hangman_attempts","mmogame_anagram_attempts","mmogame_anagram_shared_words","mmogame_learning_events"):
            self.assertIn(t, self.store)
        update = self.store.split("public function save(",1)[1].split("public function remove(",1)[0]
        self.assertLess(update.index("$this->check_history( $id )"), update.index("$this->update( self::QUESTIONS"))
        self.assertIn("array( 'id'=>$answerid, 'questionid'=>$id )",update)
        self.assertIn("'result'=>'unchanged'", update)
        self.assertIn("'copy' === $form['operation']",update)
        self.assertIn("max( $now, $prior + 1 )",update)
        delete = self.store.split("public function remove(",1)[1]
        self.assertLess(delete.index("$this->check_history"),delete.index("$this->delete"))
        self.assertIn("(int) $snapshot['question']->timemodified !== $modified", delete)

    def test_wiring_and_truncation_guard(self):
        self.assertIn("->snapshot( $editing_id )", self.pages)
        self.assertIn("MmoGame_Admin_Question_Editor::revision", self.pages)
        self.assertIn('name="answers[<?php echo esc_attr( (string) $i ); ?>][id]"', self.pages)
        self.assertIn('name="question_revision"', self.pages)
        self.assertLess(self.pages.index('name="question_rows"'), self.pages.index('name="answers['))
        self.assertLess(self.pages.index('][feedback]'), self.pages.index('name="question_complete"'))
        self.assertIn('name="question_operation" value="copy"', self.pages)
        self.assertIn('name="question_operation" value="save"', self.pages)
        self.assertIn('name="question_modified"', self.tables)
        self.assertIn("MmoGame_Admin_Question_Editor::parse( $_POST )", self.actions)
        self.assertIn("->save( $form )", self.actions)
        self.assertIn("->remove( $id, $modified )", self.actions)
        self.assertLess(self.actions.index("check_admin_referer"),self.actions.index("::parse("))
        self.assertIn("MmoGame_Admin_Question_Editor::error_message",self.actions)

    def test_greek_and_staged_contract(self):
        keys = set(m[1] for code in (self.form,self.pages,self.actions) for m in TRANSLATION_CALL.finditer(code))
        po = singular_po((self.root / "languages/octopus-learning-games-el.po").read_text(encoding="utf-8"))
        pot = singular_po((self.root / "languages/octopus-learning-games.pot").read_text(encoding="utf-8"))
        with (self.root / "languages/octopus-learning-games-el.mo").open("rb") as f:
            mo = gettext.GNUTranslations(f)
        for key in keys:
            with self.subTest(key=key):
                self.assertIn(key,pot)
                self.assertRegex(po[key],r"[Α-Ωα-ωάέήίόύώ]")
                self.assertEqual(mo.gettext(key),po[key])
        catalog = json.loads((PORTS / "catalog.json").read_text(encoding="utf-8"))
        self.assertEqual(catalog["wordpress_version"],"1.11.1")
        for suffix in ("editor.php","editor-store.php"):
            rel=ADMIN + "class-mmogame-admin-question-" + suffix
            self.assertEqual(catalog["files"][rel]["sha256"],sha((self.root/rel).read_bytes()))
            self.assertFalse(official_has(rel))
        rel="tests/question-editor.test.php"
        self.assertEqual(catalog["tests"][rel],sha((PORTS/rel).read_bytes()))
        self.assertIn("define( 'MMOGAME_DB_VERSION', '1.0.23' );",(self.root/"octopus-learning-games.php").read_text(encoding="utf-8"))
