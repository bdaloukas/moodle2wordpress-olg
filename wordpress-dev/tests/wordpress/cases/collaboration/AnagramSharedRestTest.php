<?php
/** Shared Anagram: actual REST batches, seat ownership, masks, and persistent scores. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once dirname( __DIR__ ) . '/stations/StationTestCase.php';

final class OLG_AnagramSharedRestTest extends OLG_StationTestCase {
    protected function request( array $game, array $args, ?string $nonce = null ): WP_REST_Response {
        // The game type remains Anagram; only the transport endpoint differs.
        $game['type'] = 'anagram-shared';
        return parent::request( $game, $args, $nonce );
    }

    private function shared_game( string $mode ): array {
        return $this->station_fixture( 'anagram', $mode, array( 'White drink' => 'ΓΑΛΑ' ) );
    }

    private function shared_command( array $game, array $keys, string $action, array $board = array(), array $events = array() ): array {
        return $this->data( $this->request( $game, array(
            'action' => $action, 'sessionkeys' => $keys, 'roundkey' => $board['key'] ?? '',
            'revision' => $board['revision'] ?? 0, 'events' => $events,
        ) ) );
    }

    private function open_shared( array $game, array $keys ): array {
        $out = $this->ok( $this->shared_command( $game, $keys, 'open' ) );
        $this->assertSame( 1, $out['period'] );
        $this->assertSame( 1, $out['state'] );
        $board = $out['board'];
        $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $board['key'] );
        $this->assertSame( 0, $board['revision'] );
        $this->assertSame( 1, $board['number'] );
        $this->assertSame( $game['mode'], $board['mode'] );
        $this->assertCount( count( $keys ), $board['players'] );
        $this->assertFalse( $board['closed'] );
        $this->assertSame( '', $board['solution'] );
        $this->assertArrayNotHasKey( 'answers', $board );
        $this->assertNotSame( 'ΓΑΛΑ', implode( '', $board['letters'] ) );
        return $board;
    }

    private function tile_order( array $board ): array {
        $remaining = $board['letters'];
        $order = array();
        foreach ( preg_split( '//u', 'ΓΑΛΑ', -1, PREG_SPLIT_NO_EMPTY ) as $letter ) {
            $i = array_search( $letter, $remaining, true );
            $this->assertNotFalse( $i );
            $order[] = $i;
            unset( $remaining[$i] );
        }
        $this->assertSame( array(), $remaining );
        return $order;
    }

    private function submission( array $board, int $seat, array $order, bool $skip = false ): array {
        return array( 'seat' => $seat, 'key' => $board['players'][$seat]['key'], 'order' => $order, 'skip' => $skip );
    }

    private function picks( array $board, array $seats ): array {
        $events = array();
        foreach ( $this->tile_order( $board ) as $tile ) {
            $owners = array_values( array_filter( $seats, static fn($seat) => in_array( $tile, $board['players'][$seat]['tileids'], true ) ) );
            $this->assertCount( 1, $owners );
            $seat = $owners[0];
            $events[] = array( 'seat' => $seat, 'key' => $board['players'][$seat]['key'], 'op' => 'pick', 'tile' => $tile );
        }
        return $events;
    }

    private function shared_member( array $game, array $board, int $seat ): stdClass {
        return $this->record( 'mmogame_anagram_shared_seats', 'mmogameid = ? AND attemptkey = ?',
            array( $game['id'], $board['players'][$seat]['key'] ) );
    }

    private function shared_event( array $game, array $board, int $seat, int $revision, int $index, string $outcome, ?int $correct = null ): void {
        $m = $this->shared_member( $game, $board, $seat );
        $e = $this->record( 'mmogame_learning_events', 'mmogameid = ? AND memberid = ? AND revision = ? AND event_index = ?',
            array( $game['id'], (int) $m->id, $revision, $index ) );
        $this->assertSame( 'anagram_shared', $e->source_type );
        $this->assertSame( 'shared', $e->scopekind );
        $this->assertSame( $outcome, $e->outcome );
        $this->assertSame( $correct, null === $e->iscorrect ? null : (int) $e->iscorrect );
        $this->assertSame( $game['questions']['White drink'], (int) $e->queryid );
    }

    private function shared_round( array $game, array $board ): stdClass {
        return $this->record( 'mmogame_anagram_shared_words', 'mmogameid = ? AND roundkey = ?', array( $game['id'], $board['key'] ) );
    }

    public function test_splitrace_first_finish_and_same_batch_tie(): void {
        $game = $this->shared_game( 'splitrace' );
        $keys = $this->admission( $game, 2 );
        $other = $this->admission( $game, 2 );
        $this->expect_error( 'invalid_session', $this->shared_command( $game, array( $keys[0], $other[1] ), 'open' ) );
        $board = $this->open_shared( $game, $keys );
        $order = $this->tile_order( $board );
        $bad = $this->submission( $board, 0, $order );
        $bad['key'] = $board['players'][1]['key'];
        $this->expect_error( 'invalid_attempt', $this->shared_command( $game, $keys, 'submit', $board, array( $bad ) ) );
        $this->assertSame( 0, $this->count_rows( 'mmogame_learning_events', $game ) );
        $first = $this->submission( $board, 0, $order );
        $waiting = $this->ok( $this->shared_command( $game, $keys, 'submit', $board, array( $first ) ) );
        $partial = $waiting['board'];
        $this->assertFalse( $partial['closed'] );
        $this->assertSame( 1, $partial['done'] );
        $this->assertSame( '', $partial['solution'] );
        $this->assertSame( 'racelocked', $partial['players'][0]['result'] );
        $this->assertArrayNotHasKey( 'answer', $partial['players'][0] );
        $this->assertSame( array( 0, 0 ), $waiting['scores'] );
        $replay = $this->ok( $this->shared_command( $game, $keys, 'submit', $board, array( $first ) ) );
        $this->assertSame( 'stale', $replay['feedback'] );
        $this->assertSame( $partial, $replay['board'] );
        $this->assertSame( 1, $this->count_rows( 'mmogame_learning_events', $game ) );
        $result = $this->ok( $this->shared_command( $game, $keys, 'submit', $partial,
            array( $this->submission( $partial, 1, $order ) ) ) );
        $closed = $result['board'];
        $this->assertTrue( $closed['closed'] );
        $this->assertSame( 'ΓΑΛΑ', $closed['solution'] );
        $this->assertSame( 'racefirst', $closed['players'][0]['result'] );
        $this->assertSame( 'correct', $closed['players'][1]['result'] );
        $this->assertSame( array( 2, 1 ), $result['scores'] );
        $this->assertSame( array( 1, 1 ), $result['mastered'] );
        $a = $this->shared_member( $game, $closed, 0 );
        $b = $this->shared_member( $game, $closed, 1 );
        $this->assertSame( 2, (int) $a->points );
        $this->assertSame( 1, (int) $b->points );
        $this->assert_grade( $game, (int) $a->auserid, 2, 1 );
        $this->assert_grade( $game, (int) $b->auserid, 1, 1 );
        $this->shared_event( $game, $closed, 0, 0, 0, 'submitted' );
        $this->shared_event( $game, $closed, 1, 1, 0, 'submitted' );
        $this->assertGreaterThan( 0, (int) $this->shared_round( $game, $closed )->finished );

        $next = $this->ok( $this->shared_command( $game, $keys, 'next', $closed ) )['board'];
        $this->assertSame( 2, $next['number'] );
        $this->assertNotSame( $closed['key'], $next['key'] );
        $order = $this->tile_order( $next );
        // Reversed event order must not create artificial priority within a batch.
        $tie = $this->ok( $this->shared_command( $game, $keys, 'submit', $next,
            array( $this->submission( $next, 1, $order ), $this->submission( $next, 0, $order ) ) ) );
        $this->assertSame( array( 'racetie', 'racetie' ), array_column( $tie['board']['players'], 'result' ) );
        $this->assertSame( array( 4, 3 ), $tie['scores'] );
        $this->assert_grade( $game, (int) $a->auserid, 4, 1 );
        $this->assert_grade( $game, (int) $b->auserid, 3, 1 );
        $this->shared_event( $game, $tie['board'], 1, 0, 0, 'submitted' );
        $this->shared_event( $game, $tie['board'], 0, 0, 1, 'submitted' );
        $this->assertSame( 4, $this->count_rows( 'mmogame_learning_events', $game ) );
    }

    public function test_splitcoop_rejects_entire_bad_batch_and_scores_one_team_point(): void {
        $game = $this->shared_game( 'splitcoop' );
        $keys = $this->admission( $game, 2 );
        $board = $this->open_shared( $game, $keys );
        $picks = $this->picks( $board, array( 0, 1 ) );
        // Second event incorrectly claims a tile assigned to the other seat.
        $bad = $picks[1];
        $bad['seat'] = 1 - $bad['seat'];
        $bad['key'] = $board['players'][$bad['seat']]['key'];
        $this->expect_error( 'invalid_parameter', $this->shared_command( $game, $keys, 'move', $board, array( $picks[0], $bad ) ) );
        $this->assertSame( $board, $this->ok( $this->shared_command( $game, $keys, 'sync' ) )['board'] );
        $this->assertSame( 0, $this->count_rows( 'mmogame_learning_events', $game ) );
        $result = $this->ok( $this->shared_command( $game, $keys, 'move', $board, $picks ) );
        $done = $result['board'];
        $this->assertTrue( $done['closed'] );
        $this->assertSame( 'correct', $done['result'] );
        $this->assertSame( 'ΓΑΛΑ', $done['solution'] );
        $this->assertSame( 1, $done['revision'] );
        $this->assertSame( array( 1, 0 ), $result['teamscores'] );
        $this->assertSame( array(), $result['scores'] );
        $row = $this->shared_round( $game, $done );
        $this->assertSame( 1, (int) $row->scorea );
        $this->assertGreaterThan( 0, (int) $row->finished );
        foreach ( $picks as $i => $e ) {
            $this->shared_event( $game, $done, $e['seat'], 0, $i, 'accepted' );
        }
        $retry = $this->ok( $this->shared_command( $game, $keys, 'move', $board, $picks ) );
        $this->assertSame( 'stale', $retry['feedback'] );
        $this->assertSame( $done, $retry['board'] );
        $this->assertSame( 4, $this->count_rows( 'mmogame_learning_events', $game ) );
        $this->assertSame( 0, $this->count_rows( 'mmogame_aa_grades', $game ) );
    }

    public function test_splitrelay_only_active_seat_can_submit(): void {
        $game = $this->shared_game( 'splitrelay' );
        $keys = $this->admission( $game, 2 );
        $board = $this->open_shared( $game, $keys );
        $this->assertSame( 0, $board['turn'] );
        $order = $this->tile_order( $board );
        $this->expect_error( 'invalid_parameter', $this->shared_command( $game, $keys, 'submit', $board,
            array( $this->submission( $board, 1, $order ) ) ) );
        $passed = $this->ok( $this->shared_command( $game, $keys, 'submit', $board,
            array( $this->submission( $board, 0, array(), true ) ) ) )['board'];
        $this->assertFalse( $passed['closed'] );
        $this->assertSame( 1, $passed['turn'] );
        $this->assertSame( 'passed', $passed['last'] );
        $this->assertFalse( $passed['players'][0]['active'] );
        $this->assertTrue( $passed['players'][1]['active'] );
        $result = $this->ok( $this->shared_command( $game, $keys, 'submit', $passed,
            array( $this->submission( $passed, 1, $order ) ) ) );
        $this->assertTrue( $result['board']['closed'] );
        $this->assertSame( 'correct', $result['board']['last'] );
        $this->assertSame( array( 1, 0 ), $result['teamscores'] );
        $this->shared_event( $game, $result['board'], 0, 0, 0, 'skipped' );
        $this->shared_event( $game, $result['board'], 1, 1, 0, 'correct', 1 );
        $this->assertSame( 2, $this->count_rows( 'mmogame_learning_events', $game ) );
    }

    public function test_majority_waits_for_all_ballots_then_accepts_two_of_three(): void {
        $game = $this->shared_game( 'majority' );
        $keys = $this->admission( $game, 3 );
        $board = $this->open_shared( $game, $keys );
        $order = $this->tile_order( $board );
        $this->assertSame( 2, $board['threshold'] );
        $partial = $this->ok( $this->shared_command( $game, $keys, 'submit', $board,
            array( $this->submission( $board, 0, $order ), $this->submission( $board, 1, $order ) ) ) )['board'];
        $this->assertFalse( $partial['closed'] );
        $this->assertSame( 2, $partial['done'] );
        $this->assertSame( array(), $partial['proposals'] );
        $this->assertSame( '', $partial['solution'] );
        $result = $this->ok( $this->shared_command( $game, $keys, 'submit', $partial,
            array( $this->submission( $partial, 2, range( 0, count( $order ) - 1 ) ) ) ) );
        $this->assertTrue( $result['board']['closed'] );
        $this->assertSame( 2, $result['board']['support'] );
        $this->assertSame( 'ΓΑΛΑ', $result['board']['answer'] );
        $this->assertSame( array( 1, 0 ), $result['teamscores'] );
        $this->assertSame( 3, $this->count_rows( 'mmogame_learning_events', $game ) );
        $this->shared_event( $game, $result['board'], 2, 1, 0, 'submitted' );
    }

    public function test_unanimity_disagreement_reopens_ballot_without_score(): void {
        $game = $this->shared_game( 'unanimity' );
        $keys = $this->admission( $game, 2 );
        $board = $this->open_shared( $game, $keys );
        $order = $this->tile_order( $board );
        $wrong = range( 0, count( $order ) - 1 );
        $round = $this->ok( $this->shared_command( $game, $keys, 'submit', $board,
            array( $this->submission( $board, 0, $order ), $this->submission( $board, 1, $wrong ) ) ) );
        $revote = $round['board'];
        $this->assertFalse( $revote['closed'] );
        $this->assertSame( 2, $revote['ballot'] );
        $this->assertSame( 0, $revote['done'] );
        $this->assertSame( array( 0, 0 ), $round['teamscores'] );
        $this->assertSame( array( $order, $wrong ), array_column( $revote['proposals'], 'order' ) );
        $final = $this->ok( $this->shared_command( $game, $keys, 'submit', $revote,
            array( $this->submission( $revote, 0, $order ), $this->submission( $revote, 1, $order ) ) ) );
        $this->assertTrue( $final['board']['closed'] );
        $this->assertSame( 'correct', $final['board']['result'] );
        $this->assertSame( 2, $final['board']['support'] );
        $this->assertSame( array( 1, 0 ), $final['teamscores'] );
        $this->assertSame( 4, $this->count_rows( 'mmogame_learning_events', $game ) );
    }

    public function test_splitteamrace_hides_first_team_answer_until_both_finish(): void {
        $game = $this->shared_game( 'splitteamrace' );
        $keys = $this->admission( $game, 4 );
        $board = $this->open_shared( $game, $keys );
        $this->assertSame( array( 0, 2 ), $board['teams'][0]['seats'] );
        $this->assertSame( array( 1, 3 ), $board['teams'][1]['seats'] );
        $first = $this->picks( $board, array( 0, 2 ) );
        $partial = $this->ok( $this->shared_command( $game, $keys, 'move', $board, $first ) );
        $waiting = $partial['board'];
        $this->assertTrue( $waiting['teams'][0]['finished'] );
        $this->assertFalse( $waiting['teams'][1]['finished'] );
        $this->assertFalse( $waiting['closed'] );
        $this->assertSame( array(), $waiting['teams'][0]['order'] );
        $this->assertSame( '', $waiting['teams'][0]['answer'] );
        $this->assertSame( array( 0, 0 ), $partial['teamscores'] );
        $second = $this->picks( $waiting, array( 1, 3 ) );
        $result = $this->ok( $this->shared_command( $game, $keys, 'move', $waiting, $second ) );
        $done = $result['board'];
        $this->assertTrue( $done['closed'] );
        $this->assertSame( 'ΓΑΛΑ', $done['solution'] );
        $this->assertSame( array( 2, 1 ), $result['teamscores'] );
        $this->assertSame( array( 'racefirst', 'correct' ), array_column( $done['teams'], 'result' ) );
        $row = $this->shared_round( $game, $done );
        $this->assertSame( 2, (int) $row->scorea );
        $this->assertSame( 1, (int) $row->scoreb );
        foreach ( $second as $i => $e ) {
            $this->shared_event( $game, $done, $e['seat'], 1, $i, 'accepted' );
        }
        $this->assertSame( 8, $this->count_rows( 'mmogame_learning_events', $game ) );
    }
}
