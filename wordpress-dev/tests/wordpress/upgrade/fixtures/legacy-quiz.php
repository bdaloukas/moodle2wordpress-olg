<?php
/**
 * WordPress custom table installer.

 * @package OctopusLearningGames
 */

defined( 'ABSPATH' ) || exit;

/**
 * Installs all custom Octopus Learning Games database tables.
 */
function olg_legacy_mmogame_install_tables_quiz() {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset_collate = $wpdb->get_charset_collate();

	$table_mmogame_quiz_attempts = $wpdb->prefix . 'mmogame_quiz_attempts';

	$sql = 'CREATE TABLE ' . $table_mmogame_quiz_attempts . ' (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        mmogameid bigint(10) NULL,
        auserid bigint(10) NOT NULL,
        numgame bigint(10) NOT NULL DEFAULT 0,
        numteam bigint(10) NOT NULL DEFAULT 0,
        numattempt bigint(10) NOT NULL,
        numqueryround bigint(10) NOT NULL DEFAULT 0,
        queryid bigint(10) NOT NULL,
        useranswerid bigint(10) NULL,
        useranswer varchar(100) NULL,
        iscorrect bigint(1) NULL,
        layout longtext NULL,
        timestart bigint(10) NULL,
        timeclose bigint(10) NOT NULL,
        timeanswer bigint(10) NOT NULL,
        grade double NULL,
        theta double NULL,
        difficulty double NULL,
        tools bigint(2) NULL DEFAULT 0,
        attemptkey varchar(64) NOT NULL,
        PRIMARY KEY  (id),
        KEY mmogameidnumgameauseridtimeanswer (mmogameid, numgame, auserid, timeanswer),
        KEY auseridmmogameidattemptkey (auserid, mmogameid, attemptkey),
        KEY mmogameidnumgamenumteamauseridtimeanswernumattempt (mmogameid, numgame, numteam, auserid, timeanswer, numattempt),
        KEY mmogameidnumgamenumteamnumattemptauserid  (mmogameid, numgame, numteam, numattempt, auserid)
    ) ' . $charset_collate . ';';

	dbDelta( $sql );
}
