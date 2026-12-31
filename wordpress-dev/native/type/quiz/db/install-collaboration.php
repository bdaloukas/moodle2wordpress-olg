<?php
/** Additive storage for experimental Quiz collaboration. */
defined('ABSPATH') || exit;
function mmogame_quiz_collaboration_schema_ready(): bool {
    return version_compare((string)get_option('mmogame_db_version','0'),'1.0.21','>=');
}
function mmogame_quiz_collaboration_enabled(): bool {
    return defined('MMOGAME_QUIZ_COLLABORATION_DEV') && MMOGAME_QUIZ_COLLABORATION_DEV === true && mmogame_quiz_collaboration_schema_ready();
}
function mmogame_install_tables_quiz_collaboration(): void {
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $table=$wpdb->prefix.'mmogame_quiz_collaboration';
    $charset=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $table (
        id bigint(10) unsigned NOT NULL AUTO_INCREMENT,
        mmogameid bigint(10) NOT NULL,
        numgame bigint(10) NOT NULL,
        mode varchar(20) NOT NULL,
        state longtext NOT NULL,
        created bigint(10) NOT NULL,
        modified bigint(10) NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY gameperiod (mmogameid,numgame)
    ) ENGINE=InnoDB $charset;");
}
function mmogame_verify_quiz_collaboration_schema(): bool {
    global $wpdb;
    $table=$wpdb->prefix.'mmogame_quiz_collaboration';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
    $fields=$wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i',$table));
    if(!is_array($fields)||array_diff(['id','mmogameid','numgame','mode','state','created','modified'],$fields))return false;
    $indexes=[];
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
    foreach((array)$wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i',$table)) as $r) {
        if(!(int)$r->Non_unique)$indexes[$r->Key_name][(int)$r->Seq_in_index]=$r->Column_name;
    }
    foreach(['PRIMARY'=>['id'],'gameperiod'=>['mmogameid','numgame']] as $name=>$cols) {
        if(!isset($indexes[$name]))return false;
        ksort($indexes[$name]);if(array_values($indexes[$name])!==$cols)return false;
    }
    return true;
}
function mmogame_upgrade_quiz_collaboration_schema(): void {
    if(!current_user_can('manage_options')||mmogame_quiz_collaboration_schema_ready())return;
    if((string)get_option('mmogame_db_version','0')==='1.0.20'&&
        mmogame_verify_feedback_schema()&&mmogame_verify_hangman_schema()&&mmogame_verify_hangman_modes_schema()&&
        mmogame_verify_anagram_schema()&&mmogame_verify_crossword_schema()&&mmogame_verify_pwn_schema()&&
        mmogame_verify_snakes_schema()&&mmogame_verify_syllable_schema()&&mmogame_verify_wordsearch_schema()&&
        mmogame_verify_anagram_shared_schema()) {
        mmogame_install_tables_quiz_collaboration();
        if(mmogame_verify_quiz_collaboration_schema())update_option('mmogame_db_version','1.0.21');
    }
    if(!mmogame_quiz_collaboration_schema_ready())add_action('admin_notices',static function(){
        echo '<div class="notice notice-error"><p>'.esc_html__('Quiz collaboration database upgrade incomplete; existing games remain available.','octopus-learning-games').'</p></div>';
    });
}
add_action('admin_init','mmogame_upgrade_quiz_collaboration_schema',11);
