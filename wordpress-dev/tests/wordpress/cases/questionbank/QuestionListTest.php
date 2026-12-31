<?php
/** Native database integration of bounded question search and advisory quality checks. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once dirname( __DIR__ ) . '/wordgames/WordgameTestCase.php';
require_once MMOGAME_DIR . 'admin/includes/class-mmogame-admin-question-list.php';

final class OLG_QuestionListTest extends OLG_WordgameTestCase {
    private function category(): int {
        return $this->insert_fixture( 'mmogame_qb_questioncategories', array(
            'name' => 'OLG list ' . bin2hex( random_bytes( 6 ) ), 'parent' => 0,
        ) );
    }

    private function question( int $category, string $name, string $text, string $type = 'multichoice', string $feedback = '' ): int {
        return $this->insert_fixture( 'mmogame_qb_questions', array(
            'name' => $name, 'questiontext' => $text, 'generalfeedback' => $feedback,
            'qtype' => $type, 'questioncategoryid' => $category, 'timecreated' => time(), 'timemodified' => time(),
        ) );
    }

    private function option( int $question, string $text, float $fraction, string $feedback ): int {
        return $this->insert_fixture( 'mmogame_qb_questions_answers', array(
            'questionid' => $question, 'answertext' => $text, 'fraction' => $fraction, 'feedback' => $feedback,
        ) );
    }

    private function page( int $category, array $raw = array() ): array {
        // Form data arrives escaped by WordPress. Exercise the real parser
        // and database adapter, and always scope to an isolated category.
        $filters = MmoGame_Admin_Question_List::from_request(
            wp_slash( array( 'category_id' => (string) $category ) + $raw ) );
        $this->assertIsArray( $filters );
        return MmoGame_Admin_Question_List::read_page( new MmoGame_Database_WordPress(), $filters );
    }

    private function ids( array $rows ): array {
        return array_map( static fn( $row ) => (int) $row->id, array_values( $rows ) );
    }

    public function test_bounded_pages_are_disjoint_and_clamp_after_deletion(): void {
        $category = $this->category();
        $other = $this->category();
        $ids = array();
        for ( $i = 1; $i <= 51; ++$i ) {
            $ids[] = $this->question( $category, 'Ερώτηση ' . $i, 'Κείμενο' );
        }
        $this->question( $other, 'Not in this category', 'Excluded' );
        $p1 = $this->page( $category );
        $this->assertSame( 51, $p1['total'] );
        $this->assertSame( 2, $p1['pages'] );
        $this->assertSame( 1, $p1['first'] );
        $this->assertSame( 50, $p1['last'] );
        $this->assertSame( array_slice( array_reverse( $ids ), 0, 50 ), $this->ids( $p1['rows'] ) );
        $p2 = $this->page( $category, array( 'question_page' => (string) PHP_INT_MAX, 'question_audit' => '1' ) );
        $this->assertSame( 2, $p2['filters']['question_page'] );
        $this->assertSame( 51, $p2['first'] );
        $this->assertSame( 51, $p2['last'] );
        $this->assertSame( array( $ids[0] ), $this->ids( $p2['rows'] ) );
        $this->assertFalse( $p2['quality_error'] );
        $this->assertSame( array( $ids[0] ), array_keys( $p2['quality'] ) );
        $this->assertSame( 0, $p2['quality'][$ids[0]]['answers'] );
        $this->assertEmpty( array_intersect( $this->ids( $p1['rows'] ), $this->ids( $p2['rows'] ) ) );

        $db = new MmoGame_Database_WordPress();
        $this->assertTrue( $db->delete_records_select( 'mmogame_qb_questions', 'id = ?', array( $ids[0] ) ) );
        $p3 = $this->page( $category, array( 'question_page' => '2' ) );
        $this->assertSame( 50, $p3['total'] );
        $this->assertSame( 1, $p3['filters']['question_page'] );
        $this->assertSame( $this->ids( $p1['rows'] ), $this->ids( $p3['rows'] ) );
        $this->assertNull( $p3['quality'] );
    }

    public function test_literal_unicode_search_type_and_category_filters(): void {
        $category = $this->category();
        $other = $this->category();
        $literal = "Ελλάδα & 50%_ O'Reilly";
        $a = $this->question( $category, $literal, 'Άλλο κείμενο', 'shortanswer' );
        $b = $this->question( $category, 'Body match', $literal, 'multichoice' );
        $this->question( $category, 'Ελλάδα & 50XX O\'Reilly', 'Wildcard decoy', 'shortanswer' );
        $this->question( $other, $literal, 'Other category', 'shortanswer' );

        $match = $this->page( $category, array( 'question_search' => $literal ) );
        $this->assertSame( 2, $match['total'] );
        $this->assertSame( array( $b, $a ), $this->ids( $match['rows'] ) );
        $needle = array( 'question_search' => '%_', 'question_type' => 'shortanswer' );
        $this->assertSame( array( $a ), $this->ids( $this->page( $category, $needle )['rows'] ) );
        $this->assertSame( $literal, $match['filters']['question_search'] );

        // Use an entirely alphabetic fixture for the numeric ID case. The
        // literal test above contains "50", which could also match an ID.
        $numericcat = $this->category();
        $numericid = $this->question( $numericcat, 'Άσκηση', 'Μόνο γράμματα' );
        $this->question( $numericcat, 'Άλλη άσκηση', 'Άλλο κείμενο' );
        $numeric = $this->page( $numericcat, array( 'question_search' => (string) $numericid ) );
        $this->assertSame( array( $numericid ), $this->ids( $numeric['rows'] ) );
        $none = $this->page( $category, array( 'question_search' => "' OR 1=1 --", 'question_page' => '9' ) );
        $this->assertSame( 0, $none['total'] );
        $this->assertSame( 1, $none['filters']['question_page'] );
        $this->assertSame( 0, $none['first'] );
        $this->assertSame( 0, $none['last'] );
        $this->assertSame( array(), $none['rows'] );
    }

    public function test_real_question_audit_separates_scoring_and_feedback_issues(): void {
        $category = $this->category();
        $good = $this->question( $category, 'Addition', '2 + 2', 'multichoice', 'Add the two numbers.' );
        $this->option( $good, '4', 1.0, 'Correct' );
        $this->option( $good, '3', 0.0, 'Try again' );
        $partial = $this->question( $category, 'Partial', 'Pick an answer' );
        $this->option( $partial, 'A', 0.5, 'Partial' );
        $this->option( $partial, 'B', 0.25, '' );
        $this->option( $partial, '', 0.0, '' );
        $empty = $this->question( $category, 'Empty', 'No answers yet' );
        $other = $this->question( $this->category(), 'Unrelated', 'Outside the audit' );

        $page = $this->page( $category, array( 'question_audit' => '1' ) );
        $this->assertFalse( $page['quality_error'] );
        $this->assertCount( 3, $page['quality'] );
        $this->assertArrayNotHasKey( $other, $page['quality'] );
        $g = $page['quality'][$good];
        $this->assertSame( 2, $g['answers'] );
        $this->assertSame( 1, $g['fullcredit'] );
        $this->assertSame( 1, $g['nonpositive'] );
        $this->assertSame( array(), $g['warnings'] );
        $this->assertSame( array(), $g['missing_feedback'] );
        $p = $page['quality'][$partial];
        $this->assertSame( 3, $p['answers'] );
        $this->assertSame( 2, $p['nonempty'] );
        $this->assertSame( array( 'blank_answers', 'no_full_credit', 'no_nonpositive_choice' ), $p['warnings'] );
        $this->assertSame( array( 'no_general_feedback', 'missing_specific_feedback' ), $p['missing_feedback'] );
        $e = $page['quality'][$empty];
        $this->assertSame( 0, $e['answers'] );
        $this->assertSame( array( 'no_answers', 'too_few_choices' ), $e['warnings'] );
        $this->assertSame( array( 'no_general_feedback' ), $e['missing_feedback'] );
        // The dashboard is advisory; the list must not mutate questions.
        $again = $this->page( $category );
        $this->assertSame( $this->ids( $page['rows'] ), $this->ids( $again['rows'] ) );
        $this->assertSame( 3, ( new MmoGame_Database_WordPress() )->count_records_select(
            'mmogame_qb_questions_answers', 'questionid = ?', array( $partial ) ) );
        $this->assertNull( $again['quality'] );
    }

    public function test_invalid_request_shapes_are_rejected_without_broadening_the_search(): void {
        foreach ( array(
            array( 'category_id' => array( '1' ) ),
            array( 'category_id' => '-1' ),
            array( 'question_page' => '0' ),
            array( 'question_page' => '01' ),
            array( 'question_page' => '9999999999999999999999999999' ),
            array( 'question_type' => 'essay' ),
            array( 'question_audit' => '2' ),
            array( 'question_search' => array( 'test' ) ),
            array( 'question_search' => str_repeat( 'α', 121 ) ),
            array( 'question_search' => "bad\x00input" ),
        ) as $bad ) {
            $this->assertNull( MmoGame_Admin_Question_List::from_request( wp_slash( $bad ) ) );
        }
        $accepted = MmoGame_Admin_Question_List::from_request( wp_slash( array( 'question_search' => str_repeat( 'α', 120 ) ) ) );
        $this->assertSame( str_repeat( 'α', 120 ), $accepted['question_search'] );
    }
}
