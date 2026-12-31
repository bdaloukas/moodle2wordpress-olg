<?php
/**
 * Configuration consumed only by the upstream WordPress PHPUnit installer.
 * Environment variables hold the isolated account password, never the live one.
 * @package OctopusLearningGames
 */
if ( PHP_SAPI !== 'cli' ) {
    exit;
}
require_once __DIR__ . '/environment.php';
$olg_settings = olg_test_environment();
define( 'ABSPATH', $olg_settings['core'] . '/' );
define( 'DB_NAME', $olg_settings['db_name'] );
define( 'DB_USER', $olg_settings['db_user'] );
define( 'DB_PASSWORD', $olg_settings['db_password'] );
define( 'DB_HOST', $olg_settings['db_host'] . ':' . $olg_settings['db_port'] );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'WP_DEBUG', true );
define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'OLG PHPUnit (disposable)' );
define( 'WP_PHP_BINARY', PHP_BINARY );
$table_prefix = $olg_settings['prefix'];
unset( $olg_settings );
