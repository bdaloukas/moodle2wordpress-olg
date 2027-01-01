<?php
/** Native integration tests for the collaborative Quiz service. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once dirname( __DIR__ ) . '/stations/StationTestCase.php';

final class OLG_QuizCollaborationRestTest extends OLG_StationTestCase {
    public function set_up(): void {
        parent::set_up();
        $this->assertTrue( mmogame_quiz_collaboration_enabled() );
    }

    protected function request( array $game, array $args, ?string $nonce = null ): WP_REST_Response {
        $game['type'] = 'quiz-collaboration';
        $old = $_SERVER;
        $_SERVER['HTTPS'] = 'on';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        add_filter( 'rest_url', array( $this, 'secure_test_url' ) );
        add_filter( 'home_url', array( $this, 'secure_test_url' ) );
        try {
            return parent::request( $game, $args, $nonce );
        } finally {
            remove_filter( 'rest_url', array( $this, 'secure_test_url' ) );
            remove_filter( 'home_url', array( $this, 'secure_test_url' ) );
            $_SERVER = $old;
        }
    }

    public function secure_test_url( string $url ): string {
        return set_url_scheme( $url, 'https' );
    }

    public function test_public_http_rejected_even_with_forwarded_header(): void {
        $old = $_SERVER;
        $_SERVER['HTTPS'] = 'off';
        $_SERVER['SERVER_PORT'] = '80';
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
        try {
            $r = new WP_REST_Request( 'POST', '/octopus-learning-games/v1/quiz-collaboration' );
            $r->set_header( 'Content-Type', 'application/json' );
            $r->set_body( '{}' );
            $response = mmogame_quiz_collaboration_request( $r );
            $this->assertSame( 403, $response->get_status() );
            $this->assertSame( 'secure_transport_required', $response->get_data()['data']['errorcode'] );
        } finally {
            $_SERVER = $old;
        }
    }

    public function test_rate_counter_rejects_excess_and_recovers_in_next_window(): void {
        $secret = bin2hex( random_bytes( 32 ) );
        $game = random_int( 10000000, 20000000 );
        $now = time();
        for ( $i = 0; $i < 120; $i++ ) {
            $this->assertTrue( \OLG\Collaboration\Security::allow( $game, '192.0.2.17', $secret, 'sync', $now ) );
        }
        $this->assertFalse( \OLG\Collaboration\Security::allow( $game, '192.0.2.17', $secret, 'sync', $now ) );
        $this->assertTrue( \OLG\Collaboration\Security::allow( $game, '192.0.2.17', $secret, 'sync', $now + 60 ) );
    }

    private function quiz_game( string $mode, int $stations = 1 ): array {
        $game = $this->station_fixture( 'quiz', $mode, array( 'Two plus two' => 'Four' ) );
        $game['question'] = $game['questions']['Two plus two'];
        global $wpdb;
        $this->assertSame( 1, $wpdb->update( $wpdb->prefix . 'mmogame_qb_questions',
            array( 'qtype' => 'multichoice' ), array( 'id' => $game['question'] ) ) );
        $correct = $this->record( 'mmogame_qb_questions_answers', 'questionid = ?', array( $game['question'] ) );
        $game['correct'] = (int) $correct->id;
        $game['wrong'] = $this->insert_fixture( 'mmogame_qb_questions_answers', array(
            'questionid' => $game['question'], 'answertext' => 'Three', 'fraction' => 0.0, 'feedback' => 'Review addition.',
        ) );
        $this->assertSame( array( 'ok' => true, 'period' => 1 ), $this->teacher_service()->teacher(
            $game['id'], 1, 0, 'configure', array( 'stations' => $stations, 'questions' => 1,
                'strategy' => 'max_disagreement_min_moves' ) ) );
        $this->assertSame( 'enrolling', $this->state( $game )['phase'] );
        return $game;
    }

    private function teacher_service(): \OLG\Collaboration\Service {
        return new \OLG\Collaboration\Service( new \OLG\Collaboration\Store() );
    }

    private function state( array $game ): array {
        $row = $this->record( 'mmogame_quiz_collaboration', 'mmogameid = ? AND numgame = ?', array( $game['id'], 1 ) );
        return json_decode( $row->state, true, 64, JSON_THROW_ON_ERROR );
    }

    private function teacher( array $game, string $command, array $args = array() ): array {
        $out = $this->teacher_service()->teacher( $game['id'], 1, $this->state( $game )['teacherrevision'], $command, $args );
        $this->assertTrue( $out['ok'] );
        return $out;
    }

    private function player( array $game, array $client, string $command, array $args = array() ): array {
        return $this->data( $this->request( $game, array_merge( $client, array( 'action' => $command ), $args ) ) );
    }

    private function join( array $game, int $size, int $station = 1 ): array {
        $client = array( 'session' => $this->launch( $game ), 'secret' => bin2hex( random_bytes( 32 ) ), 'period' => 1 );
        $this->expect_error( 'join_required', $this->player( $game, $client, 'sync' ) );
        $out = $this->ok( $this->player( $game, $client, 'join', array(
            'code' => $this->state( $game )['joincode'], 'size' => $size,
        ) ) );
        $this->assertSame( 1, $out['period'] );
        $this->assertSame( 'enrolling', $out['view']['phase'] );
        $this->assertSame( $station, $out['view']['station'] );
        $this->assertSame( $size, $out['view']['size'] );
        $this->assertArrayNotHasKey( 'joincode', $out['view'] );
        $this->assertArrayNotHasKey( 'tokenhash', $out['view'] );
        $this->assertSame( hash( 'sha256', $client['secret'] ), $this->state( $game )['stations'][$station]['tokenhash'] );
        $this->assertStringNotContainsString( $client['secret'], wp_json_encode( $this->state( $game ) ) );
        return $client;
    }

    private function sync( array $game, array $client ): array {
        $out = $this->ok( $this->player( $game, $client, 'sync' ) );
        $this->assertSame( 1, $out['period'] );
        return $out['view'];
    }

    private function ballot( array $game, array $view, int $seat, int $answer ): array {
        if ( 'initial' === $view['phase'] ) {
            $entry = $view['slots'][$seat]['question']['entryid'];
            $attempt = 0;
        } elseif ( 'collaborative' === $view['phase'] ) {
            $entry = $view['phase2']['question']['entryid'];
            $attempt = $view['phase2']['attempt'];
        } else {
            $entry = $view['round']['entryid'];
            $attempt = $view['round']['attempt'];
        }
        $this->assertSame( $game['question'], $entry );
        return array( 'phase' => $view['phase'], 'rev' => $view['rev'], 'seat' => $seat,
            'entry' => $entry, 'attempt' => $attempt, 'answer' => $answer );
    }

    private function vote( array $game, array $client, array $view, int $seat, int $answer ): array {
        return $this->ok( $this->player( $game, $client, 'vote', $this->ballot( $game, $view, $seat, $answer ) ) )['view'];
    }

    private function next_round( array $game, array $client, array $view ): array {
        return $this->ok( $this->player( $game, $client, 'next', $this->ballot( $game, $view, 0, 0 ) ) )['view'];
    }

    private function ungraded( array $round ): void {
        $this->assertFalse( $round['graded'] );
        $this->assertSame( 0, $round['correctanswerid'] );
        $this->assertSame( -1, $round['groupscore'] );
        $this->assertNull( $round['result'] );
        foreach ( $round['slotscores'] as $slot ) {
            $this->assertSame( -1, $slot['initialcorrect'] );
            $this->assertSame( -1, $slot['finalcorrect'] );
            $this->assertArrayNotHasKey( 'initialfeedback', $slot );
            $this->assertArrayNotHasKey( 'currentfeedback', $slot );
        }
    }

    private function assert_separate_ledger( array $game ): void {
        $this->assertSame( 0, $this->count_rows( 'mmogame_aa_grades', $game ) );
        $this->assertSame( 0, $this->count_rows( 'mmogame_aa_users', $game ) );
    }

    public function test_majority_waits_for_every_seat_masks_answers_and_preserves_history_on_restart(): void {
        $game = $this->quiz_game( 'majority' );
        $client = $this->join( $game, 3 );
        $this->teacher( $game, 'start' );
        $view = $this->sync( $game, $client );
        $this->assertSame( 'voting', $view['phase'] );
        $this->assertSame( 2, $view['round']['threshold'] );
        $this->assertSame( array( false, false, false ), $view['round']['submitted'] );
        $this->ungraded( $view['round'] );
        $this->assertNull( $view['round']['current'] );
        $firstballot = $this->ballot( $game, $view, 0, $game['correct'] );
        $view = $this->vote( $game, $client, $view, 0, $game['correct'] );
        $persisted = $this->state( $game );
        $this->expect_error( 'stale', $this->player( $game, $client, 'vote', $firstballot ) );
        $this->assertSame( $persisted, $this->state( $game ) );
        $view = $this->vote( $game, $client, $view, 1, $game['correct'] );
        $this->assertSame( 'initial', $view['round']['phase'] );
        $this->assertSame( array( true, true, false ), $view['round']['submitted'] );
        $this->assertNull( $view['round']['current'] );
        $this->ungraded( $view['round'] );
        $view = $this->vote( $game, $client, $view, 2, $game['wrong'] );
        $r = $view['round'];
        $this->assertSame( 'agreed', $r['phase'] );
        $this->assertSame( $game['correct'], $r['result'] );
        $this->assertTrue( $r['graded'] );
        $this->assertSame( 1, $r['groupscore'] );
        $this->assertSame( $game['correct'], $r['correctanswerid'] );
        $this->assertSame( array( 1, 1, 0 ), array_column( $r['slotscores'], 'initialcorrect' ) );
        $this->assertSame( array( 1, 1, 0 ), array_column( $r['slotscores'], 'finalcorrect' ) );
        $this->assertSame( 'Review addition.', $r['slotscores'][2]['initialfeedback'] );
        $this->assertSame( 'Review addition.', $r['slotscores'][2]['currentfeedback'] );
        $done = $this->next_round( $game, $client, $view );
        $this->assertSame( 'complete', $done['phase'] );
        $this->assertSame( 1, $done['completed'] );
        $this->assertSame( 1, $done['scored'] );
        $this->assertSame( 1, $done['score'] );
        $old = $this->state( $game );
        $this->assertSame( $game['wrong'], $old['stations'][1]['history'][0]['initial'][13] );
        $this->assertSame( 2, $this->teacher( $game, 'restart' )['period'] );
        $this->assertSame( $old, $this->state( $game ) );
        $this->assertSame( 1, $this->count_rows( 'mmogame_quiz_collaboration', $game ) );
        $this->expect_error( 'period_changed', $this->player( $game, $client, 'sync' ) );
        $this->expect_error( 'not_configured', $this->player( $game, $client, 'sync', array( 'period' => 2 ) ) );
        $this->assert_separate_ledger( $game );
    }

    public function test_unanimity_discussion_keeps_initial_vote_and_grades_final_agreement(): void {
        $game = $this->quiz_game( 'unanimity' );
        $client = $this->join( $game, 2 );
        $this->teacher( $game, 'start' );
        $view = $this->sync( $game, $client );
        $view = $this->vote( $game, $client, $view, 0, $game['wrong'] );
        $this->assertNull( $view['round']['current'] );
        $this->ungraded( $view['round'] );
        $view = $this->vote( $game, $client, $view, 1, $game['correct'] );
        $this->assertSame( 'discussion', $view['round']['phase'] );
        $this->assertSame( array( $game['wrong'], $game['correct'] ), $view['round']['current'] );
        $this->ungraded( $view['round'] );
        $view = $this->vote( $game, $client, $view, 0, $game['correct'] );
        $r = $view['round'];
        $this->assertSame( 'agreed', $r['phase'] );
        $this->assertTrue( $r['graded'] );
        $this->assertSame( array( 0, 1 ), array_column( $r['slotscores'], 'initialcorrect' ) );
        $this->assertSame( array( 1, 1 ), array_column( $r['slotscores'], 'finalcorrect' ) );
        $this->assertSame( 'Review addition.', $r['slotscores'][0]['initialfeedback'] );
        $this->assertArrayNotHasKey( 'currentfeedback', $r['slotscores'][0] );
        $persisted = $this->state( $game )['stations'][1]['round'];
        $this->assertSame( $game['wrong'], $persisted['initial'][11] );
        $this->assertSame( $game['correct'], $persisted['current'][11] );
        $this->assertSame( 1, $this->next_round( $game, $client, $view )['score'] );
        $this->assert_separate_ledger( $game );
    }

    public function test_teacher_closes_unresolved_round_without_fabricated_grade(): void {
        $game = $this->quiz_game( 'unanimity' );
        $client = $this->join( $game, 2 );
        $this->teacher( $game, 'start' );
        $start = $this->sync( $game, $client );
        $view = $this->vote( $game, $client, $start, 0, $game['correct'] );
        $view = $this->vote( $game, $client, $view, 1, $game['wrong'] );
        $this->assertSame( 'discussion', $view['round']['phase'] );
        $before = $this->state( $game );
        try {
            $this->teacher_service()->teacher( $game['id'], 1, $before['teacherrevision'], 'close',
                array( 'station' => 1, 'stationrev' => $start['rev'], 'entry' => $game['question'] ) );
            $this->fail( 'A stale teacher station revision must not close a newer discussion.' );
        } catch ( LogicException $e ) {
            $this->assertSame( 'Station changed; refresh before closing', $e->getMessage() );
        }
        $this->assertSame( $before, $this->state( $game ) );
        $this->teacher( $game, 'close', array(
            'station' => 1, 'stationrev' => $view['rev'], 'entry' => $game['question'],
        ) );
        $closed = $this->sync( $game, $client );
        $this->assertSame( 'closed', $closed['round']['phase'] );
        $this->ungraded( $closed['round'] );
        $done = $this->next_round( $game, $client, $closed );
        $this->assertSame( 'complete', $done['phase'] );
        $this->assertSame( 1, $done['completed'] );
        $this->assertSame( 0, $done['scored'] );
        $this->assertSame( 0, $done['score'] );
        $r = $this->state( $game )['stations'][1]['history'][0];
        $this->assertSame( 'closed', $r['phase'] );
        $this->assertNull( $r['result'] );
        $this->assert_separate_ledger( $game );
    }

    public function test_arguegraph_relocates_right_players_and_preserves_initial_to_final_scores(): void {
        $game = $this->quiz_game( 'arguegraph', 2 );
        $first = $this->join( $game, 2, 1 );
        $second = $this->join( $game, 2, 2 );
        $this->teacher( $game, 'start' );
        foreach ( array( array( $first, $game['correct'] ), array( $second, $game['wrong'] ) ) as $fixture ) {
            list( $client, $answer ) = $fixture;
            $view = $this->sync( $game, $client );
            $this->assertSame( 'initial', $view['phase'] );
            foreach ( $view['slots'] as $slot ) {
                $this->assertArrayNotHasKey( 'correctid', $slot['question'] );
                $this->assertArrayNotHasKey( 'feedback', $slot['question'] );
            }
            $view = $this->vote( $game, $client, $view, 0, $answer );
            $this->assertNull( $view['slots'][0]['question'] );
            $this->assertSame( 1, $view['slots'][0]['answered'] );
            $this->assertSame( 0, $view['slots'][1]['answered'] );
            $this->assertArrayNotHasKey( 'final', $view );
            $view = $this->vote( $game, $client, $view, 1, $answer );
            $this->assertNull( $view['slots'][1]['question'] );
        }
        $initial = $this->state( $game )['initial'];
        $this->teacher( $game, 'match' );
        $matched = $this->sync( $game, $first );
        $this->assertSame( 'matched', $matched['phase'] );
        $this->assertSame( 2, $matched['destination'] );
        $this->assertSame( 1, $this->sync( $game, $second )['destination'] );
        $this->assertSame( array( 11, 22 ), $this->state( $game )['current'][0]['actors'] );
        $this->assertSame( array( 21, 12 ), $this->state( $game )['current'][1]['actors'] );
        $this->teacher( $game, 'release' );
        $this->assertSame( 'relocated', $this->sync( $game, $first )['phase'] );
        $this->teacher( $game, 'collaborate' );
        foreach ( array( $first, $second ) as $index => $client ) {
            $view = $this->sync( $game, $client );
            $this->assertSame( 'collaborative', $view['phase'] );
            $choices = array( $game['correct'], $game['wrong'] );
            $this->assertSame( $index === 0 ? $choices : array_reverse( $choices ), $view['phase2']['initialchoices'] );
            $this->assertArrayNotHasKey( 'correctid', $view['phase2']['question'] );
            $view = $this->vote( $game, $client, $view, 0, $game['correct'] );
            $this->assertSame( array( true, false ), $view['phase2']['submitted'] );
            $this->assertArrayNotHasKey( 'final', $view );
            $view = $this->vote( $game, $client, $view, 1, $game['correct'] );
            $this->assertSame( $index === 0 ? 'collaborative' : 'collaborative_complete', $view['phase'] );
        }
        foreach ( array( $first, $second ) as $index => $client ) {
            $final = $this->sync( $game, $client )['final'];
            $this->assertSame( 1, $final['groupcorrect'] );
            $this->assertSame( 1, $final['groupanswered'] );
            $this->assertSame( $index === 0 ? array( 1, 0 ) : array( 0, 1 ), array_column( $final['players'], 'initialcorrect' ) );
            $this->assertSame( array( 1, 1 ), array_column( $final['players'], 'finalcorrect' ) );
            $this->assertSame( $index === 0 ? array( 0, 1 ) : array( 1, 0 ), array_column( $final['players'], 'change' ) );
            $this->assertSame( 'Review addition.', $final['items'][0]['specificfeedback'][0]['text'] );
        }
        $this->assertSame( $initial, $this->state( $game )['initial'] );
        $this->assert_separate_ledger( $game );
    }
}
