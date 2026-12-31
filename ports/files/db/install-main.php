<?php
/**
 * WordPress custom table installer.

 * @package OctopusLearningGames
 */

defined( 'ABSPATH' ) || exit;

/**
 * Installs all custom Octopus Learning Games database tables.
 */
function mmogame_install_tables() {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset_collate = $wpdb->get_charset_collate();

	$table_mmogame = $wpdb->prefix . 'mmogame';

	$sql = 'CREATE TABLE ' . $table_mmogame . ' (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        name varchar(255) NULL,
        qbank varchar(20) NULL,
        qbankparams varchar(255) NULL,
        subcategories bigint(1) NOT NULL DEFAULT 0,
        modeparams longtext NULL,
        selection varchar(20) NULL,
        selectionsort varchar(20) NULL,
        numgame bigint(10) NOT NULL,
        type varchar(30) NOT NULL,
        mode varchar(30) NOT NULL,
        kinduser varchar(10) NOT NULL,
        enabled bigint(1) NOT NULL,
        striptags bigint(1) NOT NULL DEFAULT 0,
        specificfeedback bigint(1) NOT NULL DEFAULT 1,
        PRIMARY KEY  (id)
    ) ' . $charset_collate . ';';

	dbDelta( $sql );

	$table_mmogame_aa_users = $wpdb->prefix . 'mmogame_aa_users';

	$sql = 'CREATE TABLE ' . $table_mmogame_aa_users . ' (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        mmogameid bigint(10) NOT NULL,
        kind varchar(50) NOT NULL,
        instanceid bigint(10) NOT NULL,
        splitnum bigint(4) NOT NULL,
        lastlogin bigint(10) NOT NULL,
        sessionkey varchar(64) NOT NULL,
        sessionexpires bigint(10) NOT NULL,
        hashcompute varchar(32) NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY usercontext (mmogameid, kind, instanceid, splitnum),
        UNIQUE KEY sessionkey (sessionkey)
    ) ' . $charset_collate . ';';

	dbDelta( $sql );

	$table_mmogame_aa_avatars = $wpdb->prefix . 'mmogame_aa_avatars';

	$sql = 'CREATE TABLE ' . $table_mmogame_aa_avatars . ' (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        directory varchar(50) NOT NULL,
        filename varchar(50) NOT NULL,
        numused bigint(10) NOT NULL,
        randomkey bigint(10) NOT NULL,
        PRIMARY KEY  (id)
    ) ' . $charset_collate . ';';

	dbDelta( $sql );

	$table_mmogame_aa_users_guid = $wpdb->prefix . 'mmogame_aa_users_guid';

	$sql = 'CREATE TABLE ' . $table_mmogame_aa_users_guid . ' (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        guid varchar(50) NOT NULL,
        lastlogin bigint(10) NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY guid (guid)
    ) ' . $charset_collate . ';';

	dbDelta( $sql );

	$table_mmogame_aa_users_code = $wpdb->prefix . 'mmogame_aa_users_code';

	$sql = 'CREATE TABLE ' . $table_mmogame_aa_users_code . ' (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        mmogameid bigint(10) NOT NULL,
        code bigint(10) NOT NULL,
        grade double NULL,
        enabled bigint(1) NOT NULL,
        PRIMARY KEY  (id),
        KEY code (code)
    ) ' . $charset_collate . ';';

	dbDelta( $sql );

	$table_mmogame_aa_grades = $wpdb->prefix . 'mmogame_aa_grades';

	$sql = 'CREATE TABLE ' . $table_mmogame_aa_grades . ' (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        mmogameid bigint(10) NULL,
        numgame bigint(10) NOT NULL,
        auserid bigint(10) NULL,
        timemodified bigint(10) NOT NULL,
        avatarid bigint(10) NOT NULL,
        usercode bigint(10) NULL,
        nickname varchar(50) NOT NULL,
        colorpaletteid bigint(10) NULL,
        grade double NULL,
        numteam bigint(10) NOT NULL DEFAULT 0,
        countmastered bigint(10) NULL,
        theta double NOT NULL DEFAULT 0,
        countalone bigint(10) NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY mmogameidnumgameauserid (mmogameid, numgame, auserid),
        KEY mmogameidnumgamegrade (mmogameid, numgame, grade),
        KEY mmogameidnumgamecountmastered (mmogameid, numgame, countmastered)
    ) ' . $charset_collate . ';';

	dbDelta( $sql );

	$table_mmogame_aa_stats = $wpdb->prefix . 'mmogame_aa_stats';

	$sql = 'CREATE TABLE ' . $table_mmogame_aa_stats . ' (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        mmogameid bigint(10) NOT NULL,
        numgame bigint(10) NOT NULL,
        queryid bigint(10) NOT NULL,
        auserid bigint(10) NOT NULL,
        numteam bigint(10) NULL,
        counterror bigint(10) NOT NULL DEFAULT 0,
        timeerror bigint(10) NULL,
        countcorrect bigint(10) NOT NULL DEFAULT 0,
        countused bigint(10) NOT NULL DEFAULT 0,
        percent double NULL DEFAULT 0,
        serialcorrects bigint(10) NOT NULL DEFAULT 0,
        nextattempt bigint(10) NOT NULL,
        isvalid bigint(1) NOT NULL DEFAULT 1,
        randkey bigint(10) NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY index_unique (mmogameid, numgame, queryid, auserid, numteam),
        KEY mmogamenumgameauseridnextattempt (mmogameid, numgame, auserid, nextattempt),
        KEY mmogameidnumgameauseridqueryid (mmogameid, numgame, auserid, queryid),
        KEY mmogameidnumgameauseridsort (mmogameid, numgame, auserid, serialcorrects, countused, countcorrect, timeerror, randkey)
    ) ' . $charset_collate . ';';

	dbDelta( $sql );

	$table_mmogame_as_heuristic = $wpdb->prefix . 'mmogame_as_heuristic';

	$sql = 'CREATE TABLE ' . $table_mmogame_as_heuristic . ' (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        mmogameid bigint(10) NOT NULL,
        numgame bigint(10) NOT NULL,
        queryid bigint(10) NOT NULL,
        isvalid bigint(1) NOT NULL DEFAULT 1,
        countcorrect bigint(10) NOT NULL DEFAULT 0,
        countused bigint(10) NOT NULL DEFAULT 0,
        percent double NULL,
        PRIMARY KEY  (id),
        KEY mmogameidnumgamequeryid (mmogameid, numgame, queryid),
        KEY mmogameidnumgamepercent (mmogameid, numgame, percent)
    ) ' . $charset_collate . ';';

	dbDelta( $sql );

	$table_mmogame_aa_colorpalettes = $wpdb->prefix . 'mmogame_aa_colorpalettes';

	$sql = 'CREATE TABLE ' . $table_mmogame_aa_colorpalettes . ' (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        category varchar(50) NOT NULL,
        name varchar(50) NOT NULL,
        color1 bigint(9) NOT NULL,
        color2 bigint(9) NOT NULL,
        color3 bigint(9) NOT NULL,
        color4 bigint(9) NOT NULL,
        color5 bigint(9) NOT NULL,
        colorsort1 bigint(9) NOT NULL,
        colorsort2 bigint(9) NOT NULL,
        colorsort3 bigint(9) NOT NULL,
        colorsort4 bigint(9) NOT NULL,
        colorsort5 bigint(9) NOT NULL,
        hue double NULL,
        PRIMARY KEY  (id)
    ) ' . $charset_collate . ';';

	dbDelta( $sql );

	$table_mmogame_aa_states = $wpdb->prefix . 'mmogame_aa_states';

	$sql = 'CREATE TABLE ' . $table_mmogame_aa_states . ' (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        mmogameid bigint(10) NOT NULL,
        numgame bigint(10) NOT NULL,
        state bigint(10) NOT NULL DEFAULT 0,
        statetime double NOT NULL DEFAULT 0,
        info longtext NULL,
        hashcompute varchar(32) NOT NULL,
        countqueries bigint(10) NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        UNIQUE KEY mmogameidnumgame (mmogameid, numgame)
    ) ' . $charset_collate . ';';

	dbDelta( $sql );

	$table_mmogame_am_aduel_pairs = $wpdb->prefix . 'mmogame_am_aduel_pairs';

	$sql = 'CREATE TABLE ' . $table_mmogame_am_aduel_pairs . ' (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        mmogameid bigint(10) NOT NULL,
        numgame bigint(10) NOT NULL,
        auserid1 bigint(10) NOT NULL,
        auserid2 bigint(10) NULL,
        timestart1 bigint(10) NOT NULL DEFAULT 0,
        timestart2 bigint(10) NOT NULL DEFAULT 0,
        timeclose bigint(10) NOT NULL DEFAULT 0,
        timelimit bigint(10) NOT NULL DEFAULT 0,
        isclosed1 bigint(1) NOT NULL,
        isclosed2 bigint(1) NOT NULL,
        tools1 bigint(2) NULL DEFAULT 0,
        tools2 bigint(2) NULL DEFAULT 0,
        rankvalue1 double NULL DEFAULT 0,
        PRIMARY KEY  (id),
        KEY mmogameidnumgameauserid1isclosed1timestart1 (mmogameid, numgame, auserid1, isclosed1, timestart1),
        KEY mmogameidnumgameauserid2isclosed2timestart2 (mmogameid, numgame, auserid2, isclosed2, timestart2)
    ) ' . $charset_collate . ';';

	dbDelta( $sql );

	$table_mmogame_as_irt = $wpdb->prefix . 'mmogame_as_irt';

	$sql = 'CREATE TABLE ' . $table_mmogame_as_irt . ' (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        mmogameid bigint(10) NOT NULL,
        numgame bigint(10) NOT NULL,
        queryid bigint(10) NOT NULL,
        isvalid bigint(1) NOT NULL DEFAULT 1,
        difficulty double NOT NULL DEFAULT 0,
        timemodified bigint(10) NOT NULL,
        PRIMARY KEY  (id),
        KEY mmogameidnumgamequeryid (mmogameid, numgame, queryid),
        KEY mmogameidnumgamedifficulty (mmogameid, numgame, difficulty)
    ) ' . $charset_collate . ';';

	dbDelta( $sql );
}
