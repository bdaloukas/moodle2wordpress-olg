<?php
/**
 * Load the official WordPress test harness, then the actual installed OLG code.
 * @package OctopusLearningGames
 */
if ( PHP_SAPI !== 'cli' ) {
    exit;
}
require_once __DIR__ . '/environment.php';
$olg_settings = olg_test_environment();
if ( defined( 'ABSPATH' ) || defined( 'DB_NAME' ) || defined( 'WP_TESTS_CONFIG_FILE_PATH' ) ) {
    throw new RuntimeException( 'Do not bootstrap an existing WordPress site.' );
}
$olg_polyfills = $olg_settings['root'] . '/vendor/yoast/phpunit-polyfills';
if ( ! is_file( $olg_polyfills . '/phpunitpolyfills-autoload.php' ) ) {
    throw new RuntimeException( 'Run Composer install in the external wordpress-develop checkout.' );
}
olg_test_database_preflight( $olg_settings );

define( 'WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-tests-config.php' );
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $olg_polyfills );
$olg_tests_dir = $olg_settings['root'] . '/tests/phpunit';
$olg_plugin_file = $olg_settings['plugin'] . '/octopus-learning-games.php';
unset( $olg_settings );
require_once $olg_tests_dir . '/includes/functions.php';
tests_add_filter( 'muplugins_loaded', static function () use ( $olg_plugin_file ): void {
    require_once $olg_plugin_file;
} );
require $olg_tests_dir . '/includes/bootstrap.php';

// Install the plugin tables once, outside PHPUnit's per-test transactions.
// WordPress can load the plugin from outside its wp-content/plugins directory.
global $wpdb;
if ( 'olg_phpunit' !== DB_NAME || 'olg_phpunit' !== DB_USER ||
    'olgtest_' !== $wpdb->prefix || ! function_exists( 'mmogame_activate' ) ) {
    throw new RuntimeException( 'Unexpected post-bootstrap WordPress test environment.' );
}
// The core test installer runs on another connection. Its storage-engine
// setting does not necessarily carry over to this process (e.g. WAMP MyISAM).
// Check the actual connection, not just the configuration constants.
$olg_connected_db = $wpdb->get_var( 'SELECT DATABASE()' );
$olg_connected_user = $wpdb->get_var( 'SELECT CURRENT_USER()' );
if ( 'olg_phpunit' !== $olg_connected_db ||
    'olg_phpunit' !== explode( '@', (string) $olg_connected_user, 2 )[0] ) {
    throw new RuntimeException( 'Unexpected connected database or user; refusing test schema changes.' );
}
if ( false === $wpdb->query( 'SET SESSION default_storage_engine = InnoDB' ) ||
    'innodb' !== strtolower( (string) $wpdb->get_var( 'SELECT @@SESSION.default_storage_engine' ) ) ) {
    throw new RuntimeException( 'Cannot select InnoDB on the dedicated test connection.' );
}
mmogame_activate();
if ( MMOGAME_DB_VERSION !== get_option( 'mmogame_db_version' ) ) {
    throw new RuntimeException( 'OLG schema installation did not reach its declared version.' );
}
// The real custom-table writes must roll back with WP_UnitTestCase transactions.
$olg_pattern = $wpdb->esc_like( $wpdb->prefix . 'mmogame' ) . '%';
$olg_tables = $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $olg_pattern ) );
if ( ! $olg_tables ) {
    throw new RuntimeException( 'OLG tables not found after activation.' );
}
// A previous, interrupted activation may have left nontransactional tables.
// Normalize only the OLG tables in the explicitly disposable database.
// Never change a global server setting or tables belonging to a live site.
$olg_converted = 0;
foreach ( $olg_tables as $olg_table ) {
    $olg_name = (string) ( $olg_table->Name ?? '' );
    $olg_engine = (string) ( $olg_table->Engine ?? '' );
    if ( ! preg_match( '/^olgtest_mmogame(?:_[a-zA-Z0-9_]+)?$/D', $olg_name ) || '' === $olg_engine ) {
        throw new RuntimeException( 'Unexpected OLG test table metadata; refusing engine changes.' );
    }
    if ( 'innodb' !== strtolower( $olg_engine ) ) {
        if ( false === $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ENGINE=InnoDB', $olg_name ) ) ) {
            throw new RuntimeException( 'Cannot convert test table ' . $olg_name . ' from ' . $olg_engine . ' to InnoDB.' );
        }
        ++$olg_converted;
    }
}
// Re-read table metadata after all changes. The test case transactions
// must roll back every OLG table, including those converted above.
$olg_verified = $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $olg_pattern ) );
if ( ! is_array( $olg_verified ) || count( $olg_verified ) !== count( $olg_tables ) ) {
    throw new RuntimeException( 'OLG test table inventory changed unexpectedly.' );
}
foreach ( $olg_verified as $olg_table ) {
    if ( 'innodb' !== strtolower( (string) ( $olg_table->Engine ?? '' ) ) ) {
        throw new RuntimeException( 'Nontransactional OLG test table: ' . (string) ( $olg_table->Name ?? '' ) );
    }
}
fwrite( STDOUT, sprintf( "OLG: verified %d InnoDB test tables (%d converted).\n", count( $olg_verified ), $olg_converted ) );
unset( $olg_tables, $olg_verified, $olg_table, $olg_pattern, $olg_name, $olg_engine, $olg_converted,
    $olg_connected_db, $olg_connected_user, $olg_tests_dir, $olg_plugin_file, $olg_polyfills );
define( 'OLG_WP_TEST_BOOTSTRAPPED', true );
