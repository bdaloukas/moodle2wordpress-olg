<?php
/** Additive Crossword tables; existing Quiz, Hangman and Anagram data are unchanged. */
defined( 'ABSPATH' ) || exit;
function mmogame_install_tables_crossword(): void {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset=$wpdb->get_charset_collate();
    $rounds=$wpdb->prefix.'mmogame_crossword_rounds';
    dbDelta("CREATE TABLE $rounds (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        mmogameid bigint(10) NOT NULL,
        numgame bigint(10) NOT NULL,
        kind varchar(20) NOT NULL,
        grid longtext NOT NULL,
        created bigint(10) NOT NULL,
        retired tinyint(1) NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        KEY scope (mmogameid,numgame,kind,id)
    ) ENGINE=InnoDB $charset;");
    $members=$wpdb->prefix.'mmogame_crossword_members';
    dbDelta("CREATE TABLE $members (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        mmogameid bigint(10) NOT NULL,
        numgame bigint(10) NOT NULL,
        roundid bigint(10) unsigned NOT NULL,
        auserid bigint(10) NOT NULL,
        device bigint(10) NOT NULL,
        seat smallint(2) NOT NULL,
        attemptkey varchar(64) NOT NULL,
        revision bigint(10) NOT NULL DEFAULT 0,
        results longtext NOT NULL,
        points smallint(4) NOT NULL DEFAULT 0,
        bonus smallint(4) NOT NULL DEFAULT 0,
        finishorder smallint(4) NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        UNIQUE KEY attemptkey (attemptkey),
        UNIQUE KEY membership (roundid,auserid),
        KEY player (mmogameid,numgame,auserid,id),
        KEY scope (mmogameid,numgame,roundid)
    ) ENGINE=InnoDB $charset;");
}
function mmogame_verify_crossword_schema(): bool {
    global $wpdb;
    $specs=array(
        '_crossword_rounds'=>array(
            'fields'=>array('id','mmogameid','numgame','kind','grid','created','retired'),
            'indexes'=>array('PRIMARY'=>array('id'))),
        '_crossword_members'=>array(
            'fields'=>array('id','mmogameid','numgame','roundid','auserid','device','seat','attemptkey','revision','results','points','bonus','finishorder'),
            'indexes'=>array('PRIMARY'=>array('id'),'attemptkey'=>array('attemptkey'),'membership'=>array('roundid','auserid'))),
    );
    foreach ($specs as $suffix=>$spec) {
        $table=$wpdb->prefix.'mmogame'.$suffix;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
        $columns=$wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i',$table));
        if (!is_array($columns)||array_diff($spec['fields'],$columns)) { return false; }
        $unique=array();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
        foreach ((array)$wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i',$table)) as $index) {
            if (0===(int)$index->Non_unique) { $unique[$index->Key_name][(int)$index->Seq_in_index]=$index->Column_name; }
        }
        foreach ($spec['indexes'] as $name=>$fields) {
            if (!isset($unique[$name])) { return false; }
            ksort($unique[$name]); if (array_values($unique[$name])!==$fields) { return false; }
        }
    }
    return true;
}
function mmogame_crossword_schema_ready(): bool {
    return version_compare((string)get_option('mmogame_db_version','0'),'1.0.15','>=');
}
function mmogame_upgrade_crossword_schema(): void {
    if (!current_user_can('manage_options')||mmogame_crossword_schema_ready()) { return; }
    if ('1.0.14'===(string)get_option('mmogame_db_version','0') && mmogame_verify_feedback_schema() &&
        mmogame_verify_hangman_schema() && mmogame_verify_hangman_modes_schema() && mmogame_verify_anagram_schema()) {
        mmogame_install_tables_crossword();
        if (mmogame_verify_crossword_schema()) { update_option('mmogame_db_version','1.0.15'); }
    }
    if (!mmogame_crossword_schema_ready()) {
        add_action('admin_notices',static function() {
            echo '<div class="notice notice-error"><p>'.esc_html__('Crossword database upgrade incomplete. Existing games remain available.','octopus-learning-games').'</p></div>';
        });
    }
}
add_action('admin_init','mmogame_upgrade_crossword_schema',5);
