<?php
/** Real WordPress front-end registration, shortcode and localization contracts. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once dirname( __DIR__ ) . '/wordgames/WordgameTestCase.php';

final class OLG_FrontendIntegrationTest extends OLG_WordgameTestCase {
    private const DOMAIN = 'octopus-learning-games';

    // Layout-4 ownership is part of the installed asset contract. These paths
    // are intentionally explicit rather than derived from the runtime code
    // being tested.
    private const SCRIPTS = array(
        'mmogame-base' => 'generated/js/mmogame.js',
        'mmogame-ui' => 'generated/js/mmogameui.js',
        'mmogame-split' => 'generated/js/mmogamesplit.js',
        'mmogame-quiz' => 'generated/type/quiz/js/mmogametypequiz.js',
        'mmogame-quiz-alone' => 'generated/type/quiz/js/mmogametypequizalone.js',
        'mmogame-quiz-aduel' => 'generated/type/quiz/js/mmogametypequizaduel.js',
        'mmogame-quiz-split' => 'generated/type/quiz/js/mmogametypequizsplit.js',
        'mmogame-hangman' => 'type/hangman/js/mmogame-hangman.js',
        'mmogame-crossword' => 'type/crossword/js/mmogame-crossword.js',
        'mmogame-quiz-collaboration-language' => 'generated/type/quiz/js/mmogame-quiz-collaboration-language.js',
        'mmogame-quiz-collaboration' => 'type/quiz/js/mmogame-quiz-collaboration.js',
        'mmogame-wordsearch' => 'generated/type/wordsearch/js/mmogame-wordsearch.js',
        'mmogame-syllable' => 'generated/type/syllable/js/mmogame-syllable.js',
        'mmogame-snakes-board' => 'generated/type/snakes/js/board.js',
        'mmogame-snakes' => 'generated/type/snakes/js/mmogame-snakes.js',
        'mmogame-pwn' => 'generated/type/pwn/js/mmogame-pwn.js',
        'mmogame-anagram-shared-language' => 'generated/type/anagram/js/mmogame-anagram-shared-language.js',
        'mmogame-anagram-shared' => 'type/anagram/js/mmogame-anagram-shared.js',
        'mmogame-anagram' => 'type/anagram/js/mmogame-anagram.js',
        'mmogame-bootstrap' => 'js/mmogame-bootstrap.js',
    );

    private const STYLES = array(
        'mmogame-wp' => 'css/mmogame-wp.css',
        'mmogame-hangman' => 'type/hangman/hangman.css',
        'mmogame-crossword' => 'type/crossword/crossword.css',
        'mmogame-quiz-collaboration' => 'type/quiz/quiz-collaboration.css',
        'mmogame-wordsearch' => 'generated/type/wordsearch/board.css',
        'mmogame-syllable' => 'generated/type/syllable/board.css',
        'mmogame-snakes' => 'generated/type/snakes/board.css',
        'mmogame-pwn' => 'generated/type/pwn/board.css',
        'mmogame-anagram-shared' => 'type/anagram/anagram-shared.css',
        'mmogame-anagram' => 'type/anagram/anagram.css',
    );

    private const TRANSLATED_HANDLES = array(
        'mmogame-base', 'mmogame-ui', 'mmogame-split', 'mmogame-quiz',
        'mmogame-quiz-alone', 'mmogame-quiz-aduel', 'mmogame-quiz-split',
    );

    private $previous_scripts;
    private $previous_styles;
    private $previous_post;
    private array $tokens = array();

    public function set_up(): void {
        parent::set_up();
        // Keep real core dependency registration, but start each test with
        // independent queues. Prior shortcode/REST tests may have enqueued OLG.
        $this->previous_scripts = $GLOBALS['wp_scripts'] ?? null;
        $this->previous_styles = $GLOBALS['wp_styles'] ?? null;
        $this->previous_post = $GLOBALS['post'] ?? null;
        $GLOBALS['wp_scripts'] = null;
        $GLOBALS['wp_styles'] = null;
        wp_scripts();
        wp_styles();
        $this->tokens = array();
    }

    public function tear_down(): void {
        try {
            foreach ( $this->tokens as $token ) {
                delete_transient( 'mmogame_session_' . $token );
            }
            // WP_Scripts/WP_Styles may register an init callback on creation.
            // Remove only the new objects' callbacks, then restore old globals.
            if ( $GLOBALS['wp_scripts'] instanceof WP_Scripts ) {
                remove_action( 'init', array( $GLOBALS['wp_scripts'], 'init' ), 0 );
            }
            if ( $GLOBALS['wp_styles'] instanceof WP_Styles ) {
                remove_action( 'init', array( $GLOBALS['wp_styles'], 'init' ), 0 );
            }
            $GLOBALS['wp_scripts'] = $this->previous_scripts;
            $GLOBALS['wp_styles'] = $this->previous_styles;
            $GLOBALS['post'] = $this->previous_post;
            wp_set_current_user( 0 );
        } finally {
            parent::tear_down();
        }
    }

    private function olg_open_singular( string $content ): int {
        $id = self::factory()->post->create( array(
            'post_title' => 'OLG frontend fixture', 'post_status' => 'publish',
            'post_type' => 'post', 'post_content' => $content,
        ) );
        $this->assertIsInt( $id );
        $this->go_to( get_permalink( $id ) );
        $this->assertTrue( is_singular() );
        $this->assertSame( $id, get_queried_object_id() );
        $GLOBALS['post'] = get_post( $id );
        $this->assertInstanceOf( WP_Post::class, $GLOBALS['post'] );
        return $id;
    }

    private function olg_enqueue_current(): void {
        // This is the plugin's real registered wp_enqueue_scripts callback.
        // Do not invoke unrelated active theme callbacks in the CLI harness.
        $this->assertNotFalse( has_action( 'wp_enqueue_scripts', 'mmogame_enqueue_assets_if_needed' ) );
        mmogame_enqueue_assets_if_needed();
    }

    private function olg_assert_not_enqueued(): void {
        foreach ( self::SCRIPTS as $handle => $path ) {
            $this->assertFalse( wp_script_is( $handle, 'enqueued' ), $handle );
        }
        foreach ( self::STYLES as $handle => $path ) {
            $this->assertFalse( wp_style_is( $handle, 'enqueued' ), $handle );
        }
    }

    private function olg_assert_bootstrap_enqueued(): void {
        $this->assertTrue( wp_script_is( 'mmogame-bootstrap', 'enqueued' ) );
        $this->assertTrue( wp_style_is( 'mmogame-wp', 'enqueued' ) );
    }

    private function olg_game_shortcode( array $game, string $tag = 'octopus_learning_games' ): string {
        return '[' . $tag . ' id="' . $game['id'] . '"]';
    }

    private function olg_read_wrappers( string $html ): array {
        $this->assertTrue( class_exists( WP_HTML_Tag_Processor::class ) );
        $parser = new WP_HTML_Tag_Processor( $html );
        $wrappers = array();
        $attributes = array(
            'id', 'data-id', 'data-type', 'data-mode', 'data-kinduser',
            'data-session', 'data-nonce', 'data-plugin-url',
            'data-ajax-url', 'data-hangman-url', 'data-anagram-url',
            'data-anagram-shared-url', 'data-crossword-url', 'data-pwn-url',
            'data-quiz-collaboration-url', 'data-snakes-url', 'data-syllable-url',
            'data-wordsearch-url', 'data-hangman-modes', 'data-crossword-seats',
            'data-pwn-settings', 'data-snakes-settings', 'data-syllable-settings',
            'data-wordsearch-settings',
        );
        while ( $parser->next_tag( array( 'tag_name' => 'DIV', 'class_name' => 'mmogame-wrapper' ) ) ) {
            $data = array();
            foreach ( $attributes as $name ) {
                $data[$name] = $parser->get_attribute( $name );
                $this->assertIsString( $data[$name], 'Missing shortcode attribute ' . $name );
            }
            $this->assertMatchesRegularExpression( '/^mmogame_[0-9]+$/D', $data['id'] );
            $this->assertMatchesRegularExpression( '/^[A-Za-z0-9]{32}$/D', $data['data-session'] );
            $this->tokens[] = $data['data-session'];
            $wrappers[] = $data;
        }
        return $wrappers;
    }

    private function olg_read_one( string $html ): array {
        $wrappers = $this->olg_read_wrappers( $html );
        $this->assertCount( 1, $wrappers );
        return $wrappers[0];
    }

    private function olg_set_options( array $game, array $settings ): void {
        $db = new MmoGame_Database_WordPress();
        $db->update_record( 'mmogame', array(
            'id' => $game['id'], 'modeparams' => wp_json_encode( $settings ),
        ) );
        wp_cache_delete( 'mmogame_shortcode_' . $game['id'], 'mmogame' );
    }

    private function olg_jed_messages( string $file, string $handle, string $locale ): array {
        // Load the installed catalog through the actual WordPress loader, not
        // only json_decode(file_get_contents()). The plugin fallback filter
        // also runs when the requested path does not exist.
        $json = load_script_translations( $file, $handle, self::DOMAIN );
        $this->assertIsString( $json, $handle . ': ' . $file );
        $catalog = json_decode( $json, true, 512, JSON_THROW_ON_ERROR );
        // Path-hashed WordPress catalogs use the standard Jed "messages"
        // domain; the handle-specific catalogs declare the plugin domain.
        $this->assertContains( $catalog['domain'], array( self::DOMAIN, 'messages' ) );
        $messages = $catalog['locale_data']['messages'] ?? $catalog['locale_data'][self::DOMAIN] ?? null;
        $this->assertIsArray( $messages );
        $this->assertSame( $locale, $messages['']['lang'] );
        $this->assertGreaterThan( 1, count( $messages ) );
        return $messages;
    }

    public function test_plain_singular_and_search_results_do_not_enqueue_olg(): void {
        $this->olg_open_singular( 'A page without a game.' );
        $this->olg_enqueue_current();
        $this->olg_assert_not_enqueued();

        // Simulate an archive/search loop whose post contains a game. The
        // singular-only optimization must not start loading every game asset.
        $game = $this->fixture( 'hangman', 'alone', array( 'Pet' => 'CAT' ) );
        $id = self::factory()->post->create( array(
            'post_title' => 'OLG searchable game', 'post_status' => 'publish',
            'post_content' => $this->olg_game_shortcode( $game ),
        ) );
        $this->go_to( home_url( '/?s=OLG' ) );
        $this->assertTrue( is_search() );
        $this->assertFalse( is_singular() );
        $GLOBALS['post'] = get_post( $id );
        $this->olg_enqueue_current();
        $this->olg_assert_not_enqueued();
    }

    public function test_primary_shortcode_in_singular_content_enqueues_olg(): void {
        $game = $this->fixture( 'hangman', 'alone', array( 'Pet' => 'CAT' ) );
        $this->olg_open_singular( 'Welcome. ' . $this->olg_game_shortcode( $game ) );
        $this->olg_enqueue_current();
        $this->olg_assert_bootstrap_enqueued();
        $this->assertTrue( wp_script_is( 'mmogame-hangman', 'enqueued' ) );
    }

    public function test_legacy_shortcode_in_singular_content_enqueues_olg(): void {
        $game = $this->fixture( 'anagram', 'alone', array( 'Pet' => 'CAT' ) );
        $this->olg_open_singular( $this->olg_game_shortcode( $game, 'mmogame' ) );
        $this->olg_enqueue_current();
        $this->olg_assert_bootstrap_enqueued();
        $this->assertTrue( wp_script_is( 'mmogame-anagram', 'enqueued' ) );
    }

    public function test_installed_frontend_assets_match_their_wordpress_registrations(): void {
        mmogame_enqueue_assets();
        $scripts = wp_scripts();
        $styles = wp_styles();
        foreach ( self::SCRIPTS as $handle => $relative ) {
            $this->assertArrayHasKey( $handle, $scripts->registered );
            $this->assertFileExists( MMOGAME_DIR . $relative, $handle );
            $registration = $scripts->registered[$handle];
            $this->assertSame( MMOGAME_URL . $relative, $registration->src, $handle );
            $this->assertSame( (int) filemtime( MMOGAME_DIR . $relative ), (int) $registration->ver );
            $this->assertSame( 1, (int) $scripts->get_data( $handle, 'group' ), 'Footer: ' . $handle );
            $this->assertTrue( wp_script_is( $handle, 'enqueued' ), $handle );
        }
        foreach ( self::STYLES as $handle => $relative ) {
            $this->assertArrayHasKey( $handle, $styles->registered );
            $this->assertFileExists( MMOGAME_DIR . $relative, $handle );
            $registration = $styles->registered[$handle];
            $this->assertSame( MMOGAME_URL . $relative, $registration->src );
            $this->assertSame( (int) filemtime( MMOGAME_DIR . $relative ), (int) $registration->ver );
            $this->assertTrue( wp_style_is( $handle, 'enqueued' ), $handle );
            $this->assertSame( 'mmogame-wp' === $handle ? array() : array( 'mmogame-wp' ), $registration->deps );
        }
        // Check that selected actual client URL prefixes and their shared
        // image files survive layout relocation. This is not a network fetch.
        foreach ( array(
            'shared/assets/avatars/animals/octopus.svg',
            'shared/assets/help.svg',
            'shared/type/quiz/assets/cutred.svg',
            'shared/type/snakes/pix/snakes.jpg',
            'shared/type/snakes/pix/snakes2.jpg',
            'shared/type/snakes/pix/snakes3.jpg',
            'shared/type/snakes/pix/snakes4.jpg',
        ) as $file ) {
            $this->assertFileExists( MMOGAME_DIR . $file, $file );
            $this->assertGreaterThan( 0, filesize( MMOGAME_DIR . $file ) );
        }
        $this->assertStringContainsString( 'shared/assets/avatars/',
            file_get_contents( MMOGAME_DIR . self::SCRIPTS['mmogame-ui'] ) );
        $this->assertStringContainsString( 'shared/assets/help.svg',
            file_get_contents( MMOGAME_DIR . self::SCRIPTS['mmogame-ui'] ) );
        $this->assertStringContainsString( 'shared/type/quiz/assets/cutred.svg',
            file_get_contents( MMOGAME_DIR . self::SCRIPTS['mmogame-quiz-aduel'] ) );
        $snakes = file_get_contents( MMOGAME_DIR . self::SCRIPTS['mmogame-snakes'] );
        $this->assertStringContainsString( 'shared/type/snakes/pix/snakes', $snakes );
        $this->assertStringNotContainsString( 'shared/type/snakes/pix/fidaki', $snakes );
        foreach ( array( '', '2', '3', '4' ) as $suffix ) {
            $this->assertFileDoesNotExist( MMOGAME_DIR . 'shared/type/snakes/pix/fidaki' . $suffix . '.jpg' );
        }
    }

    public function test_core_dependency_resolver_orders_scripts_and_enqueue_is_idempotent(): void {
        mmogame_enqueue_assets();
        $scripts = wp_scripts();
        $styles = wp_styles();
        $script_queue = $scripts->queue;
        $style_queue = $styles->queue;
        mmogame_enqueue_assets();
        $this->assertSame( $script_queue, $scripts->queue );
        $this->assertSame( $style_queue, $styles->queue );
        $this->assertSame( array_values( array_unique( $script_queue ) ), array_values( $script_queue ) );

        // Resolve from only the bootstrap root using the real WP_Dependencies
        // algorithm. Do not manually compute a substitute dependency sort.
        $this->assertTrue( $scripts->all_deps( array( 'mmogame-bootstrap' ) ) );
        $order = array_flip( $scripts->to_do );
        $this->assertArrayHasKey( 'wp-i18n', $order );
        foreach ( self::SCRIPTS as $handle => $relative ) {
            $this->assertArrayHasKey( $handle, $order, 'Not reachable from bootstrap: ' . $handle );
            if ( 'mmogame-bootstrap' !== $handle ) {
                $this->assertLessThan( $order['mmogame-bootstrap'], $order[$handle] );
            }
            foreach ( $scripts->registered[$handle]->deps as $dependency ) {
                $this->assertArrayHasKey( $dependency, $order );
                $this->assertLessThan( $order[$handle], $order[$dependency], $dependency . ' before ' . $handle );
            }
        }
        // Required dependency edges are asserted separately: a valid ordering
        // alone could hide a dependency omitted from the registration.
        foreach ( array(
            'mmogame-base' => array( 'wp-i18n' ),
            'mmogame-ui' => array( 'mmogame-base', 'wp-i18n' ),
            'mmogame-split' => array( 'mmogame-base', 'wp-i18n' ),
            'mmogame-quiz' => array( 'mmogame-ui', 'wp-i18n' ),
            'mmogame-quiz-alone' => array( 'mmogame-quiz', 'wp-i18n' ),
            'mmogame-quiz-aduel' => array( 'mmogame-quiz', 'wp-i18n' ),
            'mmogame-quiz-split' => array( 'mmogame-quiz', 'mmogame-split', 'wp-i18n' ),
            'mmogame-quiz-collaboration' => array( 'mmogame-quiz-collaboration-language' ),
            'mmogame-anagram-shared' => array( 'mmogame-anagram-shared-language' ),
            'mmogame-snakes' => array( 'mmogame-snakes-board' ),
        ) as $handle => $dependencies ) {
            foreach ( $dependencies as $dependency ) {
                $this->assertContains( $dependency, $scripts->registered[$handle]->deps );
            }
        }
        $this->assertTrue( $styles->all_deps( array_keys( self::STYLES ) ) );
        $style_order = array_flip( $styles->to_do );
        foreach ( self::STYLES as $handle => $relative ) {
            $this->assertArrayHasKey( $handle, $style_order );
            if ( 'mmogame-wp' !== $handle ) {
                $this->assertLessThan( $style_order[$handle], $style_order['mmogame-wp'] );
            }
        }
    }

    public function test_wordpress_script_translation_catalogs_and_fallback_use_generated_layout(): void {
        mmogame_enqueue_assets();
        $path = MMOGAME_DIR . 'generated/languages/';
        $scripts = wp_scripts();
        foreach ( array_merge( self::TRANSLATED_HANDLES, array( 'mmogame-bootstrap' ) ) as $handle ) {
            $registration = $scripts->registered[$handle];
            $this->assertContains( 'wp-i18n', $registration->deps );
            $this->assertSame( self::DOMAIN, $registration->textdomain );
            $this->assertIsString( $registration->translations_path );
            $this->assertSame( untrailingslashit( wp_normalize_path( $path ) ),
                untrailingslashit( wp_normalize_path( $registration->translations_path ) ) );
        }
        foreach ( self::TRANSLATED_HANDLES as $handle ) {
            foreach ( array( 'el', 'en_US' ) as $locale ) {
                $file = $path . self::DOMAIN . '-' . $locale . '-' . $handle . '.json';
                $this->assertFileExists( $file );
                $this->olg_jed_messages( $file, $handle, $locale );
                // The six reviewed path-hashed JSON catalogs are rehashed
                // when the JavaScript files move into generated/.
                if ( 'mmogame-base' !== $handle ) {
                    $hashed = $path . self::DOMAIN . '-' . $locale . '-' . md5( self::SCRIPTS[$handle] ) . '.json';
                    $this->assertFileExists( $hashed );
                    $catalog = json_decode( file_get_contents( $hashed ), true, 512, JSON_THROW_ON_ERROR );
                    $this->assertSame( self::SCRIPTS[$handle], $catalog['source'] );
                    $this->olg_jed_messages( $hashed, $handle, $locale );
                }
            }
        }
        $en = $this->olg_jed_messages( $path . self::DOMAIN . '-en_US-mmogame-base.json', 'mmogame-base', 'en_US' );
        $absent = $path . self::DOMAIN . '-not_installed-mmogame-base.json';
        $this->assertFileDoesNotExist( $absent );
        $this->assertSame( $en, $this->olg_jed_messages( $absent, 'mmogame-base', 'en_US' ) );
        $this->assertSame( $absent, apply_filters( 'load_script_translation_file', $absent, 'mmogame-base', 'unrelated-domain' ) );
    }

    public function test_php_gettext_and_javascript_catalogs_agree_in_both_languages(): void {
        $header = get_file_data( MMOGAME_PLUGIN_FILE, array( 'domain_path' => 'Domain Path' ) );
        $this->assertSame( '/generated/languages', $header['domain_path'] );
        foreach ( array( 'el', 'en_US' ) as $locale ) {
            $prefix = MMOGAME_DIR . 'generated/languages/' . self::DOMAIN . '-' . $locale;
            $messages = $this->olg_jed_messages( $prefix . '-mmogame-base.json', 'mmogame-base', $locale );
            $this->assertFileExists( $prefix . '.mo' );
            // An isolated temporary domain lets the real gettext loader read
            // the bundled MO without switching the site locale or altering
            // the real plugin domain for other PHPUnit cases.
            $domain = 'olg-phpunit-catalog-' . strtolower( $locale );
            try {
                $this->assertTrue( load_textdomain( $domain, $prefix . '.mo' ) );
                foreach ( array( 'js_help', 'js_game_over', 'js_code' ) as $key ) {
                    $this->assertArrayHasKey( $key, $messages );
                    $this->assertIsString( $messages[$key][0] );
                    $this->assertNotSame( '', $messages[$key][0] );
                    $this->assertNotSame( $key, $messages[$key][0] );
                    $this->assertSame( $messages[$key][0], translate( $key, $domain ), $locale . ' ' . $key );
                }
            } finally {
                unload_textdomain( $domain );
            }
        }
    }

    public function test_all_eight_game_types_render_unique_wrappers_and_real_rest_urls(): void {
        $types = array( 'anagram', 'crossword', 'hangman', 'pwn', 'quiz', 'snakes', 'syllable', 'wordsearch' );
        $games = array();
        $shortcodes = array();
        foreach ( $types as $type ) {
            $game = $this->fixture( $type, 'alone', array( 'OLG PRIVATE CLUE' => 'SECRETWORD' ) );
            $games[] = $game;
            $shortcodes[] = $this->olg_game_shortcode( $game );
        }
        // Rendering can happen outside the singular post optimization (e.g.
        // a page builder or a template). The shortcode itself must enqueue.
        $this->olg_assert_not_enqueued();
        $html = do_shortcode( implode( "\n", $shortcodes ) );
        $this->olg_assert_bootstrap_enqueued();
        $wrappers = $this->olg_read_wrappers( $html );
        $this->assertCount( count( $types ), $wrappers );
        $this->assertCount( count( $types ), array_unique( array_column( $wrappers, 'id' ) ) );
        $this->assertCount( count( $types ), array_unique( array_column( $wrappers, 'data-session' ) ) );
        $this->assertStringNotContainsString( 'OLG PRIVATE CLUE', $html );
        $this->assertStringNotContainsString( 'SECRETWORD', $html );
        $routes = rest_get_server()->get_routes();
        foreach ( $wrappers as $i => $wrapper ) {
            $this->assertSame( (string) $games[$i]['id'], $wrapper['data-id'] );
            $this->assertSame( $types[$i], $wrapper['data-type'] );
            $this->assertSame( 'alone', $wrapper['data-mode'] );
            $this->assertSame( 'guid', $wrapper['data-kinduser'] );
            $this->assertSame( '1', $wrapper['data-hangman-modes'] );
            $this->assertContains( wp_verify_nonce( $wrapper['data-nonce'], 'wp_rest' ), array( 1, 2 ) );
            $this->assertSame( MMOGAME_URL, $wrapper['data-plugin-url'] );
            foreach ( array( 'ajax', 'hangman', 'anagram', 'anagram-shared', 'crossword',
                'pwn', 'quiz-collaboration', 'snakes', 'syllable', 'wordsearch' ) as $route ) {
                $route_path = 'octopus-learning-games/v1/' . $route;
                $this->assertArrayHasKey( '/' . $route_path, $routes );
                $this->assertSame( rest_url( $route_path ), $wrapper['data-' . $route . '-url'] );
            }
            $launch = get_transient( 'mmogame_session_' . $wrapper['data-session'] );
            $this->assertIsArray( $launch );
            $this->assertSame( $games[$i]['id'], $launch['mmogameid'] );
            $this->assertLessThanOrEqual( time(), $launch['created'] );
            $this->assertTrue( mmogame_validate_game_session( $games[$i]['id'], $wrapper['data-session'] ) );
        }
    }

    public function test_repeated_game_and_legacy_alias_have_independent_launch_credentials(): void {
        $a = $this->fixture( 'hangman', 'alone', array( 'Pet' => 'CAT' ) );
        $b = $this->fixture( 'anagram', 'alone', array( 'Pet' => 'DOG' ) );
        $html = do_shortcode( $this->olg_game_shortcode( $a ) . ' ' .
            $this->olg_game_shortcode( $a, 'mmogame' ) . ' ' . $this->olg_game_shortcode( $b ) );
        $rows = $this->olg_read_wrappers( $html );
        $this->assertCount( 3, $rows );
        $this->assertCount( 3, array_unique( array_column( $rows, 'id' ) ) );
        $this->assertCount( 3, array_unique( array_column( $rows, 'data-session' ) ) );
        $this->assertSame( array( (string) $a['id'], (string) $a['id'], (string) $b['id'] ), array_column( $rows, 'data-id' ) );
        $tokens = array_column( $rows, 'data-session' );
        $this->assertTrue( mmogame_validate_game_session( $a['id'], $tokens[0] ) );
        $this->assertTrue( mmogame_validate_game_session( $a['id'], $tokens[1] ) );
        $this->assertTrue( mmogame_validate_game_session( $b['id'], $tokens[2] ) );
        $this->assertWPError( mmogame_validate_game_session( $b['id'], $tokens[1] ) );
        delete_transient( 'mmogame_session_' . $tokens[0] );
        $this->assertWPError( mmogame_validate_game_session( $a['id'], $tokens[0] ) );
        $this->assertTrue( mmogame_validate_game_session( $a['id'], $tokens[1] ) );
        $this->assertTrue( mmogame_validate_game_session( $b['id'], $tokens[2] ) );
    }

    public function test_validated_mode_settings_are_serialized_for_the_correct_game(): void {
        $cases = array(
            array( 'pwn', 'split', array( 'sum' => 12, 'seats' => 3, 'speed' => 4500 ),
                array( 'sum' => 12, 'seats' => 3, 'speed' => 4500 ) ),
            array( 'snakes', 'split', array( 'board' => 4, 'seats' => 3, 'limit' => 20 ),
                array( 'board' => 4, 'seats' => 3, 'limit' => 20 ) ),
            array( 'syllable', 'cooperative', array( 'words' => 1, 'division' => 2, 'seats' => 3 ),
                array( 'words' => 3, 'division' => 2, 'seats' => 3 ) ),
            array( 'wordsearch', 'cooperative', array( 'words' => 1, 'directions' => 8, 'seats' => 4 ),
                array( 'words' => 4, 'directions' => 8, 'seats' => 4 ) ),
        );
        foreach ( $cases as list( $type, $mode, $settings, $expected ) ) {
            $game = $this->fixture( $type, $mode, array( 'Pet' => 'CAT' ) );
            $this->olg_set_options( $game, $settings );
            $row = $this->olg_read_one( do_shortcode( $this->olg_game_shortcode( $game ) ) );
            $this->assertSame( $mode, $row['data-mode'] );
            foreach ( array( 'pwn', 'snakes', 'syllable', 'wordsearch' ) as $other ) {
                $decoded = json_decode( $row['data-' . $other . '-settings'], true, 512, JSON_THROW_ON_ERROR );
                $this->assertIsArray( $decoded );
                if ( $other === $type ) {
                    foreach ( $expected as $key => $value ) {
                        $this->assertSame( $value, $decoded[$key], $type . ' ' . $key );
                    }
                } else {
                    $this->assertSame( array(), $decoded, 'Another game must not see these settings: ' . $other );
                }
            }
        }
        foreach ( array( 'splitrace' => '6', 'cooperative' => '2' ) as $mode => $seats ) {
            $game = $this->fixture( 'crossword', $mode, array( 'Pet' => 'CAT' ) );
            $this->olg_set_options( $game, array( 'seats' => 6 ) );
            $row = $this->olg_read_one( do_shortcode( $this->olg_game_shortcode( $game ) ) );
            $this->assertSame( $seats, $row['data-crossword-seats'] );
        }
    }

    public function test_missing_game_and_invalid_saved_settings_do_not_render_launch_wrappers(): void {
        $missing = do_shortcode( '[octopus_learning_games id="0"]' );
        $this->assertSame( esc_html__( 'Game not found.', self::DOMAIN ), $missing );
        $this->assertSame( array(), $this->olg_read_wrappers( $missing ) );
        foreach ( array(
            array( 'pwn', array( 'sum' => 999 ), 'Invalid PWN settings.' ),
            array( 'snakes', array( 'board' => 999 ), 'Invalid Snakes settings.' ),
            array( 'syllable', array( 'division' => 9 ), 'Invalid Syllable settings.' ),
            array( 'wordsearch', array( 'directions' => 5 ), 'Invalid WordSearch settings.' ),
        ) as list( $type, $options, $message ) ) {
            $game = $this->fixture( $type, 'alone', array( 'Pet' => 'CAT' ) );
            $this->olg_set_options( $game, $options );
            $html = do_shortcode( $this->olg_game_shortcode( $game ) );
            $this->assertSame( esc_html__( $message, self::DOMAIN ), $html );
            $this->assertSame( array(), $this->olg_read_wrappers( $html ) );
            $this->assertStringNotContainsString( 'data-session=', $html );
        }
    }

    public function test_shortcode_label_is_escaped_and_rest_nonce_belongs_to_current_user(): void {
        $game = $this->fixture( 'quiz', 'alone', array( 'Pet' => 'CAT' ) );
        $anonymous = $this->olg_read_one( do_shortcode( $this->olg_game_shortcode( $game ) ) );
        $user = self::factory()->user->create( array( 'role' => 'subscriber' ) );
        wp_set_current_user( $user );
        $label = 'Εκκίνηση & "δοκιμή" <img src=x onerror=alert(1)> <script>bad()</script>';
        $html = mmogame_shortcode( array( 'id' => $game['id'], 'label' => $label ), null, 'octopus_learning_games' );
        $this->assertStringContainsString( '>' . esc_html( sanitize_text_field( $label ) ) . '</button>', $html );
        $this->assertStringNotContainsString( '<img', $html );
        $this->assertStringNotContainsString( '<script', $html );
        $parser = new WP_HTML_Tag_Processor( $html );
        $this->assertTrue( $parser->next_tag( array( 'tag_name' => 'BUTTON', 'class_name' => 'mmogame-launch' ) ) );
        $this->assertNull( $parser->get_attribute( 'onerror' ) );
        $this->assertSame( 'button', $parser->get_attribute( 'type' ) );
        $logged_in = $this->olg_read_one( $html );
        $this->assertNotSame( $anonymous['data-nonce'], $logged_in['data-nonce'] );
        $this->assertFalse( wp_verify_nonce( $anonymous['data-nonce'], 'wp_rest' ) );
        $this->assertContains( wp_verify_nonce( $logged_in['data-nonce'], 'wp_rest' ), array( 1, 2 ) );
        wp_set_current_user( 0 );
        $this->assertFalse( wp_verify_nonce( $logged_in['data-nonce'], 'wp_rest' ) );
    }
}
