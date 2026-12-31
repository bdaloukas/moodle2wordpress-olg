<?php
/**
 * Generated WordPress custom table installer.
 *
 * Do not edit manually. Regenerate from XML files.
 *
 * @package OctopusLearningGames
 */

defined( 'ABSPATH' ) || exit;

/**
 * Install all custom Octopus Learning Games database tables.
 *
 * @return void
 */
function mmogame_install_tables_extra() {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset_collate = $wpdb->get_charset_collate();

	// Custom tables for WordPress.

	$table_mmogame_qb_questions = $wpdb->prefix . 'mmogame_qb_questions';

	$sql = 'CREATE TABLE ' . $table_mmogame_qb_questions . ' (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        name varchar(255) NULL,
        questiontext longtext NULL,
        generalfeedback longtext NULL,
        qtype varchar(20) NULL,
        questioncategoryid bigint(10) NULL,
        timecreated bigint(10) NOT NULL,
        timemodified bigint(10) NOT NULL,
        PRIMARY KEY  (id),
        KEY questioncategoryid (questioncategoryid)
    ) ' . $charset_collate . ';';

	dbDelta( $sql );

	$table_mmogame_qb_questions_answers = $wpdb->prefix . 'mmogame_qb_questions_answers';

	$sql = 'CREATE TABLE ' . $table_mmogame_qb_questions_answers . ' (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        questionid bigint(10) NOT NULL,
        answertext longtext NULL,
        feedback longtext NULL,
        fraction double NOT NULL,
        PRIMARY KEY  (id),
        KEY questionidfractionid (questionid, fraction, id)
    ) ' . $charset_collate . ';';

	dbDelta( $sql );

	$table_mmogame_qb_questioncategories = $wpdb->prefix . 'mmogame_qb_questioncategories';

	$sql = 'CREATE TABLE ' . $table_mmogame_qb_questioncategories . ' (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        name varchar(190) NULL,
        parent bigint(10) NOT NULL,
        PRIMARY KEY  (id),
        KEY parentname (parent, name)
    ) ' . $charset_collate . ';';

	dbDelta( $sql );
}
