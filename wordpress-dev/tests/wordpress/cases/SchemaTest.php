<?php
/** Real installation and WordPress database adapter tests. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;

final class OLG_SchemaTest extends WP_UnitTestCase {
    public function test_installed_schema_matches_all_game_verifiers(): void {
        $this->assertSame( MMOGAME_DB_VERSION, get_option( 'mmogame_db_version' ) );
        foreach ( array(
            'feedback', 'hangman', 'hangman_modes', 'anagram', 'crossword',
            'pwn', 'snakes', 'syllable', 'wordsearch', 'anagram_shared',
            'quiz_collaboration', 'learning_events',
        ) as $module ) {
            $verify = 'mmogame_verify_' . $module . '_schema';
            $this->assertTrue( $verify(), 'Schema verification: ' . $module );
        }
    }

    public function test_database_adapter_round_trip_unicode_and_quotes(): void {
        $db = new MmoGame_Database_WordPress();
        $name = "Ελληνικά — O'Reilly";
        $id = $db->insert_record( 'mmogame_qb_questioncategories', array( 'name' => $name, 'parent' => 0 ) );
        $this->assertIsInt( $id );
        $this->assertGreaterThan( 0, $id );
        $row = $db->get_record_select( 'mmogame_qb_questioncategories', 'id = ? AND name = ?', array( $id, $name ) );
        $this->assertNotNull( $row );
        $this->assertSame( $name, $row->name );
        $this->assertNull( $db->get_record_select( 'mmogame_qb_questioncategories', 'id = ? AND name = ?', array( $id, "' OR 1=1" ) ) );
        $db->update_record( 'mmogame_qb_questioncategories', array( 'id' => $id, 'name' => 'Νέα κατηγορία' ) );
        $this->assertSame( 'Νέα κατηγορία', $db->get_record_select( 'mmogame_qb_questioncategories', 'id = ?', array( $id ) )->name );
        $this->assertTrue( $db->delete_records_select( 'mmogame_qb_questioncategories', 'id = ?', array( $id ) ) );
        $this->assertNull( $db->get_record_select( 'mmogame_qb_questioncategories', 'id = ?', array( $id ) ) );
    }
}
