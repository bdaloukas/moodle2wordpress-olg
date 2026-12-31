<?php
/** Additive WordSearch storage: one private engine state per station, one member per seat. */
defined( 'ABSPATH' ) || exit;

function mmogame_install_tables_wordsearch(): void {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $rounds = $wpdb->prefix . 'mmogame_wordsearch_rounds';
    dbDelta("CREATE TABLE $rounds (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        mmogameid bigint(10) NOT NULL,
        numgame bigint(10) NOT NULL,
        kind varchar(30) NOT NULL,
        device bigint(10) NOT NULL,
        leader smallint(2) NOT NULL,
        roundno bigint(10) NOT NULL,
        layout longtext NOT NULL,
        duelid bigint(10) unsigned NULL DEFAULT NULL,
        created bigint(10) NOT NULL,
        finished bigint(10) NOT NULL DEFAULT 0,
        retired tinyint(1) NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        UNIQUE KEY duelclaim (duelid),
        KEY scope (mmogameid,numgame,kind,finished,id)
    ) ENGINE=InnoDB $charset;");
    $members = $wpdb->prefix . 'mmogame_wordsearch_members';
    dbDelta("CREATE TABLE $members (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        mmogameid bigint(10) NOT NULL,
        numgame bigint(10) NOT NULL,
        roundid bigint(10) unsigned NOT NULL,
        auserid bigint(10) NOT NULL,
        seat smallint(2) NOT NULL,
        attemptkey varchar(64) NOT NULL,
        revision bigint(10) NOT NULL DEFAULT 0,
        points bigint(10) NOT NULL DEFAULT 0,
        mistakes bigint(10) NOT NULL DEFAULT 0,
        bonus bigint(10) NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        UNIQUE KEY attemptkey (attemptkey),
        UNIQUE KEY membership (roundid,auserid),
        UNIQUE KEY roundseat (roundid,seat),
        KEY player (mmogameid,numgame,auserid,id),
        KEY scope (mmogameid,numgame,roundid)
    ) ENGINE=InnoDB $charset;");
}

function mmogame_verify_wordsearch_schema(): bool {
    global $wpdb;
    $specs = [
        '_wordsearch_rounds' => [
            'fields' => ['id','mmogameid','numgame','kind','device','leader','roundno','layout','duelid','created','finished','retired'],
            'indexes' => ['PRIMARY'=>['id'],'duelclaim'=>['duelid']],
        ],
        '_wordsearch_members' => [
            'fields' => ['id','mmogameid','numgame','roundid','auserid','seat','attemptkey','revision','points','mistakes','bonus'],
            'indexes' => ['PRIMARY'=>['id'],'attemptkey'=>['attemptkey'],'membership'=>['roundid','auserid'],'roundseat'=>['roundid','seat']],
        ],
    ];
    foreach ($specs as $suffix=>$spec) {
        $table = $wpdb->prefix . 'mmogame' . $suffix;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
        $columns = $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i',$table));
        if (!is_array($columns) || array_diff($spec['fields'],$columns)) { return false; }
        $indexes = [];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
        foreach ((array)$wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i',$table)) as $index) {
            if ((int)$index->Non_unique === 0) { $indexes[$index->Key_name][(int)$index->Seq_in_index] = $index->Column_name; }
        }
        foreach ($spec['indexes'] as $name=>$fields) {
            if (!isset($indexes[$name])) { return false; }
            ksort($indexes[$name]);
            if (array_values($indexes[$name]) !== $fields) { return false; }
        }
    }
    return true;
}

function mmogame_wordsearch_schema_ready(): bool {
    return version_compare((string)get_option('mmogame_db_version','0'),'1.0.19','>=');
}

function mmogame_upgrade_wordsearch_schema(): void {
    if (!current_user_can('manage_options') || mmogame_wordsearch_schema_ready()) { return; }
    if ((string)get_option('mmogame_db_version','0') === '1.0.18' &&
        mmogame_verify_feedback_schema() && mmogame_verify_hangman_schema() &&
        mmogame_verify_hangman_modes_schema() && mmogame_verify_anagram_schema() && mmogame_verify_crossword_schema() && mmogame_verify_pwn_schema() && mmogame_verify_snakes_schema() && mmogame_verify_syllable_schema()) {
        mmogame_install_tables_wordsearch();
        if (mmogame_verify_wordsearch_schema()) { update_option('mmogame_db_version','1.0.19'); }
    }
    if (!mmogame_wordsearch_schema_ready()) {
        add_action('admin_notices',static function() {
            echo '<div class="notice notice-error"><p>'.esc_html__('WordSearch database upgrade incomplete. Existing games remain available.','octopus-learning-games').'</p></div>';
        });
    }
}
add_action('admin_init','mmogame_upgrade_wordsearch_schema',9);
