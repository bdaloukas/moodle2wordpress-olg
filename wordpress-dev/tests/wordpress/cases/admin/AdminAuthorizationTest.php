<?php
/** Native admin callback authorization and nonce regression tests. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once dirname( __DIR__ ) . '/wordgames/WordgameTestCase.php';
// The CLI test bootstrap is not wp-admin. Load the same native admin files
// that the installed plugin loads in is_admin(), before PHPUnit runs tests.
require_once MMOGAME_DIR . 'admin/class-mmogame-admin-question-bank.php';
require_once MMOGAME_DIR . 'admin/class-mmogame-gift-importer.php';
require_once MMOGAME_DIR . 'admin/class-mmogame-gift-exporter.php';
require_once MMOGAME_DIR . 'type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-admin.php';

final class OLG_AdminRequestDenied extends RuntimeException {}
final class OLG_AdminRequestRedirect extends RuntimeException {}

final class OLG_AdminAuthorizationTest extends OLG_WordgameTestCase {
    private const ADMIN_POST = array(
        'mmogame_save_main', 'mmogame_disable_main', 'mmogame_delete_main',
        'mmogame_update_status', 'mmogame_update_numgame', 'mmogame_hangman_step',
        'mmogame_save_category', 'mmogame_delete_category',
        'mmogame_save_question', 'mmogame_delete_question',
        'mmogame_export_grades', 'mmogame_export_research',
        'mmogame_set_learning_events', 'mmogame_collaboration_command', 'mmogame_install_demo_data',
    );

    public function tear_down(): void {
        wp_set_current_user( 0 );
        parent::tear_down();
    }

    private function login_as( string $role ): void {
        $id = 'anonymous' === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) );
        wp_set_current_user( $id );
        $this->assertSame( 'administrator' === $role, current_user_can( 'manage_options' ), $role );
    }

    private function scope(): array {
        $fixture = $this->fixture( 'hangman', 'step', array( 'A confidential test clue' => 'ALPHA' ) );
        $q = (int) reset( $fixture['questions'] );
        $question = $this->record( 'mmogame_qb_questions', 'id = ?', array( $q ) );
        return array(
            'id' => (string) $fixture['id'],
            'category_id' => (string) $question->questioncategoryid,
            'question_id' => (string) $q,
            'question_modified' => (string) $question->timemodified,
        );
    }

    /** Snapshot actual rows, not just counts: rejected requests may not rewrite them.
     * Table names come only from the verified disposable database. Sort serialized
     * rows so differences in physical row order do not affect comparisons.
     */
    private function snapshot(): array {
        global $wpdb;
        $tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s',
            $wpdb->esc_like( $wpdb->prefix . 'mmogame' ) . '%' ) );
        $this->assertNotEmpty( $tables );
        $out = array();
        foreach ( $tables as $table ) {
            $this->assertMatchesRegularExpression( '/^olgtest_mmogame(?:_[a-zA-Z0-9_]+)?$/D', $table );
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $table ), ARRAY_A );
            $this->assertSame( '', $wpdb->last_error );
            $this->assertIsArray( $rows );
            $serialized = array_map( 'serialize', $rows );
            sort( $serialized, SORT_STRING );
            $out[$table] = hash( 'sha256', serialize( $serialized ) );
        }
        ksort( $out );
        $out['recording_option'] = get_option( 'mmogame_learning_events_enabled', null );
        return $out;
    }

    private function admin_post( string $action ): callable {
        global $wp_filter;
        $hook = 'admin_post_' . $action;
        $this->assertArrayHasKey( $hook, $wp_filter );
        $callbacks = array();
        foreach ( $wp_filter[$hook]->callbacks as $priority ) {
            foreach ( $priority as $entry ) {
                $callbacks[] = $entry['function'];
            }
        }
        $this->assertCount( 1, $callbacks, $hook );
        $this->assertIsCallable( $callbacks[0] );
        return $callbacks[0];
    }

    /** Use the instance that actually registered its WordPress hook. */
    private function admin_object( string $class, string $hook, string $registered_method ): object {
        global $wp_filter;
        $this->assertArrayHasKey( $hook, $wp_filter );
        $matches = array();
        foreach ( $wp_filter[$hook]->callbacks as $priority ) {
            foreach ( $priority as $entry ) {
                $fn = $entry['function'];
                if ( is_array( $fn ) && is_object( $fn[0] ) &&
                    $fn[0] instanceof $class && $fn[1] === $registered_method ) {
                    $matches[] = $fn[0];
                }
            }
        }
        $this->assertCount( 1, $matches, $class . ' on ' . $hook );
        return $matches[0];
    }

    private function gift_export(): callable {
        return array( $this->admin_object( MmoGame_Gift_Exporter::class, 'admin_init', 'handle_export_request' ),
            'handle_export_request' );
    }

    private function gift_import(): callable {
        return array( $this->admin_object( MmoGame_Gift_Importer::class, 'admin_menu', 'register_admin_page' ),
            'render_admin_page' );
    }

    private function enable_collaboration(): void {
        // Existing collaboration tests use this development-only constant too.
        if ( ! defined( 'MMOGAME_QUIZ_COLLABORATION_DEV' ) ) {
            define( 'MMOGAME_QUIZ_COLLABORATION_DEV', true );
        }
        $this->assertTrue( mmogame_quiz_collaboration_enabled() );
    }

    private function nonce( string $action ): string {
        $nonce = wp_create_nonce( $action );
        $this->assertContains( wp_verify_nonce( $nonce, $action ), array( 1, 2 ) );
        return $nonce;
    }

    /**
     * Invoke the registered callback in-process rather than the exiting
     * admin-post.php script. Only terminal wp_die and wp_redirect are replaced.
     * Calling the selected callback directly also avoids leaving WordPress's
     * WP_Hook dispatch stack unbalanced when the terminal exception is caught.
     */
    private function invoke( callable $callback, array $post, array $get = array() ): array {
        global $wp_filter, $wp_current_filter;
        $saved = array( $_GET, $_POST, $_REQUEST, $_FILES, $_SERVER );
        // A terminal exception raised inside wp_redirect's filter would leave
        // WP_Hook's nesting level and the global dispatch stack unbalanced.
        // Temporarily use a clone; restore the exact original hook and stack.
        $original_redirect_hook = $wp_filter['wp_redirect'] ?? null;
        $original_filter_stack = $wp_current_filter;
        if ( null !== $original_redirect_hook ) {
            $wp_filter['wp_redirect'] = clone $original_redirect_hook;
        }
        $post += array( '_wp_http_referer' => '/wp-admin/admin.php?page=mmogame-question-bank' );
        $_GET = wp_slash( $get );
        $_POST = wp_slash( $post );
        $_REQUEST = array_merge( $_GET, $_POST );
        $_FILES = array();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/wp-admin/admin-post.php';
        $nonce_checks = array();
        $check = static function ( $action, $result ) use ( &$nonce_checks ): void {
            $nonce_checks[] = array( $action, $result );
        };
        $die = static function () {
            return static function ( $message = '', $title = '', $args = array() ): void {
                throw new OLG_AdminRequestDenied( is_wp_error( $message ) ? $message->get_error_message() : (string) $message );
            };
        };
        $redirect = static function ( $location ): void {
            throw new OLG_AdminRequestRedirect( (string) $location );
        };
        $die_hooks = array( 'wp_die_handler', 'wp_die_ajax_handler', 'wp_die_json_handler',
            'wp_die_jsonp_handler', 'wp_die_xmlrpc_handler', 'wp_die_xml_handler' );
        foreach ( $die_hooks as $hook ) {
            add_filter( $hook, $die, PHP_INT_MAX );
        }
        add_filter( 'wp_redirect', $redirect, PHP_INT_MAX );
        add_action( 'check_admin_referer', $check, 10, 2 );
        $kind = 'return';
        $message = '';
        ob_start();
        try {
            $callback();
        } catch ( OLG_AdminRequestDenied $e ) {
            $kind = 'denied';
            $message = $e->getMessage();
        } catch ( OLG_AdminRequestRedirect $e ) {
            $kind = 'redirect';
            $message = $e->getMessage();
        } finally {
            $output = ob_get_clean();
            remove_action( 'check_admin_referer', $check, 10 );
            if ( null === $original_redirect_hook ) {
                unset( $wp_filter['wp_redirect'] );
            } else {
                $wp_filter['wp_redirect'] = $original_redirect_hook;
            }
            $wp_current_filter = $original_filter_stack;
            foreach ( $die_hooks as $hook ) {
                remove_filter( $hook, $die, PHP_INT_MAX );
            }
            list( $_GET, $_POST, $_REQUEST, $_FILES, $_SERVER ) = $saved;
        }
        return array( 'kind' => $kind, 'message' => $message, 'output' => $output, 'checks' => $nonce_checks );
    }

    private function rejected( callable $callback, array $post, ?string $checked_action = null,
        ?bool $valid = null ): void {
        $result = $this->invoke( $callback, $post );
        $this->assertSame( 'denied', $result['kind'], 'Expected wp_die, got ' . $result['message'] );
        $this->assertNotSame( '', $result['message'] );
        $this->assertSame( '', $result['output'], 'Denied request must not emit page or download data.' );
        if ( null === $checked_action ) {
            $this->assertSame( array(), $result['checks'], 'Reject before nonce validation.' );
        } else {
            $this->assertCount( 1, $result['checks'] );
            $this->assertSame( $checked_action, $result['checks'][0][0] );
            if ( $valid ) {
                $this->assertContains( $result['checks'][0][1], array( 1, 2 ) );
            } else {
                $this->assertFalse( $result['checks'][0][1] );
            }
        }
    }

    private function redirected( callable $callback, array $post, string $nonce_action ): array {
        $result = $this->invoke( $callback, $post );
        $this->assertSame( 'redirect', $result['kind'], $result['message'] );
        $this->assertSame( '', $result['output'] );
        $this->assertNotEmpty( $result['checks'] );
        foreach ( $result['checks'] as $check ) {
            $this->assertSame( $nonce_action, $check[0] );
            $this->assertContains( $check[1], array( 1, 2 ) );
        }
        $this->assertSame( '/wp-admin/admin.php', substr( (string) wp_parse_url( $result['message'], PHP_URL_PATH ), -19 ) );
        parse_str( (string) wp_parse_url( $result['message'], PHP_URL_QUERY ), $query );
        return $query;
    }

    /** The submitted fields use the real names; names of scoped nonce actions
     * are separate from the admin-post action names. */
    private function forms( array $s ): array {
        $id = $s['id'];
        $game = array( 'id' => $id, 'expected_period' => '1' );
        $report = array( 'mmogameid' => $id, 'numgame' => '1' );
        return array(
            'mmogame_save_main' => array( 'mmogame_save_main', 'mmogame_nonce', $game + array( 'name' => 'Changed' ) ),
            'mmogame_disable_main' => array( 'mmogame_disable_main', 'mmogame_nonce', $game ),
            'mmogame_delete_main' => array( 'mmogame_delete_main', 'mmogame_nonce', $game ),
            'mmogame_update_status' => array( 'mmogame_update_status', 'mmogame_nonce', $game + array( 'state' => '0' ) ),
            'mmogame_update_numgame' => array( 'mmogame_update_numgame', 'mmogame_nonce', $game + array( 'numgame' => 'new' ) ),
            'mmogame_hangman_step' => array( 'mmogame_hangman_step_' . $id, 'mmogame_nonce',
                $game + array( 'numgame' => '1', 'expected' => '0', 'command' => 'start' ) ),
            'mmogame_save_category' => array( 'mmogame_save_category', 'mmogame_nonce',
                array( 'category_id' => $s['category_id'], 'name' => 'Changed', 'parent' => '0' ) ),
            'mmogame_delete_category' => array( 'mmogame_delete_category', 'mmogame_nonce', array( 'category_id' => $s['category_id'] ) ),
            'mmogame_save_question' => array( 'mmogame_save_question', 'mmogame_nonce',
                array( 'question_id' => $s['question_id'], 'question_modified' => $s['question_modified'] ) ),
            'mmogame_delete_question' => array( 'mmogame_delete_question', 'mmogame_nonce',
                array( 'question_id' => $s['question_id'], 'question_modified' => $s['question_modified'] ) ),
            'mmogame_export_grades' => array( 'mmogame_export_grades_' . $id . '_1', 'mmogame_nonce', $report ),
            'mmogame_export_research' => array( 'mmogame_export_research_' . $id . '_1', 'mmogame_nonce',
                $report + array( 'dataset' => 'learning_events' ) ),
            'mmogame_set_learning_events' => array( 'mmogame_set_learning_events', 'mmogame_nonce',
                $report + array( 'recording' => '1' ) ),
            'mmogame_collaboration_command' => array( 'mmogame_collab_' . $id . '_1', 'nonce',
                array( 'game' => $id, 'period' => '1', 'revision' => '0', 'command' => 'start' ) ),
            'mmogame_install_demo_data' => array( 'mmogame_install_demo_data', '_wpnonce', array() ),
        );
    }

    public function test_admin_post_inventory_and_no_anonymous_routes(): void {
        global $wp_filter;
        $actual = array_values( array_filter( array_keys( $wp_filter ), static function ( $hook ): bool {
            return str_starts_with( $hook, 'admin_post_mmogame_' );
        } ) );
        $expected = array_map( static fn( $action ) => 'admin_post_' . $action, self::ADMIN_POST );
        sort( $actual );
        sort( $expected );
        $this->assertSame( $expected, $actual, 'Extend this inventory if a new OLG admin-post action is added.' );
        foreach ( self::ADMIN_POST as $action ) {
            $this->admin_post( $action );
            $this->assertFalse( has_action( 'admin_post_nopriv_' . $action ), $action );
        }
        $this->assertIsCallable( $this->gift_export() );
        $this->assertIsCallable( $this->gift_import() );
    }

    public function test_admin_pages_are_not_visible_to_anonymous_subscriber_or_editor(): void {
        $s = $this->scope();
        $row = $this->record( 'mmogame', 'id = ?', array( $s['id'] ) );
        $bank = $this->admin_object( MmoGame_Admin_Question_Bank::class, 'admin_menu', 'register_admin_menu' );
        $export = $this->admin_object( MmoGame_Gift_Exporter::class, 'admin_menu', 'register_admin_page' );
        $before = $this->snapshot();
        foreach ( array( 'anonymous', 'subscriber', 'editor' ) as $role ) {
            $this->login_as( $role );
            foreach ( array( array( $bank, 'render_mmogame_page' ), array( $bank, 'render_questions_page' ),
                array( $bank, 'render_categories_page' ), 'mmogame_render_grades_page',
                array( $export, 'render_admin_page' ), $this->gift_import(), 'mmogame_collab_admin_page' ) as $callback ) {
                $this->rejected( $callback, array() );
            }
            $result = $this->invoke( static function () use ( $row ): void {
                mmogame_render_learning_dashboard( $row, 1, array() );
            }, array() );
            $this->assertSame( 'return', $result['kind'] );
            $this->assertSame( '', $result['output'] );
        }
        $this->assertSame( $before, $this->snapshot() );
    }

    public function test_subscriber_even_with_valid_nonce_cannot_control_games(): void {
        $forms = $this->forms( $this->scope() );
        $this->login_as( 'subscriber' );
        $before = $this->snapshot();
        foreach ( array( 'mmogame_save_main', 'mmogame_disable_main', 'mmogame_delete_main',
            'mmogame_update_status', 'mmogame_update_numgame', 'mmogame_hangman_step' ) as $action ) {
            list( $nonce_action, $field, $post ) = $forms[$action];
            $this->rejected( $this->admin_post( $action ), $post + array( $field => $this->nonce( $nonce_action ) ) );
        }
        $this->assertSame( $before, $this->snapshot() );
    }

    public function test_editor_even_with_valid_nonce_cannot_modify_question_bank(): void {
        $forms = $this->forms( $this->scope() );
        $this->login_as( 'editor' );
        $before = $this->snapshot();
        foreach ( array( 'mmogame_save_category', 'mmogame_delete_category',
            'mmogame_save_question', 'mmogame_delete_question' ) as $action ) {
            list( $nonce_action, $field, $post ) = $forms[$action];
            $this->rejected( $this->admin_post( $action ), $post + array( $field => $this->nonce( $nonce_action ) ) );
        }
        $this->assertSame( $before, $this->snapshot() );
    }

    public function test_anonymous_and_subscriber_cannot_export_grades_research_or_gift(): void {
        $s = $this->scope();
        $forms = $this->forms( $s );
        $before = $this->snapshot();
        foreach ( array( 'anonymous', 'subscriber' ) as $role ) {
            $this->login_as( $role );
            foreach ( array( 'mmogame_export_grades', 'mmogame_export_research' ) as $action ) {
                list( $nonce_action, $field, $post ) = $forms[$action];
                $this->rejected( $this->admin_post( $action ), $post + array( $field => $this->nonce( $nonce_action ) ) );
            }
            $this->rejected( $this->gift_export(), array( 'mmogame_gift_export_submit' => '1',
                'mmogame_export_category_id' => $s['category_id'],
                'mmogame_gift_export_nonce' => $this->nonce( 'mmogame_gift_export_action' ) ) );
        }
        $this->assertSame( $before, $this->snapshot() );
    }

    public function test_editor_cannot_enable_recording_import_gift_install_demo_or_control_classroom(): void {
        $this->enable_collaboration();
        $s = $this->scope();
        $forms = $this->forms( $s );
        $this->login_as( 'editor' );
        $before = $this->snapshot();
        foreach ( array( 'mmogame_set_learning_events', 'mmogame_collaboration_command', 'mmogame_install_demo_data' ) as $action ) {
            list( $nonce_action, $field, $post ) = $forms[$action];
            $this->rejected( $this->admin_post( $action ), $post + array( $field => $this->nonce( $nonce_action ) ) );
        }
        $this->rejected( $this->gift_import(), array( 'mmogame_gift_import_submit' => '1',
            'import_category_id' => $s['category_id'],
            'mmogame_gift_import_nonce' => $this->nonce( 'mmogame_gift_import_action' ) ) );
        $this->assertSame( $before, $this->snapshot() );
    }

    public function test_administrator_missing_nonces_are_rejected_on_every_form(): void {
        $this->enable_collaboration();
        $s = $this->scope();
        $this->login_as( 'administrator' );
        $before = $this->snapshot();
        $forms = $this->forms( $s );
        $this->assertSame( self::ADMIN_POST, array_keys( $forms ) );
        foreach ( $forms as $action => $form ) {
            list( $nonce_action, $field, $post ) = $form;
            $this->rejected( $this->admin_post( $action ), $post, $nonce_action, false );
        }
        $this->rejected( $this->gift_export(), array( 'mmogame_gift_export_submit' => '1',
            'mmogame_export_category_id' => $s['category_id'] ), 'mmogame_gift_export_action', false );
        $this->rejected( $this->gift_import(), array( 'mmogame_gift_import_submit' => '1',
            'import_category_id' => $s['category_id'] ), 'mmogame_gift_import_action', false );
        $this->assertSame( $before, $this->snapshot() );
    }

    public function test_wrong_action_and_other_user_nonce_are_rejected_even_for_admin(): void {
        $s = $this->scope();
        $this->login_as( 'administrator' );
        $other_user_nonce = $this->nonce( 'mmogame_save_category' );
        $this->login_as( 'administrator' );
        $before = $this->snapshot();
        $post = array( 'category_id' => $s['category_id'], 'name' => 'Changed', 'parent' => '0' );
        $this->rejected( $this->admin_post( 'mmogame_save_category' ),
            $post + array( 'mmogame_nonce' => $other_user_nonce ), 'mmogame_save_category', false );
        $this->rejected( $this->admin_post( 'mmogame_delete_category' ),
            $post + array( 'mmogame_nonce' => $this->nonce( 'mmogame_save_category' ) ), 'mmogame_delete_category', false );
        $this->rejected( $this->gift_export(), array( 'mmogame_gift_export_submit' => '1',
            'mmogame_export_category_id' => $s['category_id'],
            'mmogame_gift_export_nonce' => $this->nonce( 'mmogame_gift_import_action' ) ), 'mmogame_gift_export_action', false );
        $this->assertSame( $before, $this->snapshot() );
    }

    public function test_scoped_nonce_cannot_be_reused_for_another_game_or_period(): void {
        $this->enable_collaboration();
        $a = $this->scope();
        $b = $this->scope();
        $this->assertNotSame( $a['id'], $b['id'] );
        $this->login_as( 'administrator' );
        $before = $this->snapshot();
        foreach ( array( 'mmogame_export_grades', 'mmogame_export_research' ) as $action ) {
            $token = $this->nonce( $action . '_' . $a['id'] . '_1' );
            foreach ( array( array( $b['id'], '1' ), array( $a['id'], '2' ) ) as $target ) {
                $this->rejected( $this->admin_post( $action ), array( 'mmogameid' => $target[0],
                    'numgame' => $target[1], 'dataset' => 'learning_events', 'mmogame_nonce' => $token ),
                    $action . '_' . $target[0] . '_' . $target[1], false );
            }
        }
        $this->rejected( $this->admin_post( 'mmogame_hangman_step' ), array( 'id' => $b['id'],
            'numgame' => '1', 'command' => 'start', 'expected' => '0',
            'mmogame_nonce' => $this->nonce( 'mmogame_hangman_step_' . $a['id'] ) ),
            'mmogame_hangman_step_' . $b['id'], false );
        foreach ( array( array( $b['id'], '1' ), array( $a['id'], '2' ) ) as $target ) {
            $this->rejected( $this->admin_post( 'mmogame_collaboration_command' ), array(
                'game' => $target[0], 'period' => $target[1], 'revision' => '0', 'command' => 'start',
                'nonce' => $this->nonce( 'mmogame_collab_' . $a['id'] . '_1' ) ),
                'mmogame_collab_' . $target[0] . '_' . $target[1], false );
        }
        $this->assertSame( $before, $this->snapshot() );
    }

    public function test_admin_with_nonce_cannot_submit_malformed_report_or_recording_fields(): void {
        $this->enable_collaboration();
        $s = $this->scope();
        $this->login_as( 'administrator' );
        $before = $this->snapshot();
        $this->rejected( $this->admin_post( 'mmogame_export_grades' ), array(
            'mmogameid' => array( $s['id'] ), 'numgame' => '1',
            'mmogame_nonce' => $this->nonce( 'mmogame_export_grades_' . $s['id'] . '_1' ) ) );
        $this->rejected( $this->admin_post( 'mmogame_export_research' ), array(
            'mmogameid' => $s['id'], 'numgame' => '1', 'dataset' => array( 'learning_events' ),
            'mmogame_nonce' => $this->nonce( 'mmogame_export_research_' . $s['id'] . '_1' ) ) );
        $this->rejected( $this->admin_post( 'mmogame_set_learning_events' ), array(
            'recording' => array( '1' ), 'mmogame_nonce' => $this->nonce( 'mmogame_set_learning_events' ) ),
            'mmogame_set_learning_events', true );
        $this->rejected( $this->admin_post( 'mmogame_collaboration_command' ), array(
            'game' => $s['id'], 'period' => array( '1' ), 'revision' => '0', 'command' => 'start',
            'nonce' => $this->nonce( 'mmogame_collab_' . $s['id'] . '_1' ) ) );
        $this->rejected( $this->gift_export(), array( 'mmogame_gift_export_submit' => '1',
            'mmogame_export_category_id' => '0',
            'mmogame_gift_export_nonce' => $this->nonce( 'mmogame_gift_export_action' ) ),
            'mmogame_gift_export_action', true );
        $this->assertSame( $before, $this->snapshot() );
    }

    public function test_valid_nonce_does_not_allow_invalid_game_status_or_reselecting_history(): void {
        $s = $this->scope();
        $this->login_as( 'administrator' );
        $before = $this->snapshot();
        $query = $this->redirected( $this->admin_post( 'mmogame_update_status' ), array(
            'id' => $s['id'], 'expected_period' => '1', 'state' => '9',
            'mmogame_nonce' => $this->nonce( 'mmogame_update_status' ) ), 'mmogame_update_status' );
        $this->assertSame( 'error', $query['mmogame_notice_type'] );
        $this->assertSame( 'game_change_invalid_game', $query['mmogame_notice'] );
        $query = $this->redirected( $this->admin_post( 'mmogame_update_numgame' ), array(
            'id' => $s['id'], 'expected_period' => '1', 'numgame' => '1',
            'mmogame_nonce' => $this->nonce( 'mmogame_update_numgame' ) ), 'mmogame_update_numgame' );
        $this->assertSame( 'error', $query['mmogame_notice_type'] );
        $this->assertSame( 'game_change_history_locked', $query['mmogame_notice'] );
        $this->assertSame( $before, $this->snapshot() );
    }

    public function test_authorized_category_save_and_recording_toggle_work(): void {
        $s = $this->scope();
        $this->login_as( 'administrator' );
        $question_before = $this->record( 'mmogame_qb_questions', 'id = ?', array( $s['question_id'] ) );
        $query = $this->redirected( $this->admin_post( 'mmogame_save_category' ), array(
            'category_id' => $s['category_id'], 'name' => 'OLG authorized category', 'parent' => '0',
            'mmogame_nonce' => $this->nonce( 'mmogame_save_category' ) ), 'mmogame_save_category' );
        $this->assertSame( 'success', $query['mmogame_notice_type'] );
        $this->assertSame( 'category_updated', $query['mmogame_notice'] );
        $this->assertSame( 'OLG authorized category',
            $this->record( 'mmogame_qb_questioncategories', 'id = ?', array( $s['category_id'] ) )->name );
        $this->assertEquals( $question_before, $this->record( 'mmogame_qb_questions', 'id = ?', array( $s['question_id'] ) ) );
        $old = get_option( 'mmogame_learning_events_enabled', null );
        $new = '1' === (string) $old ? '0' : '1';
        try {
            $query = $this->redirected( $this->admin_post( 'mmogame_set_learning_events' ), array(
                'mmogameid' => $s['id'], 'numgame' => '1', 'recording' => $new,
                'mmogame_nonce' => $this->nonce( 'mmogame_set_learning_events' ) ), 'mmogame_set_learning_events' );
            $this->assertSame( 'mmogame-grades', $query['page'] );
            $this->assertSame( $s['id'], $query['mmogameid'] );
            $this->assertSame( '1', $query['numgame'] );
            $this->assertSame( $new, (string) get_option( 'mmogame_learning_events_enabled' ) );
        } finally {
            if ( null === $old ) {
                delete_option( 'mmogame_learning_events_enabled' );
            } else {
                update_option( 'mmogame_learning_events_enabled', $old, false );
            }
        }
    }
}
