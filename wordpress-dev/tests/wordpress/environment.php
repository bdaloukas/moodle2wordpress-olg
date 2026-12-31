<?php
/**
 * Local integration test environment. No live wp-config.php is ever loaded.
 * @package OctopusLearningGames
 */
if ( PHP_SAPI !== 'cli' ) {
    exit;
}

/** Validate all settings before loading WordPress or connecting to MySQL. */
function olg_test_environment(): array {
    if ( getenv( 'OLG_RUN_WP_TESTS' ) !== '1' ) {
        throw new RuntimeException( 'Set OLG_RUN_WP_TESTS=1 explicitly. The dedicated test database will be reset.' );
    }
    $configured_root = getenv( 'OLG_WP_DEV_ROOT' );
    if ( false === $configured_root || '' === trim( $configured_root ) ) {
        throw new RuntimeException( 'Set OLG_WP_DEV_ROOT explicitly.' );
    }
    $root = realpath( $configured_root );
    if ( false === $root || ! is_file( $root . '/src/wp-settings.php' ) ||
        ! is_file( $root . '/tests/phpunit/includes/bootstrap.php' ) ||
        ! is_file( $root . '/tests/phpunit/includes/functions.php' ) ) {
        throw new RuntimeException( 'OLG_WP_DEV_ROOT must be a separate wordpress-develop checkout.' );
    }
    // Test the built official WordPress release, not unbuilt development assets.
    $core = realpath( $root . '/core' );
    if ( false === $core || ! is_file( $core . '/wp-settings.php' ) ||
        ! is_file( $core . '/wp-includes/version.php' ) ||
        ! is_file( $root . '/src/wp-includes/version.php' ) ) {
        throw new RuntimeException( 'Extract the matching official WordPress release into olg-wp-dev/core.' );
    }
    $plugin = realpath( dirname( __DIR__, 2 ) );
    if ( ! $plugin || ! is_file( $plugin . '/octopus-learning-games.php' ) ) {
        throw new RuntimeException( 'Copy tests/wordpress into the native WordPress plugin root first.' );
    }
    $normalize = static function ( string $path ): string {
        $path = rtrim( str_replace( '\\', '/', $path ), '/' );
        return DIRECTORY_SEPARATOR === '\\' ? strtolower( $path ) : $path;
    };
    $dev_path = $normalize( $root );
    $plugin_path = $normalize( $plugin );
    $core_path = $normalize( $core );
    if ( $core_path !== $dev_path . '/core' || $dev_path === $plugin_path || str_starts_with( $dev_path . '/', $plugin_path . '/' ) ||
        str_starts_with( $plugin_path . '/', $dev_path . '/' ) ||
        is_file( $root . '/wp-config.php' ) || is_file( $root . '/src/wp-config.php' ) ||
        is_file( $core . '/wp-config.php' ) ) {
        throw new RuntimeException( 'Use a separate, unconfigured wordpress-develop checkout, not a live site.' );
    }
    $read_version = static function ( string $directory ): string {
        require $directory . '/wp-includes/version.php';
        return preg_replace( '/-src$/D', '', (string) $wp_version );
    };
    if ( $read_version( $root . '/src' ) !== $read_version( $core ) ) {
        throw new RuntimeException( 'The official WordPress release and development checkout must match.' );
    }
    $password = getenv( 'OLG_TEST_DB_PASSWORD' );
    if ( false === $password || '' === $password ) {
        throw new RuntimeException( 'Set OLG_TEST_DB_PASSWORD for the dedicated olg_phpunit account.' );
    }
    $port = getenv( 'OLG_TEST_DB_PORT' );
    $port = false === $port || '' === $port ? '3306' : $port;
    if ( ! preg_match( '/^[1-9][0-9]{0,4}$/D', $port ) || (int) $port > 65535 ) {
        throw new RuntimeException( 'OLG_TEST_DB_PORT must be a valid TCP port.' );
    }
    return array(
        'root' => $root,
        'core' => $core,
        'plugin' => $plugin,
        'db_name' => 'olg_phpunit',
        'db_user' => 'olg_phpunit',
        'db_password' => $password,
        'db_host' => '127.0.0.1',
        'db_port' => (int) $port,
        'prefix' => 'olgtest_',
    );
}

/**
 * Refuse unrelated tables before core can run its destructive test installer.
 * The account must have privileges only on olg_phpunit.* (see setup guide).
 */
function olg_test_database_preflight( array $settings ): void {
    if ( ! extension_loaded( 'mysqli' ) ) {
        throw new RuntimeException( 'Enable mysqli in the PHP CLI.' );
    }
    mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
    try {
        $db = new mysqli(
            $settings['db_host'], $settings['db_user'], $settings['db_password'],
            $settings['db_name'], $settings['db_port']
        );
    } catch ( mysqli_sql_exception $e ) {
        // Do not leak credentials or connection strings in test output.
        throw new RuntimeException( 'Cannot connect to dedicated olg_phpunit database/account; check setup.' );
    }
    try {
        $identity = $db->query( 'SELECT DATABASE(), CURRENT_USER()' )->fetch_row();
        if ( $identity[0] !== $settings['db_name'] ||
            explode( '@', $identity[1], 2 )[0] !== $settings['db_user'] ) {
            throw new RuntimeException( 'Unexpected database or authenticated database account.' );
        }
        $tables = $db->query( 'SHOW FULL TABLES' );
        while ( $row = $tables->fetch_row() ) {
            if ( ! str_starts_with( $row[0], $settings['prefix'] ) || $row[1] !== 'BASE TABLE' ) {
                throw new RuntimeException( 'Unexpected table or view in olg_phpunit; test install refused.' );
            }
        }
    } finally {
        $db->close();
        // WordPress manages its own mysqli error reporting.
        mysqli_report( MYSQLI_REPORT_OFF );
    }
}
