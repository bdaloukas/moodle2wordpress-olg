<?php
/** Snakes real answer grading, board movement and isolated Split stations. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once __DIR__ . '/StationTestCase.php';

final class OLG_SnakesRestTest extends OLG_StationTestCase {
    public function test_alone_shuffled_choices_feedback_and_answer_replay(): void {
        // A custom board with no links makes the movement expectation independent of the die.
        $game = $this->station_fixture( 'snakes', 'alone', array( 'White drink' => 'γάλα' ),
            array( 'board' => 0, 'cols' => 6, 'rows' => 6, 'links' => '' ) );
        $question = $game['questions']['White drink'];
        global $wpdb;
        $this->assertNotFalse( $wpdb->update( $wpdb->prefix . 'mmogame_qb_questions',
            array( 'qtype' => 'multichoice' ), array( 'id' => $question ) ) );
        $this->insert_fixture( 'mmogame_qb_questions_answers', array(
            'questionid' => $question, 'answertext' => 'νερό', 'fraction' => 0, 'feedback' => 'Review the question.',
        ) );
        $keys = $this->admission( $game );
        $board = $this->open_station( $game, $keys )['boards'][0];
        $this->assertSame( 1, $board['square'] );
        $this->assertFalse( $board['review'] );
        $this->assertArrayNotHasKey( 'solution', $board );
        $this->assertArrayNotHasKey( 'answer', $board );
        $wrongindex = array_search( 'νερό', $board['choices'], true );
        $this->assertNotFalse( $wrongindex );
        $wrong = $this->ok( $this->command( $game, $keys, 'answer', $board, array( 'choice' => $wrongindex ) ) )['boards'][0];
        $this->assertSame( 1, $wrong['revision'] );
        $this->assertTrue( $wrong['review'] );
        $this->assertFalse( $wrong['answer']['correct'] );
        $this->assertSame( 'Review the question.', $wrong['answer']['specificfeedback'] );
        $this->assertSame( 'γάλα', $wrong['solution'] );
        $this->assertSame( 1, $wrong['square'] );
        $this->assertSame( 1, $wrong['mistakes'] );
        $this->assertSame( 0, $wrong['score'] );
        $member = $this->member( $game, $wrong );
        $this->assert_grade( $game, (int) $member->auserid, 0, 0 );
        $this->assertSame( $question, (int) $this->event( $game, (int) $member->id, 0, 'wrong', 0 )->queryid );
        $replay = $this->ok( $this->command( $game, $keys, 'answer', $board, array( 'choice' => $wrongindex ) ) );
        $this->assertSame( 'stale', $replay['feedback'] );
        $this->assertSame( $wrong, $replay['boards'][0] );
        $this->assertSame( 1, $this->count_rows( 'mmogame_learning_events', $game ) );

        $next = $this->ok( $this->command( $game, $keys, 'next', $wrong ) )['boards'][0];
        $this->assertFalse( $next['review'] );
        $this->assertSame( 2, $next['step'] );
        $this->assertSame( 2, $next['revision'] );
        $index = array_search( 'γάλα', $next['choices'], true );
        $this->assertNotFalse( $index );
        $correct = $this->ok( $this->command( $game, $keys, 'answer', $next, array( 'choice' => $index ) ) )['boards'][0];
        $this->assertTrue( $correct['answer']['correct'] );
        $this->assertSame( '', $correct['answer']['specificfeedback'] );
        $this->assertSame( 1 + $next['die'], $correct['square'] );
        $this->assertSame( 1, $correct['score'] );
        $this->assertTrue( $correct['review'] );
        $saved = $this->member( $game, $correct );
        $this->assertSame( 1, (int) $saved->points );
        $this->assertSame( 1, (int) $saved->mistakes );
        $this->assert_grade( $game, (int) $saved->auserid, 1, 1 );
        $stat = $this->record( 'mmogame_aa_stats', 'mmogameid = ? AND auserid = ? AND queryid = ?',
            array( $game['id'], (int) $saved->auserid, $question ) );
        $this->assertSame( 2, (int) $stat->countused );
        $this->assertSame( 1, (int) $stat->countcorrect );
        $this->assertSame( 1, (int) $stat->counterror );
        $this->event( $game, (int) $saved->id, 2, 'correct', 1 );
        $this->assertSame( 2, $this->count_rows( 'mmogame_learning_events', $game ) );
    }

    public function test_split_shortanswer_does_not_change_the_other_station(): void {
        $game = $this->station_fixture( 'snakes', 'split', array( 'White drink' => 'γάλα' ) );
        $keys = $this->admission( $game, 2 );
        $boards = $this->open_station( $game, $keys )['boards'];
        $this->assertCount( 2, $boards );
        $this->assertSame( 0, $boards[0]['seat'] );
        $this->assertSame( 1, $boards[1]['seat'] );
        $this->assertSame( array(), $boards[0]['choices'] );
        $this->expect_error( 'invalid_attempt', $this->command( $game, $keys, 'answer', $boards[0],
            array( 'attemptkey' => $boards[1]['key'], 'response' => 'γάλα' ) ) );
        $result = $this->ok( $this->command( $game, $keys, 'answer', $boards[0], array( 'response' => 'ΓΆΛΑ' ) ) );
        $this->assertSame( array( 1, 0 ), $result['grades'] );
        $this->assertTrue( $result['boards'][0]['answer']['correct'] );
        $this->assertSame( $boards[1], $result['boards'][1] );
        $a = $this->member( $game, $result['boards'][0] );
        $b = $this->member( $game, $result['boards'][1] );
        $this->assertNotSame( (int) $a->roundid, (int) $b->roundid );
        $this->assertSame( 1, (int) $a->points );
        $this->assertSame( 0, (int) $b->points );
        $this->assert_grade( $game, (int) $a->auserid, 1, 1 );
        $this->assertSame( 1, $this->count_rows( 'mmogame_learning_events', $game ) );
    }
}
