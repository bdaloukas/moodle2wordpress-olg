<?php
if(PHP_SAPI!=='cli')exit(1);
$tmp=sys_get_temp_dir().DIRECTORY_SEPARATOR.'olg-quiz-rate-migrate-'.bin2hex(random_bytes(5));
mkdir($tmp.'/wp-admin/includes',0777,true);file_put_contents($tmp.'/wp-admin/includes/upgrade.php','<?php');
define('ABSPATH',$tmp.'/');
$version='1.0.22';$admin=true;
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
function get_option($key,$default='0'){global $version;return $version;}
function update_option($key,$value){global $version;$version=$value;}
function add_action(...$args){}
function current_user_can($permission){global $admin;return $permission==='manage_options'&&$admin;}
function mmogame_verify_quiz_collaboration_schema(){return true;}
function mmogame_verify_learning_events_schema(){return true;}
function dbDelta($sql){global $wpdb;if(strpos($sql,'_quiz_rate')!==false)$wpdb->exists=$wpdb->can;}
class RateMigration {
    public $prefix='wp_', $exists=false,$can=false,$unique=false,$expiry=false;
    public function prepare($sql,...$params){return array_merge([$sql],$params);}
    public function get_charset_collate(){return 'DEFAULT CHARACTER SET utf8mb4';}
    public function get_col($q){return $this->exists?['id','bucket','hits','expires']:[];}
    public function get_results($q){
        $indices=[(object)['Non_unique'=>0,'Key_name'=>'PRIMARY','Seq_in_index'=>1,'Column_name'=>'id']];
        if($this->unique)$indices[]=(object)['Non_unique'=>0,'Key_name'=>'bucket','Seq_in_index'=>1,'Column_name'=>'bucket'];
        if($this->expiry)$indices[]=(object)['Non_unique'=>1,'Key_name'=>'expires','Seq_in_index'=>1,'Column_name'=>'expires'];
        return $indices;
    }
}
$wpdb=new RateMigration();$root=rtrim($argv[1],'/\\');
try{
    require_once $root.'/type/quiz/db/install-rate.php';
    $admin=false;$wpdb->can=true;mmogame_upgrade_quiz_rate_schema();check(!$wpdb->exists,'Unauthorized migration rejected');
    $admin=true;$wpdb->can=false;mmogame_upgrade_quiz_rate_schema();check($version==='1.0.22','Failed DDL retains version');
    $wpdb->can=true;mmogame_upgrade_quiz_rate_schema();check($version==='1.0.22','Missing unique key rejected');
    $wpdb->unique=true;mmogame_upgrade_quiz_rate_schema();check($version==='1.0.22','Missing expiry key rejected');
    $wpdb->expiry=true;mmogame_upgrade_quiz_rate_schema();check($version==='1.0.23'&&mmogame_quiz_rate_schema_ready(),'Verified upgrade');
    mmogame_upgrade_quiz_rate_schema();check($version==='1.0.23','Idempotent');
    echo "PASS: Additive rate-table migration 1.0.22 -> 1.0.23, authorization, failed DDL, keys and idempotence\n";
}finally{unlink($tmp.'/wp-admin/includes/upgrade.php');rmdir($tmp.'/wp-admin/includes');rmdir($tmp.'/wp-admin');rmdir($tmp);}
