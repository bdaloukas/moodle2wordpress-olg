<?php
/** Short-lived, separate rate counters for collaborative Quiz requests. */
defined('ABSPATH') || exit;

function mmogame_quiz_rate_schema_ready(): bool {
    return version_compare((string)get_option('mmogame_db_version','0'),'1.0.23','>=');
}

function mmogame_install_tables_quiz_rate(): void {
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $table=$wpdb->prefix.'mmogame_quiz_rate';
    $charset=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $table (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        bucket char(64) NOT NULL,
        hits int unsigned NOT NULL,
        expires bigint(20) unsigned NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY bucket (bucket),
        KEY expires (expires)
    ) ENGINE=InnoDB $charset;");
}

function mmogame_verify_quiz_rate_schema(): bool {
    global $wpdb;
    $table=$wpdb->prefix.'mmogame_quiz_rate';
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify actual migration metadata.
    $fields=$wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i',$table));
    if(!is_array($fields)||array_diff(['id','bucket','hits','expires'],$fields))return false;
    $indices=$wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i',$table));
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $keys=[];$unique=[];
    foreach((array)$indices as $row){
        $keys[$row->Key_name][(int)$row->Seq_in_index]=$row->Column_name;
        $unique[$row->Key_name]=(int)$row->Non_unique===0;
    }
    foreach(['PRIMARY'=>'id','bucket'=>'bucket','expires'=>'expires'] as $name=>$column){
        if(!isset($keys[$name])||array_values($keys[$name])!==[$column]||
            ($name!=='expires'&&empty($unique[$name])))return false;
    }
    return true;
}

function mmogame_upgrade_quiz_rate_schema(): void {
    if(!current_user_can('manage_options')||mmogame_quiz_rate_schema_ready())return;
    if((string)get_option('mmogame_db_version','0')==='1.0.22'&&
        mmogame_verify_quiz_collaboration_schema()&&mmogame_verify_learning_events_schema()){
        mmogame_install_tables_quiz_rate();
        if(mmogame_verify_quiz_rate_schema())update_option('mmogame_db_version','1.0.23');
    }
    if(!mmogame_quiz_rate_schema_ready())add_action('admin_notices',static function(){
        echo '<div class="notice notice-error"><p>'.esc_html__('Quiz collaboration database upgrade incomplete; existing games remain available.','octopus-learning-games').'</p></div>';
    });
}
add_action('admin_init','mmogame_upgrade_quiz_rate_schema',13);
