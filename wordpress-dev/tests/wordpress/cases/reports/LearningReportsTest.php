<?php
/** Native SQL coverage for learning-attempt analytics. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once __DIR__ . '/ReportTestCase.php';

final class OLG_LearningReportsTest extends OLG_ReportTestCase {
    public function test_recovery_and_maintenance_reconcile_at_all_four_grains(): void {
        $game = $this->report_quiz();
        list( $q1, $q2 ) = array_values( $game['questions'] );
        $a = (int) $this->report_actor( $game )->id;
        $b = (int) $this->report_actor( $game )->id;
        $c = (int) $this->report_actor( $game )->id;
        $first = $this->report_attempt( $game, $a, $q1, 100, 0 );
        $this->report_attempt( $game, $a, $q1, 110, 1, array( 'tools' => 8 ) );
        $last = $this->report_attempt( $game, $a, $q1, 120, 0 );
        $this->report_attempt( $game, $a, $q2, 100, 1 );
        $this->report_attempt( $game, $a, $q2, 110, 1 );
        $this->report_attempt( $game, $b, $q1, 100, 0 );
        $this->report_attempt( $game, $b, $q1, 110, 1 );
        $this->report_attempt( $game, $b, $q2, 100, 1 );
        $this->report_attempt( $game, $b, $q2, 110, 0 );
        $this->report_attempt( $game, $c, $q1, 100, 1 );

        $pairs = $this->report_csv( $game, 1, 'learning_player_items' );
        $players = $this->report_csv( $game, 1, 'learning_players' );
        $items = $this->report_csv( $game, 1, 'learning_items' );
        $audit = $this->report_csv( $game, 1, 'learning_audit' );
        $this->assertCount( 5, $pairs );
        $this->assertCount( 3, $players );
        $this->assertCount( 2, $items );
        $this->fields_equal( $this->one( $pairs, array( 'auserid' => $a, 'queryid' => $q1 ) ), array(
            'transition' => '0_0', 'ever_recovered' => 1, 'aided_attempts' => 1,
            'first_attempt_id' => $first, 'last_attempt_id' => $last,
        ) );
        $this->fields_equal( $this->one( $players, array( 'auserid' => $a ) ), array(
            'transition_00' => 1, 'transition_11' => 1, 'final_recovery_pct' => 0,
            'ever_recovery_pct' => 100, 'final_maintenance_pct' => 100,
        ) );
        $this->fields_equal( $this->one( $items, array( 'queryid' => $q1 ) ), array(
            'pairs' => 3, 'transition_00' => 1, 'transition_01' => 1,
            'final_recovery_pct' => 50, 'ever_recovery_pct' => 100,
        ) );
        $this->fields_equal( $this->one( $audit ), array(
            'source_records' => 10, 'records' => 10, 'valid_attempts' => 10, 'correct_attempts' => 6,
            'pairs' => 5, 'single_pairs' => 1, 'comparable_repeated_pairs' => 4,
            'transition_00' => 1, 'transition_01' => 1, 'transition_10' => 1, 'transition_11' => 1,
            'final_recovery_pct' => 50, 'ever_recovery_pct' => 100, 'final_maintenance_pct' => 50,
            'change_repeated_pp' => 0,
        ) );
        foreach ( array( $pairs, $players, $items, $audit ) as $rows ) {
            $this->assertSame( 10, $this->sum_field( $rows, 'valid_attempts' ) );
            $this->assertSame( 6, $this->sum_field( $rows, 'correct_attempts' ) );
        }
    }

    public function test_excluded_attempts_and_ambiguous_time_are_not_incorrect_responses(): void {
        $game = $this->report_quiz();
        $q = $game['questions']['Question A'];
        $a = (int) $this->report_actor( $game )->id;
        $b = (int) $this->report_actor( $game )->id;
        $c = (int) $this->report_actor( $game )->id;
        $this->report_attempt( $game, $a, $q, 0, null );
        $this->report_attempt( $game, $a, $q, 120, 0, array( 'tools' => 2, 'useranswerid' => null ) );
        $this->report_attempt( $game, $a, $q, 130, 0, array( 'timeclose' => 100 ) );
        $this->report_attempt( $game, $a, $q, 140, 0, array( 'useranswerid' => null ) );
        $this->report_attempt( $game, $a, $q, 150, null );
        $this->report_attempt( $game, $a, $q, 160, 0 );
        $this->report_attempt( $game, $a, $q, 170, 1, array( 'tools' => null, 'timestart' => 180 ) );
        $this->report_attempt( $game, $b, $q, 200, 0 );
        $this->report_attempt( $game, $b, $q, 200, 1 );
        $this->report_attempt( $game, $c, $q, 210, 1 );
        $this->report_attempt( $game, $a, 0, 220, 1 );

        $pairs = $this->report_csv( $game, 1, 'learning_player_items' );
        $this->assertCount( 3, $pairs );
        $this->fields_equal( $this->one( $pairs, array( 'auserid' => $a ) ), array(
            'records' => 7, 'valid_attempts' => 2, 'transition' => '0_1',
            'elapsed_n' => 1, 'unknown_tool_attempts' => 1,
        ) );
        $this->fields_equal( $this->one( $pairs, array( 'auserid' => $b ) ), array(
            'transition' => 'ambiguous', 'conflicting_timestamp_groups' => 1,
            'first_correct' => '', 'comparable_repeated' => 0,
        ) );
        $this->fields_equal( $this->one( $pairs, array( 'auserid' => $c ) ), array(
            'transition' => 'single', 'comparable_repeated' => 0, 'ever_lost' => '',
        ) );
        $this->fields_equal( $this->one( $this->report_csv( $game, 1, 'learning_audit' ) ), array(
            'source_records' => 11, 'unlinked_records' => 1, 'records' => 10, 'valid_attempts' => 5,
            'open_attempts' => 1, 'skipped_attempts' => 1, 'timeout_attempts' => 1,
            'no_answer_attempts' => 1, 'unscored_attempts' => 1, 'incomplete_attempts' => 0,
            'ambiguous_pairs' => 1, 'comparable_repeated_pairs' => 1, 'transition_01' => 1,
        ) );
    }

    public function test_sql_keyset_keeps_a_pair_across_500_rows_and_excludes_other_periods(): void {
        $game = $this->report_quiz();
        $other = $this->report_quiz();
        $q = $game['questions']['Question A'];
        $a = (int) $this->report_actor( $game )->id;
        $b = (int) $this->report_actor( $other )->id;
        for ( $i = 0; $i < 500; ++$i ) {
            $this->report_attempt( $game, $a, $q, 0, null );
        }
        $wrong = $this->report_attempt( $game, $a, $q, 100, 0,
            array( 'useranswerid' => null, 'useranswer' => '=1+1', 'grade' => -1.25 ) );
        $correct = $this->report_attempt( $game, $a, $q, 101, 1 );
        $this->report_attempt( $game, $a, $q, 120, 0, array( 'numgame' => 2 ) );
        $this->report_attempt( $other, $b, $other['questions']['Question A'], 120, 0 );

        $this->fields_equal( $this->one( $this->report_csv( $game, 1, 'learning_player_items' ) ), array(
            'records' => 502, 'valid_attempts' => 2, 'open_attempts' => 500, 'transition' => '0_1',
            'first_attempt_id' => $wrong, 'last_attempt_id' => $correct,
        ) );
        $raw = $this->report_csv( $game, 1, 'quiz_attempts' );
        $this->assertCount( 502, $raw );
        $this->assertCount( 502, array_unique( array_column( $raw, 'id' ) ) );
        foreach ( $raw as $row ) {
            $this->fields_equal( $row, array( 'game_id' => $game['id'], 'period' => 1, 'auserid' => $a ) );
        }
        $this->fields_equal( $this->one( $raw, array( 'id' => $wrong ) ), array(
            'useranswer' => "'=1+1", 'grade' => -1.25, 'elapsed_seconds' => 10,
        ) );
        $this->assertSame( $correct, (int) $raw[501]['id'] );
        $this->assertCount( 1, $this->report_csv( $game, 2, 'quiz_attempts' ) );
    }

    public function test_dashboard_pages_equal_the_full_csv_and_reject_invalid_scope(): void {
        $words = array();
        for ( $i = 1; $i <= 51; ++$i ) {
            $words['Question ' . $i] = 'Answer ' . $i;
        }
        $game = $this->report_quiz( $words );
        $a = (int) $this->report_actor( $game )->id;
        foreach ( $game['questions'] as $q ) {
            $this->report_attempt( $game, $a, $q, 100, 1 );
        }
        $dataset = 'learning_player_items';
        $csv = $this->report_csv( $game, 1, $dataset );
        $this->assertCount( 51, $csv );
        $actual = array();
        foreach ( array( 1 => 50, 2 => 1, 3 => 0 ) as $page => $count ) {
            $result = $this->ok( $this->reports->dashboard( $game['id'], 1, $dataset, $page ) );
            $this->assertTrue( $result['ok'] );
            $this->assertTrue( $result['is_current'] );
            $this->assertSame( 51, $result['source_records'] );
            $this->assertSame( 51, $result['total'] );
            $this->assertSame( 50, $result['page_size'] );
            $this->assertCount( $count, $result['rows'] );
            $actual = array_merge( $actual, array_map( static fn( $row ) => array_map(
                static fn( $value ) => null === $value ? '' : (string) $value, $row ), $result['rows'] ) );
        }
        $this->assertSame( $csv, $actual );
        $this->expect_error( 'invalid_period', $this->reports->dashboard( $game['id'], 999, $dataset, 1 ) );
        try {
            $this->reports->dashboard( $game['id'], 1, 'quiz_attempts', 1 );
            $this->fail( 'Raw attempts must not be accepted as a dashboard view.' );
        } catch ( InvalidArgumentException $expected ) {
            $this->assertSame( 'Invalid analytics view or period', $expected->getMessage() );
        }
        $this->assertSame( 51, $this->count_rows( 'mmogame_quiz_attempts', $game ) );
    }
}
