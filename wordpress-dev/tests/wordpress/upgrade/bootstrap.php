<?php
/** Independent real-DDL suite: never execute under the ordinary transaction suite. */
if ( PHP_SAPI !== 'cli' || getenv( 'OLG_RUN_WP_TESTS' ) !== '1' ||
    getenv( 'OLG_RUN_WP_UPGRADE_TESTS' ) !== '1' ) {
    throw new RuntimeException( 'Explicitly enable OLG_RUN_WP_TESTS=1 and OLG_RUN_WP_UPGRADE_TESTS=1 for the disposable database.' );
}
require_once dirname( __DIR__ ) . '/bootstrap.php';
require_once __DIR__ . '/fixtures/legacy-main.php';
require_once __DIR__ . '/fixtures/legacy-extra.php';
require_once __DIR__ . '/fixtures/legacy-quiz.php';
define( 'OLG_WP_UPGRADE_TEST_BOOTSTRAPPED', true );
