<?php
/** Real REST dispatch and durable Hangman state, without a browser. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once __DIR__ . '/WordgameTestCase.php';

final class OLG_HangmanRestTest extends OLG_WordgameTestCase {
    private function guess( array $game, array $player, array $state, string $letter ): array {
        return $this->ok( $this->action( $game, $player, 'guess', $state, array( 'letter' => $letter ) ) );
    }

    private function solve_english( array $game, array $player, array $state ): array {
        $this->assertArrayHasKey( $state['clue'], $game['words'] );
        foreach ( array_unique( str_split( $game['words'][$state['clue']] ) ) as $letter ) {
            $state = $this->guess( $game, $player, $state, $letter );
        }
        $this->assertTrue( $state['done'] );
        $this->assertTrue( $state['won'] );
        return $state;
    }

    public function test_alone_greek_letters_score_and_replayed_requests(): void {
        $game = $this->fixture( 'hangman', 'alone', array( 'White drink' => 'γάλα' ) );
        $player = $this->start( $game );
        $this->assertSame( 'el', $player['lang'] );
        $this->assertSame( '____', $player['word'] );
        $this->assertFalse( $player['done'] );
        $this->assertSame( 0, $player['total'] );
        $this->assertStringNotContainsString( 'γάλα', wp_json_encode( $player, JSON_UNESCAPED_UNICODE ) );
        $this->expect_error( 'finish_word', $this->action( $game, $player, 'next', $player ) );

        $state = $this->guess( $game, $player, $player, 'Β' );
        $this->assertSame( 1, $state['errors'] );
        $this->assertSame( $state, $this->guess( $game, $player, $state, 'β' ) );
        $state = $this->guess( $game, $player, $state, 'ά' );
        $this->assertSame( '_Α_Α', $state['word'] );
        $this->assertSame( $state, $this->guess( $game, $player, $state, 'Α' ) );
        $state = $this->guess( $game, $player, $state, 'γ' );
        $state = $this->guess( $game, $player, $state, 'λ' );
        $this->assertTrue( $state['done'] );
        $this->assertTrue( $state['won'] );
        $this->assertSame( 'γάλα', $state['word'] );
        $this->assertSame( 5, $state['points'] );
        $this->assertSame( 5, $state['total'] );
        $saved = $this->attempt( $game, $state );
        $this->assertSame( $game['questions']['White drink'], (int) $saved->queryid );
        $this->assertSame( 'ΒΑΓΛ', $saved->letters );
        $this->assertSame( 1, (int) $saved->errors );
        $this->assertSame( 1, (int) $saved->iscorrect );
        $this->assertSame( 5, (int) $saved->score );
        $this->assertGreaterThan( 0, (int) $saved->timeanswer );
        $this->assert_grade( $game, (int) $saved->auserid, 5, 1 );
        $this->assertSame( $state, $this->guess( $game, $player, $state, 'λ' ) );
        $this->assertEquals( $saved, $this->attempt( $game, $state ) );
        $this->assert_grade( $game, (int) $saved->auserid, 5, 1 );

        $next = $this->ok( $this->action( $game, $player, 'next', $state ) );
        $this->assertNotSame( $state['attemptkey'], $next['attemptkey'] );
        $this->assertSame( '____', $next['word'] );
        $this->assertSame( 5, $next['total'] );
        $this->expect_error( 'stale_attempt', $this->action( $game, $player, 'guess', $state, array( 'letter' => 'Γ' ) ) );
        $this->assertSame( $next, $this->ok( $this->action( $game, $player, 'next', $state ) ) );
        $this->assertSame( 2, $this->count_rows( 'mmogame_hangman_attempts', $game ) );
    }

    public function test_alone_loss_and_invalid_letter(): void {
        $game = $this->fixture( 'hangman', 'alone', array( 'Pet' => 'CAT' ) );
        $player = $this->start( $game );
        $this->expect_error( 'invalid_letter', $this->action( $game, $player, 'guess', $player, array( 'letter' => 'AB' ) ) );
        $state = $player;
        foreach ( str_split( 'BDEFGH' ) as $index => $letter ) {
            $state = $this->guess( $game, $player, $state, $letter );
            $this->assertSame( $index + 1, $state['errors'] );
            $this->assertSame( 5 === $index, $state['done'] );
        }
        $this->assertFalse( $state['won'] );
        $this->assertSame( 'CAT', $state['word'] );
        $this->assertSame( 0, $state['points'] );
        $this->assertSame( 0, $state['total'] );
        $saved = $this->attempt( $game, $state );
        $this->assertGreaterThan( 0, (int) $saved->timeanswer );
        $this->assertSame( 0, (int) $saved->iscorrect );
        $this->assertSame( 6, (int) $saved->errors );
        $this->assertSame( 'BDEFGH', $saved->letters );
        $this->assert_grade( $game, (int) $saved->auserid, 0, 0 );
        $this->assertSame( $state, $this->guess( $game, $player, $state, 'C' ) );
    }

    public function test_split_seats_have_independent_attempts_and_grades(): void {
        $game = $this->fixture( 'hangman', 'split', array( 'Pet' => 'CAT' ) );
        $guid = bin2hex( random_bytes( 16 ) );
        $first = $this->start( $game, $guid, 0 );
        $second = $this->start( $game, $guid, 1 );
        $this->assert_separate_seats( $game, $first, $second );
        $this->expect_error( 'stale_attempt', $this->action( $game, $first, 'guess', $second, array( 'letter' => 'C' ) ) );
        $solved = $this->solve_english( $game, $first, $first );
        $this->assertSame( 6, $solved['total'] );
        $other = $this->ok( $this->action( $game, $second, 'current' ) );
        $this->assertSame( '___', $other['word'] );
        $this->assertSame( '', $other['used'] );
        $this->assertSame( 0, $other['total'] );
        $a = $this->attempt( $game, $solved );
        $b = $this->attempt( $game, $other );
        $this->assertSame( 0, (int) $b->timeanswer );
        $this->assert_grade( $game, (int) $a->auserid, 6, 1 );
        $this->assert_grade( $game, (int) $b->auserid, 0, 0 );
    }

    public function test_aduel_uses_same_four_words_and_updates_absent_opponent_grade(): void {
        $game = $this->fixture( 'hangman', 'aduel', array( 'Pet' => 'CAT', 'Barks' => 'DOG', 'Flies' => 'BIRD', 'Swims' => 'FISH' ) );
        $first = $this->start( $game );
        $state = $first;
        $sequence = array();
        for ( $position = 1; $position <= 4; ++$position ) {
            $this->assertSame( $position, $state['position'] );
            $this->assertSame( 4, $state['duellength'] );
            $this->assertNull( $state['opponentscore'] );
            $sequence[] = $state['clue'];
            $state = $this->solve_english( $game, $first, $state );
            $this->assertSame( 6 * $position, $state['total'] );
            if ( $position < 4 ) {
                $state = $this->ok( $this->action( $game, $first, 'next', $state ) );
            }
        }
        $this->assertCount( 4, array_unique( $sequence ) );
        $a = $this->attempt( $game, $state );
        $this->assert_grade( $game, (int) $a->auserid, 24, 4 );

        $second = $this->start( $game );
        $this->assertSame( $sequence[0], $second['clue'] );
        $this->assertNull( $second['opponentscore'] );
        $state = $this->guess( $game, $second, $second, 'Z' );
        $state = $this->solve_english( $game, $second, $state );
        $this->assertSame( 5, $state['points'] );
        $this->assertSame( 6, $state['opponentscore'] );
        $this->assertSame( 0, $state['bonus'] );
        $this->assertSame( 5, $state['total'] );
        $b = $this->attempt( $game, $state );
        $this->assertSame( (int) $a->seriesid, (int) $b->seriesid );
        $this->assertNotSame( (int) $a->auserid, (int) $b->auserid );
        $this->assert_grade( $game, (int) $a->auserid, 26, 4 );
        $this->assert_grade( $game, (int) $b->auserid, 5, 1 );
        $this->assertSame( $state, $this->guess( $game, $second, $state, 'Z' ) );
        $this->assert_grade( $game, (int) $a->auserid, 26, 4 );
        $next = $this->ok( $this->action( $game, $second, 'next', $state ) );
        $this->assertSame( $sequence[1], $next['clue'] );
        $this->assertSame( 1, $this->count_rows( 'mmogame_hangman_series', $game ) );
    }

    public function test_step_teacher_controls_round_and_reveal(): void {
        $game = $this->fixture( 'hangman', 'step', array( 'Pet' => 'CAT', 'Barks' => 'DOG' ) );
        $student = $this->start( $game );
        $this->assertSame( 'waiting', $student['stepstate'] );
        $this->assertSame( 0, $this->count_rows( 'mmogame_hangman_attempts', $game ) );

        // Direct service call: tests teacher state transitions, not the admin endpoint/capability.
        $teacher = new MmoGame_Hangman_Service( new MmoGame_Hangman_Store() );
        $this->assertSame( array( 'ok' => true ), $teacher->teacher( $game['id'], 1, 0, 'start' ) );
        $state = $this->ok( $this->action( $game, $student, 'current' ) );
        $this->assertSame( 'guessing', $state['stepstate'] );
        $this->assertSame( 1, $state['stepround'] );
        $this->assertSame( '___', $state['word'] );
        $saved = $this->attempt( $game, $state );
        $series = (int) $saved->seriesid;
        $this->assertGreaterThan( 0, $series );
        $this->expect_error( 'stale_round', $teacher->teacher( $game['id'], 1, 0, 'reveal' ) );
        $this->expect_error( 'invalid_action', $teacher->teacher( $game['id'], 1, $series, 'next' ) );
        $this->assertSame( $state, $this->ok( $this->action( $game, $student, 'next', $state ) ) );
        $this->assertSame( array( 'ok' => true ), $teacher->teacher( $game['id'], 1, $series, 'reveal' ) );
        $revealed = $this->ok( $this->action( $game, $student, 'current' ) );
        $this->assertSame( 'reveal', $revealed['stepstate'] );
        $this->assertSame( $game['words'][$state['clue']], $revealed['word'] );
        $this->assertTrue( $revealed['done'] );
        $this->assertFalse( $revealed['won'] );
        $this->assertSame( 0, $revealed['total'] );
        $this->assertSame( $revealed, $this->guess( $game, $student, $revealed, 'C' ) );
        $this->assertGreaterThan( 0, (int) $this->attempt( $game, $revealed )->timeanswer );
        $late = $this->start( $game );
        $this->assertSame( 'reveal', $late['stepstate'] );
        $this->assertSame( '', $late['attemptkey'] );
        $this->assertSame( 1, $this->count_rows( 'mmogame_hangman_attempts', $game ) );
        $this->assertSame( array( 'ok' => true ), $teacher->teacher( $game['id'], 1, $series, 'next' ) );
        $next = $this->ok( $this->action( $game, $student, 'current' ) );
        $this->assertSame( 2, $next['stepround'] );
        $this->assertNotSame( $state['attemptkey'], $next['attemptkey'] );
        $this->assertNotSame( $state['clue'], $next['clue'] );
        $this->assertSame( 'guessing', $next['stepstate'] );
        $this->assertSame( $next, $this->guess( $game, $student, $state, 'C' ) );
        $this->assert_grade( $game, (int) $saved->auserid, 0, 0 );
    }

    public function test_launch_and_nonce_guards(): void {
        $this->assert_launch_guards( 'hangman' );
    }
}
