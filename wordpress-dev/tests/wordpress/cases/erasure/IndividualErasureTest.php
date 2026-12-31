<?php
/** Native lifetime and individual erasure; no live data or uninstall. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once __DIR__ . '/ErasureTestCase.php';

final class OLG_IndividualErasureTest extends OLG_ErasureTestCase {
    private function quiz_rpc( string $method, array $args ): WP_REST_Response {
        $request = new WP_REST_Request( 'POST', '/octopus-learning-games/v1/ajax' );
        $request->set_header( 'Content-Type', 'application/json' );
        $request->set_body( wp_json_encode( array( 'methodname' => $method, 'args' => $args ) ) );
        $result = rest_do_request( $request );
        $this->assertInstanceOf( WP_REST_Response::class, $result );
        return $result;
    }

    private function quiz_call( string $method, array $args ): array {
        $response = $this->quiz_rpc( $method, $args );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $body = $response->get_data();
        $this->assertArrayHasKey( 'data', $body );
        $data = is_string( $body['data'] ) ? json_decode( $body['data'], true, 64, JSON_THROW_ON_ERROR ) : $body['data'];
        $this->assertIsArray( $data );
        return $this->ok( $data );
    }

    private function quiz_admit( array $game, string $guid ): stdClass {
        $out = $this->quiz_call( 'mmogame_start_session', array(
            'mmogameid' => $game['id'], 'kinduser' => 'guid', 'session' => $this->launch( $game ),
            'user' => $guid, 'avatars' => 0, 'colorpalettes' => 0,
        ) );
        $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $out['sessionkey'] );
        return $this->record( 'mmogame_aa_users', 'mmogameid = ? AND sessionkey = ?', array( $game['id'], $out['sessionkey'] ) );
    }

    private function quiz_answer( array $game, stdClass $actor, int $period ): void {
        $attempt = $this->quiz_call( 'mmogame_quiz_get_attempt', array( 'sessionkey' => $actor->sessionkey ) );
        $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $attempt['attemptkey'] );
        $row = $this->record( 'mmogame_quiz_attempts', 'mmogameid = ? AND attemptkey = ?',
            array( $game['id'], $attempt['attemptkey'] ) );
        $this->assertSame( $period, (int) $row->numgame );
        $correct = $this->quiz_call( 'mmogame_quiz_set_answer', array(
            'sessionkey' => $actor->sessionkey, 'attemptkey' => $attempt['attemptkey'],
            'answer' => (string) $game['options'][(int) $row->queryid][1], 'subcommand' => '',
        ) );
        $this->assertSame( 1, (int) $correct['iscorrect'] );
    }

    public function test_quiz_erasure_removes_real_attempts_in_all_periods_and_scope(): void {
        $game = $this->report_quiz();
        $other = $this->report_quiz();
        $guid = $this->device_guid();
        $a = $this->quiz_admit( $game, $guid );
        $b = $this->quiz_admit( $game, $this->device_guid() );
        $foreign = $this->quiz_admit( $other, $guid );
        $this->assertNotSame( (int) $foreign->id, (int) $a->id );
        $this->quiz_answer( $game, $a, 1 );
        $this->quiz_answer( $game, $b, 1 );
        $this->quiz_answer( $other, $foreign, 1 );
        $this->new_period( $game, 1 );
        $again = $this->quiz_admit( $game, $guid );
        $this->assertSame( (int) $a->id, (int) $again->id );
        $this->quiz_answer( $game, $again, 2 );
        $extra = array( 'mmogame_quiz_attempts' );
        $untouched = $this->snapshot_user( $other, (int) $foreign->id, $extra );
        $this->assertCount( 2, $this->rows_for( 'mmogame_quiz_attempts', $game, (int) $a->id ) );

        $this->erase_one_and_preserve_other( $game, (int) $a->id, (int) $b->id, $extra );
        $this->assertEquals( $untouched, $this->snapshot_user( $other, (int) $foreign->id, $extra ) );
        $denied = $this->quiz_rpc( 'mmogame_quiz_get_attempt', array( 'sessionkey' => $again->sessionkey ) );
        $this->assertSame( 403, $denied->get_status() );
        $this->assertSame( 'mmogame_invalid_sessionkey', $denied->get_data()['code'] );
        $this->assertCount( 1, $this->report_csv( $game, 1, 'quiz_attempts' ) );
        $this->assertSame( array(), $this->report_csv( $game, 2, 'quiz_attempts' ) );

        // Full history reset is a separate operation: all attempts/grades disappear,
        // but the game, current period and surviving admission identity are retained.
        $this->erase_game_data( $game, null );
        foreach ( array( 'mmogame_quiz_attempts', 'mmogame_aa_grades', 'mmogame_aa_stats' ) as $table ) {
            $this->assertSame( array(), $this->rows_for( $table, $game ) );
        }
        $this->assertCount( 1, $this->rows_for( 'mmogame_aa_users', $game ) );
        $this->assertSame( 2, (int) $this->report_game( $game )->numgame );
        $this->assertEquals( $untouched, $this->snapshot_user( $other, (int) $foreign->id, $extra ) );
    }

    public function test_crossword_erasure_sweeps_historic_events_and_does_not_affect_another_game(): void {
        $words = array( 'Pet' => 'CAT', 'Faucet' => 'TAP' );
        $game = $this->station_fixture( 'crossword', 'alone', $words, array( 'words' => 2 ) );
        $other = $this->station_fixture( 'crossword', 'alone', $words, array( 'words' => 2 ) );
        $guid = $this->device_guid();
        $a = $this->member( $game, $this->play_crossword( $game, $this->start( $game, $guid ) ) );
        $b = $this->member( $game, $this->play_crossword( $game, $this->start( $game ) ) );
        $foreign = $this->member( $other, $this->play_crossword( $other, $this->start( $other, $guid ) ) );
        $this->new_period( $game, 1 );
        $player = $this->ok( $this->data( $this->request( $game, $this->start_args( $this->launch( $game ), $guid ) ) ) );
        $this->assertSame( 2, $player['round'] );
        $next = $this->member( $game, $this->play_crossword( $game, $player ) );
        $this->assertSame( (int) $a->auserid, (int) $next->auserid );
        $this->assertNotSame( (int) $a->roundid, (int) $next->roundid );

        // A synthetic historical event from a previously configured game type.
        $event = (array) $this->event( $game, (int) $a->id, 0, 'correct', 1 );
        unset( $event['id'] );
        $event['source_type'] = 'snakes';
        $event['event_type'] = 'answer';
        $this->insert_fixture( 'mmogame_learning_events', $event );
        $this->assertCount( 3, $this->rows_for( 'mmogame_learning_events', $game, (int) $a->auserid ) );
        $extra = array( 'mmogame_crossword_members' );
        $untouched = $this->snapshot_user( $other, (int) $foreign->auserid, $extra );
        $this->erase_one_and_preserve_other( $game, (int) $a->auserid, (int) $b->auserid, $extra );
        $this->assertSame( 1, $this->count_rows( 'mmogame_crossword_rounds', $game ) );
        $this->assertCount( 1, $this->report_csv( $game, 1, 'learning_events' ) );
        $this->assertSame( array(), $this->report_csv( $game, 2, 'learning_events' ) );
        $this->assertEquals( $untouched, $this->snapshot_user( $other, (int) $foreign->auserid, $extra ) );
        $this->expect_error( 'invalid_session', $this->action( $game, $player, 'current' ) );

        $this->erase_game_data( $game, null );
        foreach ( array( 'mmogame_crossword_members', 'mmogame_crossword_rounds', 'mmogame_learning_events',
            'mmogame_aa_grades' ) as $table ) {
            $this->assertSame( 0, $this->count_rows( $table, $game ) );
        }
        $this->assertEquals( $untouched, $this->snapshot_user( $other, (int) $foreign->auserid, $extra ) );
        // Idempotence.
        $this->erase_game_data( $game, null );
        $this->assertSame( 2, (int) $this->report_game( $game )->numgame );
    }

    private function duel_pair( string $type ): array {
        $game = $this->fixture( $type, 'aduel', array( 'Pet' => 'CAT', 'Barks' => 'DOG', 'Flies' => 'BIRD', 'Swims' => 'FISH' ) );
        $first = $this->start( $game );
        $state = $first;
        for ( $i = 1; $i <= 4; ++$i ) {
            $state = $this->solve_word( $game, $first, $state );
            if ( $i < 4 ) {
                $state = $this->ok( $this->action( $game, $first, 'next', $state ) );
            }
        }
        $a = $this->attempt( $game, $state );
        $second = $this->start( $game );
        $b = $this->attempt( $game, $this->solve_word( $game, $second, $second ) );
        return array( $game, $a, $b, $first );
    }

    private function solve_word( array $game, array $player, array $state ): array {
        $target = $game['words'][$state['clue']];
        if ( 'hangman' === $game['type'] ) {
            foreach ( array_unique( str_split( $target ) ) as $letter ) {
                $state = $this->ok( $this->action( $game, $player, 'guess', $state, array( 'letter' => $letter ) ) );
            }
            $this->assertTrue( $state['won'] );
        } else {
            $state = $this->ok( $this->action( $game, $player, 'submit', $state,
                array( 'order' => $this->tile_order( $state['letters'], $target ) ) ) );
            $this->assertSame( 'correct', $state['result'] );
        }
        $this->assertTrue( $state['done'] );
        return $state;
    }

    public function test_hangman_duel_erasure_keeps_the_other_players_attempts_and_anonymizes_series(): void {
        list( $game, $a, $b, $first ) = $this->duel_pair( 'hangman' );
        $this->assertSame( (int) $a->seriesid, (int) $b->seriesid );
        $this->erase_one_and_preserve_other( $game, (int) $a->auserid, (int) $b->auserid,
            array( 'mmogame_hangman_attempts' ) );
        $series = $this->record( 'mmogame_hangman_series', 'id = ?', array( (int) $a->seriesid ) );
        $this->assertSame( 0, (int) $series->player1 );
        $this->assertSame( 0, (int) $series->device1 );
        $this->assertSame( (int) $b->auserid, (int) $series->player2 );
        $this->assertGreaterThan( 0, (int) $series->closed );
        $this->expect_error( 'invalid_session', $this->action( $game, $first, 'current' ) );
    }

    public function test_anagram_duel_erasure_keeps_the_other_players_attempts_and_retires_round(): void {
        list( $game, $a, $b, $first ) = $this->duel_pair( 'anagram' );
        $this->assertSame( (int) $a->roundid, (int) $b->roundid );
        $this->erase_one_and_preserve_other( $game, (int) $a->auserid, (int) $b->auserid,
            array( 'mmogame_anagram_attempts' ) );
        $round = $this->record( 'mmogame_anagram_rounds', 'id = ?', array( (int) $a->roundid ) );
        $this->assertSame( 0, (int) $round->player1 );
        $this->assertSame( 0, (int) $round->device1 );
        $this->assertSame( (int) $b->auserid, (int) $round->player2 );
        $this->assertSame( 1, (int) $round->retired );
        $this->expect_error( 'invalid_session', $this->action( $game, $first, 'current' ) );
    }

    public function test_collaborative_quiz_rejects_legacy_erasure_and_explicit_full_erasure_is_scoped(): void {
        if ( ! defined( 'MMOGAME_QUIZ_COLLABORATION_DEV' ) ) {
            define( 'MMOGAME_QUIZ_COLLABORATION_DEV', true );
        }
        global $wpdb;
        $game = $this->report_quiz();
        $other = $this->report_quiz();
        $store = new \OLG\Collaboration\Store();
        $service = new \OLG\Collaboration\Service( $store );
        foreach ( array( $game, $other ) as $g ) {
            $this->assertSame( 1, $wpdb->update( $wpdb->prefix . 'mmogame', array( 'mode' => 'majority' ), array( 'id' => $g['id'] ) ) );
            $this->assertSame( array( 'ok' => true, 'period' => 1 ), $service->teacher( $g['id'], 1, 0, 'configure',
                array( 'stations' => 1, 'questions' => 1, 'strategy' => 'max_disagreement_min_moves' ) ) );
        }
        $before = $store->record( $game['id'], 1 );
        $foreign = $store->record( $other['id'], 1 );
        $this->assertInstanceOf( stdClass::class, $before );
        $this->assertInstanceOf( stdClass::class, $foreign );
        $historical = (array) $before;
        unset( $historical['id'] );
        $historical['numgame'] = 2;
        $this->insert_fixture( 'mmogame_quiz_collaboration', $historical );
        $history = $store->record( $game['id'], 2 );
        foreach ( array( 1, null ) as $user ) {
            try {
                $this->erase_game_data( $game, $user );
                $this->fail( 'Legacy erasure must not rewrite collaborative classroom history.' );
            } catch ( LogicException $expected ) {
                $this->assertStringContainsString( 'cannot be erased', $expected->getMessage() );
            }
            $this->assertEquals( $before, $store->record( $game['id'], 1 ) );
            $this->assertEquals( $history, $store->record( $game['id'], 2 ) );
        }
        // Deliberately test the separate whole-classroom storage operation.
        $store->erase( $game['id'] );
        $this->assertSame( array(), $store->periods( $game['id'] ) );
        $this->assertEquals( $foreign, $store->record( $other['id'], 1 ) );
        $this->assertSame( 1, (int) $this->report_game( $game )->numgame );
    }
}
