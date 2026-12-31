<?php
/** Real REST dispatch and durable Anagram state, without a browser. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once __DIR__ . '/WordgameTestCase.php';

final class OLG_AnagramRestTest extends OLG_WordgameTestCase {
    /** Build the answer from the known fixture, not from production rules or hidden DB solutions. */
    private function order_for( array $letters, string $word ): array {
        $remaining = $letters;
        $order = array();
        foreach ( preg_split( '//u', $word, -1, PREG_SPLIT_NO_EMPTY ) as $letter ) {
            $index = array_search( $letter, $remaining, true );
            $this->assertNotFalse( $index, 'Missing fixture letter' );
            $order[] = $index;
            unset( $remaining[$index] );
        }
        $this->assertSame( array(), $remaining );
        return $order;
    }

    private function solve( array $game, array $player, array $state ): array {
        $this->assertArrayHasKey( $state['clue'], $game['words'] );
        $target = $game['words'][$state['clue']];
        $order = $this->order_for( $state['letters'], $target );
        $solved = $this->ok( $this->action( $game, $player, 'submit', $state, array( 'order' => $order ) ) );
        $this->assertSame( $state['revision'] + 1, $solved['revision'] );
        $this->assertTrue( $solved['done'] );
        $this->assertSame( 'correct', $solved['result'] );
        $this->assertSame( $target, $solved['solution'] );
        $this->assertSame( $target, $solved['submitted'] );
        return $solved;
    }

    public function test_alone_greek_tiles_wrong_retry_revision_and_score(): void {
        $game = $this->fixture( 'anagram', 'alone', array( 'White drink' => 'ΓΑΛΑ' ) );
        $player = $this->start( $game );
        $this->assertSame( 0, $player['revision'] );
        $this->assertSame( 'open', $player['result'] );
        $this->assertSame( 1, $player['wordcount'] );
        $this->assertSame( 'Test hint', $player['hint'] );
        $this->assertCount( 4, $player['letters'] );
        $this->assertFalse( $player['done'] );
        $this->assertFalse( $player['retry'] );
        $this->assertSame( 0, $player['total'] );
        $this->assertArrayNotHasKey( 'solution', $player );
        $this->assertArrayNotHasKey( 'submitted', $player );
        $this->expect_error( 'finish_word', $this->action( $game, $player, 'next', $player ) );

        $before = $this->attempt( $game, $player );
        $this->expect_error( 'invalid_tiles', $this->action( $game, $player, 'submit', $player, array( 'order' => array( 0, 0, 2, 3 ) ) ) );
        $this->assertEquals( $before, $this->attempt( $game, $player ) );
        $wrong_word = implode( '', $player['letters'] );
        $this->assertNotSame( 'ΓΑΛΑ', $wrong_word );
        $wrong_order = array( 'order' => array( 0, 1, 2, 3 ) );
        $retry = $this->ok( $this->action( $game, $player, 'submit', $player, $wrong_order ) );
        $this->assertSame( 1, $retry['revision'] );
        $this->assertSame( $player['attemptkey'], $retry['attemptkey'] );
        $this->assertSame( 'open', $retry['result'] );
        $this->assertFalse( $retry['done'] );
        $this->assertTrue( $retry['retry'] );
        $this->assertSame( 0, $retry['total'] );
        $this->assertArrayNotHasKey( 'solution', $retry );
        $this->assertArrayNotHasKey( 'submitted', $retry );
        $saved = $this->attempt( $game, $retry );
        $this->assertSame( $wrong_word, $saved->submitted );
        $this->assertSame( 0, (int) $saved->timeanswer );
        $this->assertSame( 1, (int) $saved->revision );
        $this->assertSame( $retry, $this->ok( $this->action( $game, $player, 'submit', $player, $wrong_order ) ) );
        $this->assertEquals( $saved, $this->attempt( $game, $retry ) );
        $this->assertSame( $retry, $this->ok( $this->action( $game, $player, 'current' ) ) );

        $solved = $this->solve( $game, $player, $retry );
        $this->assertSame( 1, $solved['points'] );
        $this->assertSame( 1, $solved['total'] );
        $this->assertSame( 1, $solved['mastered'] );
        $saved = $this->attempt( $game, $solved );
        $this->assertSame( $game['questions']['White drink'], (int) $saved->queryid );
        $this->assertGreaterThan( 0, (int) $saved->timeanswer );
        $this->assertSame( 'correct', $saved->result );
        $this->assertSame( 'ΓΑΛΑ', $saved->submitted );
        $this->assertSame( 2, (int) $saved->revision );
        $this->assert_grade( $game, (int) $saved->auserid, 1, 1 );
        $this->assertSame( $solved, $this->ok( $this->action( $game, $player, 'submit', $retry, $wrong_order ) ) );
        $this->assertEquals( $saved, $this->attempt( $game, $solved ) );
        $this->assert_grade( $game, (int) $saved->auserid, 1, 1 );

        $next = $this->ok( $this->action( $game, $player, 'next', $solved ) );
        $this->assertNotSame( $solved['attemptkey'], $next['attemptkey'] );
        $this->assertSame( 0, $next['revision'] );
        $this->assertSame( 1, $next['total'] );
        $this->expect_error( 'stale_attempt', $this->action( $game, $player, 'submit', $solved, $wrong_order ) );
        $this->assertSame( $next, $this->ok( $this->action( $game, $player, 'next', $solved ) ) );
        $this->assertSame( 2, $this->count_rows( 'mmogame_anagram_attempts', $game ) );
        $this->assertSame( 2, $this->count_rows( 'mmogame_anagram_rounds', $game ) );
    }

    public function test_skip_reveals_solution_without_credit(): void {
        $game = $this->fixture( 'anagram', 'alone', array( 'Pet' => 'CAT' ) );
        $player = $this->start( $game );
        $skipped = $this->ok( $this->action( $game, $player, 'skip', $player ) );
        $this->assertTrue( $skipped['done'] );
        $this->assertSame( 'skipped', $skipped['result'] );
        $this->assertSame( 'CAT', $skipped['solution'] );
        $this->assertSame( '', $skipped['submitted'] );
        $this->assertSame( 0, $skipped['points'] );
        $this->assertSame( 0, $skipped['mastered'] );
        $this->assertSame( 0, $skipped['total'] );
        $this->assertSame( 1, $skipped['revision'] );
        $saved = $this->attempt( $game, $skipped );
        $this->assertGreaterThan( 0, (int) $saved->timeanswer );
        $this->assertSame( 'skipped', $saved->result );
        $this->assert_grade( $game, (int) $saved->auserid, 0, 0 );
        $this->assertSame( $skipped, $this->ok( $this->action( $game, $player, 'skip', $player ) ) );
        $this->assertEquals( $saved, $this->attempt( $game, $skipped ) );
    }

    public function test_split_first_and_ninth_seat_are_independent(): void {
        $game = $this->fixture( 'anagram', 'split', array( 'Pet' => 'CAT' ) );
        $guid = bin2hex( random_bytes( 16 ) );
        $first = $this->start( $game, $guid, 0 );
        $second = $this->start( $game, $guid, 8 );
        $this->assert_separate_seats( $game, $first, $second );
        $this->expect_error( 'stale_attempt', $this->action( $game, $first, 'submit', $second, array( 'order' => array( 0, 1, 2 ) ) ) );
        $solved = $this->solve( $game, $first, $first );
        $this->assertSame( 1, $solved['total'] );
        $other = $this->ok( $this->action( $game, $second, 'current' ) );
        $this->assertSame( $second['letters'], $other['letters'] );
        $this->assertSame( 0, $other['revision'] );
        $this->assertSame( 0, $other['total'] );
        $this->assertFalse( $other['done'] );
        $a = $this->attempt( $game, $solved );
        $b = $this->attempt( $game, $other );
        $this->assertSame( 0, (int) $b->timeanswer );
        $this->assert_grade( $game, (int) $a->auserid, 1, 1 );
        $this->assert_grade( $game, (int) $b->auserid, 0, 0 );
    }

    public function test_aduel_uses_shared_round_and_wrong_answer_is_final(): void {
        $game = $this->fixture( 'anagram', 'aduel', array( 'Pet' => 'CAT', 'Barks' => 'DOG', 'Flies' => 'BIRD', 'Swims' => 'FISH' ) );
        $first = $this->start( $game );
        $state = $first;
        $sequence = array();
        for ( $position = 1; $position <= 4; ++$position ) {
            $this->assertSame( $position, $state['position'] );
            $this->assertSame( 4, $state['wordcount'] );
            $this->assertNull( $state['opponent'] );
            $sequence[] = $state['clue'];
            $state = $this->solve( $game, $first, $state );
            $this->assertSame( $position, $state['total'] );
            if ( $position < 4 ) {
                $state = $this->ok( $this->action( $game, $first, 'next', $state ) );
            }
        }
        $this->assertCount( 4, array_unique( $sequence ) );
        $a = $this->attempt( $game, $state );
        $this->assert_grade( $game, (int) $a->auserid, 4, 4 );

        $second = $this->start( $game );
        $this->assertSame( $sequence[0], $second['clue'] );
        $this->assertSame( $first['letters'], $second['letters'] );
        $this->assertNull( $second['opponent'] );
        $order = array( 'order' => range( 0, count( $second['letters'] ) - 1 ) );
        $this->assertNotSame( $game['words'][$second['clue']], implode( '', $second['letters'] ) );
        $wrong = $this->ok( $this->action( $game, $second, 'submit', $second, $order ) );
        $this->assertTrue( $wrong['done'] );
        $this->assertFalse( $wrong['retry'] );
        $this->assertSame( 'wrong', $wrong['result'] );
        $this->assertSame( $game['words'][$second['clue']], $wrong['solution'] );
        $this->assertSame( 1, $wrong['opponent'] );
        $this->assertSame( 0, $wrong['bonus'] );
        $this->assertSame( 0, $wrong['total'] );
        $b = $this->attempt( $game, $wrong );
        $this->assertSame( (int) $a->roundid, (int) $b->roundid );
        $this->assertNotSame( (int) $a->auserid, (int) $b->auserid );
        $this->assertSame( 'wrong', $b->result );
        $this->assertGreaterThan( 0, (int) $b->timeanswer );
        $this->assert_grade( $game, (int) $a->auserid, 5, 4 );
        $this->assert_grade( $game, (int) $b->auserid, 0, 0 );
        $this->assertSame( $wrong, $this->ok( $this->action( $game, $second, 'submit', $second, $order ) ) );
        $this->assert_grade( $game, (int) $a->auserid, 5, 4 );
        $next = $this->ok( $this->action( $game, $second, 'next', $wrong ) );
        $this->assertSame( $sequence[1], $next['clue'] );
        $this->assertSame( 1, $this->count_rows( 'mmogame_anagram_rounds', $game ) );
    }

    public function test_launch_and_nonce_guards(): void {
        $this->assert_launch_guards( 'anagram' );
    }
}
