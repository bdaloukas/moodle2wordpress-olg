"""Static contracts and SQL-semantics fixture for the bounded question list.

The staged PHP test additionally exercises actual WP adapter binding and
rendering using a wpdb test double. SQLite below is only a local SQL fixture.
"""
from layout_fixture import official_has
import gettext
import json
import re
import sqlite3
import unittest

from olg.bridge_common import sha
from olg.mmogame_po import singular_po
from olg.source_sync import PORTS
from test_report_localization import TRANSLATION_CALL, PLACEHOLDER

ADMIN = "admin/includes/"


class QuestionListTests(unittest.TestCase):
    def setUp(self):
        self.root = PORTS / "files"
        self.catalog = json.loads((PORTS / "catalog.json").read_text(encoding="utf-8"))
        self.helper = (self.root / (ADMIN + "class-mmogame-admin-question-list.php")).read_text(encoding="utf-8")
        self.pages = (self.root / (ADMIN + "class-mmogame-admin-question-bank-pages-controller.php")).read_text(encoding="utf-8")
        self.tables = (self.root / (ADMIN + "class-mmogame-admin-question-bank-tables-controller.php")).read_text(encoding="utf-8")
        self.base = (self.root / (ADMIN + "class-mmogame-admin-question-bank-base-controller.php")).read_text(encoding="utf-8")
        self.repository = (self.root / (ADMIN + "class-mmogame-admin-question-bank-repository-controller.php")).read_text(encoding="utf-8")
        self.actions = (self.root / (ADMIN + "class-mmogame-admin-question-bank-actions-controller.php")).read_text(encoding="utf-8")

    def test_validation_precedes_query_and_paging_is_bounded(self):
        section = self.pages.split("public function render_questions_page()", 1)[1]
        self.assertLess(section.index("$this->assert_access()"), section.index("from_request( $_GET )"))
        self.assertLess(section.index("null === $filters"), section.index("$this->get_questions_page("))
        self.assertIn("Invalid question filters.", section)
        self.assertIn("Unable to load this question list.", section)
        self.assertIn("public const PAGE_SIZE = 50", self.helper)
        self.assertIn("public const SEARCH_LENGTH = 120", self.helper)
        self.assertIn("strlen( $value ) > 4 * self::SEARCH_LENGTH", self.helper)
        self.assertIn("! is_string( $request[ $key ] )", self.helper)
        self.assertIn("return (string) $number === $value ? $number : null", self.helper)
        self.assertLess(self.helper.index("$db->get_record_sql("), self.helper.index("$offset ="))
        self.assertLess(self.helper.index("min( $filters['question_page'], $pages )"), self.helper.index("$offset ="))
        self.assertIn("$params, $offset, self::PAGE_SIZE", self.helper)
        self.assertIn("count( $rows ) !== min( self::PAGE_SIZE, $total - $offset )", self.helper)
        self.assertNotIn("protected function get_questions(", self.repository)
        self.assertIn("MmoGame_Admin_Question_List::read_page( $this->db, $filters )", self.repository)

    def test_bound_predicates_sql_fixture(self):
        # Obtain the actual static query fragments from the implementation;
        # use SQLite only as a deterministic stand-in for relational semantics.
        category = re.search(r"\$conditions\[\] = '(q\.questioncategoryid = \?)';", self.helper)[1]
        qtype = re.search(r"\$conditions\[\] = '(q\.qtype = \?)';", self.helper)[1]
        match = re.search(r"\$match = '([^']+)';", self.helper)[1]
        numeric = re.search(r"\$match \.= '([^']+)';", self.helper)[1]
        from_sql = re.search(r"\$from = '([^']+)';", self.helper)[1].replace("{mmogame_qb_questions}", "questions")
        select = re.search(r"'(SELECT q.id, q.name, q.qtype, q.questioncategoryid, c.name AS category_name, q.timemodified)'", self.helper)[1]
        join = re.search(r"'( LEFT JOIN \{mmogame_qb_questioncategories\} c ON c.id = q.questioncategoryid)'", self.helper)[1].replace("{mmogame_qb_questioncategories}", "categories")
        self.assertIn("' ORDER BY q.id DESC'", self.helper)
        self.assertIn("'SELECT COUNT(*) AS total' . $from . $where, $params", self.helper)
        db = sqlite3.connect(":memory:")
        self.addCleanup(db.close)
        db.create_function("LOCATE", 2, lambda needle, text: text.find(needle) + 1)
        db.executescript("CREATE TABLE categories(id INTEGER PRIMARY KEY,name TEXT); INSERT INTO categories VALUES(1,'A'),(2,'B'); CREATE TABLE questions(id INTEGER PRIMARY KEY, name TEXT, questiontext TEXT, qtype TEXT, questioncategoryid INTEGER, timemodified INTEGER);")
        db.executemany("INSERT INTO questions VALUES(?,?,?,?,?,0)", [
            (i, f"Question {i}", f"Body {i}", "shortanswer" if i % 2 == 0 else "multichoice", i % 2 + 1)
            for i in range(1, 122)
        ])
        literal = "Ελλάδα & 50%_ # O'Reilly"
        db.execute("UPDATE questions SET name=? WHERE id=120", (literal,))
        db.execute("UPDATE questions SET name=?, questiontext=? WHERE id=119", ("Greek title", "Ειδική λέξη"))
        def read(predicates, params, offset=0):
            where = " WHERE " + " AND ".join(predicates) if predicates else ""
            count = db.execute("SELECT COUNT(*) AS total" + from_sql + where, params).fetchone()[0]
            rows = db.execute(select + from_sql + join + where + " ORDER BY q.id DESC LIMIT ? OFFSET ?", (*params, 50, offset)).fetchall()
            return count, [r[0] for r in rows]
        self.assertEqual(read([], [], 50), (121, list(range(71, 21, -1))))
        self.assertEqual(read([category, qtype, f"({match})"], [1, "shortanswer", literal, literal]), (1, [120]))
        self.assertEqual(read([f"({match})"], ["%_", "%_"]), (1, [120]))
        self.assertEqual(read([f"({match})"], ["Ειδική λέξη", "Ειδική λέξη"]), (1, [119]))
        self.assertEqual(read([f"({match}{numeric})"], ["119", "119", 119]), (1, [119]))
        self.assertEqual(read([f"({match})"], ["' OR 1=1 --", "' OR 1=1 --"]), (0, []))

    def test_context_and_existing_authorization(self):
        self.assertIn("http_build_query( $args, '', '&', PHP_QUERY_RFC3986 )", self.base)
        self.assertIn("array( 'page' => self::PAGE_QUESTIONS ) + $extra", self.base)
        self.assertIn("MmoGame_Admin_Question_List::from_request( $post )", self.base)
        self.assertIn("wp_safe_redirect( $url )", self.base)
        self.assertIn("esc_attr( (string) $value )", self.base)
        section = self.pages.split("public function render_questions_page()", 1)[1]
        self.assertIn("$this->render_question_list_context( $filters )", section)
        self.assertIn("$this->question_list_url( $filters )", section)
        self.assertIn("$this->render_questions_table( $question_page['rows'], $filters, $question_page['quality'] )", section)
        self.assertIn("$this->question_list_url( $filters, array( 'edit' => (int) $question->id ) )", self.tables)
        self.assertIn("$this->render_question_list_context( $filters )", self.tables)
        self.assertIn("aria-label", self.tables.split("function render_question_list_navigation", 1)[1])
        for method, nonce in (("save_question_from_request", "mmogame_save_question"),
                              ("delete_question_from_request", "mmogame_delete_question")):
            body = self.actions.split("function " + method + "()", 1)[1]
            self.assertLess(body.index("$this->assert_access()"), body.index("check_admin_referer( '" + nonce))
            self.assertLess(body.index("check_admin_referer("), body.index("$this->redirect_with_notice"))
        # Old links remain localized, but the new editor redirects only using
        # its fixed error catalogue and the stable notice map.
        for value in ("Failed to update question.", "Failed to insert question.", "Failed to delete answers.",
                      "Failed to delete question.", "Failed to delete old answers.", "Failed to insert answer."):
            self.assertIn(f"__( '{value}', 'octopus-learning-games' )", self.base)
        self.assertIn("MmoGame_Admin_Question_Editor::error_message( $e->getMessage() )", self.actions)

    def test_question_screen_greek_po_mo_and_pot(self):
        keys = {"Questions", "You are not allowed to access this page.",
                "A database error occurred. Please try again or check the WordPress debug log.",
                "The requested operation failed."}
        for code in (self.helper, self.pages.split("public function render_questions_page()", 1)[1],
                     self.tables.split("protected function render_question_list_navigation(", 1)[1],
                     self.actions.split("public function save_question_from_request()", 1)[1],
                     (self.root / (ADMIN + "class-mmogame-admin-question-editor.php")).read_text(encoding="utf-8")):
            keys.update(m.group(1).replace("\\'", "'") for m in TRANSLATION_CALL.finditer(code))
        po = singular_po((self.root / "languages/octopus-learning-games-el.po").read_text(encoding="utf-8"))
        pot = singular_po((self.root / "languages/octopus-learning-games.pot").read_text(encoding="utf-8"))
        with (self.root / "languages/octopus-learning-games-el.mo").open("rb") as f:
            mo = gettext.GNUTranslations(f)
        self.assertGreaterEqual(len(keys), 64)
        for key in keys:
            with self.subTest(key=key):
                self.assertIn(key, pot)
                self.assertRegex(po[key], r"[Α-Ωα-ωάέήίόύώ]")
                self.assertEqual(mo.gettext(key), po[key])
                self.assertCountEqual(PLACEHOLDER.findall(key), PLACEHOLDER.findall(po[key]))

    def test_release_and_reviewed_catalogue(self):
        rel = ADMIN + "class-mmogame-admin-question-list.php"
        self.assertEqual(self.catalog["wordpress_version"], "1.12.2")
        self.assertFalse(official_has(rel))
        self.assertEqual(sha((self.root / rel).read_bytes()), self.catalog["files"][rel]["sha256"])
        name = "tests/question-list.test.php"
        self.assertEqual(sha((PORTS / name).read_bytes()), self.catalog["tests"][name])
        self.assertIn("classes/local/database/class-mmogame-database-wordpress.php", self.catalog["guards"])
        self.assertIn("define( 'MMOGAME_DB_VERSION', '1.0.23' );", (self.root / "octopus-learning-games.php").read_text(encoding="utf-8"))
