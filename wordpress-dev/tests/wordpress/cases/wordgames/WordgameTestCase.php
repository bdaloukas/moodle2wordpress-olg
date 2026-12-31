<?php
/** Shared fixture for real WordPress word-game REST integration tests. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;

abstract class OLG_WordgameTestCase extends WP_UnitTestCase {
    public function set_up(): void {
        parent::set_up();
        wp_set_current_user( 0 );
    }

    protected function insert_fixture( string $table, array $fields ): int {
        $id = ( new MmoGame_Database_WordPress() )->insert_record( $table, $fields );
        $this->assertIsInt( $id, 'Insert fixture into ' . $table );
        $this->assertGreaterThan( 0, $id );
        return $id;
    }

    /** Each test owns a category, one game, and a known clue-to-answer map. */
    protected function fixture( string $type, string $mode, array $words ): array {
        $category = $this->insert_fixture( 'mmogame_qb_questioncategories', array(
            'name' => 'OLG ' . $type . ' integration', 'parent' => 0,
        ) );
        $questions = array();
        foreach ( $words as $clue => $answer ) {
            $questions[$clue] = $this->insert_fixture( 'mmogame_qb_questions', array(
                'name' => $clue, 'questiontext' => $clue, 'qtype' => 'shortanswer',
                'questioncategoryid' => $category, 'generalfeedback' => 'Test hint',
                'timecreated' => time(), 'timemodified' => time(),
            ) );
            $this->insert_fixture( 'mmogame_qb_questions_answers', array(
                'questionid' => $questions[$clue], 'answertext' => $answer, 'fraction' => 1.0, 'feedback' => '',
            ) );
        }
        $game = $this->insert_fixture( 'mmogame', array(
            'name' => 'OLG ' . $type . ' ' . $mode, 'qbank' => 'WordPress', 'qbankparams' => (string) $category,
            'numgame' => 1, 'type' => $type, 'mode' => $mode, 'kinduser' => 'guid', 'enabled' => 1,
            'selection' => 'heuristic',
        ) );
        $this->insert_fixture( 'mmogame_aa_states', array(
            'mmogameid' => $game, 'numgame' => 1, 'state' => 1, 'hashcompute' => '',
        ) );
        return array( 'id' => $game, 'type' => $type, 'mode' => $mode, 'words' => $words, 'questions' => $questions );
    }

    protected function launch( array $game ): string {
        $html = do_shortcode( '[octopus_learning_games id="' . $game['id'] . '"]' );
        $this->assertStringContainsString( 'data-id="' . $game['id'] . '"', $html );
        $this->assertStringContainsString( 'data-type="' . $game['type'] . '"', $html );
        $this->assertStringContainsString( 'data-mode="' . $game['mode'] . '"', $html );
        $this->assertSame( 1, preg_match( '/data-session="([A-Za-z0-9]{32})"/', $html, $matches ) );
        return $matches[1];
    }

    protected function request( array $game, array $args, ?string $nonce = null ): WP_REST_Response {
        $request = new WP_REST_Request( 'POST', '/octopus-learning-games/v1/' . $game['type'] );
        $request->set_header( 'Content-Type', 'application/json' );
        if ( null !== $nonce ) {
            $request->set_header( 'X-WP-Nonce', $nonce );
        }
        $request->set_body( wp_json_encode( array_merge( array( 'id' => $game['id'] ), $args ) ) );
        $response = rest_do_request( $request );
        $this->assertInstanceOf( WP_REST_Response::class, $response );
        return $response;
    }

    protected function data( WP_REST_Response $response ): array {
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $body = $response->get_data();
        $this->assertIsArray( $body );
        $this->assertArrayHasKey( 'data', $body );
        $this->assertIsArray( $body['data'] );
        return $body['data'];
    }

    protected function ok( array $data ): array {
        $this->assertArrayNotHasKey( 'errorcode', $data, wp_json_encode( $data, JSON_UNESCAPED_UNICODE ) );
        return $data;
    }

    protected function expect_error( string $code, array $data ): void {
        $this->assertSame( $code, $data['errorcode'] ?? '', wp_json_encode( $data ) );
    }

    protected function start_args( string $token, ?string $guid = null, int $seat = 0 ): array {
        return array( 'action' => 'start', 'session' => $token,
            'guid' => $guid ?? bin2hex( random_bytes( 16 ) ), 'nickname' => 'Test player', 'seat' => $seat );
    }

    protected function start( array $game, ?string $guid = null, int $seat = 0 ): array {
        $state = $this->ok( $this->data( $this->request( $game, $this->start_args( $this->launch( $game ), $guid, $seat ) ) ) );
        $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $state['sessionkey'] ?? '' );
        $this->assertSame( $seat, $state['seat'] );
        $this->assertSame( $game['mode'], $state['mode'] );
        $this->assertSame( 1, $state['round'] );
        return $state;
    }

    /** Keep the admitted seat/key separate from the evolving public attempt state. */
    protected function action( array $game, array $player, string $action, array $state = array(), array $extra = array() ): array {
        $args = array( 'action' => $action, 'sessionkey' => $player['sessionkey'], 'seat' => $player['seat'] );
        foreach ( array( 'attemptkey', 'revision' ) as $field ) {
            if ( array_key_exists( $field, $state ) ) {
                $args[$field] = $state[$field];
            }
        }
        return $this->data( $this->request( $game, array_merge( $args, $extra ) ) );
    }

    protected function record( string $table, string $where, array $args ): stdClass {
        $row = ( new MmoGame_Database_WordPress() )->get_record_select( $table, $where, $args );
        $this->assertInstanceOf( stdClass::class, $row, 'Missing row in ' . $table );
        return $row;
    }

    protected function attempt( array $game, array $state ): stdClass {
        $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $state['attemptkey'] ?? '' );
        return $this->record( 'mmogame_' . $game['type'] . '_attempts',
            'mmogameid = ? AND attemptkey = ?', array( $game['id'], $state['attemptkey'] ) );
    }

    protected function count_rows( string $table, array $game ): int {
        return ( new MmoGame_Database_WordPress() )->count_records_select( $table, 'mmogameid = ?', array( $game['id'] ) );
    }

    protected function assert_grade( array $game, int $user, int $score, int $mastered ): void {
        $row = $this->record( 'mmogame_aa_grades', 'mmogameid = ? AND numgame = ? AND auserid = ?', array( $game['id'], 1, $user ) );
        $this->assertSame( $score, (int) $row->grade );
        $this->assertSame( $mastered, (int) $row->countmastered );
    }

    protected function assert_separate_seats( array $game, array $first, array $second ): void {
        $a = $this->record( 'mmogame_aa_users', 'mmogameid = ? AND sessionkey = ?', array( $game['id'], $first['sessionkey'] ) );
        $b = $this->record( 'mmogame_aa_users', 'mmogameid = ? AND sessionkey = ?', array( $game['id'], $second['sessionkey'] ) );
        $this->assertNotSame( (int) $a->id, (int) $b->id );
        $this->assertSame( (int) $a->instanceid, (int) $b->instanceid );
        $this->assertSame( $first['seat'], (int) $a->splitnum );
        $this->assertSame( $second['seat'], (int) $b->splitnum );
        $this->assertNotSame( $first['sessionkey'], $second['sessionkey'] );
        $this->assertNotSame( $first['attemptkey'], $second['attemptkey'] );
        $this->assertSame( 2, $this->count_rows( 'mmogame_aa_users', $game ) );
        $this->assertSame( 'invalid_session', $this->action( $game, $first, 'current', array(), array( 'seat' => $second['seat'] ) )['errorcode'] ?? '' );
        $this->assertSame( 'invalid_session', $this->action( $game, $second, 'current', array(), array( 'seat' => $first['seat'] ) )['errorcode'] ?? '' );
    }

    protected function assert_launch_guards( string $type ): void {
        $first = $this->fixture( $type, 'alone', array( 'Pet' => 'CAT' ) );
        $second = $this->fixture( $type, 'alone', array( 'Pet' => 'DOG' ) );
        $args = $this->start_args( $this->launch( $first ) );
        $this->expect_error( 'invalid_session', $this->data( $this->request( $second, $args ) ) );
        $this->expect_error( 'invalid_parameter', $this->data( $this->request( $first,
            array_merge( $args, array( 'id' => (string) $first['id'] ) ) ) ) );
        $this->expect_error( 'invalid_parameter', $this->data( $this->request( $first,
            array_merge( $args, array( 'seat' => 9 ) ) ) ) );
        $this->assertSame( 0, $this->count_rows( 'mmogame_aa_users', $first ) );
        $this->assertSame( 0, $this->count_rows( 'mmogame_aa_users', $second ) );

        wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
        $args = $this->start_args( $this->launch( $first ) );
        $denied = $this->request( $first, $args );
        $this->assertSame( 403, $denied->get_status() );
        $this->assertSame( 'invalid_nonce', $denied->get_data()['code'] );
        $this->assertSame( 0, $this->count_rows( 'mmogame_aa_users', $first ) );
        $admitted = $this->ok( $this->data( $this->request( $first, $args, wp_create_nonce( 'wp_rest' ) ) ) );
        $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $admitted['sessionkey'] ?? '' );
        $this->assertSame( 1, $this->count_rows( 'mmogame_aa_users', $first ) );
    }
}
