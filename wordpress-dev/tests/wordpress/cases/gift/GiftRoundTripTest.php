<?php
/** Native GIFT import/export regression tests with real WordPress SQL. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once MMOGAME_DIR . 'admin/class-mmogame-gift-importer.php';
require_once MMOGAME_DIR . 'admin/class-mmogame-gift-exporter.php';

final class OLG_GiftRoundTripTest extends WP_UnitTestCase {
    private MmoGame_Database_WordPress $db;
    private MmoGame_Gift_Importer $importer;
    private MmoGame_Gift_Exporter $exporter;

    public function set_up(): void {
        parent::set_up();
        $this->db = new MmoGame_Database_WordPress();
        $this->importer = new MmoGame_Gift_Importer();
        $this->exporter = new MmoGame_Gift_Exporter();
    }

    private function olg_category( string $name, int $parent = 0 ): int {
        $id = $this->db->insert_record( 'mmogame_qb_questioncategories', array( 'name' => $name, 'parent' => $parent ) );
        $this->assertIsInt( $id );
        $this->assertGreaterThan( 0, $id );
        return $id;
    }

    private function olg_find_category( string $name, int $parent ): int {
        $record = $this->db->get_record_select( 'mmogame_qb_questioncategories', 'name = ? AND parent = ?', array( $name, $parent ) );
        $this->assertInstanceOf( stdClass::class, $record, $name );
        return (int) $record->id;
    }

    private function olg_import( string $gift, int $parent ): array {
        // Use the same validation, parser and real storage as the upload
        // handler; only the HTTP upload step is omitted.
        $validate = new ReflectionMethod( $this->importer, 'validate_uploaded_gift_contents' );
        $contents = $validate->invoke( $this->importer, $gift );
        $method = new ReflectionMethod( $this->importer, 'import_gift' );
        return $method->invoke( $this->importer, $contents, $parent );
    }

    private function olg_export( int $parent ): string {
        return ( new ReflectionMethod( $this->exporter, 'export_gift' ) )->invoke( $this->exporter, $parent );
    }

    private function olg_question( int $category, string $name ): stdClass {
        $row = $this->db->get_record_select( 'mmogame_qb_questions',
            'questioncategoryid = ? AND name = ?', array( $category, $name ) );
        $this->assertInstanceOf( stdClass::class, $row, $name );
        return $row;
    }

    private function olg_answers( stdClass $question ): array {
        $rows = $this->db->get_records_select( 'mmogame_qb_questions_answers',
            'questionid = ?', array( (int) $question->id ), 'id ASC' );
        $out = array();
        foreach ( $rows as $row ) {
            $out[] = array( 'text' => (string) $row->answertext,
                'fraction' => (float) $row->fraction, 'feedback' => (string) $row->feedback );
        }
        return $out;
    }

    private function olg_question_snapshot( int $category, string $name ): array {
        $question = $this->olg_question( $category, $name );
        return array( 'name' => $question->name, 'type' => $question->qtype,
            'text' => $question->questiontext, 'generalfeedback' => $question->generalfeedback,
            'answers' => $this->olg_answers( $question ) );
    }

    private function olg_counts(): array {
        $ret = array();
        foreach ( array( 'mmogame_qb_questioncategories', 'mmogame_qb_questions', 'mmogame_qb_questions_answers' ) as $table ) {
            $ret[$table] = $this->db->count_records_select( $table, '', null );
        }
        return $ret;
    }

    private function olg_expect_rejected( string $gift, int $base, string $message ): void {
        $before = $this->olg_counts();
        $error = null;
        try {
            $this->olg_import( $gift, $base );
        } catch ( RuntimeException $e ) {
            $error = $e;
        }
        $this->assertInstanceOf( RuntimeException::class, $error, 'Invalid GIFT input was accepted.' );
        $this->assertStringContainsString( $message, $error->getMessage() );
        $this->assertSame( $before, $this->olg_counts(), 'Validation errors must occur before inserting categories/questions/answers.' );
    }

    public function test_bom_crlf_comments_and_multiline_named_shortanswer(): void {
        $root = $this->olg_category( 'OLG multiline' );
        $gift = "\xEF\xBB\xBF" . str_replace( "\n", "\r\n", <<<'GIFT'
// exported question with opening brace on a separate line
::Πρωτεύουσα::Ποια είναι η πρωτεύουσα
της Ελλάδας;
{
// A comment contains } and #### but must not close the block.
=Αθήνα#Σωστά
=%100%Athens#English spelling
####Η Αθήνα είναι η πρωτεύουσα.
}
GIFT
        );
        $stats = $this->olg_import( $gift, $root );
        $this->assertSame( 1, $stats['questions_inserted'] );
        $this->assertSame( 2, $stats['answers_inserted'] );
        $q = $this->olg_question( $root, 'Πρωτεύουσα' );
        $this->assertSame( 'shortanswer', $q->qtype );
        $this->assertSame( "Ποια είναι η πρωτεύουσα\nτης Ελλάδας;", $q->questiontext );
        $this->assertSame( 'Η Αθήνα είναι η πρωτεύουσα.', $q->generalfeedback );
        $this->assertSame( array(
            array( 'text' => 'Αθήνα', 'fraction' => 1.0, 'feedback' => 'Σωστά' ),
            array( 'text' => 'Athens', 'fraction' => 1.0, 'feedback' => 'English spelling' ),
        ), $this->olg_answers( $q ) );
    }

    public function test_general_feedback_is_distinct_from_each_answer_and_escapes(): void {
        $root = $this->olg_category( 'OLG feedback' );
        $copy = $this->olg_category( 'OLG feedback copy' );
        $gift = <<<'GIFT'
::Σύμβολα::Which? {=A\#B#Correct \#1 ~C#0 ####General = and ~ with escaped \#\#\#\#.}
GIFT;
        $stats = $this->olg_import( $gift, $root );
        $this->assertSame( 2, $stats['answers_inserted'] );
        $q = $this->olg_question( $root, 'Σύμβολα' );
        $this->assertSame( 'multichoice', $q->qtype );
        $this->assertSame( 'General = and ~ with escaped ####.', $q->generalfeedback );
        $this->assertSame( array(
            array( 'text' => 'A#B', 'fraction' => 1.0, 'feedback' => 'Correct #1' ),
            array( 'text' => 'C', 'fraction' => 0.0, 'feedback' => '0' ),
        ), $this->olg_answers( $q ) );
        $export = $this->olg_export( $root );
        $this->assertStringContainsString( '~C#0', $export );
        $this->assertStringContainsString( '####General', $export );
        $this->olg_import( $export, $copy );
        $this->assertSame( $this->olg_question_snapshot( $root, 'Σύμβολα' ),
            $this->olg_question_snapshot( $copy, 'Σύμβολα' ) );
    }

    public function test_weighted_choices_and_all_correct_multichoice_keep_their_types(): void {
        $root = $this->olg_category( 'OLG fractions' );
        $copy = $this->olg_category( 'OLG fractions copy' );
        $gift = <<<'GIFT'
::Weighted::Select {=A ~%33.33333%B ~%-25%C ~D}
::All correct::Select {~%100%A ~%100%B}
::Alternatives::Answer {=A =B}
GIFT;
        $this->assertSame( 3, $this->olg_import( $gift, $root )['questions_inserted'] );
        $q = $this->olg_question( $root, 'Weighted' );
        $this->assertSame( 'multichoice', $q->qtype );
        $fractions = array_column( $this->olg_answers( $q ), 'fraction' );
        $this->assertSame( 1.0, $fractions[0] );
        $this->assertEqualsWithDelta( 0.3333333, $fractions[1], 0.000001 );
        $this->assertSame( -0.25, $fractions[2] );
        $this->assertSame( 0.0, $fractions[3] );
        $this->olg_import( $this->olg_export( $root ), $copy );
        $this->assertSame( 'multichoice', $this->olg_question( $copy, 'All correct' )->qtype );
        $this->assertSame( 'shortanswer', $this->olg_question( $copy, 'Alternatives' )->qtype );
        foreach ( array( 'All correct', 'Alternatives', 'Weighted' ) as $name ) {
            $first = $this->olg_question_snapshot( $root, $name );
            $second = $this->olg_question_snapshot( $copy, $name );
            $this->assertEquals( $first, $second );
        }
    }

    public function test_reserved_characters_in_question_answer_and_feedback_survive_roundtrip(): void {
        $root = $this->olg_category( 'OLG reserved' );
        $copy = $this->olg_category( 'OLG reserved copy' );
        $gift = <<<'GIFT'
::Name\: A\:\: B::Text \{x\} and \~ with slash \\ and\nnext line {=A\=B\#C#Try \~ again\nThen \{ok\} ~No#Wrong ####General \#123 and \\}
GIFT;
        $this->olg_import( $gift, $root );
        $name = 'Name: A:: B';
        $original = $this->olg_question_snapshot( $root, $name );
        $this->assertSame( "Text {x} and ~ with slash \\ and\nnext line", $original['text'] );
        $this->assertSame( "A=B#C", $original['answers'][0]['text'] );
        $this->assertSame( "Try ~ again\nThen {ok}", $original['answers'][0]['feedback'] );
        $this->assertSame( 'General #123 and \\', $original['generalfeedback'] );
        $this->olg_import( $this->olg_export( $root ), $copy );
        $this->assertSame( $original, $this->olg_question_snapshot( $copy, $name ) );
    }

    public function test_escaped_category_slash_backslash_and_nested_top_survive_roundtrip(): void {
        $root = $this->olg_category( 'OLG slash paths' );
        $copy = $this->olg_category( 'OLG slash copy' );
        $gift = <<<'GIFT'
$CATEGORY: $module$/top/Ιστορία\/Γεωγραφία/Path\\notes/top
::Nested::Question {=Yes ####0}
GIFT;
        $stats = $this->olg_import( $gift, $root );
        $this->assertSame( 3, $stats['categories_created'] );
        $parent = $this->olg_find_category( 'Ιστορία/Γεωγραφία', $root );
        $child = $this->olg_find_category( 'Path\\notes', $parent );
        $leaf = $this->olg_find_category( 'top', $child );
        $this->assertSame( '0', $this->olg_question( $leaf, 'Nested' )->generalfeedback );
        $export = $this->olg_export( $root );
        $this->assertStringContainsString( '####0', $export );
        $this->assertSame( 3, $this->olg_import( $export, $copy )['categories_created'] );
        $new_leaf = $this->olg_find_category( 'top',
            $this->olg_find_category( 'Path\\notes', $this->olg_find_category( 'Ιστορία/Γεωγραφία', $copy ) ) );
        $this->assertSame( $this->olg_question_snapshot( $leaf, 'Nested' ),
            $this->olg_question_snapshot( $new_leaf, 'Nested' ) );
    }

    public function test_export_resets_to_root_after_a_child_with_an_older_id(): void {
        $child = $this->olg_category( 'Older child' );
        $root = $this->olg_category( 'Newer root' );
        $copy = $this->olg_category( 'OLG root copy' );
        $this->assertLessThan( $root, $child );
        $this->db->update_record( 'mmogame_qb_questioncategories', array( 'id' => $child, 'parent' => $root ) );
        $this->olg_import( '::Child question::Question {=Child}', $child );
        $this->olg_import( '::Root question::Question {=Root}', $root );
        $export = $this->olg_export( $root );
        $this->assertStringContainsString( '$CATEGORY: top', $export );
        $this->olg_import( $export, $copy );
        $new_child = $this->olg_find_category( 'Older child', $copy );
        $this->assertSame( $this->olg_question_snapshot( $child, 'Child question' ),
            $this->olg_question_snapshot( $new_child, 'Child question' ) );
        $this->assertSame( $this->olg_question_snapshot( $root, 'Root question' ),
            $this->olg_question_snapshot( $copy, 'Root question' ) );
        $this->assertSame( 1, $this->db->count_records_select( 'mmogame_qb_questions', 'questioncategoryid = ?', array( $new_child ) ) );
    }

    public function test_literal_first_segment_reserved_root_names_are_exported_unambiguously(): void {
        $root = $this->olg_category( 'OLG reserved categories' );
        $copy = $this->olg_category( 'OLG reserved categories copy' );
        foreach ( array( 'top', '$module$', '$course$' ) as $i => $name ) {
            $child = $this->olg_category( $name, $root );
            $this->olg_import( '::Item' . $i . '::Question {=Answer}', $child );
        }
        $this->assertSame( 3, $this->olg_import( $this->olg_export( $root ), $copy )['categories_created'] );
        foreach ( array( 'top', '$module$', '$course$' ) as $i => $name ) {
            $child = $this->olg_find_category( $name, $copy );
            $this->assertSame( 'Answer', $this->olg_answers( $this->olg_question( $child, 'Item' . $i ) )[0]['text'] );
        }
    }

    public function test_duplicates_do_not_overwrite_existing_feedback_and_other_bases_are_independent(): void {
        $root = $this->olg_category( 'OLG duplicates' );
        $other = $this->olg_category( 'OLG separate base' );
        $first = '$CATEGORY: $course$/top/Unit' . "\n" . '::Title::Question {=Yes#Original ~No#Wrong ####Original general}';
        $second = '$CATEGORY: $course$/top/Unit' . "\n" . '::Title::Question {=Yes#Changed ~No#Changed ####Different general}';
        $this->assertSame( 1, $this->olg_import( $first, $root )['questions_inserted'] );
        $unit = $this->olg_find_category( 'Unit', $root );
        $original = $this->olg_question_snapshot( $unit, 'Title' );
        $stats = $this->olg_import( $second, $root );
        $this->assertSame( 0, $stats['categories_created'] );
        $this->assertSame( 0, $stats['questions_inserted'] );
        $this->assertSame( 0, $stats['answers_inserted'] );
        $this->assertSame( 1, $stats['questions_skipped'] );
        $this->assertSame( $original, $this->olg_question_snapshot( $unit, 'Title' ) );
        $this->assertSame( 1, $this->olg_import( $second, $other )['questions_inserted'] );
        $this->assertSame( 'Different general', $this->olg_question( $this->olg_find_category( 'Unit', $other ), 'Title' )->generalfeedback );
    }

    public function test_export_subtree_excludes_other_questions_and_preserves_relative_paths(): void {
        $root = $this->olg_category( 'OLG root' );
        $target = $this->olg_category( 'Selected', $root );
        $nested = $this->olg_category( 'Nested', $target );
        $sibling = $this->olg_category( 'Sibling', $root );
        $copy = $this->olg_category( 'OLG subtree copy' );
        foreach ( array( $root => 'Root secret', $target => 'Selected question',
            $nested => 'Nested question', $sibling => 'Sibling secret' ) as $category => $name ) {
            $this->olg_import( '::' . $name . '::Question {=Answer}', $category );
        }
        $export = $this->olg_export( $target );
        $this->assertStringNotContainsString( 'Root secret', $export );
        $this->assertStringNotContainsString( 'Sibling secret', $export );
        $stats = $this->olg_import( $export, $copy );
        $this->assertSame( 2, $stats['questions_inserted'] );
        $this->assertSame( 1, $stats['categories_created'] );
        $this->olg_question( $copy, 'Selected question' );
        $this->olg_question( $this->olg_find_category( 'Nested', $copy ), 'Nested question' );
    }

    public function test_incomplete_block_and_out_of_range_fraction_reject_file_before_writes(): void {
        $root = $this->olg_category( 'OLG invalid input' );
        $valid = '$CATEGORY: New category' . "\n" . '::Good::Question {=Yes}' . "\n";
        $incomplete = esc_html__( 'An incomplete question block was found in the GIFT file.', 'octopus-learning-games' );
        $fraction = esc_html__( 'Answer fractions must be numbers between -1 and 1.', 'octopus-learning-games' );
        foreach ( array(
            array( '::Incomplete::Question {=X', $incomplete ),
            array( "::Incomplete::Question\n::Another::Question {=Y}", $incomplete ),
            array( '::Invalid::Question {=X ~%120%Y}', $fraction ),
            array( '::Invalid::Question {=X ~%-101%Y}', $fraction ),
        ) as list( $rest, $message ) ) {
            $this->olg_expect_rejected( $valid . $rest, $root, $message );
        }
    }

    public function test_import_sanitizes_html_in_question_and_general_feedback(): void {
        $root = $this->olg_category( 'OLG HTML' );
        $gift = <<<'GIFT'
::HTML::[html]<p onclick="bad()">Safe <b>question</b></p> {=Yes#<b>Good</b> ####[html]<p onclick="bad()">General <strong>feedback</strong></p>}
GIFT;
        $this->olg_import( $gift, $root );
        $q = $this->olg_question( $root, 'HTML' );
        $this->assertStringContainsString( '<b>question</b>', $q->questiontext );
        $this->assertStringNotContainsString( 'onclick', $q->questiontext );
        $this->assertStringContainsString( '<strong>feedback</strong>', $q->generalfeedback );
        $this->assertStringNotContainsString( 'onclick', $q->generalfeedback );
        // Export remains the existing plain-text GIFT representation, not
        // a lossless export of arbitrary HTML/media.
        $export = $this->olg_export( $root );
        $this->assertStringContainsString( '####General feedback', $export );
        $this->assertStringNotContainsString( '<strong>', $export );
        $this->assertStringNotContainsString( 'onclick', $export );
    }

    public function test_upload_validation_and_question_count_limit_reject_before_writes(): void {
        $root = $this->olg_category( 'OLG upload guards' );
        $disallowed = esc_html__( 'The uploaded file contains disallowed content.', 'octopus-learning-games' );
        foreach ( array( '<script>x</script>', '<iframe>', '<?php echo 1;' ) as $text ) {
            $this->olg_expect_rejected( '::Unsafe::' . $text . ' {=Yes}', $root, $disallowed );
        }
        $too_many = array();
        for ( $i = 0; $i <= 1000; ++$i ) {
            $too_many[] = '::Q' . $i . '::Question {=A}';
        }
        $this->olg_expect_rejected( implode( "\n", $too_many ), $root,
            esc_html__( 'The file contains too many questions.', 'octopus-learning-games' ) );
    }
}
