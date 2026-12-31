<?php
/** Additive opt-in event capture; no reconstructed or backfilled events. */
defined('ABSPATH') || exit;

function mmogame_learning_events_schema_ready(): bool {
    return version_compare((string)get_option('mmogame_db_version','0'),'1.0.22','>=');
}

function mmogame_learning_events_enabled(): bool {
    return mmogame_learning_events_schema_ready() && '1' === (string)get_option('mmogame_learning_events_enabled','0');
}

function mmogame_install_tables_learning_events(): void {
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $table=$wpdb->prefix.'mmogame_learning_events';
    $charset=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $table (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        mmogameid bigint(10) NOT NULL,
        numgame bigint(10) NOT NULL,
        source_type varchar(24) NOT NULL,
        mode varchar(30) NOT NULL,
        roundid bigint(10) unsigned NOT NULL,
        memberid bigint(10) unsigned NOT NULL,
        auserid bigint(10) NOT NULL,
        seat smallint(2) NOT NULL,
        revision bigint(10) NOT NULL,
        event_index smallint(4) NOT NULL DEFAULT 0,
        event_type varchar(20) NOT NULL,
        outcome varchar(20) NOT NULL,
        scopekind varchar(12) NOT NULL,
        queryid bigint(10) NULL DEFAULT NULL,
        positionnum bigint(10) NULL DEFAULT NULL,
        choiceindex smallint(4) NULL DEFAULT NULL,
        iscorrect tinyint(1) NULL DEFAULT NULL,
        recordedms bigint(18) NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY eventonce (mmogameid,numgame,source_type,memberid,revision,event_index),
        KEY periodrows (mmogameid,numgame,id),
        KEY player (mmogameid,auserid,id)
    ) ENGINE=InnoDB $charset;");
}

function mmogame_verify_learning_events_schema(): bool {
    global $wpdb;
    $table=$wpdb->prefix.'mmogame_learning_events';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
    $fields=$wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i',$table));
    $required=['id','mmogameid','numgame','source_type','mode','roundid','memberid','auserid','seat','revision',
        'event_index','event_type','outcome','scopekind','queryid','positionnum','choiceindex','iscorrect','recordedms'];
    if (!is_array($fields) || array_diff($required,$fields)) {
        return false;
    }
    $indexes=[];
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
    foreach ((array)$wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i',$table)) as $r) {
        $indexes[$r->Key_name][(int)$r->Seq_in_index]=[(string)$r->Column_name,(int)$r->Non_unique];
    }
    $specs=[
        'PRIMARY'=>[['id'],0],
        'eventonce'=>[['mmogameid','numgame','source_type','memberid','revision','event_index'],0],
        'periodrows'=>[['mmogameid','numgame','id'],1],
        'player'=>[['mmogameid','auserid','id'],1],
    ];
    foreach ($specs as $name=>[$columns,$nonunique]) {
        if (!isset($indexes[$name])) {
            return false;
        }
        ksort($indexes[$name]);
        if (array_values($indexes[$name])!==array_map(static fn($field)=>[$field,$nonunique],$columns)) {
            return false;
        }
    }
    // Recording and state updates share a database transaction.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
    $status=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s',$table));
    return $status && strtolower((string)$status->Engine)==='innodb';
}

function mmogame_upgrade_learning_events_schema(): void {
    if (!current_user_can('manage_options') || mmogame_learning_events_schema_ready()) {
        return;
    }
    if ((string)get_option('mmogame_db_version','0')==='1.0.21' &&
        mmogame_verify_feedback_schema() && mmogame_verify_hangman_schema() && mmogame_verify_hangman_modes_schema() &&
        mmogame_verify_anagram_schema() && mmogame_verify_crossword_schema() && mmogame_verify_pwn_schema() &&
        mmogame_verify_snakes_schema() && mmogame_verify_syllable_schema() && mmogame_verify_wordsearch_schema() &&
        mmogame_verify_anagram_shared_schema() && mmogame_verify_quiz_collaboration_schema()) {
        mmogame_install_tables_learning_events();
        if (mmogame_verify_learning_events_schema()) {
            update_option('mmogame_db_version','1.0.22');
        }
    }
    if (!mmogame_learning_events_schema_ready()) {
        add_action('admin_notices',static function() {
            echo '<div class="notice notice-error"><p>'.esc_html__('Learning event database upgrade incomplete; check database permissions before using history or enabling recording.','octopus-learning-games').'</p></div>';
        });
    }
}
add_action('admin_init','mmogame_upgrade_learning_events_schema',12);
