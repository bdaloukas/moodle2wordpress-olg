<?php
/** Syllable: repeated Greek tiles, retries and Cooperative clue ownership. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once __DIR__ . '/StationTestCase.php';

final class OLG_SyllableRestTest extends OLG_StationTestCase {
    private function order_for( array $board, array $parts ): array {
        $indices = array();
        foreach ( $parts as $part ) {
            $i = array_search( $part, $board['tiles'], true );
            $this->assertNotFalse( $i, 'Missing fixture syllable ' . $part );
            $indices[] = $i;
        }
        return $indices;
    }

    public function test_alone_repeated_syllables_retry_and_event_idempotence(): void {
        $game = $this->station_fixture( 'syllable', 'alone', array( 'Vegetable' => 'ΠΑ-ΤΑ-ΤΑ' ),
            array( 'words' => 1, 'division' => 2 ) );
        $keys = $this->admission( $game );
        $board = $this->open_station( $game, $keys )['boards'][0];
        $this->assertCount( 1, $board['clues'] );
        $this->assertCount( 2, $board['tiles'] );
        $this->assertSame( 3, $board['clues'][0]['length'] );
        $this->assertArrayNotHasKey( 'word', $board['clues'][0] );
        $this->assertArrayNotHasKey( 'parts', $board['clues'][0] );
        $order = $this->order_for( $board, array( 'ΠΑ', 'ΤΑ', 'ΤΑ' ) );
        $this->assertSame( $order[1], $order[2] );
        $this->assertSame( 2, $board['counts'][$order[1]] );
        $invalid = array( 'clue' => 0, 'order' => array_fill( 0, 3, $order[0] ) );
        $this->expect_error( 'invalid_parameter', $this->command( $game, $keys, 'select', $board, $invalid ) );
        $wrongorder = array( 'clue' => 0, 'order' => array( $order[1], $order[0], $order[2] ) );
        $miss = $this->ok( $this->command( $game, $keys, 'select', $board, $wrongorder ) );
        $this->assertSame( 'miss', $miss['feedback'] );
        $retry = $miss['boards'][0];
        $this->assertSame( 1, $retry['revision'] );
        $this->assertSame( $board['counts'], $retry['counts'] );
        $this->assertSame( '', $retry['clues'][0]['status'] );
        $this->assertFalse( $retry['complete'] );
        $member = $this->member( $game, $retry );
        $this->assertSame( 1, (int) $member->mistakes );
        $this->event( $game, (int) $member->id, 0, 'wrong', 0 );
        $replay = $this->ok( $this->command( $game, $keys, 'select', $board, $wrongorder ) );
        $this->assertSame( 'stale', $replay['feedback'] );
        $this->assertSame( $retry, $replay['boards'][0] );
        $this->assertSame( 1, $this->count_rows( 'mmogame_learning_events', $game ) );
        $correct = $this->ok( $this->command( $game, $keys, 'select', $retry, array( 'clue' => 0, 'order' => $order ) ) );
        $this->assertSame( 'correct', $correct['feedback'] );
        $done = $correct['boards'][0];
        $this->assertTrue( $done['complete'] );
        $this->assertSame( 1, $done['won'] );
        $this->assertSame( array( 0, 0 ), $done['counts'] );
        $this->assertSame( 'ΠΑΤΑΤΑ', $done['clues'][0]['word'] );
        $this->assertSame( array( 'ΠΑ', 'ΤΑ', 'ΤΑ' ), $done['clues'][0]['parts'] );
        $saved = $this->member( $game, $done );
        $this->assertSame( 2, (int) $saved->revision );
        $this->assertSame( 1, (int) $saved->points );
        $this->assert_grade( $game, (int) $saved->auserid, 1, 1 );
        $this->event( $game, (int) $saved->id, 1, 'correct', 1 );
        $this->assertSame( 2, $this->count_rows( 'mmogame_learning_events', $game ) );
        $next = $this->ok( $this->command( $game, $keys, 'next', $done ) )['boards'][0];
        $this->assertSame( 2, $next['number'] );
        $this->assertNotSame( $done['key'], $next['key'] );
        $this->assertFalse( $next['complete'] );
    }

    public function test_cooperative_each_seat_solves_only_its_assigned_clue(): void {
        $game = $this->station_fixture( 'syllable', 'cooperative', array( 'Vegetable' => 'ΠΑ-ΤΑ-ΤΑ', 'Drink' => 'ΝΕ-ΡΟ' ),
            array( 'words' => 2, 'division' => 2, 'seats' => 2 ) );
        $keys = $this->admission( $game, 2 );
        $boards = $this->open_station( $game, $keys )['boards'];
        $this->assertCount( 2, $boards );
        $this->assertSame( $boards[0]['clues'], $boards[1]['clues'] );
        $this->assertCount( 2, $boards[0]['clues'] );
        $owners = array_column( $boards[0]['clues'], 'owner' );
        $i = array_search( 0, $owners, true );
        $j = array_search( 1, $owners, true );
        $this->assertNotFalse( $i );
        $this->assertNotFalse( $j );
        $parts = array( 'Vegetable' => array( 'ΠΑ', 'ΤΑ', 'ΤΑ' ), 'Drink' => array( 'ΝΕ', 'ΡΟ' ) );
        $forbidden = $this->ok( $this->command( $game, $keys, 'reveal', $boards[0], array( 'clue' => $j ) ) );
        $this->assertSame( 'otherclue', $forbidden['feedback'] );
        $this->assertSame( 0, $this->count_rows( 'mmogame_learning_events', $game ) );
        $order = $this->order_for( $boards[0], $parts[$boards[0]['clues'][$i]['text']] );
        $solved = $this->ok( $this->command( $game, $keys, 'select', $boards[0], array( 'clue' => $i, 'order' => $order ) ) );
        $this->assertSame( 'correct', $solved['feedback'] );
        $this->assertFalse( $solved['boards'][0]['complete'] );
        $this->assertSame( array( 1, 0 ), $solved['grades'] );
        $this->assertSame( 1, $solved['boards'][1]['revision'] );
        $this->assertSame( 0, $solved['boards'][0]['clues'][$i]['by'] );
        $other = $solved['boards'][1];
        $order = $this->order_for( $other, $parts[$other['clues'][$j]['text']] );
        $finished = $this->ok( $this->command( $game, $keys, 'select', $other, array( 'clue' => $j, 'order' => $order ) ) );
        $this->assertSame( 'correct', $finished['feedback'] );
        $this->assertTrue( $finished['boards'][0]['complete'] );
        $this->assertTrue( $finished['boards'][1]['complete'] );
        $this->assertSame( array( 1, 1 ), $finished['grades'] );
        $a = $this->member( $game, $finished['boards'][0] );
        $b = $this->member( $game, $finished['boards'][1] );
        $this->assertSame( (int) $a->roundid, (int) $b->roundid );
        $this->assert_grade( $game, (int) $a->auserid, 1, 1 );
        $this->assert_grade( $game, (int) $b->auserid, 1, 1 );
        $this->assertSame( 'shared', $this->event( $game, (int) $a->id, 0, 'correct', 1 )->scopekind );
        $this->assertSame( 'shared', $this->event( $game, (int) $b->id, 1, 'correct', 1 )->scopekind );
        $this->assertSame( 2, $this->count_rows( 'mmogame_learning_events', $game ) );
    }
}
