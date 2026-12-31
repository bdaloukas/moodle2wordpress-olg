<?php
/** WordSearch tests select a line from the public cell grid (no private answer path). */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once __DIR__ . '/StationTestCase.php';

final class OLG_WordsearchRestTest extends OLG_StationTestCase {
    private function locate( array $board, string $word ): array {
        $letters = preg_split( '//u', $word, -1, PREG_SPLIT_NO_EMPTY );
        $size = $board['size'];
        foreach ( $board['cells'] as $start => $cell ) {
            if ( $cell !== $letters[0] ) { continue; }
            foreach ( array( array(1,0), array(-1,0), array(0,1), array(0,-1),
                array(1,1), array(-1,-1), array(1,-1), array(-1,1) ) as $dir ) {
                $x = $start % $size;
                $y = intdiv( $start, $size );
                $end = $start;
                foreach ( $letters as $i => $letter ) {
                    $cx = $x + $i * $dir[0];
                    $cy = $y + $i * $dir[1];
                    if ( min( $cx, $cy ) < 0 || max( $cx, $cy ) >= $size ) { continue 2; }
                    $end = $cy * $size + $cx;
                    if ( $board['cells'][$end] !== $letter ) { continue 2; }
                }
                return array( 'first' => $start, 'last' => $end );
            }
        }
        $this->fail( 'Fixture word not present in the public grid: ' . $word );
        return array();
    }

    public function test_alone_miss_then_find_greek_word_and_record_exactly_once(): void {
        $game = $this->station_fixture( 'wordsearch', 'alone', array( 'White drink' => 'γάλα' ),
            array( 'words' => 1, 'directions' => 3 ) );
        $keys = $this->admission( $game );
        $board = $this->open_station( $game, $keys )['boards'][0];
        $this->assertCount( 1, $board['clues'] );
        $this->assertCount( $board['size'] ** 2, $board['cells'] );
        $this->assertSame( 4, $board['clues'][0]['length'] );
        $this->assertArrayNotHasKey( 'word', $board['clues'][0] );
        $this->assertArrayNotHasKey( 'start', $board['clues'][0] );
        $this->assertArrayNotHasKey( 'end', $board['clues'][0] );
        $this->expect_error( 'invalid_parameter', $this->command( $game, $keys, 'select', $board, array( 'first' => 0, 'last' => 1 ) ) );
        // A legal three-cell line cannot be the only target (four letters).
        $args = array( 'first' => 0, 'last' => 2 );
        $miss = $this->ok( $this->command( $game, $keys, 'select', $board, $args ) );
        $this->assertSame( 'miss', $miss['feedback'] );
        $retry = $miss['boards'][0];
        $this->assertSame( 1, $retry['revision'] );
        $this->assertSame( 0, $retry['won'] );
        $member = $this->member( $game, $retry );
        $this->assertSame( 1, (int) $member->mistakes );
        $event = $this->event( $game, (int) $member->id, 0, 'miss', null );
        $this->assertNull( $event->queryid );
        $this->assertSame( 0, $this->count_rows( 'mmogame_aa_stats', $game ) );
        $replay = $this->ok( $this->command( $game, $keys, 'select', $board, $args ) );
        $this->assertSame( 'stale', $replay['feedback'] );
        $this->assertSame( $retry, $replay['boards'][0] );
        $this->assertSame( 1, $this->count_rows( 'mmogame_learning_events', $game ) );
        $line = $this->locate( $retry, 'ΓΑΛΑ' );
        // The inverse traversal must also be accepted.
        $reverse = array( 'first' => $line['last'], 'last' => $line['first'] );
        $correct = $this->ok( $this->command( $game, $keys, 'select', $retry, $reverse ) );
        $this->assertSame( 'correct', $correct['feedback'] );
        $done = $correct['boards'][0];
        $this->assertTrue( $done['complete'] );
        $this->assertSame( 1, $done['won'] );
        $this->assertSame( 'ΓΑΛΑ', $done['clues'][0]['word'] );
        $this->assertSame( $reverse['first'], $done['clues'][0]['start'] );
        $this->assertSame( $reverse['last'], $done['clues'][0]['end'] );
        $saved = $this->member( $game, $done );
        $this->assertSame( 2, (int) $saved->revision );
        $this->assertSame( 1, (int) $saved->points );
        $this->assert_grade( $game, (int) $saved->auserid, 1, 1 );
        $this->assertSame( $game['questions']['White drink'], (int) $this->event( $game, (int) $saved->id, 1, 'correct', 1 )->queryid );
        $this->assertSame( 2, $this->count_rows( 'mmogame_learning_events', $game ) );
        $this->assertSame( 1, $this->count_rows( 'mmogame_aa_stats', $game ) );
    }

    public function test_split_reveal_on_one_board_does_not_reveal_the_other(): void {
        $game = $this->station_fixture( 'wordsearch', 'split', array( 'White drink' => 'γάλα' ), array( 'words' => 1 ) );
        $keys = $this->admission( $game, 2 );
        $boards = $this->open_station( $game, $keys )['boards'];
        $this->assertCount( 2, $boards );
        $this->expect_error( 'invalid_attempt', $this->command( $game, $keys, 'reveal', $boards[0],
            array( 'attemptkey' => $boards[1]['key'], 'clue' => 0 ) ) );
        $shown = $this->ok( $this->command( $game, $keys, 'reveal', $boards[0], array( 'clue' => 0 ) ) );
        $this->assertSame( 'shown', $shown['feedback'] );
        $this->assertTrue( $shown['boards'][0]['complete'] );
        $this->assertSame( 'ΓΑΛΑ', $shown['boards'][0]['clues'][0]['word'] );
        $this->assertSame( 0, $shown['boards'][0]['won'] );
        $this->assertSame( $boards[1], $shown['boards'][1] );
        $this->assertArrayNotHasKey( 'word', $shown['boards'][1]['clues'][0] );
        $a = $this->member( $game, $shown['boards'][0] );
        $b = $this->member( $game, $shown['boards'][1] );
        $this->assertNotSame( (int) $a->roundid, (int) $b->roundid );
        $this->assert_grade( $game, (int) $a->auserid, 0, 0 );
        $this->event( $game, (int) $a->id, 0, 'revealed', null );
        $this->assertSame( 1, $this->count_rows( 'mmogame_learning_events', $game ) );
        $line = $this->locate( $shown['boards'][1], 'ΓΑΛΑ' );
        $found = $this->ok( $this->command( $game, $keys, 'select', $shown['boards'][1], $line ) );
        $this->assertSame( 'correct', $found['feedback'] );
        $this->assertSame( array( 0, 1 ), $found['grades'] );
        $this->assertSame( $shown['boards'][0], $found['boards'][0] );
        $this->assert_grade( $game, (int) $b->auserid, 1, 1 );
        $this->event( $game, (int) $b->id, 0, 'correct', 1 );
        $this->assertSame( 2, $this->count_rows( 'mmogame_learning_events', $game ) );
    }
}
