<?php
/** GIFT integration: the real storage services, not admin upload transport. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;

final class OLG_GiftTest extends WP_UnitTestCase {
    public function test_import_export_feedback_and_duplicate_protection(): void {
        require_once MMOGAME_DIR . 'admin/class-mmogame-gift-importer.php';
        require_once MMOGAME_DIR . 'admin/class-mmogame-gift-exporter.php';
        $db = new MmoGame_Database_WordPress();
        $category = $db->insert_record( 'mmogame_qb_questioncategories', array( 'name' => 'OLG PHPUnit GIFT', 'parent' => 0 ) );
        $this->assertIsInt( $category );
        $importer = new MmoGame_Gift_Importer();
        // The current importer/exporter expose these storage methods privately;
        // bypass only the HTML upload form, not the database or parser.
        $import = new ReflectionMethod( $importer, 'import_gift' );
        $exporter = new MmoGame_Gift_Exporter();
        $export = new ReflectionMethod( $exporter, 'export_gift' );
        $gift = "::Άθροισμα::Πόσο κάνει 2 + 2; {=4#Σωστά ~3#Δοκίμασε ξανά}\n";
        $first = $import->invoke( $importer, $gift, $category );
        $this->assertSame( 1, $first['questions_inserted'] );
        $this->assertSame( 2, $first['answers_inserted'] );
        $second = $import->invoke( $importer, $gift, $category );
        $this->assertSame( 0, $second['questions_inserted'] );
        $this->assertSame( 1, $second['questions_skipped'] );
        $question = $db->get_record_select( 'mmogame_qb_questions', 'questioncategoryid = ?', array( $category ) );
        $this->assertNotNull( $question );
        $this->assertSame( 'Πόσο κάνει 2 + 2;', $question->questiontext );
        $wrong = $db->get_record_select( 'mmogame_qb_questions_answers', 'questionid = ? AND answertext = ?', array( $question->id, '3' ) );
        $this->assertNotNull( $wrong );
        $this->assertSame( 0.0, (float) $wrong->fraction );
        $this->assertSame( 'Δοκίμασε ξανά', $wrong->feedback );
        $result = $export->invoke( $exporter, $category );
        $this->assertStringContainsString( 'Άθροισμα', $result );
        $this->assertStringContainsString( 'Δοκίμασε ξανά', $result );
        $this->assertStringContainsString( 'Σωστά', $result );
    }
}
