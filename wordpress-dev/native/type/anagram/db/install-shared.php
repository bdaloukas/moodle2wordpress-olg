<?php
/** Additive station tables for the six shared Anagram modes. */
defined('ABSPATH') || exit;

function mmogame_install_tables_anagram_shared(): void {
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $charset=$wpdb->get_charset_collate();
    $words=$wpdb->prefix.'mmogame_anagram_shared_words';
    dbDelta("CREATE TABLE $words (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        mmogameid bigint(10) NOT NULL,
        numgame bigint(10) NOT NULL,
        kind varchar(30) NOT NULL,
        device bigint(10) NOT NULL,
        roundno bigint(10) NOT NULL,
        seats smallint(2) NOT NULL,
        queryid bigint(10) NOT NULL,
        roundkey varchar(64) NOT NULL,
        layout longtext NOT NULL,
        scorea bigint(10) NOT NULL DEFAULT 0,
        scoreb bigint(10) NOT NULL DEFAULT 0,
        created bigint(10) NOT NULL,
        finished bigint(10) NOT NULL DEFAULT 0,
        retired tinyint(1) NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        UNIQUE KEY roundkey (roundkey),
        UNIQUE KEY stationword (mmogameid,numgame,kind,device,roundno),
        KEY scope (mmogameid,numgame,kind,device,id)
    ) ENGINE=InnoDB $charset;");
    $seats=$wpdb->prefix.'mmogame_anagram_shared_seats';
    dbDelta("CREATE TABLE $seats (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        mmogameid bigint(10) NOT NULL,
        numgame bigint(10) NOT NULL,
        roundid bigint(10) unsigned NOT NULL,
        auserid bigint(10) NOT NULL,
        seat smallint(2) NOT NULL,
        attemptkey varchar(64) NOT NULL,
        points bigint(10) NOT NULL DEFAULT 0,
        outcome varchar(10) NOT NULL DEFAULT '',
        PRIMARY KEY  (id),
        UNIQUE KEY attemptkey (attemptkey),
        UNIQUE KEY roundseat (roundid,seat),
        UNIQUE KEY membership (roundid,auserid),
        KEY scope (mmogameid,numgame,roundid),
        KEY player (mmogameid,numgame,auserid,id)
    ) ENGINE=InnoDB $charset;");
}
function mmogame_verify_anagram_shared_schema(): bool {
    global $wpdb;
    $specs=[
        '_anagram_shared_words'=>[['id','mmogameid','numgame','kind','device','roundno','seats','queryid','roundkey','layout','scorea','scoreb','created','finished','retired'],
            ['PRIMARY'=>['id'],'roundkey'=>['roundkey'],'stationword'=>['mmogameid','numgame','kind','device','roundno']]],
        '_anagram_shared_seats'=>[['id','mmogameid','numgame','roundid','auserid','seat','attemptkey','points','outcome'],
            ['PRIMARY'=>['id'],'attemptkey'=>['attemptkey'],'roundseat'=>['roundid','seat'],'membership'=>['roundid','auserid']]],
    ];
    foreach ($specs as $suffix=>[$fields,$keys]) {
        $table=$wpdb->prefix.'mmogame'.$suffix;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
        $actual=$wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i',$table));
        if (!is_array($actual) || array_diff($fields,$actual)) { return false; }
        $indexes=[];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
        foreach ((array)$wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i',$table)) as $row) {
            if (!(int)$row->Non_unique) { $indexes[$row->Key_name][(int)$row->Seq_in_index]=$row->Column_name; }
        }
        foreach ($keys as $name=>$columns) {
            if (!isset($indexes[$name])) { return false; }
            ksort($indexes[$name]);
            if (array_values($indexes[$name])!==$columns) { return false; }
        }
    }
    return true;
}
function mmogame_anagram_shared_schema_ready(): bool {
    return version_compare((string)get_option('mmogame_db_version','0'),'1.0.20','>=');
}
function mmogame_upgrade_anagram_shared_schema(): void {
    if (!current_user_can('manage_options') || mmogame_anagram_shared_schema_ready()) { return; }
    if ((string)get_option('mmogame_db_version','0')==='1.0.19' &&
        mmogame_verify_feedback_schema() && mmogame_verify_hangman_schema() && mmogame_verify_hangman_modes_schema() &&
        mmogame_verify_anagram_schema() && mmogame_verify_crossword_schema() && mmogame_verify_pwn_schema() &&
        mmogame_verify_snakes_schema() && mmogame_verify_syllable_schema() && mmogame_verify_wordsearch_schema()) {
        mmogame_install_tables_anagram_shared();
        if (mmogame_verify_anagram_shared_schema()) { update_option('mmogame_db_version','1.0.20'); }
    }
    if (!mmogame_anagram_shared_schema_ready()) {
        add_action('admin_notices',static function() {
            echo '<div class="notice notice-error"><p>'.esc_html__('Shared Anagram database upgrade incomplete. Existing games remain available.','octopus-learning-games').'</p></div>';
        });
    }
}
add_action('admin_init','mmogame_upgrade_anagram_shared_schema',10);
