<?php
/** Real REST event writers joined to the native SQL reporting pipeline. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once __DIR__ . '/ReportTestCase.php';

final class OLG_EventReportsTest extends OLG_ReportTestCase {
    public function test_crossword_recovery_and_reveal_are_distinct_and_replay_is_not_an_event(): void {
        $game = $this->station_fixture( 'crossword', 'alone', array( 'Pet' => 'CAT', 'Faucet' => 'TAP' ), array( 'words' => 2 ) );
        $player = $this->start( $game );
        $first = $player['grid'][0];
        $last = $player['grid'][1];
        $args = array( 'word' => $first['id'], 'answer' => 'ZZZ' );
        $wrong = $this->ok( $this->action( $game, $player, 'submit', $player, $args ) );
        $this->assertSame( 'wrong', $wrong['result'] );
        $replay = $this->ok( $this->action( $game, $player, 'submit', $player, $args ) );
        $this->assertSame( $wrong['revision'], $replay['revision'] );
        $correct = $this->ok( $this->action( $game, $player, 'submit', $wrong, array(
            'word' => $first['id'], 'answer' => $game['words'][$first['clue']],
        ) ) );
        $revealed = $this->ok( $this->action( $game, $player, 'reveal', $correct, array( 'word' => $last['id'] ) ) );
        $this->assertTrue( $revealed['done'] );
        $this->assert_grade( $game, (int) $this->member( $game, $revealed )->auserid, 1, 1 );

        $pairs = $this->report_csv( $game, 1, 'event_player_items' );
        $this->assertCount( 2, $pairs );
        $this->fields_equal( $this->one( $pairs, array( 'queryid' => $first['id'] ) ), array(
            'events' => 2, 'correct_events' => 1, 'wrong_events' => 1, 'scored_events' => 2,
            'transition' => '0_1', 'first_correct' => 0, 'last_correct' => 1,
            'ever_recovered' => 1, 'reveal_between_first_and_later_correct' => 0,
        ) );
        $this->fields_equal( $this->one( $pairs, array( 'queryid' => $last['id'] ) ), array(
            'events' => 1, 'revealed_events' => 1, 'scored_events' => 0, 'transition' => 'no_scored',
        ) );
        $audit = $this->report_csv( $game, 1, 'event_audit' );
        $this->fields_equal( $this->one( $audit ), array(
            'events' => 3, 'linked_events' => 3, 'scored_events' => 2, 'unscored_events' => 1,
            'pairs' => 2, 'comparable_repeated_pairs' => 1, 'transition_01' => 1,
            'final_recovery_pct' => 100,
        ) );
        foreach ( array( 'event_players', 'event_items' ) as $dataset ) {
            $this->assertSame( 3, $this->sum_field( $this->report_csv( $game, 1, $dataset ), 'events' ) );
        }
        $raw = $this->report_csv( $game, 1, 'learning_events' );
        $this->assertSame( array( 'wrong', 'correct', 'revealed' ), array_column( $raw, 'outcome' ) );
        $this->assertSame( array( '0', '1', '' ), array_column( $raw, 'iscorrect' ) );
        $this->assertCount( 2, $this->report_csv( $game, 1, 'crossword_words' ) );
        $dashboard = $this->ok( $this->reports->dashboard( $game['id'], 1, 'event_audit', 1 ) );
        $this->assertSame( 3, $dashboard['source_records'] );
        $this->assertSame( $audit, array_map( static fn( $row ) => array_map(
            static fn( $value ) => null === $value ? '' : (string) $value, $row ), $dashboard['rows'] ) );
    }

    public function test_cooperative_crossword_does_not_infer_individual_recovery(): void {
        $game = $this->station_fixture( 'crossword', 'cooperative', array( 'Pet' => 'CAT', 'Faucet' => 'TAP' ), array( 'words' => 2 ) );
        $guid = $this->device_guid();
        $first = $this->start( $game, $guid, 0 );
        $second = $this->start( $game, $guid, 1 );
        $mine = array_values( array_filter( $first['grid'], static fn( $e ) => $e['owned'] ) );
        $theirs = array_values( array_filter( $second['grid'], static fn( $e ) => $e['owned'] ) );
        $this->assertCount( 1, $mine );
        $this->assertCount( 1, $theirs );
        $wrong = $this->ok( $this->action( $game, $first, 'submit', $first, array(
            'word' => $mine[0]['id'], 'answer' => 'ZZZ',
        ) ) );
        $this->assertSame( 'wrong', $wrong['result'] );
        $solved = $this->ok( $this->action( $game, $first, 'submit', $wrong, array(
            'word' => $mine[0]['id'], 'answer' => $game['words'][$mine[0]['clue']],
        ) ) );
        $other = $this->ok( $this->action( $game, $second, 'current' ) );
        $finished = $this->ok( $this->action( $game, $second, 'submit', $other, array(
            'word' => $theirs[0]['id'], 'answer' => $game['words'][$theirs[0]['clue']],
        ) ) );
        $this->assertTrue( $finished['canNext'] );
        $a = $this->member( $game, $solved );
        $pairs = $this->report_csv( $game, 1, 'event_player_items' );
        $this->assertCount( 2, $pairs );
        $this->fields_equal( $this->one( $pairs, array( 'auserid' => $a->auserid ) ), array(
            'scopekind' => 'shared', 'events' => 2, 'scored_events' => 2, 'repeated_scored_events' => 1,
            'transition' => 'shared_context', 'comparable_repeated' => 0, 'first_correct' => '',
            'ever_recovered' => '',
        ) );
        $this->fields_equal( $this->one( $this->report_csv( $game, 1, 'event_audit' ) ), array(
            'scopekind' => 'shared', 'events' => 3, 'scored_events' => 3, 'correct_events' => 2,
            'wrong_events' => 1, 'comparable_repeated_pairs' => 0, 'final_recovery_pct' => '',
            'final_maintenance_pct' => '',
        ) );
    }

    public function test_wordsearch_unlinked_miss_is_retained_and_recording_can_be_disabled(): void {
        $game = $this->station_fixture( 'wordsearch', 'alone', array( 'White drink' => 'γάλα' ),
            array( 'words' => 1, 'directions' => 3 ) );
        $keys = $this->admission( $game );
        $board = $this->open_station( $game, $keys )['boards'][0];
        $args = array( 'first' => 0, 'last' => 2 );
        $miss = $this->ok( $this->command( $game, $keys, 'select', $board, $args ) );
        $this->assertSame( 'miss', $miss['feedback'] );
        $replay = $this->ok( $this->command( $game, $keys, 'select', $board, $args ) );
        $this->assertSame( 'stale', $replay['feedback'] );
        $shown = $this->ok( $this->command( $game, $keys, 'reveal', $miss['boards'][0], array( 'clue' => 0 ) ) );
        $this->assertSame( 'shown', $shown['feedback'] );
        $this->assertTrue( $shown['boards'][0]['complete'] );
        $this->fields_equal( $this->one( $this->report_csv( $game, 1, 'event_audit' ) ), array(
            'events' => 2, 'linked_events' => 1, 'unlinked_events' => 1, 'miss_events' => 1,
            'revealed_events' => 1, 'scored_events' => 0, 'pairs' => 1, 'scored_action_accuracy_pct' => '',
        ) );
        $this->fields_equal( $this->one( $this->report_csv( $game, 1, 'event_player_items' ) ), array(
            'queryid' => $game['questions']['White drink'], 'events' => 1, 'transition' => 'found_only',
            'scored_action_accuracy_pct' => '', 'first_correct' => '',
        ) );
        $this->assertCount( 1, $this->report_csv( $game, 1, 'event_items' ) );
        remove_filter( 'pre_option_mmogame_learning_events_enabled', '__return_true' );
        add_filter( 'pre_option_mmogame_learning_events_enabled', '__return_zero' );
        try {
            $disabled = $this->station_fixture( 'wordsearch', 'alone', array( 'White drink' => 'γάλα' ),
                array( 'words' => 1, 'directions' => 3 ) );
            $keys2 = $this->admission( $disabled );
            $board2 = $this->open_station( $disabled, $keys2 )['boards'][0];
            $miss2 = $this->ok( $this->command( $disabled, $keys2, 'select', $board2, $args ) );
            $this->assertSame( 'miss', $miss2['feedback'] );
            $this->assertSame( 1, (int) $this->member( $disabled, $miss2['boards'][0] )->mistakes );
            $this->assertSame( 0, $this->count_rows( 'mmogame_learning_events', $disabled ) );
            $this->assertCount( 2, $this->report_csv( $game, 1, 'learning_events' ) );
        } finally {
            remove_filter( 'pre_option_mmogame_learning_events_enabled', '__return_zero' );
            add_filter( 'pre_option_mmogame_learning_events_enabled', '__return_true' );
        }
    }
}
