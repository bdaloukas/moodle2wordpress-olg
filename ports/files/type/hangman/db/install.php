<?php
/** Additive Hangman schema installer. @package OctopusLearningGames */
defined( 'ABSPATH' ) || exit;

function mmogame_install_tables_hangman(): void {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table = $wpdb->prefix . 'mmogame_hangman_attempts';
	$charset = $wpdb->get_charset_collate();
	dbDelta( "CREATE TABLE $table (
		id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
		mmogameid bigint(10) NOT NULL,
		numgame bigint(10) NOT NULL,
		auserid bigint(10) NOT NULL,
		queryid bigint(10) NOT NULL,
		attemptkey varchar(64) NOT NULL,
		concept varchar(255) NOT NULL,
		clue longtext NOT NULL,
		lang varchar(2) NOT NULL,
		letters varchar(80) NOT NULL DEFAULT '',
		errors bigint(2) NOT NULL DEFAULT 0,
		timecreated bigint(10) NOT NULL,
		timeanswer bigint(10) NOT NULL DEFAULT 0,
		iscorrect bigint(1) NOT NULL DEFAULT 0,
		score bigint(4) NOT NULL DEFAULT 0,
		seriesid bigint(10) unsigned NULL DEFAULT NULL,
		positionnum bigint(4) NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		UNIQUE KEY attemptkey (attemptkey),
		KEY playerround (mmogameid,numgame,auserid,id),
		UNIQUE KEY seriesword (mmogameid,numgame,auserid,seriesid,positionnum),
		KEY seriesopponent (mmogameid,numgame,seriesid,positionnum,auserid)
	) $charset;" );
	$series = $wpdb->prefix . 'mmogame_hangman_series';
	dbDelta( "CREATE TABLE $series (
		id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
		mmogameid bigint(10) NOT NULL,
		numgame bigint(10) NOT NULL,
		kind varchar(10) NOT NULL,
		player1 bigint(10) NOT NULL DEFAULT 0,
		player2 bigint(10) NOT NULL DEFAULT 0,
		device1 bigint(10) NOT NULL DEFAULT 0,
		device2 bigint(10) NOT NULL DEFAULT 0,
		sequence1 bigint(10) NOT NULL DEFAULT 0,
		sequence2 bigint(10) NOT NULL DEFAULT 0,
		words longtext NOT NULL,
		roundno bigint(10) NOT NULL DEFAULT 0,
		rankvalue double NOT NULL DEFAULT 0,
		created bigint(10) NOT NULL,
		closed bigint(10) NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		KEY scope (mmogameid,numgame,kind,id),
		KEY firstplayer (mmogameid,numgame,kind,player1,id),
		KEY secondplayer (mmogameid,numgame,kind,player2,id)
	) $charset;" );
}

function mmogame_verify_hangman_schema(): bool {
	global $wpdb;
	$table = $wpdb->prefix . 'mmogame_hangman_attempts';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
	$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
	$expected = array( 'id','mmogameid','numgame','auserid','queryid','attemptkey','concept','clue','lang','letters','errors','timecreated','timeanswer','iscorrect','score' );
	if ( ! is_array( $columns ) || array_diff( $expected, $columns ) ) {
		return false;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
	$indexes = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $table ) );
	$unique = array();
	foreach ( (array) $indexes as $index ) {
		if ( 0 === (int) $index->Non_unique ) {
			$unique[$index->Key_name][(int) $index->Seq_in_index] = $index->Column_name;
		}
	}
	return isset( $unique['PRIMARY'], $unique['attemptkey'] )
		&& array_values( $unique['PRIMARY'] ) === array( 'id' )
		&& array_values( $unique['attemptkey'] ) === array( 'attemptkey' );
}

function mmogame_hangman_schema_ready(): bool {
	return version_compare( (string) get_option( 'mmogame_db_version', '0' ), '1.0.12', '>=' );
}

function mmogame_upgrade_hangman_schema(): void {
	if ( ! current_user_can( 'manage_options' ) || mmogame_hangman_schema_ready() ) {
		return;
	}
	if ( '1.0.11' === (string) get_option( 'mmogame_db_version', '0' ) && mmogame_verify_feedback_schema() ) {
		mmogame_install_tables_hangman();
		if ( mmogame_verify_hangman_schema() ) {
			update_option( 'mmogame_db_version', '1.0.12' );
		}
	}
	if ( ! mmogame_hangman_schema_ready() ) {
		add_action( 'admin_notices', static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Hangman database upgrade failed. Check database permissions.', 'octopus-learning-games' ) . '</p></div>';
		} );
	}
}
add_action( 'admin_init', 'mmogame_upgrade_hangman_schema', 2 );

/** 1.0.12 Alone remains usable if the additive 1.0.13 migration fails. */
function mmogame_hangman_modes_ready(): bool {
	return version_compare( (string) get_option( 'mmogame_db_version', '0' ), '1.0.13', '>=' );
}

function mmogame_verify_hangman_modes_schema(): bool {
	global $wpdb;
	$attempts = $wpdb->prefix . 'mmogame_hangman_attempts';
	$series = $wpdb->prefix . 'mmogame_hangman_series';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
	$columns = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $attempts ) );
	$fields = array();
	foreach ( (array) $columns as $column ) { $fields[$column->Field] = $column; }
	if ( ! isset( $fields['seriesid'], $fields['positionnum'] ) || 'YES' !== $fields['seriesid']->Null ) {
		return false;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
	$indexes = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $attempts ) );
	$unique = array();
	foreach ( (array) $indexes as $index ) {
		if ( 'seriesword' === $index->Key_name && 0 === (int) $index->Non_unique ) {
			$unique[(int) $index->Seq_in_index] = $index->Column_name;
		}
	}
	ksort( $unique );
	if ( array_values( $unique ) !== array( 'mmogameid','numgame','auserid','seriesid','positionnum' ) ) {
		return false;
	}
	$expected = array( 'id','mmogameid','numgame','kind','player1','player2','device1','device2','sequence1','sequence2','words','roundno','rankvalue','created','closed' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
	$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $series ) );
	if ( ! is_array( $columns ) || array_diff( $expected, $columns ) ) { return false; }
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
	$indexes = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $series ) );
	foreach ( (array) $indexes as $index ) {
		if ( 'PRIMARY' === $index->Key_name && 'id' === $index->Column_name ) { return true; }
	}
	return false;
}

function mmogame_upgrade_hangman_modes_schema(): void {
	if ( ! current_user_can( 'manage_options' ) || mmogame_hangman_modes_ready() ) { return; }
	if ( '1.0.12' === (string) get_option( 'mmogame_db_version', '0' ) && mmogame_verify_hangman_schema() && mmogame_verify_feedback_schema() ) {
		mmogame_install_tables_hangman();
		if ( mmogame_verify_hangman_modes_schema() ) { update_option( 'mmogame_db_version', '1.0.13' ); }
	}
	if ( ! mmogame_hangman_modes_ready() ) {
		add_action( 'admin_notices', static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Hangman multiplayer database upgrade is incomplete. Alone remains available.', 'octopus-learning-games' ) . '</p></div>';
		} );
	}
}
add_action( 'admin_init', 'mmogame_upgrade_hangman_modes_schema', 3 );
