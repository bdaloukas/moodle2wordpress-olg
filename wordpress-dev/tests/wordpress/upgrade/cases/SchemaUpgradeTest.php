<?php
/**
 * Real historical schema migration tests on a scratch prefix of olg_phpunit.
 * Intentionally extends PHPUnit TestCase, NOT WP_UnitTestCase: MySQL/MariaDB
 * DDL commits transactions. Run only with the dedicated upgrade runner.
 */
defined( 'OLG_WP_UPGRADE_TEST_BOOTSTRAPPED' ) || exit;

final class OLG_SchemaUpgradeTest extends PHPUnit\Framework\TestCase {
    private const PREFIX = 'olgtest_upgrade_';
    private const STEPS = array(
        'feedback', 'hangman', 'hangman_modes', 'anagram', 'crossword',
        'pwn', 'snakes', 'syllable', 'wordsearch', 'anagram_shared',
        'quiz_collaboration', 'learning_events', 'quiz_rate',
    );
    private const LEGACY_TABLES = array(
        'mmogame', 'mmogame_aa_users', 'mmogame_aa_avatars',
        'mmogame_aa_users_guid', 'mmogame_aa_users_code', 'mmogame_aa_grades',
        'mmogame_aa_stats', 'mmogame_as_heuristic', 'mmogame_aa_colorpalettes',
        'mmogame_aa_states', 'mmogame_am_aduel_pairs', 'mmogame_as_irt',
        'mmogame_qb_questions', 'mmogame_qb_questions_answers',
        'mmogame_qb_questioncategories', 'mmogame_quiz_attempts',
    );
    private array $allowed = array();
    private array $legacy = array();
    private int $admin = 0;
    private int $saved_user = 0;
    private $saved_version;
    private bool $active = false;

    /** Ensure every DDL operation targets the same guarded disposable account. */
    private function guard( string $prefix ): void {
        global $wpdb;
        if ( getenv( 'OLG_RUN_WP_TESTS' ) !== '1' || getenv( 'OLG_RUN_WP_UPGRADE_TESTS' ) !== '1' ||
            'olg_phpunit' !== DB_NAME || 'olg_phpunit' !== DB_USER ||
            'olg_phpunit' !== $wpdb->get_var( 'SELECT DATABASE()' ) ||
            'olg_phpunit' !== explode( '@', (string) $wpdb->get_var( 'SELECT CURRENT_USER()' ), 2 )[0] ||
            $wpdb->prefix !== $prefix || 'olgtest_options' !== $wpdb->options ) {
            throw new RuntimeException( 'Unsafe schema upgrade test environment.' );
        }
    }

    /** Inventory methods use literal prefix matching, never a broad SQL wildcard. */
    private function tables( string $prefix ): array {
        global $wpdb;
        $names = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s',
            $wpdb->esc_like( $prefix . 'mmogame' ) . '%' ) );
        if ( $wpdb->last_error ) {
            throw new RuntimeException( 'Cannot inspect upgrade-test tables.' );
        }
        $out = array();
        foreach ( $names as $name ) {
            if ( ! preg_match( '/^' . preg_quote( $prefix, '/' ) . 'mmogame(?:_[a-zA-Z0-9_]+)?$/D', $name ) ) {
                throw new RuntimeException( 'Unexpected upgrade-test table name.' );
            }
            $out[] = substr( $name, strlen( $prefix ) );
        }
        sort( $out );
        return $out;
    }

    /** Reject any CREATE/ALTER/DROP table query outside our scratch inventory. */
    public function guard_ddl( string $sql ): string {
        if ( ! preg_match( '/^\s*(?:CREATE|ALTER|DROP|TRUNCATE|RENAME)\s+TABLE\b/i', $sql ) ) {
            return $sql;
        }
        if ( ! preg_match( '/^\s*(?:CREATE|ALTER|DROP)\s+TABLE\s+`?(olgtest_upgrade_mmogame(?:_[a-zA-Z0-9_]+)?)`?(?:\s|\(|$)/i', $sql, $m ) ||
            ! in_array( substr( $m[1], strlen( self::PREFIX ) ), $this->allowed, true ) ) {
            throw new RuntimeException( 'DDL outside the upgrade-test scratch inventory refused.' );
        }
        return $sql;
    }

    private function clear_scratch(): void {
        global $wpdb;
        $this->guard( self::PREFIX );
        $tables = $this->tables( self::PREFIX );
        // Refuse unknown objects rather than broadening the destructive scope.
        if ( array_diff( $tables, $this->allowed ) ) {
            throw new RuntimeException( 'Unknown scratch tables; refusing DROP TABLE.' );
        }
        foreach ( $tables as $table ) {
            if ( false === $wpdb->query( $wpdb->prepare( 'DROP TABLE %i', self::PREFIX . $table ) ) ) {
                throw new RuntimeException( 'Cannot remove scratch table ' . $table );
            }
        }
    }

    protected function setUp(): void {
        parent::setUp();
        global $wpdb;
        $this->guard( 'olgtest_' );
        $this->allowed = $this->tables( 'olgtest_' );
        $this->assertCount( 34, $this->allowed, 'Fresh current schema inventory' );
        $this->assertSame( array(), array_values( array_diff( self::LEGACY_TABLES, $this->allowed ) ) );
        $this->saved_version = get_option( 'mmogame_db_version' );
        $this->assertSame( MMOGAME_DB_VERSION, $this->saved_version );
        $this->saved_user = get_current_user_id();
        $admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
        $this->assertNotEmpty( $admins, 'Core test installation must contain an administrator.' );
        $this->admin = (int) $admins[0];
        wp_set_current_user( $this->admin );
        $this->assertTrue( current_user_can( 'manage_options' ) );

        // Change only the custom-table prefix; the real WordPress core
        // options/roles tables remain olgtest_*. No set_prefix()/blog switch.
        // Test DDL is isolated and can never target the ordinary OLG tables.
        $wpdb->prefix = self::PREFIX;
        $this->active = true;
        add_filter( 'query', array( $this, 'guard_ddl' ), 1 );
        try {
            $this->clear_scratch();
            olg_legacy_mmogame_install_tables();
            olg_legacy_mmogame_install_tables_extra();
            olg_legacy_mmogame_install_tables_quiz();
            $this->assertEqualsCanonicalizing( self::LEGACY_TABLES, $this->tables( self::PREFIX ) );
            update_option( 'mmogame_db_version', '1.0.10' );
            $this->assertSame( '1.0.10', get_option( 'mmogame_db_version' ) );
            $this->assertFalse( mmogame_feedback_schema_ready() );
            $this->assertFalse( mmogame_verify_feedback_schema() );
            $this->seed_legacy_rows();
            $this->legacy = $this->snapshot( self::LEGACY_TABLES );
        } catch ( Throwable $error ) {
            $this->restore_environment();
            throw $error;
        }
    }

    private function restore_environment(): void {
        global $wpdb;
        if ( ! $this->active ) {
            return;
        }
        try {
            $this->clear_scratch();
        } finally {
            remove_filter( 'query', array( $this, 'guard_ddl' ), 1 );
            $wpdb->prefix = 'olgtest_';
            $this->active = false;
            update_option( 'mmogame_db_version', $this->saved_version );
            wp_set_current_user( $this->saved_user );
        }
    }

    protected function tearDown(): void {
        try {
            $this->restore_environment();
        } finally {
            parent::tearDown();
        }
    }

    private function insert( string $table, array $row ): void {
        global $wpdb;
        $this->assertContains( $table, self::LEGACY_TABLES );
        $this->assertSame( 1, $wpdb->insert( self::PREFIX . $table, $row ), $table . ': ' . $wpdb->last_error );
    }

    /** Populate all sixteen historical tables with linked synthetic data. */
    private function seed_legacy_rows(): void {
        $this->insert( 'mmogame_qb_questioncategories', array( 'id'=>11, 'name'=>'Ιστορία', 'parent'=>0 ) );
        $this->insert( 'mmogame_qb_questions', array( 'id'=>12, 'name'=>"Ερώτηση O'Reilly", 'questiontext'=>'Ποια πόλη;',
            'generalfeedback'=>'Γενική εξήγηση', 'qtype'=>'multichoice', 'questioncategoryid'=>11, 'timecreated'=>100, 'timemodified'=>101 ) );
        $this->insert( 'mmogame_qb_questions_answers', array( 'id'=>13, 'questionid'=>12, 'answertext'=>'Αθήνα', 'fraction'=>1 ) );
        $this->insert( 'mmogame_qb_questions_answers', array( 'id'=>14, 'questionid'=>12, 'answertext'=>'Πάτρα', 'fraction'=>0 ) );
        $this->insert( 'mmogame', array( 'id'=>15, 'name'=>'Legacy Quiz', 'qbank'=>'question',
            'qbankparams'=>'11', 'numgame'=>2, 'type'=>'quiz', 'mode'=>'aduel', 'kinduser'=>'guid', 'enabled'=>1 ) );
        $this->insert( 'mmogame_aa_users_guid', array( 'id'=>16, 'guid'=>'upgrade-fixture-guid', 'lastlogin'=>102 ) );
        $this->insert( 'mmogame_aa_users', array( 'id'=>17, 'mmogameid'=>15, 'kind'=>'guid', 'instanceid'=>16,
            'splitnum'=>0, 'lastlogin'=>102, 'sessionkey'=>str_repeat('a',64), 'sessionexpires'=>200, 'hashcompute'=>str_repeat('b',32) ) );
        $this->insert( 'mmogame_aa_users_code', array( 'id'=>18, 'mmogameid'=>15, 'code'=>4321, 'grade'=>'3.5', 'enabled'=>1 ) );
        $this->insert( 'mmogame_aa_avatars', array( 'id'=>19, 'directory'=>'fixture', 'filename'=>'avatar.png', 'numused'=>1, 'randomkey'=>41 ) );
        $this->insert( 'mmogame_aa_colorpalettes', array( 'id'=>20, 'category'=>'fixture', 'name'=>'Palette',
            'color1'=>1, 'color2'=>2, 'color3'=>3, 'color4'=>4, 'color5'=>5,
            'colorsort1'=>5, 'colorsort2'=>4, 'colorsort3'=>3, 'colorsort4'=>2, 'colorsort5'=>1, 'hue'=>'0.25' ) );
        $this->insert( 'mmogame_aa_grades', array( 'id'=>21, 'mmogameid'=>15, 'numgame'=>2, 'auserid'=>17,
            'timemodified'=>103, 'avatarid'=>19, 'nickname'=>'Μαθητής', 'colorpaletteid'=>20, 'grade'=>'3.5', 'theta'=>'0.25' ) );
        $this->insert( 'mmogame_aa_stats', array( 'id'=>22, 'mmogameid'=>15, 'numgame'=>2, 'queryid'=>12, 'auserid'=>17,
            'numteam'=>1, 'countcorrect'=>1, 'countused'=>2, 'counterror'=>1, 'percent'=>'0.5', 'nextattempt'=>3, 'randkey'=>22 ) );
        $this->insert( 'mmogame_as_heuristic', array( 'id'=>23, 'mmogameid'=>15, 'numgame'=>2, 'queryid'=>12,
            'countcorrect'=>1, 'countused'=>2, 'percent'=>'0.5' ) );
        $this->insert( 'mmogame_as_irt', array( 'id'=>24, 'mmogameid'=>15, 'numgame'=>2, 'queryid'=>12, 'difficulty'=>'0.75', 'timemodified'=>103 ) );
        $this->insert( 'mmogame_aa_states', array( 'id'=>25, 'mmogameid'=>15, 'numgame'=>2, 'state'=>1, 'statetime'=>'103.5',
            'info'=>'{"fixture":true}', 'hashcompute'=>str_repeat('c',32), 'countqueries'=>2 ) );
        $this->insert( 'mmogame_am_aduel_pairs', array( 'id'=>26, 'mmogameid'=>15, 'numgame'=>2, 'auserid1'=>17,
            'isclosed1'=>1, 'isclosed2'=>0, 'tools1'=>1, 'rankvalue1'=>'0.75' ) );
        $this->insert( 'mmogame_quiz_attempts', array( 'id'=>27, 'mmogameid'=>15, 'auserid'=>17, 'numgame'=>2,
            'numteam'=>1, 'numattempt'=>1, 'numqueryround'=>1, 'queryid'=>12, 'useranswerid'=>13, 'useranswer'=>'Αθήνα',
            'iscorrect'=>1, 'layout'=>'13,14', 'timestart'=>104, 'timeclose'=>150, 'timeanswer'=>105, 'grade'=>'1.5',
            'theta'=>'0.25', 'difficulty'=>'0.75', 'attemptkey'=>str_repeat('d',64) ) );
    }

    private function snapshot( array $tables ): array {
        global $wpdb;
        $result = array();
        foreach ( $tables as $table ) {
            $this->assertContains( $table, $this->allowed );
            $result[$table] = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC', self::PREFIX . $table ), ARRAY_A );
            $this->assertSame( '', $wpdb->last_error, $table );
        }
        return $result;
    }

    private function assert_legacy_unchanged(): void {
        $now = $this->snapshot( self::LEGACY_TABLES );
        foreach ( $this->legacy as $table => $before ) {
            $this->assertCount( count( $before ), $now[$table], $table );
            foreach ( $before as $i => $row ) {
                $after = array_intersect_key( $now[$table][$i], $row );
                $this->assertSame( $row, $after, 'Historical values changed in ' . $table );
            }
        }
    }

    private function upgrade( int $i ): void {
        $this->guard( self::PREFIX );
        $module = self::STEPS[$i];
        $callback = 'mmogame_upgrade_' . $module . '_schema';
        $this->assertSame( $i + 1, has_action( 'admin_init', $callback ), $callback );
        $callback();
    }

    private function assert_current_schema(): void {
        $this->assertSame( MMOGAME_DB_VERSION, get_option( 'mmogame_db_version' ) );
        $this->assertSame( $this->allowed, $this->tables( self::PREFIX ) );
        foreach ( self::STEPS as $module ) {
            $verify = 'mmogame_verify_' . $module . '_schema';
            $this->assertTrue( $verify(), $module );
        }
        $data = $this->snapshot( self::LEGACY_TABLES );
        $this->assertSame( '1', (string) $data['mmogame'][0]['specificfeedback'] );
        foreach ( $data['mmogame_qb_questions_answers'] as $row ) {
            $this->assertNull( $row['feedback'] );
        }
        $this->assert_legacy_unchanged();
    }

    public function test_admin_upgrade_chain_from_official_103_preserves_rows_and_is_idempotent(): void {
        foreach ( self::STEPS as $i => $module ) {
            $this->upgrade( $i );
            $this->assertSame( '1.0.' . (11 + $i), get_option( 'mmogame_db_version' ), $module );
            $verify = 'mmogame_verify_' . $module . '_schema';
            $this->assertTrue( $verify(), $module );
            $this->assert_legacy_unchanged();
        }
        $this->assert_current_schema();
        $before = $this->snapshot( $this->allowed );
        foreach ( self::STEPS as $i => $module ) {
            $this->upgrade( $i );
        }
        $this->assertSame( $before, $this->snapshot( $this->allowed ) );
        $this->assert_current_schema();
    }

    public function test_anonymous_cannot_upgrade_old_database(): void {
        wp_set_current_user( 0 );
        $this->assertFalse( current_user_can( 'manage_options' ) );
        foreach ( self::STEPS as $i => $module ) {
            $this->upgrade( $i );
        }
        $this->assertSame( '1.0.10', get_option( 'mmogame_db_version' ) );
        $this->assertFalse( mmogame_verify_feedback_schema() );
        $this->assertEqualsCanonicalizing( self::LEGACY_TABLES, $this->tables( self::PREFIX ) );
        $this->assertSame( $this->legacy, $this->snapshot( self::LEGACY_TABLES ) );
    }

    public function test_partial_feedback_migration_blocks_later_steps_and_retries(): void {
        global $wpdb;
        $this->guard( self::PREFIX );
        // Emulate the first ALTER succeeding and the second having no effect.
        // This is a deliberately intercepted SQL operation, not a provoked
        // permission error (we never modify the database account's grants).
        $blocked = 0;
        $filter = static function ( $sql ) use ( &$blocked ) {
            if ( preg_match( '/^\s*ALTER TABLE\s+`?' . self::PREFIX . 'mmogame_qb_questions_answers`?\s+ADD COLUMN feedback\b/i', $sql ) ) {
                ++$blocked;
                return 'SELECT 1';
            }
            return $sql;
        };
        add_filter( 'query', $filter, 999 );
        try {
            $this->upgrade( 0 );
        } finally {
            remove_filter( 'query', $filter, 999 );
        }
        $this->assertSame( 1, $blocked, 'Expected exactly one intercepted feedback ALTER.' );
        $this->assertSame( '1.0.10', get_option( 'mmogame_db_version' ) );
        $this->assertFalse( mmogame_verify_feedback_schema() );
        $this->assertSame( 'specificfeedback', $wpdb->get_var( $wpdb->prepare(
            'SHOW COLUMNS FROM %i WHERE Field = %s', self::PREFIX . 'mmogame', 'specificfeedback' ) ) );
        foreach ( array_slice( self::STEPS, 1, null, true ) as $i => $module ) {
            $this->upgrade( $i );
        }
        $this->assertSame( '1.0.10', get_option( 'mmogame_db_version' ) );
        $this->assertEqualsCanonicalizing( self::LEGACY_TABLES, $this->tables( self::PREFIX ) );
        $this->assert_legacy_unchanged();
        foreach ( self::STEPS as $i => $module ) {
            $this->upgrade( $i );
        }
        $this->assert_current_schema();
    }

    public function test_full_table_installer_on_legacy_schema_preserves_rows(): void {
        // This is the table installation routine, not the avatar seed routine.
        mmogame_install_all_custom_tables();
        $this->assert_current_schema();
        $before = $this->snapshot( $this->allowed );
        mmogame_install_all_custom_tables();
        $this->assertSame( $before, $this->snapshot( $this->allowed ) );
    }
}
