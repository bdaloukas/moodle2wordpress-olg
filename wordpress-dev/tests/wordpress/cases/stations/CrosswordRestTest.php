<?php
/** Crossword real REST scoring, replay and shared-screen ownership. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once __DIR__ . '/StationTestCase.php';

final class OLG_CrosswordRestTest extends OLG_StationTestCase {
    public function test_alone_retry_reveal_and_persisted_learning_events(): void {
        $game = $this->station_fixture( 'crossword', 'alone', array( 'Pet' => 'CAT', 'Faucet' => 'TAP' ), array( 'words' => 2 ) );
        $player = $this->start( $game );
        $this->assertCount( 2, $player['grid'] );
        $this->assertSame( 0, $player['revision'] );
        $this->assertFalse( $player['done'] );
        foreach ( $player['grid'] as $entry ) {
            $this->assertArrayNotHasKey( 'word', $entry );
            $this->assertSame( 'open', $entry['status'] );
        }
        $first = $player['grid'][0];
        $last = $player['grid'][1];
        $this->expect_error( 'finish_grid', $this->action( $game, $player, 'next', $player ) );
        $this->expect_error( 'invalid_letters', $this->action( $game, $player, 'submit', $player,
            array( 'word' => $first['id'], 'answer' => 'Z' ) ) );
        $args = array( 'word' => $first['id'], 'answer' => 'ZZZ' );
        $wrong = $this->ok( $this->action( $game, $player, 'submit', $player, $args ) );
        $this->assertSame( 'wrong', $wrong['result'] );
        $this->assertSame( 1, $wrong['revision'] );
        $this->assertSame( 0, $wrong['points'] );
        $row = $this->member( $game, $wrong );
        $results = json_decode( $row->results, true, 512, JSON_THROW_ON_ERROR );
        $this->assertSame( 1, $results[$first['id']]['errors'] );
        $this->assertSame( 0, $results[$first['id']]['first'] );
        $this->assertSame( $first['id'], (int) $this->event( $game, (int) $row->id, 0, 'wrong', 0 )->queryid );
        $replay = $this->ok( $this->action( $game, $player, 'submit', $player, $args ) );
        $this->assertSame( 1, $replay['revision'] );
        $this->assertEquals( $row, $this->member( $game, $replay ) );
        $this->assertSame( 1, $this->count_rows( 'mmogame_learning_events', $game ) );

        $correct = $this->ok( $this->action( $game, $player, 'submit', $wrong,
            array( 'word' => $first['id'], 'answer' => strtolower( $game['words'][$first['clue']] ) ) ) );
        $this->assertSame( 'correct', $correct['result'] );
        $this->assertSame( 2, $correct['revision'] );
        $this->assertSame( 1, $correct['points'] );
        $this->assertCount( 3, (array) $correct['locked'] );
        $this->event( $game, (int) $row->id, 1, 'correct', 1 );
        $finished = $this->ok( $this->action( $game, $player, 'reveal', $correct, array( 'word' => $last['id'] ) ) );
        $this->assertTrue( $finished['done'] );
        $this->assertTrue( $finished['canNext'] );
        $this->assertSame( 'revealed', $finished['result'] );
        $this->assertSame( 1, $finished['total'] );
        $this->assertSame( 3, $finished['revision'] );
        $saved = $this->member( $game, $finished );
        $this->assertSame( 1, (int) $saved->finishorder );
        $this->assert_grade( $game, (int) $saved->auserid, 1, 1 );
        $this->event( $game, (int) $saved->id, 2, 'revealed', null );
        $this->assertSame( 3, $this->count_rows( 'mmogame_learning_events', $game ) );

        $next = $this->ok( $this->action( $game, $player, 'next', $finished ) );
        $this->assertNotSame( $finished['attemptkey'], $next['attemptkey'] );
        $this->assertSame( 0, $next['revision'] );
        $this->assertSame( 1, $next['total'] );
        $again = $this->ok( $this->action( $game, $player, 'next', $finished ) );
        $this->assertSame( $next['attemptkey'], $again['attemptkey'] );
        $this->assertSame( 2, $this->count_rows( 'mmogame_crossword_rounds', $game ) );
        $this->assertSame( 3, $this->count_rows( 'mmogame_learning_events', $game ) );
    }

    public function test_cooperative_clues_are_owned_and_both_seats_must_finish(): void {
        $game = $this->station_fixture( 'crossword', 'cooperative', array( 'Pet' => 'CAT', 'Faucet' => 'TAP' ), array( 'words' => 2 ) );
        $guid = $this->device_guid();
        $first = $this->start( $game, $guid, 0 );
        $second = $this->start( $game, $guid, 1 );
        $this->assert_separate_seats( $game, $first, $second );
        $this->assertSame( $first['gridid'], $second['gridid'] );
        $mine = array_values( array_filter( $first['grid'], static fn($e) => $e['owned'] ) );
        $theirs = array_values( array_filter( $second['grid'], static fn($e) => $e['owned'] ) );
        $this->assertCount( 1, $mine );
        $this->assertCount( 1, $theirs );
        $this->expect_error( 'invalid_word', $this->action( $game, $first, 'reveal', $first, array( 'word' => $theirs[0]['id'] ) ) );
        $solved = $this->ok( $this->action( $game, $first, 'submit', $first,
            array( 'word' => $mine[0]['id'], 'answer' => $game['words'][$mine[0]['clue']] ) ) );
        $this->assertTrue( $solved['done'] );
        $this->assertFalse( $solved['canNext'] );
        $this->expect_error( 'finish_grid', $this->action( $game, $first, 'next', $solved ) );
        $other = $this->ok( $this->action( $game, $second, 'current' ) );
        $this->assertSame( 0, $other['points'] );
        $this->assertCount( 3, (array) $other['locked'] );
        $finished = $this->ok( $this->action( $game, $second, 'submit', $other,
            array( 'word' => $theirs[0]['id'], 'answer' => $game['words'][$theirs[0]['clue']] ) ) );
        $this->assertTrue( $finished['canNext'] );
        $this->assertSame( 2, $finished['team'] );
        $this->assertTrue( $this->ok( $this->action( $game, $first, 'current' ) )['canNext'] );
        $a = $this->member( $game, $solved );
        $b = $this->member( $game, $finished );
        $this->assert_grade( $game, (int) $a->auserid, 1, 1 );
        $this->assert_grade( $game, (int) $b->auserid, 1, 1 );
        $this->assertSame( 'shared', $this->event( $game, (int) $a->id, 0, 'correct', 1 )->scopekind );
        $this->assertSame( 'shared', $this->event( $game, (int) $b->id, 0, 'correct', 1 )->scopekind );
        $this->assertSame( 2, $this->count_rows( 'mmogame_learning_events', $game ) );
    }
}
