<?php
if (PHP_SAPI!=='cli') { exit(1); }
$tmp=sys_get_temp_dir().DIRECTORY_SEPARATOR.'olg-anagram_shared-migrate-'.bin2hex(random_bytes(5));
mkdir($tmp.'/wp-admin/includes',0777,true);file_put_contents($tmp.'/wp-admin/includes/upgrade.php','<?php');
define('ABSPATH',$tmp.'/');
$version='1.0.19';
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
function get_option($key,$default='0'){global $version;return $version;}
function update_option($key,$value){global $version;$version=$value;}
function add_action(...$args){}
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
function dbDelta($sql){global $wpdb;if(strpos($sql,'_anagram_shared_words')!==false)$wpdb->rounds=$wpdb->can;elseif(strpos($sql,'_anagram_shared_seats')!==false)$wpdb->members=$wpdb->can;else check(false,'Unexpected table');}
class MockAnagramSharedMigration {
    public $prefix='wp_', $rounds=false,$members=false,$can=false,$unique=false;
    public function prepare($sql,...$params){return array_merge(array($sql),$params);}
    public function get_charset_collate(){return 'DEFAULT CHARACTER SET utf8mb4';}
    public function get_col($q){
        if(str_ends_with($q[1],'_anagram_shared_words'))return $this->rounds?array('id','mmogameid','numgame','kind','device','roundno','seats','queryid','roundkey','layout','scorea','scoreb','created','finished','retired'):array();
        return $this->members?array('id','mmogameid','numgame','roundid','auserid','seat','attemptkey','points','outcome'):array();
    }
    public function get_results($q){
        $indices=array((object)array('Non_unique'=>0,'Key_name'=>'PRIMARY','Seq_in_index'=>1,'Column_name'=>'id'));
        if(str_ends_with($q[1],'_anagram_shared_words')){
            $indices[]=(object)array('Non_unique'=>0,'Key_name'=>'roundkey','Seq_in_index'=>1,'Column_name'=>'roundkey');
            if($this->unique)foreach(array('mmogameid','numgame','kind','device','roundno') as $i=>$field)$indices[]=(object)array('Non_unique'=>0,'Key_name'=>'stationword','Seq_in_index'=>$i+1,'Column_name'=>$field);
        }elseif(str_ends_with($q[1],'_anagram_shared_seats')){
            $indices[]=(object)array('Non_unique'=>0,'Key_name'=>'attemptkey','Seq_in_index'=>1,'Column_name'=>'attemptkey');
            if($this->unique)foreach(array('roundid','auserid') as $i=>$field)$indices[]=(object)array('Non_unique'=>0,'Key_name'=>'membership','Seq_in_index'=>$i+1,'Column_name'=>$field);
            if($this->unique)foreach(array('roundid','seat') as $i=>$field)$indices[]=(object)array('Non_unique'=>0,'Key_name'=>'roundseat','Seq_in_index'=>$i+1,'Column_name'=>$field);
        }
        return $indices;
    }
}
$wpdb=new MockAnagramSharedMigration();$root=rtrim($argv[1],'/\\');
try{
    require_once $root.'/type/anagram/db/install-shared.php';
    mmogame_upgrade_anagram_shared_schema();check($version==='1.0.19'&&!mmogame_anagram_shared_schema_ready(),'Failure retains old playable schema');
    $wpdb->can=true;mmogame_upgrade_anagram_shared_schema();check($version==='1.0.19','Missing unique index rejected');
    $wpdb->unique=true;mmogame_upgrade_anagram_shared_schema();check($version==='1.0.20'&&mmogame_anagram_shared_schema_ready(),'Additive migration verified');
    mmogame_upgrade_anagram_shared_schema();check($version==='1.0.20','Idempotent');
    echo "PASS: AnagramShared additive schema 1.0.19 -> 1.0.20, failure and index guards\n";
}finally{unlink($tmp.'/wp-admin/includes/upgrade.php');rmdir($tmp.'/wp-admin/includes');rmdir($tmp.'/wp-admin');rmdir($tmp);}
