<?php
/** Real REST dispatch and end-to-end Quiz Alone persistence (no browser). */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;

final class OLG_QuizRestTest extends WP_UnitTestCase {
    public function set_up(): void {
        parent::set_up();
        wp_set_current_user( 0 );
    }

    private function insert_fixture( string $table, array $fields ): int {
        $id = ( new MmoGame_Database_WordPress() )->insert_record( $table, $fields );
        $this->assertIsInt( $id, 'Insert fixture into ' . $table );
        $this->assertGreaterThan( 0, $id );
        return $id;
    }

    private function quiz_fixture(): array {
        $category = $this->insert_fixture( 'mmogame_qb_questioncategories', array( 'name' => 'OLG isolated quiz', 'parent' => 0 ) );
        $question = $this->insert_fixture( 'mmogame_qb_questions', array(
            'name' => 'Addition', 'questiontext' => 'What is two plus two?',
            'qtype' => 'multichoice', 'questioncategoryid' => $category,
            'generalfeedback' => '', 'timecreated' => time(), 'timemodified' => time(),
        ) );
        $correct = $this->insert_fixture( 'mmogame_qb_questions_answers', array(
            'questionid' => $question, 'answertext' => 'Four', 'fraction' => 1.0, 'feedback' => 'Correct-only feedback',
        ) );
        $wrong = $this->insert_fixture( 'mmogame_qb_questions_answers', array(
            'questionid' => $question, 'answertext' => 'Three', 'fraction' => 0.0, 'feedback' => 'Review addition.',
        ) );
        $game = $this->insert_fixture( 'mmogame', array(
            'name' => 'Quiz Alone Integration', 'qbank' => 'WordPress', 'qbankparams' => (string) $category,
            'numgame' => 1, 'type' => 'quiz', 'mode' => 'alone', 'kinduser' => 'guid', 'enabled' => 1,
            'selection' => 'heuristic', 'specificfeedback' => 1,
        ) );
        $this->insert_fixture( 'mmogame_aa_states', array(
            'mmogameid' => $game, 'numgame' => 1, 'state' => 1, 'hashcompute' => '',
        ) );
        return array( 'game' => $game, 'question' => $question, 'correct' => $correct, 'wrong' => $wrong );
    }

    private function launch( int $game ): string {
        $html = do_shortcode( '[octopus_learning_games id="' . $game . '"]' );
        $this->assertStringContainsString( 'data-id="' . $game . '"', $html );
        $this->assertStringContainsString( 'data-type="quiz"', $html );
        $this->assertStringContainsString( 'data-mode="alone"', $html );
        $this->assertSame( 1, preg_match( '/data-session="([A-Za-z0-9]{32})"/', $html, $matches ) );
        return $matches[1];
    }

    private function request( string $method, array $args, ?string $nonce = null ): WP_REST_Response {
        $request = new WP_REST_Request( 'POST', '/octopus-learning-games/v1/ajax' );
        $request->set_header( 'Content-Type', 'application/json' );
        if ( null !== $nonce ) {
            $request->set_header( 'X-WP-Nonce', $nonce );
        }
        $request->set_body( wp_json_encode( array( 'methodname' => $method, 'args' => $args ) ) );
        $response = rest_do_request( $request );
        $this->assertInstanceOf( WP_REST_Response::class, $response );
        return $response;
    }

    private function data( WP_REST_Response $response ): array {
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $envelope = $response->get_data();
        $this->assertArrayHasKey( 'data', $envelope );
        $data = is_string( $envelope['data'] ) ? json_decode( $envelope['data'], true, 512, JSON_THROW_ON_ERROR ) : $envelope['data'];
        $this->assertIsArray( $data );
        return $data;
    }

    private function start_args( int $game, string $token ): array {
        return array(
            'mmogameid' => $game, 'session' => $token, 'kinduser' => 'guid',
            'user' => 'test_' . bin2hex( random_bytes( 8 ) ), 'avatars' => 0, 'colorpalettes' => 0,
        );
    }

    private function admit( int $game, string $token ): string {
        $result = $this->data( $this->request( 'mmogame_start_session', $this->start_args( $game, $token ) ) );
        $this->assertArrayNotHasKey( 'errorcode', $result, wp_json_encode( $result ) );
        $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $result['sessionkey'] ?? '' );
        return $result['sessionkey'];
    }

    public function test_expected_routes_are_registered(): void {
        $routes = rest_get_server()->get_routes();
        foreach ( array( 'ajax', 'hangman', 'anagram', 'anagram-shared', 'crossword', 'pwn',
            'snakes', 'syllable', 'wordsearch', 'quiz-collaboration' ) as $route ) {
            $path = '/octopus-learning-games/v1/' . $route;
            $this->assertArrayHasKey( $path, $routes );
            $this->assertArrayHasKey( 'POST', $routes[$path][0]['methods'] );
            $this->assertIsCallable( $routes[$path][0]['permission_callback'] );
        }
    }

    public function test_shortcode_tokens_are_distinct_and_bound_to_one_game(): void {
        $first = $this->quiz_fixture()['game'];
        $second = $this->quiz_fixture()['game'];
        $token = $this->launch( $first );
        $this->assertNotSame( $token, $this->launch( $first ) );
        $this->assertTrue( mmogame_validate_game_session( $first, $token ) );
        $this->assertWPError( mmogame_validate_game_session( $second, $token ) );
        $this->assertTrue( shortcode_exists( 'mmogame' ) );
        $this->assertStringContainsString( 'Game not found.', do_shortcode( '[octopus_learning_games id="0"]' ) );
    }

    public function test_anonymous_cross_game_launch_is_rejected(): void {
        $first = $this->quiz_fixture()['game'];
        $second = $this->quiz_fixture()['game'];
        $response = $this->request( 'mmogame_start_session', $this->start_args( $second, $this->launch( $first ) ) );
        $this->assertSame( 403, $response->get_status() );
        $this->assertSame( 'mmogame_invalid_session', $response->get_data()['code'] );
        $db = new MmoGame_Database_WordPress();
        $this->assertSame( 0, $db->count_records_select( 'mmogame_aa_users', 'mmogameid = ?', array( $second ) ) );
    }

    public function test_logged_in_rest_nonce_is_required(): void {
        $game = $this->quiz_fixture()['game'];
        wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
        $args = $this->start_args( $game, $this->launch( $game ) );
        $without = $this->request( 'mmogame_start_session', $args );
        $this->assertSame( 403, $without->get_status() );
        $this->assertSame( 'mmogame_invalid_nonce', $without->get_data()['code'] );
        $valid = $this->data( $this->request( 'mmogame_start_session', $args, wp_create_nonce( 'wp_rest' ) ) );
        $this->assertArrayNotHasKey( 'errorcode', $valid );
        $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $valid['sessionkey'] ?? '' );
    }

    public function test_quiz_answer_feedback_scoring_and_attempt_ownership(): void {
        $fixture = $this->quiz_fixture();
        $token = $this->launch( $fixture['game'] );
        $first = $this->admit( $fixture['game'], $token );
        $second = $this->admit( $fixture['game'], $token );
        $this->assertNotSame( $first, $second );
        $attempt = $this->data( $this->request( 'mmogame_quiz_get_attempt', array( 'sessionkey' => $first ) ) );
        $this->assertArrayNotHasKey( 'errorcode', $attempt, wp_json_encode( $attempt ) );
        $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $attempt['attemptkey'] ?? '' );
        $this->assertStringNotContainsString( 'Review addition.', wp_json_encode( $attempt ) );
        $args = array(
            'sessionkey' => $first, 'attemptkey' => $attempt['attemptkey'],
            'answer' => (string) $fixture['wrong'], 'subcommand' => '',
        );
        $foreign = $args;
        $foreign['sessionkey'] = $second;
        $denied = $this->data( $this->request( 'mmogame_quiz_set_answer', $foreign ) );
        $this->assertSame( 'invalid_or_answered_attempt', $denied['errorcode'] ?? '' );
        $db = new MmoGame_Database_WordPress();
        $before = $db->get_record_select( 'mmogame_quiz_attempts', 'attemptkey = ?', array( $attempt['attemptkey'] ) );
        $this->assertNotNull( $before );
        $this->assertSame( $fixture['question'], (int) $before->queryid );
        $this->assertSame( 0, (int) $before->timeanswer );

        $answer = $this->data( $this->request( 'mmogame_quiz_set_answer', $args ) );
        $this->assertArrayNotHasKey( 'errorcode', $answer, wp_json_encode( $answer ) );
        $this->assertSame( 0, (int) $answer['iscorrect'] );
        $this->assertSame( 'Review addition.', $answer['specificfeedback'] );
        $this->assertStringNotContainsString( 'Correct-only feedback', wp_json_encode( $answer ) );
        $saved = $db->get_record_select( 'mmogame_quiz_attempts', 'attemptkey = ?', array( $attempt['attemptkey'] ) );
        $this->assertGreaterThan( 0, (int) $saved->timeanswer );
        $this->assertSame( $fixture['wrong'], (int) $saved->useranswerid );
        $this->assertSame( -1, (int) $saved->grade );

        $replay = $this->data( $this->request( 'mmogame_quiz_set_answer', $args ) );
        $this->assertSame( 'invalid_or_answered_attempt', $replay['errorcode'] ?? '' );

        $next = $this->data( $this->request( 'mmogame_quiz_get_attempt', array( 'sessionkey' => $second ) ) );
        $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $next['attemptkey'] ?? '' );
        $correct = $this->data( $this->request( 'mmogame_quiz_set_answer', array(
            'sessionkey' => $second, 'attemptkey' => $next['attemptkey'],
            'answer' => (string) $fixture['correct'], 'subcommand' => '',
        ) ) );
        $this->assertArrayNotHasKey( 'errorcode', $correct, wp_json_encode( $correct ) );
        $this->assertSame( 1, (int) $correct['iscorrect'] );
        $this->assertSame( '', $correct['specificfeedback'] );
        $this->assertSame( 1, (int) $correct['grade'] );
    }
}
