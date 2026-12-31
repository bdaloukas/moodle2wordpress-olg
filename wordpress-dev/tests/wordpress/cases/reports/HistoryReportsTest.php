<?php
/** Real lifecycle and grade history integration. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once __DIR__ . '/ReportTestCase.php';

final class OLG_HistoryReportsTest extends OLG_ReportTestCase {
    public function test_real_play_stop_new_period_preserves_old_grade_member_and_events(): void {
        $game = $this->station_fixture( 'crossword', 'alone', array( 'Pet' => 'CAT', 'Faucet' => 'TAP' ), array( 'words' => 2 ) );
        $guid = $this->device_guid();
        $player = $this->start( $game, $guid );
        $first = $player['grid'][0];
        $last = $player['grid'][1];
        $solved = $this->ok( $this->action( $game, $player, 'submit', $player, array(
            'word' => $first['id'], 'answer' => $game['words'][$first['clue']],
        ) ) );
        $done = $this->ok( $this->action( $game, $player, 'reveal', $solved, array( 'word' => $last['id'] ) ) );
        $member = $this->member( $game, $done );
        $user = (int) $member->auserid;
        $this->assert_grade( $game, $user, 1, 1 );
        $event = $this->event( $game, (int) $member->id, 0, 'correct', 1 );
        $id = $game['id'];
        $original = $this->reports->grades( $id, 1 );
        $this->assertCount( 1, $original );
        $periods = $this->reports->periods( $this->report_game( $game ) );
        $this->assertSame( 2, $periods[1]['_learning_events'] );
        $this->expect_error( 'stop_first', $this->reports->change( $id, 1, 'new' ) );
        $this->assertSame( array( 'ok' => true, 'period' => 1 ), $this->reports->change( $id, 1, '0' ) );
        $this->assertSame( array( 'ok' => true, 'period' => 2 ), $this->reports->change( $id, 1, 'new' ) );
        $this->expect_error( 'stale_period', $this->reports->change( $id, 1, 'new' ) );
        $current = $this->report_game( $game );
        $this->assertSame( 2, (int) $current->numgame );
        $this->assertSame( 0, (int) $current->playstate );
        $this->assertSame( array( 2, 1 ), array_keys( $this->reports->periods( $current ) ) );
        $this->assertSame( array(), $this->reports->grades( $id, 2 ) );
        $this->assertEquals( $original, $this->reports->grades( $id, 1 ) );
        $this->assertSame( array( 'ok' => true, 'period' => 2 ), $this->reports->change( $id, 2, '1' ) );

        // The inherited start() fixture asserts period 1; admit explicitly in period 2.
        $next = $this->ok( $this->data( $this->request( $game,
            $this->start_args( $this->launch( $game ), $guid ) ) ) );
        $this->assertSame( 2, $next['round'] );
        $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $next['sessionkey'] );
        $this->expect_error( 'stale_attempt', $this->action( $game, $next, 'submit', $done,
            array( 'word' => $first['id'], 'answer' => $game['words'][$first['clue']] ) ) );
        $newmember = $this->member( $game, $next );
        $this->assertSame( 2, (int) $newmember->numgame );
        $this->assertSame( $user, (int) $newmember->auserid );
        $this->assertNotSame( (int) $member->id, (int) $newmember->id );
        $this->assertNotSame( $done['attemptkey'], $next['attemptkey'] );
        $this->assertEquals( $original, $this->reports->grades( $id, 1 ) );
        $this->assertEquals( $member, $this->record( 'mmogame_crossword_members', 'id = ?', array( $member->id ) ) );
        $this->assertEquals( $event, $this->record( 'mmogame_learning_events', 'id = ?', array( $event->id ) ) );
        $this->assertCount( 2, $this->report_csv( $game, 1, 'learning_events' ) );
        $this->assertSame( array(), $this->report_csv( $game, 2, 'learning_events' ) );
    }

    public function test_next_period_is_monotonic_and_configuration_cannot_rewrite_history(): void {
        $game = $this->report_quiz();
        $id = $game['id'];
        // Model a previously reserved state beyond the current period.
        $this->insert_fixture( 'mmogame_aa_states', array(
            'mmogameid' => $id, 'numgame' => 7, 'state' => 0, 'hashcompute' => '',
        ) );
        $this->report_actor( $game );
        $this->assertTrue( $this->reports->has_history( $id, false ) );
        $this->assertSame( array( 'ok' => true, 'period' => 1 ), $this->reports->change( $id, 1, '0' ) );
        $this->assertSame( array( 'ok' => true, 'period' => 8 ), $this->reports->change( $id, 1, 'new' ) );
        $current = $this->report_game( $game );
        $this->assertSame( array( 8, 7, 1 ), array_keys( $this->reports->periods( $current ) ) );
        $before = (array) $current;
        $this->expect_error( 'history_locked', $this->reports->save_config( $id, 8, $before,
            array( 'type' => 'quiz', 'mode' => 'split' ) ) );
        $this->assertSame( array( 'ok' => true ), $this->reports->save_config( $id, 8, $before,
            array( 'type' => 'quiz', 'mode' => 'alone', 'name' => 'Μετονομασία', 'numgame' => 1 ) ) );
        $this->assertSame( 8, (int) $this->report_game( $game )->numgame );
        $this->assertSame( 'Μετονομασία', $this->report_game( $game )->name );
        $this->expect_error( 'stale_period', $this->reports->save_config( $id, 8, $before,
            array( 'type' => 'quiz', 'mode' => 'alone', 'name' => 'Stale edit' ) ) );
        $this->assertSame( 'Μετονομασία', $this->report_game( $game )->name );
    }

    public function test_only_unused_disabled_game_can_be_deleted(): void {
        $unused = $this->insert_fixture( 'mmogame', array(
            'name' => 'Unused game', 'numgame' => 0, 'type' => 'quiz', 'mode' => 'alone',
            'kinduser' => 'guid', 'enabled' => 1,
        ) );
        $this->assertFalse( $this->reports->has_history( $unused ) );
        $this->expect_error( 'history_locked', $this->reports->change( $unused, 0, 'delete' ) );
        $this->assertSame( array( 'ok' => true, 'period' => 0 ), $this->reports->change( $unused, 0, 'disable' ) );
        $this->assertSame( array( 'ok' => true, 'period' => 0 ), $this->reports->change( $unused, 0, 'delete' ) );
        $this->assertNull( $this->reports->game( $unused ) );

        $used = $this->report_quiz();
        $id = $used['id'];
        $this->report_actor( $used );
        $this->assertTrue( $this->reports->has_history( $id ) );
        $this->assertSame( array( 'ok' => true, 'period' => 1 ), $this->reports->change( $id, 1, 'disable' ) );
        $this->expect_error( 'history_locked', $this->reports->change( $id, 1, 'delete' ) );
        $this->expect_error( 'not_ready', $this->reports->change( $id, 1, '1' ) );
        $this->assertSame( 0, (int) $this->report_game( $used )->enabled );
        $this->assertSame( 1, $this->count_rows( 'mmogame_aa_users', $used ) );
    }

    public function test_grade_csv_is_period_scoped_ordered_utf8_and_formula_safe(): void {
        $game = $this->report_quiz();
        $other = $this->report_quiz();
        $one = $this->report_actor( $game );
        $two = $this->report_actor( $game );
        $foreign = $this->report_actor( $other );
        global $wpdb;
        $this->assertSame( 1, $wpdb->update( $wpdb->prefix . 'mmogame', array( 'name' => '=Δοκιμή' ), array( 'id' => $game['id'] ) ) );
        $make = function ( array $g, stdClass $u, int $period, string $nickname, float $grade ): int {
            return $this->insert_fixture( 'mmogame_aa_grades', array(
                'mmogameid' => $g['id'], 'auserid' => (int) $u->id, 'numgame' => $period, 'timemodified' => 1,
                'avatarid' => 0, 'nickname' => $nickname, 'grade' => $grade, 'numteam' => 0, 'countmastered' => 1,
            ) );
        };
        $make( $game, $one, 1, '  =1+1', -1.25 );
        $make( $game, $two, 1, 'Μαθητής', 2.0 );
        $make( $game, $one, 2, 'Different period', 99.0 );
        $make( $other, $foreign, 1, 'Foreign game', 99.0 );
        $rows = $this->read_csv( function ( $stream ) use ( $game ): void {
            $result = $this->reports->locked( $game['id'], function () use ( $stream, $game ): array {
                MmoGame_Admin_History::grade_csv( $stream, $this->report_game( $game ), 1,
                    $this->reports->grades( $game['id'], 1 ) );
                return array( 'ok' => true );
            } );
            $this->assertSame( array( 'ok' => true ), $result );
        } );
        $this->assertCount( 2, $rows );
        $this->fields_equal( $rows[0], array( 'player_id' => $two->id, 'nickname' => 'Μαθητής' ) );
        $this->fields_equal( $rows[1], array(
            'game_id' => $game['id'], 'period' => 1, 'player_id' => $one->id, 'nickname' => "'  =1+1",
            'game_name' => "'=Δοκιμή", 'modified_utc' => '1970-01-01T00:00:01Z',
        ) );
        $this->assertSame( 2.0, (float) $rows[0]['grade'] );
        $this->assertSame( '-1.25', $rows[1]['grade'] );
        $this->assertCount( 12, $rows[1] );
        $this->assertArrayNotHasKey( 'sessionkey', $rows[1] );
    }
}
