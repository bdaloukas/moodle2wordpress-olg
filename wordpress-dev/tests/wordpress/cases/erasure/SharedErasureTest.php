<?php
/** Erasure of one seat is not a deletion of all participants' recorded results. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once __DIR__ . '/ErasureTestCase.php';

final class OLG_SharedErasureTest extends OLG_ErasureTestCase {
    protected function request( array $game, array $args, ?string $nonce = null ): WP_REST_Response {
        if ( 'anagram' === $game['type'] && 'splitrace' === $game['mode'] ) {
            $game['type'] = 'anagram-shared';
        }
        return parent::request( $game, $args, $nonce );
    }

    private function erase_two_members( array $game, stdClass $a, stdClass $b, string $table ): void {
        $this->assertNotSame( (int) $a->auserid, (int) $b->auserid );
        $this->assertNotEmpty( $this->rows_for( 'mmogame_learning_events', $game, (int) $a->auserid ) );
        $this->assertNotEmpty( $this->rows_for( 'mmogame_learning_events', $game, (int) $b->auserid ) );
        $this->erase_one_and_preserve_other( $game, (int) $a->auserid, (int) $b->auserid, array( $table ) );
    }

    public function test_crossword_cooperative_erasure_retires_grid_and_retains_partner_history(): void {
        $game = $this->station_fixture( 'crossword', 'cooperative', array( 'Pet' => 'CAT', 'Faucet' => 'TAP' ), array( 'words' => 2 ) );
        $guid = $this->device_guid();
        $first = $this->start( $game, $guid, 0 );
        $second = $this->start( $game, $guid, 1 );
        $mine = array_values( array_filter( $first['grid'], static fn( $e ) => $e['owned'] ) );
        $theirs = array_values( array_filter( $second['grid'], static fn( $e ) => $e['owned'] ) );
        $this->assertCount( 1, $mine );
        $this->assertCount( 1, $theirs );
        $solved = $this->ok( $this->action( $game, $first, 'submit', $first,
            array( 'word' => $mine[0]['id'], 'answer' => $game['words'][$mine[0]['clue']] ) ) );
        $other = $this->ok( $this->action( $game, $second, 'current' ) );
        $done = $this->ok( $this->action( $game, $second, 'submit', $other,
            array( 'word' => $theirs[0]['id'], 'answer' => $game['words'][$theirs[0]['clue']] ) ) );
        $this->assertTrue( $done['canNext'] );
        $a = $this->member( $game, $solved );
        $b = $this->member( $game, $done );
        $this->assertSame( (int) $a->roundid, (int) $b->roundid );
        $this->erase_two_members( $game, $a, $b, 'mmogame_crossword_members' );
        $round = $this->record( 'mmogame_crossword_rounds', 'id = ?', array( (int) $a->roundid ) );
        $this->assertSame( 1, (int) $round->retired );
        $this->assert_grade( $game, (int) $b->auserid, 1, 1 );
        $this->assertCount( 1, $this->report_csv( $game, 1, 'learning_events' ) );
        $this->expect_error( 'invalid_session', $this->action( $game, $first, 'current' ) );
    }

    public function test_syllable_cooperative_erasure_scrubs_layout_and_keeps_partner_score(): void {
        $game = $this->station_fixture( 'syllable', 'cooperative', array( 'Vegetable' => 'ΠΑ-ΤΑ-ΤΑ', 'Drink' => 'ΝΕ-ΡΟ' ),
            array( 'words' => 2, 'division' => 2, 'seats' => 2 ) );
        $keys = $this->admission( $game, 2 );
        $boards = $this->open_station( $game, $keys )['boards'];
        $owners = array_column( $boards[0]['clues'], 'owner' );
        $parts = array( 'Vegetable' => array( 'ΠΑ', 'ΤΑ', 'ΤΑ' ), 'Drink' => array( 'ΝΕ', 'ΡΟ' ) );
        foreach ( array( 0, 1 ) as $seat ) {
            $clue = array_search( $seat, $owners, true );
            $this->assertNotFalse( $clue );
            $board = $boards[$seat];
            $order = array();
            foreach ( $parts[$board['clues'][$clue]['text']] as $part ) {
                $index = array_search( $part, $board['tiles'], true );
                $this->assertNotFalse( $index );
                $order[] = $index;
            }
            $result = $this->ok( $this->command( $game, $keys, 'select', $board, array( 'clue' => $clue, 'order' => $order ) ) );
            $this->assertSame( 'correct', $result['feedback'] );
            $boards = $result['boards'];
        }
        $this->assertTrue( $boards[1]['complete'] );
        $a = $this->member( $game, $boards[0] );
        $b = $this->member( $game, $boards[1] );
        $this->assertSame( (int) $a->roundid, (int) $b->roundid );
        $this->assertCount( 2, $this->report_csv( $game, 1, 'syllable_targets' ) );
        $this->erase_two_members( $game, $a, $b, 'mmogame_syllable_members' );
        $this->scrubbed_round( $game, (int) $a->roundid, 'mmogame_syllable_rounds' );
        $this->assertSame( array(), $this->report_csv( $game, 1, 'syllable_targets' ) );
        $this->assert_grade( $game, (int) $b->auserid, 1, 1 );
        $this->expect_error( 'invalid_session', $this->command( $game, $keys, 'sync' ) );
    }

    public function test_pwn_majority_erasure_scrubs_board_and_keeps_the_other_vote(): void {
        $game = $this->station_fixture( 'pwn', 'majority', array(), array( 'sum' => 20, 'seats' => 2 ) );
        $keys = $this->admission( $game, 2 );
        $table = $this->open_station( $game, $keys )['tables'][0];
        $vote = $this->ok( $this->command( $game, $keys, 'drop', $table['users'][0], array( 'column' => 3 ) ) );
        $this->assertSame( 'waiting', $vote['feedback'] );
        $done = $this->ok( $this->command( $game, $keys, 'drop', $vote['tables'][0]['users'][1], array( 'column' => 3 ) ) );
        $this->assertSame( 'placed', $done['feedback'] );
        $a = $this->member( $game, $done['tables'][0]['users'][0] );
        $b = $this->member( $game, $done['tables'][0]['users'][1] );
        $this->assertSame( (int) $a->roundid, (int) $b->roundid );
        $this->erase_two_members( $game, $a, $b, 'mmogame_pwn_members' );
        $this->scrubbed_round( $game, (int) $a->roundid, 'mmogame_pwn_rounds' );
        $this->fields_equal( $this->one( $this->report_csv( $game, 1, 'learning_events' ) ), array(
            'auserid' => $b->auserid, 'outcome' => 'resolved',
        ) );
        $this->expect_error( 'invalid_session', $this->command( $game, $keys, 'sync' ) );
    }

    private function shared_command( array $game, array $keys, string $action, array $board = array(), array $events = array() ): array {
        return $this->data( $this->request( $game, array(
            'action' => $action, 'sessionkeys' => $keys, 'roundkey' => $board['key'] ?? '',
            'revision' => $board['revision'] ?? 0, 'events' => $events,
        ) ) );
    }

    public function test_anagram_shared_race_erasure_removes_submissions_and_device_link(): void {
        $game = $this->station_fixture( 'anagram', 'splitrace', array( 'White drink' => 'ΓΑΛΑ' ) );
        $keys = $this->admission( $game, 2 );
        $board = $this->ok( $this->shared_command( $game, $keys, 'open' ) )['board'];
        $order = $this->tile_order( $board['letters'], 'ΓΑΛΑ' );
        $events = array();
        foreach ( array( 0, 1 ) as $seat ) {
            $events[] = array( 'seat' => $seat, 'key' => $board['players'][$seat]['key'], 'order' => $order, 'skip' => false );
        }
        $done = $this->ok( $this->shared_command( $game, $keys, 'submit', $board, $events ) );
        $this->assertTrue( $done['board']['closed'] );
        $this->assertSame( array( 2, 2 ), $done['scores'] );
        $a = $this->record( 'mmogame_anagram_shared_seats', 'mmogameid = ? AND attemptkey = ?',
            array( $game['id'], $done['board']['players'][0]['key'] ) );
        $b = $this->record( 'mmogame_anagram_shared_seats', 'mmogameid = ? AND attemptkey = ?',
            array( $game['id'], $done['board']['players'][1]['key'] ) );
        $this->assertSame( (int) $a->roundid, (int) $b->roundid );
        $this->assertCount( 2, $this->report_csv( $game, 1, 'anagram_race_submissions' ) );
        $this->erase_two_members( $game, $a, $b, 'mmogame_anagram_shared_seats' );
        $this->scrubbed_round( $game, (int) $a->roundid, 'mmogame_anagram_shared_words', true );
        $this->assertSame( array(), $this->report_csv( $game, 1, 'anagram_race_submissions' ) );
        $this->assert_grade( $game, (int) $b->auserid, 2, 1 );
        $this->expect_error( 'invalid_session', $this->shared_command( $game, $keys, 'sync' ) );
    }

    public function test_snakes_split_erasure_does_not_change_the_other_board(): void {
        $game = $this->station_fixture( 'snakes', 'split', array( 'White drink' => 'γάλα' ) );
        $keys = $this->admission( $game, 2 );
        $boards = $this->open_station( $game, $keys )['boards'];
        foreach ( array( 0, 1 ) as $seat ) {
            $result = $this->ok( $this->command( $game, $keys, 'answer', $boards[$seat], array( 'response' => 'ΓΆΛΑ' ) ) );
            $boards = $result['boards'];
            $this->assertTrue( $boards[$seat]['answer']['correct'] );
        }
        $a = $this->member( $game, $boards[0] );
        $b = $this->member( $game, $boards[1] );
        $this->assertNotSame( (int) $a->roundid, (int) $b->roundid );
        $other = $this->record( 'mmogame_snakes_rounds', 'id = ?', array( (int) $b->roundid ) );
        $this->erase_two_members( $game, $a, $b, 'mmogame_snakes_members' );
        $this->assertSame( 1, $this->count_rows( 'mmogame_snakes_rounds', $game ) );
        $this->assertEquals( $other, $this->record( 'mmogame_snakes_rounds', 'id = ?', array( (int) $b->roundid ) ) );
        $this->assert_grade( $game, (int) $b->auserid, 1, 1 );
        $this->expect_error( 'invalid_session', $this->command( $game, $keys, 'sync' ) );
    }

    public function test_wordsearch_split_erasure_does_not_change_the_other_board(): void {
        $game = $this->station_fixture( 'wordsearch', 'split', array( 'White drink' => 'γάλα' ), array( 'words' => 1 ) );
        $keys = $this->admission( $game, 2 );
        $boards = $this->open_station( $game, $keys )['boards'];
        foreach ( array( 0, 1 ) as $seat ) {
            $result = $this->ok( $this->command( $game, $keys, 'reveal', $boards[$seat], array( 'clue' => 0 ) ) );
            $boards = $result['boards'];
            $this->assertSame( 'shown', $result['feedback'] );
        }
        $a = $this->member( $game, $boards[0] );
        $b = $this->member( $game, $boards[1] );
        $this->assertNotSame( (int) $a->roundid, (int) $b->roundid );
        $other = $this->record( 'mmogame_wordsearch_rounds', 'id = ?', array( (int) $b->roundid ) );
        $this->erase_two_members( $game, $a, $b, 'mmogame_wordsearch_members' );
        $this->assertSame( 1, $this->count_rows( 'mmogame_wordsearch_rounds', $game ) );
        $this->assertEquals( $other, $this->record( 'mmogame_wordsearch_rounds', 'id = ?', array( (int) $b->roundid ) ) );
        $this->assert_grade( $game, (int) $b->auserid, 0, 0 );
        $this->expect_error( 'invalid_session', $this->command( $game, $keys, 'sync' ) );
    }
}
