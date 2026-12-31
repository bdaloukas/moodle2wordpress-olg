<?php
/** Fixtures for real services that commit their own SQL transactions. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once dirname( __DIR__ ) . '/wordgames/WordgameTestCase.php';

abstract class OLG_StationTestCase extends OLG_WordgameTestCase {
    private array $fixtures = array();
    private array $devices = array();
    private array $tokens = array();

    public function set_up(): void {
        parent::set_up();
        $this->fixtures = $this->devices = $this->tokens = array();
        // Exercise the real opt-in event writer without persisting an option.
        add_filter( 'pre_option_mmogame_learning_events_enabled', '__return_true' );
    }

    protected function insert_fixture( string $table, array $fields ): int {
        $id = parent::insert_fixture( $table, $fields );
        $this->fixtures[$table][] = $id;
        return $id;
    }

    protected function launch( array $game ): string {
        $token = parent::launch( $game );
        $this->tokens[] = $token;
        return $token;
    }

    protected function device_guid(): string {
        $guid = bin2hex( random_bytes( 16 ) );
        $this->devices[] = $guid;
        return $guid;
    }

    protected function start_args( string $token, ?string $guid = null, int $seat = 0 ): array {
        $guid = $guid ?? $this->device_guid();
        $this->devices[] = $guid;
        return parent::start_args( $token, $guid, $seat );
    }

    protected function station_fixture( string $type, string $mode, array $words, array $settings = array() ): array {
        $game = $this->fixture( $type, $mode, $words );
        global $wpdb;
        $fields = array( 'modeparams' => wp_json_encode( (object) $settings ), 'specificfeedback' => 1 );
        if ( 'pwn' === $type ) {
            $fields['qbank'] = '';
            $fields['qbankparams'] = '';
        }
        $this->assertNotFalse( $wpdb->update( $wpdb->prefix . 'mmogame', $fields, array( 'id' => $game['id'] ) ) );
        wp_cache_delete( 'mmogame_shortcode_' . $game['id'], 'mmogame' );
        return $game;
    }

    protected function admission( array $game, int $count = 1 ): array {
        $args = array( 'action' => 'admit', 'session' => $this->launch( $game ),
            'guid' => $this->device_guid(), 'count' => $count );
        $out = $this->ok( $this->data( $this->request( $game, $args ) ) );
        $this->assertSame( $game['mode'], $out['mode'] );
        $this->assertCount( $count, $out['sessionkeys'] );
        $this->assertCount( $count, array_unique( $out['sessionkeys'] ) );
        foreach ( $out['sessionkeys'] as $key ) {
            $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $key );
        }
        return $out['sessionkeys'];
    }

    protected function command( array $game, array $keys, string $action, array $board = array(), array $extra = array() ): array {
        $args = array( 'action' => $action, 'sessionkeys' => $keys, 'seat' => $board['seat'] ?? 0 );
        if ( isset( $board['key'], $board['revision'] ) ) {
            $args['attemptkey'] = $board['key'];
            $args['revision'] = $board['revision'];
        }
        return $this->data( $this->request( $game, array_merge( $args, $extra ) ) );
    }

    protected function open_station( array $game, array $keys ): array {
        $out = $this->ok( $this->command( $game, $keys, 'open' ) );
        $this->assertSame( 1, $out['state'] );
        $this->assertSame( 1, $out['period'] );
        $this->assertSame( $game['mode'], $out['mode'] );
        $this->assertSame( '', $out['feedback'] );
        return $out;
    }

    protected function member( array $game, array $board ): stdClass {
        $key = $board['key'] ?? $board['attemptkey'];
        $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $key );
        return $this->record( 'mmogame_' . $game['type'] . '_members', 'mmogameid = ? AND attemptkey = ?', array( $game['id'], $key ) );
    }

    protected function event( array $game, int $memberid, int $revision, string $outcome, ?int $correct ): stdClass {
        $event = $this->record( 'mmogame_learning_events', 'mmogameid = ? AND memberid = ? AND revision = ?',
            array( $game['id'], $memberid, $revision ) );
        $this->assertSame( $game['type'], $event->source_type );
        $this->assertSame( $game['mode'], $event->mode );
        $this->assertSame( $outcome, $event->outcome );
        $this->assertSame( $correct, null === $event->iscorrect ? null : (int) $event->iscorrect );
        return $event;
    }

    /**
     * The runtime deliberately uses START TRANSACTION / COMMIT. Such calls
     * can end the outer WP_UnitTestCase transaction. Clean only our own IDs
     * in the disposable test DB, even when an assertion fails. Do not mask
     * production SQL statements or depend on an outer rollback.
     */
    public function tear_down(): void {
        remove_filter( 'pre_option_mmogame_learning_events_enabled', '__return_true' );
        global $wpdb;
        try {
            if ( 'olg_phpunit' !== DB_NAME || 'olg_phpunit' !== DB_USER || 'olgtest_' !== $wpdb->prefix ||
                'olg_phpunit' !== $wpdb->get_var( 'SELECT DATABASE()' ) ||
                'olg_phpunit' !== explode( '@', (string) $wpdb->get_var( 'SELECT CURRENT_USER()' ), 2 )[0] ) {
                throw new RuntimeException( 'Refusing fixture cleanup outside the OLG disposable database.' );
            }
            if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
                throw new RuntimeException( 'Could not begin fixture cleanup.' );
            }
            try {
                foreach ( $this->fixtures['mmogame'] ?? array() as $id ) {
                    foreach ( array_merge( MmoGame_Wordgame_Store::PERIOD_TABLES, array( '_aa_users' ) ) as $suffix ) {
                        $this->delete_rows( 'mmogame' . $suffix, array( 'mmogameid' => $id ) );
                    }
                    $this->delete_rows( 'mmogame', array( 'id' => $id ) );
                    wp_cache_delete( 'mmogame_shortcode_' . $id, 'mmogame' );
                }
                // Remaining explicitly inserted fixture rows (including partially created fixtures).
                foreach ( array_reverse( $this->fixtures, true ) as $table => $ids ) {
                    foreach ( $ids as $id ) {
                        $this->delete_rows( $table, array( 'id' => $id ) );
                    }
                }
                foreach ( array_unique( $this->devices ) as $guid ) {
                    $this->delete_rows( 'mmogame_aa_users_guid', array( 'guid' => $guid ) );
                }
                foreach ( array_unique( $this->tokens ) as $token ) {
                    delete_transient( 'mmogame_session_' . $token );
                }
                if ( false === $wpdb->query( 'COMMIT' ) ) {
                    throw new RuntimeException( 'Could not commit fixture cleanup.' );
                }
            } catch ( Throwable $e ) {
                $wpdb->query( 'ROLLBACK' );
                throw $e;
            }
        } finally {
            parent::tear_down();
        }
    }

    private function delete_rows( string $table, array $where ): void {
        global $wpdb;
        if ( false === $wpdb->delete( $wpdb->prefix . $table, $where ) ) {
            throw new RuntimeException( 'Fixture cleanup failed: ' . $table );
        }
    }
}
