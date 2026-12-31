<?php
/** Disposable native fixtures for scoped history erasure. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once dirname( __DIR__ ) . '/reports/ReportTestCase.php';

abstract class OLG_ErasureTestCase extends OLG_ReportTestCase {
    protected function rows_for( string $table, array $game, ?int $user = null ): array {
        $filter = 'mmogameid = ?';
        $args = array( $game['id'] );
        if ( null !== $user ) {
            $filter .= ' AND ' . ( 'mmogame_aa_users' === $table ? 'id' : 'auserid' ) . ' = ?';
            $args[] = $user;
        }
        return array_values( ( new MmoGame_Database_WordPress() )->get_records_select( $table, $filter, $args, 'id' ) );
    }

    protected function erase_game_data( array $game, ?int $user ): void {
        // The bootstrap and inherited cleanup both enforce the disposable DB.
        global $wpdb;
        $this->assertSame( 'olg_phpunit', DB_NAME );
        $this->assertSame( 'olg_phpunit', DB_USER );
        $this->assertSame( 'olgtest_', $wpdb->prefix );
        $this->assertSame( 'olg_phpunit', $wpdb->get_var( 'SELECT DATABASE()' ) );
        $this->assertSame( 'olg_phpunit', explode( '@', (string) $wpdb->get_var( 'SELECT CURRENT_USER()' ), 2 )[0] );
        MmoGame::delete_auser( new MmoGame_Database_WordPress(), $this->report_game( $game ), $user );
    }

    protected function snapshot_user( array $game, int $user, array $extra ): array {
        $snap = array();
        foreach ( array_merge( array( 'mmogame_aa_users', 'mmogame_aa_grades', 'mmogame_aa_stats',
            'mmogame_learning_events' ), $extra ) as $table ) {
            $snap[$table] = $this->rows_for( $table, $game, $user );
        }
        $this->assertCount( 1, $snap['mmogame_aa_users'] );
        return $snap;
    }

    /** Exercise the central entrypoint, and verify an unaffected actor byte-for-byte at the DB boundary. */
    protected function erase_one_and_preserve_other( array $game, int $removed, int $retained, array $extra ): void {
        $before = $this->snapshot_user( $game, $retained, $extra );
        $target = $this->snapshot_user( $game, $removed, $extra );
        $this->assertNotSame( $removed, $retained );
        $this->assertNotEmpty( $target['mmogame_aa_grades'] );
        foreach ( $extra as $table ) {
            $this->assertNotEmpty( $target[$table], $table );
            $this->assertNotEmpty( $before[$table], $table );
        }
        $actor = $target['mmogame_aa_users'][0];
        $this->erase_game_data( $game, $removed );
        foreach ( $target as $table => $_rows ) {
            $this->assertSame( array(), $this->rows_for( $table, $game, $removed ), $table );
        }
        $this->assertEquals( $before, $this->snapshot_user( $game, $retained, $extra ) );
        $store = new MmoGame_Wordgame_Store();
        $this->assertNull( $store->player_seat( $game['id'], $actor->sessionkey, (int) $actor->splitnum ) );
        $other = $before['mmogame_aa_users'][0];
        $this->assertSame( $retained, (int) $store->player_seat( $game['id'], $other->sessionkey, (int) $other->splitnum )->id );
    }

    protected function new_period( array $game, int $old ): void {
        $id = $game['id'];
        $this->assertSame( array( 'ok' => true, 'period' => $old ), $this->reports->change( $id, $old, '0' ) );
        $this->assertSame( array( 'ok' => true, 'period' => $old + 1 ), $this->reports->change( $id, $old, 'new' ) );
        $this->assertSame( array( 'ok' => true, 'period' => $old + 1 ), $this->reports->change( $id, $old + 1, '1' ) );
    }

    protected function play_crossword( array $game, array $player ): array {
        $word = $player['grid'][0];
        $out = $this->ok( $this->action( $game, $player, 'submit', $player, array(
            'word' => $word['id'], 'answer' => $game['words'][$word['clue']],
        ) ) );
        $this->assertSame( 'correct', $out['result'] );
        return $out;
    }

    protected function tile_order( array $letters, string $word ): array {
        $order = array();
        foreach ( preg_split( '//u', $word, -1, PREG_SPLIT_NO_EMPTY ) as $letter ) {
            $index = array_search( $letter, $letters, true );
            $this->assertNotFalse( $index );
            unset( $letters[$index] );
            $order[] = $index;
        }
        $this->assertSame( array(), $letters );
        return $order;
    }

    protected function scrubbed_round( array $game, int $roundid, string $table, bool $negative_device = false ): void {
        $round = $this->record( $table, 'mmogameid = ? AND id = ?', array( $game['id'], $roundid ) );
        $this->assertSame( 1, (int) $round->retired );
        $this->assertSame( '{}', $round->layout );
        $this->assertSame( $negative_device ? -$roundid : 0, (int) $round->device );
    }
}
