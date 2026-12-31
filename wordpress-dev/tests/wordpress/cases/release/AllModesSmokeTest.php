<?php
/** Release smoke coverage for every non-Quiz type/mode, through actual WP REST dispatch. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once dirname( __DIR__ ) . '/stations/StationTestCase.php';

final class OLG_AllModesSmokeTest extends OLG_StationTestCase {
    public static function non_quiz_modes(): array {
        $matrix = json_decode( file_get_contents( __DIR__ . '/mode-matrix.json' ), true, 512, JSON_THROW_ON_ERROR );
        $cases = array();
        foreach ( $matrix as $type => $modes ) {
            if ( 'quiz' === $type ) {
                continue; // Covered by the dedicated legacy and collaboration Quiz suites.
            }
            foreach ( $modes as $mode ) {
                $cases[$type . '/' . $mode] = array( $type, $mode );
            }
        }
        return $cases;
    }

    private function shared_anagram( string $type, string $mode ): bool {
        return 'anagram' === $type && ! in_array( $mode, array( 'alone', 'aduel', 'split' ), true );
    }

    protected function request( array $game, array $args, ?string $nonce = null ): WP_REST_Response {
        if ( $this->shared_anagram( $game['type'], $game['mode'] ) ) {
            $game['type'] = 'anagram-shared'; // Only the route name changes.
        }
        return parent::request( $game, $args, $nonce );
    }

    private function seats( string $mode ): int {
        if ( 'splitteamrace' === $mode ) {
            return 4;
        }
        return in_array( $mode, array( 'alone', 'aduel', 'classchallenge', 'marathon', 'puzzle', 'sprint', 'step' ), true ) ? 1 : 2;
    }

    private function smoke_fixture( string $type, string $mode, int $count ): array {
        $words = array( 'Pet' => 'CAT', 'Barks' => 'DOG', 'Flies' => 'BIRD', 'Swims' => 'FISH' );
        $settings = array();
        switch ( $type ) {
            case 'crossword':
                $words = array( 'Pet' => 'CAT', 'Faucet' => 'TAP' );
                $settings = array( 'words' => 2 );
                break;
            case 'pwn':
                $words = array();
                $settings = array( 'sum' => 20, 'seats' => $count );
                break;
            case 'snakes':
                $settings = array( 'board' => 0, 'cols' => 6, 'rows' => 6, 'links' => '', 'seats' => $count );
                break;
            case 'syllable':
                $words = array( 'Vegetable' => 'ΠΑ-ΤΑ-ΤΑ', 'Drink' => 'ΝΕ-ΡΟ', 'Dairy' => 'ΓΑ-ΛΑ', 'Sweet' => 'ΜΕ-ΛΙ' );
                $settings = array( 'words' => 4, 'division' => 2, 'seats' => $count );
                break;
            case 'wordsearch':
                $words = array( 'Vegetable' => 'ΠΑΤΑΤΑ', 'Drink' => 'ΝΕΡΟ', 'Dairy' => 'ΓΑΛΑ', 'Sweet' => 'ΜΕΛΙ' );
                $settings = array( 'words' => 4, 'directions' => 3, 'seats' => $count );
                break;
            case 'anagram':
                if ( $this->shared_anagram( $type, $mode ) ) {
                    $words = array( 'White drink' => 'ΓΑΛΑ' );
                }
                break;
        }
        return $this->station_fixture( $type, $mode, $words, $settings );
    }

    /** Compare persisted gameplay identities, not transient presentation fields. */
    private function projection( array $game, array $data, int $count ): array {
        if ( $this->shared_anagram( $game['type'], $game['mode'] ) ) {
            $board = $data['board'];
            $this->assertIsArray( $board );
            $this->assertSame( 1, $board['number'] );
            $this->assertSame( 0, $board['revision'] );
            $this->assertSame( '', $board['solution'] );
            $this->assertFalse( $board['closed'] );
            $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $board['key'] );
            $keys = array_column( $board['players'], 'key' );
            $this->assertCount( $count, $keys );
            $this->assertCount( $count, array_unique( $keys ) );
            foreach ( $keys as $key ) {
                $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $key );
                $this->record( 'mmogame_anagram_shared_seats', 'mmogameid = ? AND attemptkey = ?', array( $game['id'], $key ) );
            }
            return array( $board['key'], $board['revision'], $keys );
        }
        $boards = array();
        if ( 'pwn' === $game['type'] ) {
            $this->assertCount( 'split' === $game['mode'] ? $count : 1, $data['tables'] );
            foreach ( $data['tables'] as $table ) {
                $boards = array_merge( $boards, $table['users'] );
            }
        } else {
            $boards = $data['boards'];
        }
        $this->assertCount( $count, $boards );
        $keys = array();
        foreach ( $boards as $board ) {
            $this->assertSame( 0, $board['revision'] );
            $this->assertArrayNotHasKey( $board['seat'], $keys );
            $this->member( $game, $board );
            $keys[$board['seat']] = $board['key'];
        }
        ksort( $keys );
        $this->assertSame( range( 0, $count - 1 ), array_keys( $keys ) );
        $this->assertCount( $count, array_unique( $keys ) );
        return $keys;
    }

    private function counts( array $game ): array {
        $type = $game['type'];
        $tables = array( 'mmogame_aa_users', 'mmogame_aa_grades', 'mmogame_learning_events' );
        if ( $this->shared_anagram( $type, $game['mode'] ) ) {
            $tables = array_merge( $tables, array( 'mmogame_anagram_shared_words', 'mmogame_anagram_shared_seats' ) );
        } elseif ( 'hangman' === $type || 'anagram' === $type ) {
            $tables[] = 'mmogame_' . $type . '_attempts';
            $tables[] = 'mmogame_' . $type . ( 'hangman' === $type ? '_series' : '_rounds' );
        } else {
            $tables[] = 'mmogame_' . $type . '_rounds';
            $tables[] = 'mmogame_' . $type . '_members';
        }
        $result = array();
        foreach ( $tables as $table ) {
            $result[$table] = $this->count_rows( $table, $game );
        }
        return $result;
    }

    private function set_enabled( array $game, int $enabled ): void {
        global $wpdb;
        $this->assertSame( 1, $wpdb->update( $wpdb->prefix . 'mmogame', array( 'enabled' => $enabled ), array( 'id' => $game['id'] ) ) );
        wp_cache_delete( 'mmogame_shortcode_' . $game['id'], 'mmogame' );
    }

    private function expire( array $game, string $key ): void {
        global $wpdb;
        $this->assertSame( 1, $wpdb->update( $wpdb->prefix . 'mmogame_aa_users',
            array( 'sessionexpires' => time() - 60 ), array( 'mmogameid' => $game['id'], 'sessionkey' => $key ) ) );
    }

    /** @dataProvider non_quiz_modes */
    public function test_launch_reconnect_and_guards( string $type, string $mode ): void {
        $count = $this->seats( $mode );
        $game = $this->smoke_fixture( $type, $mode, $count );
        $batch = $this->shared_anagram( $type, $mode ) || in_array( $type, array( 'pwn', 'snakes', 'syllable', 'wordsearch' ), true );
        $invalid = array( 'action' => $batch ? 'admit' : 'start', 'session' => str_repeat( 'X', 32 ),
            'guid' => $this->device_guid() );
        $invalid += $batch ? array( 'count' => $count ) : array( 'seat' => 0 );
        $this->expect_error( 'invalid_session', $this->data( $this->request( $game, $invalid ) ) );
        $this->assertSame( 0, $this->count_rows( 'mmogame_aa_users', $game ) );

        if ( $batch ) {
            $keys = $this->admission( $game, $count );
            $open = $this->open_station( $game, $keys );
            $identity = $this->projection( $game, $open, $count );
            $before = $this->counts( $game );
            $this->assertSame( $count, $before['mmogame_aa_users'] );
            $sync = $this->ok( $this->command( $game, $keys, 'sync' ) );
            $this->assertSame( 1, $sync['period'] );
            $this->assertSame( 1, $sync['state'] );
            $this->assertSame( $mode, $sync['mode'] );
            $this->assertSame( $identity, $this->projection( $game, $sync, $count ) );
            $this->expect_error( 'invalid_session', $this->command( $game, array_fill( 0, $count, str_repeat( '0', 64 ) ), 'sync' ) );
            // Refuse a disabled game even with valid, unexpired credentials.
            $this->set_enabled( $game, 0 );
            $this->expect_error( 'game_unavailable', $this->command( $game, $keys, 'sync' ) );
            $this->set_enabled( $game, 1 );
            $this->expire( $game, $keys[0] );
            $this->expect_error( 'invalid_session', $this->command( $game, $keys, 'sync' ) );
        } else {
            $guid = $this->device_guid();
            $players = array();
            $attempts = array();
            for ( $seat = 0; $seat < $count; ++$seat ) {
                $player = $this->start( $game, $guid, $seat );
                if ( 'hangman' === $type && 'step' === $mode ) {
                    $this->assertSame( 'waiting', $player['stepstate'] );
                    $teacher = new MmoGame_Hangman_Service( new MmoGame_Hangman_Store() );
                    $this->assertSame( array( 'ok' => true ), $teacher->teacher( $game['id'], 1, 0, 'start' ) );
                    $state = $this->ok( $this->action( $game, $player, 'current' ) );
                    $this->assertSame( 'guessing', $state['stepstate'] );
                } else {
                    $state = $player;
                }
                $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $state['attemptkey'] ?? '' );
                if ( 'crossword' === $type ) {
                    $this->record( 'mmogame_crossword_members', 'mmogameid = ? AND attemptkey = ?', array( $game['id'], $state['attemptkey'] ) );
                } else {
                    $this->attempt( $game, $state );
                }
                $players[] = $player;
                $attempts[] = $state;
            }
            $this->assertCount( $count, array_unique( array_column( $players, 'sessionkey' ) ) );
            $this->assertCount( $count, array_unique( array_column( $attempts, 'attemptkey' ) ) );
            $before = $this->counts( $game );
            $this->assertSame( $count, $before['mmogame_aa_users'] );
            foreach ( $players as $i => $player ) {
                $current = $this->ok( $this->action( $game, $player, 'current' ) );
                $this->assertSame( $attempts[$i]['attemptkey'], $current['attemptkey'] );
                $this->assertSame( $mode, $current['mode'] );
                $this->assertSame( 1, $current['round'] );
                $this->assertSame( $i, $current['seat'] );
                if ( isset( $attempts[$i]['revision'] ) ) {
                    $this->assertSame( $attempts[$i]['revision'], $current['revision'] );
                }
            }
            $foreign = array( 'sessionkey' => str_repeat( '0', 64 ), 'seat' => 0 );
            $this->expect_error( 'invalid_session', $this->action( $game, $foreign, 'current' ) );
            $this->set_enabled( $game, 0 );
            $this->expect_error( 'game_unavailable', $this->action( $game, $players[0], 'current' ) );
            $this->set_enabled( $game, 1 );
            $this->expire( $game, $players[0]['sessionkey'] );
            $this->expect_error( 'invalid_session', $this->action( $game, $players[0], 'current' ) );
        }
        $this->assertSame( 0, $before['mmogame_learning_events'] );
        $this->assertSame( $before, $this->counts( $game ), 'Read/rejected requests must not create extra gameplay rows.' );
    }
}
