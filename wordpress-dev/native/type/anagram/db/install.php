<?php
/** Additive Anagram tables, without rewriting existing Quiz/Hangman history. @package OctopusLearningGames */
defined( 'ABSPATH' ) || exit;

function mmogame_install_tables_anagram(): void {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();
	$rounds = $wpdb->prefix . 'mmogame_anagram_rounds';
	dbDelta( "CREATE TABLE $rounds (
		id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
		mmogameid bigint(10) NOT NULL,
		numgame bigint(10) NOT NULL,
		kind varchar(10) NOT NULL,
		player1 bigint(10) NOT NULL,
		player2 bigint(10) NOT NULL DEFAULT 0,
		device1 bigint(10) NOT NULL,
		device2 bigint(10) NOT NULL DEFAULT 0,
		sequence1 bigint(10) NOT NULL,
		sequence2 bigint(10) NOT NULL DEFAULT 0,
		words longtext NOT NULL,
		wordcount bigint(4) NOT NULL,
		rankvalue double NOT NULL DEFAULT 0,
		created bigint(10) NOT NULL,
		retired bigint(1) NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		KEY scope (mmogameid,numgame,kind,id),
		KEY firstplayer (mmogameid,numgame,player1,id),
		KEY secondplayer (mmogameid,numgame,player2,id)
	) $charset;" );
	$attempts = $wpdb->prefix . 'mmogame_anagram_attempts';
	dbDelta( "CREATE TABLE $attempts (
		id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
		mmogameid bigint(10) NOT NULL,
		numgame bigint(10) NOT NULL,
		auserid bigint(10) NOT NULL,
		roundid bigint(10) unsigned NOT NULL,
		positionnum bigint(4) NOT NULL,
		queryid bigint(10) NOT NULL,
		attemptkey varchar(64) NOT NULL,
		revision bigint(10) NOT NULL DEFAULT 0,
		board longtext NOT NULL,
		submitted longtext NOT NULL,
		result varchar(10) NOT NULL DEFAULT 'open',
		timecreated bigint(10) NOT NULL,
		timeanswer bigint(10) NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		UNIQUE KEY attemptkey (attemptkey),
		UNIQUE KEY roundword (mmogameid,numgame,auserid,roundid,positionnum),
		KEY opponent (mmogameid,numgame,roundid,positionnum,auserid),
		KEY mastery (mmogameid,numgame,auserid,queryid,id)
	) $charset;" );
}

function mmogame_verify_anagram_schema(): bool {
	global $wpdb;
	$tables = array(
		'_anagram_rounds'=>array(
			'fields'=>array('id','mmogameid','numgame','kind','player1','player2','device1','device2','sequence1','sequence2','words','wordcount','rankvalue','created','retired'),
			'indexes'=>array('PRIMARY'=>array('id')) ),
		'_anagram_attempts'=>array(
			'fields'=>array('id','mmogameid','numgame','auserid','roundid','positionnum','queryid','attemptkey','revision','board','submitted','result','timecreated','timeanswer'),
			'indexes'=>array('PRIMARY'=>array('id'),'attemptkey'=>array('attemptkey'),'roundword'=>array('mmogameid','numgame','auserid','roundid','positionnum')) ),
	);
	foreach ( $tables as $suffix=>$spec ) {
		$table = $wpdb->prefix . 'mmogame' . $suffix;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
		$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
		if ( ! is_array( $columns ) || array_diff( $spec['fields'], $columns ) ) { return false; }
		$unique = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $table ) ) as $index ) {
			if ( 0 === (int) $index->Non_unique ) { $unique[$index->Key_name][(int)$index->Seq_in_index] = $index->Column_name; }
		}
		foreach ( $spec['indexes'] as $name=>$fields ) {
			if ( ! isset( $unique[$name] ) ) { return false; }
			ksort( $unique[$name] );
			if ( array_values( $unique[$name] ) !== $fields ) { return false; }
		}
	}
	return true;
}

function mmogame_anagram_schema_ready(): bool {
	return version_compare( (string) get_option( 'mmogame_db_version', '0' ), '1.0.14', '>=' );
}
function mmogame_upgrade_anagram_schema(): void {
	if ( ! current_user_can( 'manage_options' ) || mmogame_anagram_schema_ready() ) { return; }
	if ( '1.0.13' === (string) get_option( 'mmogame_db_version', '0' ) &&
		mmogame_verify_feedback_schema() && mmogame_verify_hangman_schema() && mmogame_verify_hangman_modes_schema() ) {
		mmogame_install_tables_anagram();
		if ( mmogame_verify_anagram_schema() ) { update_option( 'mmogame_db_version', '1.0.14' ); }
	}
	if ( ! mmogame_anagram_schema_ready() ) {
		add_action( 'admin_notices', static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Anagram database upgrade incomplete. Existing games remain available.', 'octopus-learning-games' ) . '</p></div>';
		} );
	}
}
add_action( 'admin_init', 'mmogame_upgrade_anagram_schema', 4 );
