<?php
if(PHP_SAPI!=='cli')exit(1);
$tmp=sys_get_temp_dir().DIRECTORY_SEPARATOR.'olg-quiz-collab-migrate-'.bin2hex(random_bytes(5));
mkdir($tmp.'/wp-admin/includes',0777,true);file_put_contents($tmp.'/wp-admin/includes/upgrade.php','<?php');
define('ABSPATH',$tmp.'/');
$version='1.0.20';
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
function get_option($key,$default='0'){global $version;return $version;}
function update_option($key,$value){global $version;$version=$value;}
function add_action(...$args){}
function mmogame_quiz_rate_schema_ready(){global $version;return version_compare($version,'1.0.23','>=');}
function current_user_can($permission){return $permission==='manage_options';}
function mmogame_verify_feedback_schema(){return true;}
function mmogame_verify_hangman_schema(){return true;}
function mmogame_verify_hangman_modes_schema(){return true;}
function mmogame_verify_anagram_schema(){return true;}
function mmogame_verify_crossword_schema(){return true;}
function mmogame_verify_pwn_schema(){return true;}
function mmogame_verify_snakes_schema(){return true;}
function mmogame_verify_syllable_schema(){return true;}
function mmogame_verify_wordsearch_schema(){return true;}
function mmogame_verify_anagram_shared_schema(){return true;}
function dbDelta($sql){global $wpdb;if(strpos($sql,'_quiz_collaboration')!==false)$wpdb->exists=$wpdb->can;}
class MockQuizCollabMigration {
    public $prefix='wp_', $exists=false,$can=false,$unique=false;
    public function prepare($sql,...$params){return array_merge([$sql],$params);}
    public function get_charset_collate(){return 'DEFAULT CHARACTER SET utf8mb4';}
    public function get_col($q){return $this->exists?['id','mmogameid','numgame','mode','state','created','modified']:[];}
    public function get_results($q){
        $indices=[(object)['Non_unique'=>0,'Key_name'=>'PRIMARY','Seq_in_index'=>1,'Column_name'=>'id']];
        if($this->unique)foreach(['mmogameid','numgame'] as $i=>$field)$indices[]=(object)['Non_unique'=>0,'Key_name'=>'gameperiod','Seq_in_index'=>$i+1,'Column_name'=>$field];
        return $indices;
    }
}
$wpdb=new MockQuizCollabMigration();$root=rtrim($argv[1],'/\\');
try{
    require_once $root.'/type/quiz/db/install-collaboration.php';
    mmogame_upgrade_quiz_collaboration_schema();check($version==='1.0.20','Failure retains prior schema');
    $wpdb->can=true;mmogame_upgrade_quiz_collaboration_schema();check($version==='1.0.20','Missing unique index rejected');
    $wpdb->unique=true;mmogame_upgrade_quiz_collaboration_schema();check($version==='1.0.21','Migration succeeded');
    check(!mmogame_quiz_collaboration_enabled(),'Rate limit schema must be ready');
    $version='1.0.23';check(mmogame_quiz_collaboration_enabled(),'Available without a development switch');
    $version='1.0.21';
    mmogame_upgrade_quiz_collaboration_schema();check($version==='1.0.21','Idempotent');
    echo "PASS: Quiz collaboration additive migration 1.0.20 -> 1.0.21, unique index and production schema gate\n";
}finally{unlink($tmp.'/wp-admin/includes/upgrade.php');rmdir($tmp.'/wp-admin/includes');rmdir($tmp.'/wp-admin');rmdir($tmp);}
