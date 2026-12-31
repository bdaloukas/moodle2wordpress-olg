<?php
/** Native integration tests of the existing Quiz Alone/ADuel/Split REST transport. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once dirname( __DIR__ ) . '/wordgames/WordgameTestCase.php';

final class OLG_LegacyQuizModesRestTest extends OLG_WordgameTestCase {
    /**
     * Four isolated binary multiple-choice questions permit one round of
     * Split or ADuel. Resolve answer IDs from each saved attempt, regardless
     * of the randomized order of questions and answer options.
     */
    private function quiz_game( string $mode, bool $feedback = true ): array {
        $game = $this->fixture( 'quiz', $mode, array(
            'Two plus two' => 'Four', 'Three plus two' => 'Five',
            'Four plus two' => 'Six', 'Five plus two' => 'Seven',
        ) );
        global $wpdb;
        $game['answers'] = array();
        foreach ( $game['questions'] as $clue => $question ) {
            $this->assertSame( 1, $wpdb->update( $wpdb->prefix . 'mmogame_qb_questions',
                array( 'qtype' => 'multichoice', 'generalfeedback' => '' ), array( 'id' => $question ) ) );
            $a = $this->record( 'mmogame_qb_questions_answers', 'questionid = ?', array( $question ) );
            $this->assertSame( 1, $wpdb->update( $wpdb->prefix . 'mmogame_qb_questions_answers',
                array( 'feedback' => 'Correct-only explanation: ' . $clue ), array( 'id' => $a->id ) ) );
            $wrong = $this->insert_fixture( 'mmogame_qb_questions_answers', array(
                'questionid' => $question, 'answertext' => 'One', 'fraction' => 0.0,
                'feedback' => 'Review: ' . $clue . '.',
            ) );
            $game['answers'][$question] = array( 'correct' => (int) $a->id, 'wrong' => $wrong,
                'feedback' => 'Review: ' . $clue . '.' );
        }
        $this->assertNotFalse( $wpdb->update( $wpdb->prefix . 'mmogame',
            array( 'specificfeedback' => (int) $feedback ), array( 'id' => $game['id'] ) ) );
        wp_cache_delete( 'mmogame_shortcode_' . $game['id'], 'mmogame' );
        return $game;
    }

    private function rpc( string $method, array $args ): WP_REST_Response {
        $request = new WP_REST_Request( 'POST', '/octopus-learning-games/v1/ajax' );
        $request->set_header( 'Content-Type', 'application/json' );
        $request->set_body( wp_json_encode( array( 'methodname' => $method, 'args' => $args ) ) );
        $response = rest_do_request( $request );
        $this->assertInstanceOf( WP_REST_Response::class, $response );
        return $response;
    }

    /** Legacy endpoints deliberately return either arrays or JSON strings. */
    private function call( string $method, array $args ): array {
        $response = $this->rpc( $method, $args );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $body = $response->get_data();
        $this->assertIsArray( $body );
        $this->assertArrayHasKey( 'data', $body );
        $data = is_string( $body['data'] ) ? json_decode( $body['data'], true, 64, JSON_THROW_ON_ERROR ) : $body['data'];
        $this->assertIsArray( $data );
        return $data;
    }

    private function denied( string $code, WP_REST_Response $response, int $status = 403 ): void {
        $this->assertSame( $status, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $this->assertSame( $code, $response->get_data()['code'] ?? '' );
    }

    private function admission_args( array $game, ?int $count = null, ?string $guid = null ): array {
        $args = array( 'mmogameid' => $game['id'], 'kinduser' => 'guid', 'session' => $this->launch( $game ),
            'user' => $guid ?? bin2hex( random_bytes( 16 ) ) );
        return null === $count ? $args + array( 'avatars' => 0, 'colorpalettes' => 0 ) :
            $args + array( 'countsplit' => $count, 'countpalettes' => 0, 'countavatars' => 0 );
    }

    private function admit_single( array $game ): string {
        $out = $this->ok( $this->call( 'mmogame_start_session', $this->admission_args( $game ) ) );
        $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $out['sessionkey'] );
        return $out['sessionkey'];
    }

    private function admit_split( array $game, int $count, ?string $guid = null ): array {
        $out = $this->ok( $this->call( 'mmogame_start_sessions', $this->admission_args( $game, $count, $guid ) ) );
        $keys = $out['sessionkeys'];
        $this->assertCount( $count, $keys );
        $this->assertCount( $count, array_unique( $keys ) );
        foreach ( $keys as $key ) {
            $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $key );
        }
        return $keys;
    }

    private function actor( array $game, string $key ): stdClass {
        return $this->record( 'mmogame_aa_users', 'mmogameid = ? AND sessionkey = ?', array( $game['id'], $key ) );
    }

    private function saved_attempt( array $game, string $key ): stdClass {
        $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $key );
        return $this->record( 'mmogame_quiz_attempts', 'mmogameid = ? AND attemptkey = ?', array( $game['id'], $key ) );
    }

    private function player_grade( array $game, string $session ): int {
        $r = $this->record( 'mmogame_aa_grades', 'mmogameid = ? AND numgame = ? AND auserid = ?',
            array( $game['id'], 1, (int) $this->actor( $game, $session )->id ) );
        return (int) $r->grade;
    }

    private function answer_id( array $game, string $attempt, string $choice ): int {
        $query = (int) $this->saved_attempt( $game, $attempt )->queryid;
        $this->assertArrayHasKey( $query, $game['answers'] );
        return $game['answers'][$query][$choice];
    }

    private function feedback_text( array $game, string $attempt ): string {
        return $game['answers'][(int) $this->saved_attempt( $game, $attempt )->queryid]['feedback'];
    }

    private function get_single( string $session ): array {
        $out = $this->ok( $this->call( 'mmogame_quiz_get_attempt', array( 'sessionkey' => $session ) ) );
        $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $out['attemptkey'] );
        $this->assertSame( 1, (int) $out['state'] );
        return $out;
    }

    private function single_args( string $session, string $attempt, int $answer ): array {
        return array( 'sessionkey' => $session, 'attemptkey' => $attempt, 'answer' => (string) $answer, 'subcommand' => '' );
    }

    private function get_split( array $sessions ): array {
        $out = $this->ok( $this->call( 'mmogame_quiz_get_attempts_split', array( 'sessionkeys' => implode( ',', $sessions ) ) ) );
        $this->assertSame( 1, (int) $out['state'] );
        $this->assertCount( count( $sessions ), $out['attemptkeys'] );
        $keys = array_map( static fn( $csv ) => explode( ',', $csv ), $out['attemptkeys'] );
        foreach ( $keys as $seat ) {
            $this->assertNotEmpty( $seat );
            foreach ( $seat as $key ) {
                $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $key );
            }
        }
        $this->assertCount( count( array_merge( ...$keys ) ), array_unique( array_merge( ...$keys ) ) );
        return $keys;
    }

    private function batch_args( array $sessions, array $attempts, array $answers, string $return,
        bool $feedbackonly = false, array $tools = array() ): array {
        $now = time();
        $n = count( $attempts );
        return array( 'sessionkeys' => implode( ',', $sessions ), 'attemptkeys' => implode( ',', $attempts ),
            'answers' => implode( ',', $answers ), 'timestarts' => implode( ',', array_fill( 0, $n, $now - 2 ) ),
            'timeanswers' => implode( ',', array_fill( 0, $n, $now - 1 ) ),
            'returnsessionkey' => $return, 'tools' => implode( ',', $tools ?: array_fill( 0, $n, 0 ) ),
            'feedbackonly' => (int) $feedbackonly );
    }

    public function test_split_nine_seats_admit_and_get_distinct_attempts(): void {
        $game = $this->quiz_game( 'split' );
        $guid = bin2hex( random_bytes( 16 ) );
        $this->expect_error( 'invalid_split_count', $this->call( 'mmogame_start_sessions', $this->admission_args( $game, 10 ) ) );
        $this->assertSame( 0, $this->count_rows( 'mmogame_aa_users', $game ) );
        $sessions = $this->admit_split( $game, 9, $guid );
        $this->assertSame( $sessions, $this->admit_split( $game, 9, $guid ) );
        $attempts = $this->get_split( $sessions );
        $device = (int) $this->actor( $game, $sessions[0] )->instanceid;
        foreach ( $sessions as $i => $session ) {
            $actor = $this->actor( $game, $session );
            $this->assertSame( $i, (int) $actor->splitnum );
            $this->assertSame( $device, (int) $actor->instanceid );
            $this->assertCount( 4, $attempts[$i] );
            $queries = array();
            foreach ( $attempts[$i] as $key ) {
                $row = $this->saved_attempt( $game, $key );
                $this->assertSame( (int) $actor->id, (int) $row->auserid );
                $this->assertSame( 0, (int) $row->timeanswer );
                $queries[] = (int) $row->queryid;
            }
            $this->assertCount( 4, array_unique( $queries ) );
        }
        $this->assertSame( $attempts, $this->get_split( $sessions ) );
        $this->assertSame( 9, $this->count_rows( 'mmogame_aa_users', $game ) );
        $this->assertSame( 36, $this->count_rows( 'mmogame_quiz_attempts', $game ) );
    }

    public function test_split_rejects_mixed_devices_games_duplicate_and_expired_credentials(): void {
        $game = $this->quiz_game( 'split' );
        $other = $this->quiz_game( 'split' );
        $a = $this->admit_split( $game, 2 );
        $b = $this->admit_split( $game, 2 );
        $c = $this->admit_split( $other, 2 );
        foreach ( array( array( $a[0], $b[1] ), array( $a[0], $c[1] ) ) as $keys ) {
            $this->denied( 'mmogame_session_game_mismatch', $this->rpc( 'mmogame_quiz_get_attempts_split',
                array( 'sessionkeys' => implode( ',', $keys ) ) ) );
        }
        $this->denied( 'mmogame_invalid_sessionkey', $this->rpc( 'mmogame_quiz_get_attempts_split',
            array( 'sessionkeys' => $a[0] . ',' . $a[0] ) ) );
        $this->denied( 'mmogame_wrong_game_type', $this->rpc( 'mmogame_quiz_get_attempt', array( 'sessionkey' => $a[0] ) ) );
        global $wpdb;
        $this->assertSame( 1, $wpdb->update( $wpdb->prefix . 'mmogame_aa_users', array( 'sessionexpires' => time() - 10 ),
            array( 'id' => $this->actor( $game, $a[1] )->id ) ) );
        $this->denied( 'mmogame_invalid_sessionkey', $this->rpc( 'mmogame_quiz_get_attempts_split',
            array( 'sessionkeys' => implode( ',', $a ) ) ) );
        $this->assertSame( 0, $this->count_rows( 'mmogame_quiz_attempts', $game ) );
        $this->assertSame( 0, $this->count_rows( 'mmogame_quiz_attempts', $other ) );
    }

    public function test_split_validates_entire_batch_before_writing_and_replay_is_idempotent(): void {
        $game = $this->quiz_game( 'split' );
        $sessions = $this->admit_split( $game, 2 );
        $attempts = $this->get_split( $sessions );
        $keys = array( $attempts[0][0], $attempts[1][0] );
        $answer0 = $this->answer_id( $game, $keys[0], 'correct' );
        $answer1 = $this->answer_id( $game, $keys[1], 'wrong' );
        $args = $this->batch_args( $sessions, $keys, array( $answer0, $answer1 ), $sessions[0] );
        $bad = $args;
        $bad['attemptkeys'] = $keys[0] . ',' . $attempts[0][1];
        $this->expect_error( 'invalid_attempt', $this->call( 'mmogame_quiz_send_answers_split', $bad ) );
        foreach ( array_merge( $attempts[0], $attempts[1] ) as $key ) {
            $this->assertSame( 0, (int) $this->saved_attempt( $game, $key )->timeanswer );
        }
        $this->assertSame( 0, $this->player_grade( $game, $sessions[0] ) );
        $this->assertSame( 0, $this->player_grade( $game, $sessions[1] ) );
        $out = $this->ok( $this->call( 'mmogame_quiz_send_answers_split', $args ) );
        $this->assertSame( $keys, $out['savedattemptkeys'] );
        $r0 = $this->saved_attempt( $game, $keys[0] );
        $r1 = $this->saved_attempt( $game, $keys[1] );
        $this->assertSame( $answer0, (int) $r0->useranswerid );
        $this->assertSame( $answer1, (int) $r1->useranswerid );
        $this->assertSame( 1, (int) $r0->iscorrect );
        $this->assertSame( 0, (int) $r1->iscorrect );
        $this->assertSame( 1, (int) $r0->grade );
        $this->assertSame( -1, (int) $r1->grade );
        $this->assertGreaterThan( 0, (int) $r0->timeanswer );
        $this->assertGreaterThan( 0, (int) $r1->timeanswer );
        $this->assertSame( 1, $this->player_grade( $game, $sessions[0] ) );
        $this->assertSame( 0, $this->player_grade( $game, $sessions[1] ) );
        $retry = $this->ok( $this->call( 'mmogame_quiz_send_answers_split', $args ) );
        $this->assertSame( $keys, $retry['savedattemptkeys'] );
        $this->assertEquals( $r0, $this->saved_attempt( $game, $keys[0] ) );
        $this->assertEquals( $r1, $this->saved_attempt( $game, $keys[1] ) );
        $this->assertSame( 1, $this->player_grade( $game, $sessions[0] ) );
        $this->assertSame( 0, $this->player_grade( $game, $sessions[1] ) );
        $bad = $args;
        $bad['answers'] = $answer0 . ',' . $this->answer_id( $game, $keys[1], 'correct' );
        $this->expect_error( 'invalid_attempt', $this->call( 'mmogame_quiz_send_answers_split', $bad ) );
        $this->assertEquals( $r1, $this->saved_attempt( $game, $keys[1] ) );
    }

    public function test_split_feedback_only_saves_selected_answer_and_restricts_return_seat(): void {
        $game = $this->quiz_game( 'split' );
        $sessions = $this->admit_split( $game, 2 );
        $attempts = $this->get_split( $sessions );
        $a = $attempts[0][0];
        $b = $attempts[1][0];
        $wrong = $this->answer_id( $game, $a, 'wrong' );
        $args = $this->batch_args( array( $sessions[0] ), array( $a ), array( $wrong ), $sessions[0], true );
        $bad = $args;
        $bad['returnsessionkey'] = $sessions[1];
        $this->expect_error( 'invalid_parameter', $this->call( 'mmogame_quiz_send_answers_split', $bad ) );
        $this->assertSame( 0, (int) $this->saved_attempt( $game, $a )->timeanswer );
        $out = $this->ok( $this->call( 'mmogame_quiz_send_answers_split', $args ) );
        $this->assertSame( 1, (int) $out['feedbacksaved'] );
        $this->assertSame( $this->feedback_text( $game, $a ), $out['specificfeedback'] );
        $this->assertSame( array( $a ), $out['savedattemptkeys'] );
        $this->assertArrayNotHasKey( 'attemptkeys', $out );
        $this->assertStringNotContainsString( 'Correct-only explanation', wp_json_encode( $out ) );
        $this->assertSame( 0, (int) $this->saved_attempt( $game, $b )->timeanswer );
        $row = $this->saved_attempt( $game, $a );
        $retry = $this->ok( $this->call( 'mmogame_quiz_send_answers_split', $args ) );
        $this->assertSame( $out['savedattemptkeys'], $retry['savedattemptkeys'] );
        $this->assertSame( $out['specificfeedback'], $retry['specificfeedback'] );
        $this->assertEquals( $row, $this->saved_attempt( $game, $a ) );
        $correct = $this->answer_id( $game, $b, 'correct' );
        $out = $this->ok( $this->call( 'mmogame_quiz_send_answers_split',
            $this->batch_args( array( $sessions[1] ), array( $b ), array( $correct ), $sessions[1], true ) ) );
        $this->assertSame( '', $out['specificfeedback'] );
        $this->assertSame( 1, (int) $this->saved_attempt( $game, $b )->iscorrect );
    }

    public function test_split_disabled_feedback_rejects_feedback_only_but_accepts_regular_submission(): void {
        $game = $this->quiz_game( 'split', false );
        $sessions = $this->admit_split( $game, 2 );
        $key = $this->get_split( $sessions )[0][0];
        $wrong = $this->answer_id( $game, $key, 'wrong' );
        $args = $this->batch_args( array( $sessions[0] ), array( $key ), array( $wrong ), $sessions[0], true );
        $this->expect_error( 'feedback_disabled', $this->call( 'mmogame_quiz_send_answers_split', $args ) );
        $this->assertSame( 0, (int) $this->saved_attempt( $game, $key )->timeanswer );
        $args['feedbackonly'] = 0;
        $out = $this->ok( $this->call( 'mmogame_quiz_send_answers_split', $args ) );
        $this->assertSame( array( $key ), $out['savedattemptkeys'] );
        $this->assertSame( 0, (int) $out['feedbackenabled'] );
        $this->assertStringNotContainsString( $this->feedback_text( $game, $key ), wp_json_encode( $out ) );
        $this->assertSame( $wrong, (int) $this->saved_attempt( $game, $key )->useranswerid );
    }

    public function test_split_skip_is_zero_points_and_never_reveals_specific_feedback(): void {
        $game = $this->quiz_game( 'split' );
        $sessions = $this->admit_split( $game, 2 );
        $key = $this->get_split( $sessions )[0][0];
        $args = $this->batch_args( array( $sessions[0] ), array( $key ), array( 0 ), $sessions[0], true, array( 2 ) );
        $out = $this->ok( $this->call( 'mmogame_quiz_send_answers_split', $args ) );
        $this->assertSame( '', $out['specificfeedback'] );
        $row = $this->saved_attempt( $game, $key );
        $this->assertSame( 0, (int) $row->grade );
        $this->assertSame( 0, (int) $row->useranswerid );
        $this->assertSame( 2, (int) $row->tools );
        $this->assertGreaterThan( 0, (int) $row->timeanswer );
    }

    public function test_alone_rejects_foreign_answer_old_period_and_expired_session(): void {
        $game = $this->quiz_game( 'alone' );
        $session = $this->admit_single( $game );
        $key = $this->get_single( $session )['attemptkey'];
        $r = $this->saved_attempt( $game, $key );
        $foreign = $game['answers'];
        unset( $foreign[(int) $r->queryid] );
        $foreignanswer = reset( $foreign )['correct'];
        $this->expect_error( 'invalid_answer', $this->call( 'mmogame_quiz_set_answer',
            $this->single_args( $session, $key, $foreignanswer ) ) );
        $this->assertEquals( $r, $this->saved_attempt( $game, $key ) );

        // Both existing players have a populated period-1 selection cache.
        $other = $this->admit_single( $game );
        $otherkey = $this->get_single( $other )['attemptkey'];
        $this->assertNotSame( $key, $otherkey );
        $db = new MmoGame_Database_WordPress();
        $stats_for = function ( string $player, int $period ) use ( $db, $game ): int {
            return $db->count_records_select( 'mmogame_aa_stats',
                'mmogameid = ? AND numgame = ? AND auserid = ? AND isvalid = 1',
                array( $game['id'], $period, (int) $this->actor( $game, $player )->id ) );
        };
        $this->assertSame( 4, $stats_for( $session, 1 ) );
        $this->assertSame( 4, $stats_for( $other, 1 ) );
        // Model the database state after advancing the period, without
        // depending on the administrator form or its implementation.
        $this->insert_fixture( 'mmogame_aa_states', array( 'mmogameid' => $game['id'], 'numgame' => 2,
            'state' => 1, 'hashcompute' => '' ) );
        global $wpdb;
        $this->assertSame( 1, $wpdb->update( $wpdb->prefix . 'mmogame', array( 'numgame' => 2 ), array( 'id' => $game['id'] ) ) );
        $this->expect_error( 'invalid_or_answered_attempt', $this->call( 'mmogame_quiz_set_answer',
            $this->single_args( $session, $key, $this->answer_id( $game, $key, 'correct' ) ) ) );
        $this->assertEquals( $r, $this->saved_attempt( $game, $key ) );
        $next = $this->get_single( $session )['attemptkey'];
        $this->assertNotSame( $key, $next );
        $this->assertSame( 2, (int) $this->saved_attempt( $game, $next )->numgame );
        $othernext = $this->get_single( $other )['attemptkey'];
        $this->assertNotSame( $otherkey, $othernext );
        $this->assertNotSame( $next, $othernext );
        $this->assertSame( 2, (int) $this->saved_attempt( $game, $othernext )->numgame );
        // Reopening an existing attempt must not duplicate or erase statistics.
        $this->assertSame( $next, $this->get_single( $session )['attemptkey'] );
        foreach ( array( $session, $other ) as $player ) {
            $this->assertSame( 4, $stats_for( $player, 1 ) );
            $this->assertSame( 4, $stats_for( $player, 2 ) );
        }
        $this->assertSame( 1, $wpdb->update( $wpdb->prefix . 'mmogame_aa_users', array( 'sessionexpires' => time() - 10 ),
            array( 'id' => $this->actor( $game, $session )->id ) ) );
        $this->denied( 'mmogame_invalid_sessionkey', $this->rpc( 'mmogame_quiz_get_attempt', array( 'sessionkey' => $session ) ) );
        $this->denied( 'mmogame_invalid_sessionkey', $this->rpc( 'mmogame_quiz_set_answer',
            $this->single_args( $session, $next, $this->answer_id( $game, $next, 'correct' ) ) ) );
        $this->assertSame( 0, (int) $this->saved_attempt( $game, $next )->timeanswer );
    }

    /** Finish a real four-question first-player round; no pair or attempt is fabricated. */
    private function finish_first( array $game, string $session, bool $firstwrong = false ): array {
        $rows = array();
        $pair = 0;
        for ( $i = 0; $i < 4; ++$i ) {
            $view = $this->get_single( $session );
            $this->assertSame( 1, (int) $view['aduelPlayer'] );
            $row = $this->saved_attempt( $game, $view['attemptkey'] );
            $this->assertSame( $i + 1, (int) $row->numqueryround );
            $pair = $pair ?: (int) $row->numteam;
            $this->assertSame( $pair, (int) $row->numteam );
            $choice = $firstwrong && 0 === $i ? 'wrong' : 'correct';
            $answer = $this->answer_id( $game, $row->attemptkey, $choice );
            $result = $this->ok( $this->call( 'mmogame_quiz_set_answer', $this->single_args( $session, $row->attemptkey, $answer ) ) );
            $this->assertSame( 'correct' === $choice ? 1 : 0, (int) $result['iscorrect'] );
            $rows[] = $this->saved_attempt( $game, $row->attemptkey );
        }
        $p = $this->record( 'mmogame_am_aduel_pairs', 'id = ?', array( $pair ) );
        $this->assertSame( 1, (int) $p->isclosed1 );
        $this->assertNull( $p->auserid2 );
        return $rows;
    }

    private function duel_fixture( bool $firstwrong = false ): array {
        $game = $this->quiz_game( 'aduel' );
        $p1 = $this->admit_single( $game );
        $p2 = $this->admit_single( $game );
        $rows = $this->finish_first( $game, $p1, $firstwrong );
        // A participant needs one completed own round to become a challenger.
        $this->finish_first( $game, $p2 );
        $view = $this->get_single( $p2 );
        $this->assertSame( 2, (int) $view['aduelPlayer'] );
        $r = $this->saved_attempt( $game, $view['attemptkey'] );
        $this->assertSame( (int) $rows[0]->numteam, (int) $r->numteam );
        $this->assertSame( (int) $rows[0]->queryid, (int) $r->queryid );
        $this->assertNotSame( $rows[0]->attemptkey, $r->attemptkey );
        $pair = $this->record( 'mmogame_am_aduel_pairs', 'id = ?', array( (int) $r->numteam ) );
        $this->assertSame( (int) $this->actor( $game, $p1 )->id, (int) $pair->auserid1 );
        $this->assertSame( (int) $this->actor( $game, $p2 )->id, (int) $pair->auserid2 );
        return array( $game, $p1, $p2, $rows, $view );
    }

    public function test_aduel_challenger_reuses_first_players_questions_and_awards_retroactive_bonus_once(): void {
        list( $game, $p1, $p2, $rows, $view ) = $this->duel_fixture();
        $before = $this->player_grade( $game, $p1 );
        $this->assertSame( 4, $before );
        for ( $i = 0; $i < 4; ++$i ) {
            if ( $i > 0 ) {
                $view = $this->get_single( $p2 );
            }
            $key = $view['attemptkey'];
            $r = $this->saved_attempt( $game, $key );
            $this->assertSame( (int) $rows[$i]->queryid, (int) $r->queryid );
            $this->assertSame( (int) $rows[$i]->numteam, (int) $r->numteam );
            $this->assertSame( $rows[$i]->layout, $r->layout );
            $answer = $this->answer_id( $game, $key, 0 === $i ? 'wrong' : 'correct' );
            $args = $this->single_args( $p2, $key, $answer );
            $result = $this->ok( $this->call( 'mmogame_quiz_set_answer', $args ) );
            $this->assertSame( 0 === $i ? 0 : 1, (int) $result['iscorrect'] );
            $this->assertSame( 1, (int) $result['aduelIscorrect'] );
            if ( 0 === $i ) {
                $this->assertSame( 2, (int) $this->saved_attempt( $game, $rows[0]->attemptkey )->grade );
                $this->assertSame( $before + 1, $this->player_grade( $game, $p1 ) );
                $this->expect_error( 'invalid_or_answered_attempt', $this->call( 'mmogame_quiz_set_answer', $args ) );
                $this->assertSame( $before + 1, $this->player_grade( $game, $p1 ) );
            }
        }
        $pair = $this->record( 'mmogame_am_aduel_pairs', 'id = ?', array( (int) $rows[0]->numteam ) );
        $this->assertSame( 1, (int) $pair->isclosed2 );
        $this->assertSame( 5, $this->player_grade( $game, $p1 ) );
        $this->assertSame( 6, $this->player_grade( $game, $p2 ) );
    }

    /**
     * Regression probe: a wrong opponent should double the challenger's
     * current question score, not add the base score again.
     */
    public function test_aduel_second_player_bonus_is_not_counted_twice(): void {
        list( $game, $p1, $p2, $rows, $view ) = $this->duel_fixture( true );
        $this->assertSame( 0, (int) $rows[0]->iscorrect );
        $this->assertSame( 0, (int) $this->saved_attempt( $game, $view['attemptkey'] )->timeanswer );
        $before = $this->player_grade( $game, $p2 );
        $this->assertSame( 4, $before );
        $key = $view['attemptkey'];
        $args = $this->single_args( $p2, $key, $this->answer_id( $game, $key, 'correct' ) );
        $out = $this->ok( $this->call( 'mmogame_quiz_set_answer', $args ) );
        $this->assertSame( 0, (int) $out['aduelIscorrect'] );
        $saved = $this->saved_attempt( $game, $key );
        $this->assertSame( 2, (int) $saved->grade, 'Against a wrong opponent, the question earns double points.' );
        $this->assertSame( $before + 2, $this->player_grade( $game, $p2 ),
            'The total must increase by exactly the saved question score, not the base score plus the doubled score.' );
        $this->expect_error( 'invalid_or_answered_attempt', $this->call( 'mmogame_quiz_set_answer', $args ) );
        $this->assertSame( 2, (int) $this->saved_attempt( $game, $key )->grade );
        $this->assertSame( $before + 2, $this->player_grade( $game, $p2 ) );
    }

    /** Test both sides of the no-bonus rule using a persisted 50:50 tool flag. */
    public function test_aduel_correct_player_using_a_tool_never_gets_bonus(): void {
        global $wpdb;
        foreach ( array( false, true ) as $firstwrong ) {
            list( $game, $p1, $p2, $rows, $view ) = $this->duel_fixture( $firstwrong );
            $key = $view['attemptkey'];
            $winnerkey = $firstwrong ? $key : $rows[0]->attemptkey;
            $winner = $firstwrong ? $p2 : $p1;
            $row = $this->saved_attempt( $game, $winnerkey );

            // Model a recorded aid, not the browser's tool UI. Exercise the
            // actual answer and scoring endpoints after that aid was used.
            $this->assertSame( 1, $wpdb->update( $wpdb->prefix . 'mmogame_quiz_attempts',
                array( 'tools' => MMOGAME_QUIZ_TOOL_5050 ), array( 'id' => $row->id ) ) );
            $before = $this->player_grade( $game, $winner );
            $choice = $firstwrong ? 'correct' : 'wrong';
            $args = $this->single_args( $p2, $key, $this->answer_id( $game, $key, $choice ) );
            $result = $this->ok( $this->call( 'mmogame_quiz_set_answer', $args ) );
            $this->assertSame( $firstwrong ? 1 : 0, (int) $result['iscorrect'] );
            $this->assertSame( 1, (int) $this->saved_attempt( $game, $winnerkey )->grade );
            $expected = $before + ( $firstwrong ? 1 : 0 );
            $this->assertSame( $expected, $this->player_grade( $game, $winner ) );

            $this->expect_error( 'invalid_or_answered_attempt', $this->call( 'mmogame_quiz_set_answer', $args ) );
            $this->assertSame( $expected, $this->player_grade( $game, $winner ) );
        }
    }
}
