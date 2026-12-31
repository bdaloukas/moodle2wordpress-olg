<?php
/** PWN server-owned board, revision and voting persistence. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once __DIR__ . '/StationTestCase.php';

final class OLG_PwnRestTest extends OLG_StationTestCase {
    public function test_alone_drop_and_replay_cannot_add_a_second_tile(): void {
        $game = $this->station_fixture( 'pwn', 'alone', array(), array( 'sum' => 20 ) );
        $keys = $this->admission( $game );
        $open = $this->open_station( $game, $keys );
        $this->assertCount( 1, $open['tables'] );
        $table = $open['tables'][0];
        $user = $table['users'][0];
        $this->assertSame( 0, $table['turn'] );
        $this->assertSame( array_fill( 0, 9, array() ), $table['wells'][0]['cols'] );
        $this->assertArrayNotHasKey( 'seed', $table );
        $this->assertArrayNotHasKey( 'queue', $table );
        $number = $table['tasks'][0]['number'];
        $this->assertGreaterThanOrEqual( 1, $number );
        $this->assertLessThanOrEqual( 9, $number );
        $this->expect_error( 'invalid_parameter', $this->command( $game, $keys, 'drop', $user, array( 'column' => 0 ) ) );
        $this->expect_error( 'invalid_session', $this->command( $game, array( str_repeat( '0', 64 ) ), 'sync' ) );
        $placed = $this->ok( $this->command( $game, $keys, 'drop', $user, array( 'column' => 1 ) ) );
        $this->assertSame( 'placed', $placed['feedback'] );
        $next = $placed['tables'][0];
        $this->assertSame( 1, $next['turn'] );
        $this->assertSame( array( $number ), $next['wells'][0]['cols'][0] );
        $this->assertSame( 1, $next['users'][0]['revision'] );
        $member = $this->member( $game, $next['users'][0] );
        $this->assertSame( 1, (int) $member->steps );
        $this->assertSame( 0, (int) $member->points );
        $this->assert_grade( $game, (int) $member->auserid, 0, 0 );
        $event = $this->event( $game, (int) $member->id, 0, 'resolved', null );
        $this->assertNull( $event->queryid );
        $this->assertSame( 1, (int) $event->choiceindex );
        $replay = $this->ok( $this->command( $game, $keys, 'drop', $user, array( 'column' => 1 ) ) );
        $this->assertSame( 'stale', $replay['feedback'] );
        $this->assertSame( $next, $replay['tables'][0] );
        $this->assertEquals( $member, $this->member( $game, $next['users'][0] ) );
        $round = $this->record( 'mmogame_pwn_rounds', 'id = ?', array( (int) $member->roundid ) );
        $state = json_decode( $round->layout, true, 512, JSON_THROW_ON_ERROR );
        $this->assertSame( 1, $state['turn'] );
        $this->assertSame( array( $number ), $state['wells'][0]['cols'][0] );
        $this->assertSame( 1, $this->count_rows( 'mmogame_learning_events', $game ) );
    }

    public function test_majority_waits_for_both_votes_and_rejects_mixed_devices(): void {
        $game = $this->station_fixture( 'pwn', 'majority', array(), array( 'sum' => 20, 'seats' => 2 ) );
        $keys = $this->admission( $game, 2 );
        $other = $this->admission( $game, 2 );
        $this->expect_error( 'invalid_session', $this->command( $game, array( $keys[0], $other[1] ), 'open' ) );
        $this->assertSame( 0, $this->count_rows( 'mmogame_pwn_rounds', $game ) );
        $table = $this->open_station( $game, $keys )['tables'][0];
        $this->assertCount( 2, $table['users'] );
        $users = $table['users'];
        $number = $table['tasks'][0]['number'];
        $vote = $this->ok( $this->command( $game, $keys, 'drop', $users[0], array( 'column' => 3 ) ) );
        $this->assertSame( 'waiting', $vote['feedback'] );
        $waiting = $vote['tables'][0];
        $this->assertSame( 0, $waiting['turn'] );
        $this->assertSame( array(), $waiting['wells'][0]['cols'][2] );
        $this->assertTrue( $waiting['tasks'][0]['locked'] );
        $this->assertSame( 1, $waiting['users'][0]['revision'] );
        $this->assertSame( 0, $waiting['users'][1]['revision'] );
        $replay = $this->ok( $this->command( $game, $keys, 'drop', $users[0], array( 'column' => 3 ) ) );
        $this->assertSame( 'stale', $replay['feedback'] );
        $this->assertSame( $waiting, $replay['tables'][0] );
        $resolved = $this->ok( $this->command( $game, $keys, 'drop', $users[1], array( 'column' => 3 ) ) );
        $this->assertSame( 'placed', $resolved['feedback'] );
        $done = $resolved['tables'][0];
        $this->assertSame( 1, $done['turn'] );
        $this->assertSame( array( $number ), $done['wells'][0]['cols'][2] );
        $this->assertSame( 2, $done['users'][0]['revision'] );
        $this->assertSame( 1, $done['users'][1]['revision'] );
        $a = $this->member( $game, $done['users'][0] );
        $b = $this->member( $game, $done['users'][1] );
        $this->assertSame( (int) $a->roundid, (int) $b->roundid );
        $this->assertNotSame( (int) $a->auserid, (int) $b->auserid );
        $this->assert_grade( $game, (int) $a->auserid, 0, 0 );
        $this->assert_grade( $game, (int) $b->auserid, 0, 0 );
        $this->assertSame( 'shared', $this->event( $game, (int) $a->id, 0, 'waiting', null )->scopekind );
        $this->assertSame( 'shared', $this->event( $game, (int) $b->id, 0, 'resolved', null )->scopekind );
        $this->assertSame( 2, $this->count_rows( 'mmogame_learning_events', $game ) );
    }
}
