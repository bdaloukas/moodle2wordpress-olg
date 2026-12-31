<?php
/** Isolated mock migration check, never connects to WordPress/MySQL. */
if (PHP_SAPI !== 'cli') { exit(1); }
$tmp=sys_get_temp_dir().DIRECTORY_SEPARATOR.'olg-migration-'.bin2hex(random_bytes(6));
mkdir($tmp.'/wp-admin/includes',0777,true);
file_put_contents($tmp.'/wp-admin/includes/upgrade.php','<?php // mock');
define('ABSPATH',$tmp.'/');
$version='1.0.10';
$notices=array();
function add_action($name,$callback,$priority=10) { global $notices; if ($name==='admin_notices') {$notices[]=$callback;} }
function current_user_can($permission) { return $permission==='manage_options'; }
function get_option($name,$default='0') { global $version; return $version; }
function update_option($name,$value) { global $version; $version=$value; }
function check($ok,$msg) { if (!$ok) throw new RuntimeException($msg); }
function dbDelta($sql) {
    global $wpdb;
    if (strpos($sql,'CREATE TABLE wp_mmogame_hangman_attempts')!==false) {
        $wpdb->attemptTable=$wpdb->canInstall;
        $wpdb->newColumns=$wpdb->canInstall && $wpdb->canModes;
        check(strpos($sql,'seriesid bigint(10) unsigned NULL DEFAULT NULL')!==false,'Legacy Alone rows remain nullable');
    } elseif (strpos($sql,'CREATE TABLE wp_mmogame_hangman_series')!==false) {
        $wpdb->seriesTable=$wpdb->canModes && $wpdb->canInstall;
    } elseif (strpos($sql,'CREATE TABLE wp_mmogame_anagram_rounds')!==false) {
        $wpdb->anagramRounds=$wpdb->canAnagram;
    } elseif (strpos($sql,'CREATE TABLE wp_mmogame_anagram_attempts')!==false) {
        $wpdb->anagramAttempts=$wpdb->canAnagram;
    } else { check(false,'Unexpected schema'); }
}
class MockHangmanMigrationDb {
    public $prefix='wp_', $feedback=false, $specific=false, $canInstall=false, $attemptTable=false, $canModes=false, $newColumns=false, $seriesTable=false, $anagramRounds=false, $anagramAttempts=false, $canAnagram=false, $anagramUnique=true;
    public function prepare($sql,...$params) {return array_merge(array($sql),$params);}
    public function get_var($q) {return $q[2]==='feedback'?($this->feedback?'feedback':null):($this->specific?'specificfeedback':null);}
    public function query($q) {if(strpos($q[0],'specificfeedback')!==false)$this->specific=true;else $this->feedback=true;}
    public function get_charset_collate(){return 'DEFAULT CHARACTER SET utf8mb4';}
    public function get_col($q) {
        if (substr($q[1],-15)==='_anagram_rounds') { return $this->anagramRounds?array('id','mmogameid','numgame','kind','player1','player2','device1','device2','sequence1','sequence2','words','wordcount','rankvalue','created','retired'):array(); }
        if (substr($q[1],-17)==='_anagram_attempts') { return $this->anagramAttempts?array('id','mmogameid','numgame','auserid','roundid','positionnum','queryid','attemptkey','revision','board','submitted','result','timecreated','timeanswer'):array(); }
        if (substr($q[1],-7)==='_series') { return $this->seriesTable?array('id','mmogameid','numgame','kind','player1','player2','device1','device2','sequence1','sequence2','words','roundno','rankvalue','created','closed'):array(); }
        $columns=$this->attemptTable?array('id','mmogameid','numgame','auserid','queryid','attemptkey','concept','clue','lang','letters','errors','timecreated','timeanswer','iscorrect','score'):array();
        return $this->newColumns?array_merge($columns,array('seriesid','positionnum')):$columns;
    }
    public function get_results($q) {
        if (strpos($q[0],'SHOW COLUMNS')!==false) {
            return array_map(static function($field){return (object)array('Field'=>$field,'Null'=>$field==='seriesid'?'YES':'NO');},$this->get_col($q));
        }
        $indexes=array((object)array('Non_unique'=>0,'Key_name'=>'PRIMARY','Seq_in_index'=>1,'Column_name'=>'id'));
        if (substr($q[1],-15)==='_anagram_rounds') {return $this->anagramRounds?$indexes:array();}
        if (substr($q[1],-17)==='_anagram_attempts') {
            if (!$this->anagramAttempts) {return array();}
            $indexes[]=(object)array('Non_unique'=>0,'Key_name'=>'attemptkey','Seq_in_index'=>1,'Column_name'=>'attemptkey');
            if ($this->anagramUnique) foreach (array('mmogameid','numgame','auserid','roundid','positionnum') as $i=>$field)
                $indexes[]=(object)array('Non_unique'=>0,'Key_name'=>'roundword','Seq_in_index'=>$i+1,'Column_name'=>$field);
            return $indexes;
        }
        if (substr($q[1],-7)==='_series') {return $this->seriesTable?$indexes:array();}
        $indexes[]=(object)array('Non_unique'=>0,'Key_name'=>'attemptkey','Seq_in_index'=>1,'Column_name'=>'attemptkey');
        if ($this->newColumns) { foreach (array('mmogameid','numgame','auserid','seriesid','positionnum') as $i=>$field) {
            $indexes[]=(object)array('Non_unique'=>0,'Key_name'=>'seriesword','Seq_in_index'=>$i+1,'Column_name'=>$field);
        } }
        return $indexes;
    }
}
$wpdb=new MockHangmanMigrationDb();
$root=rtrim($argv[1]??dirname(__DIR__).'/files','/\\');
try {
    require_once $root.'/db/upgrade-feedback.php';
    require_once $root.'/type/hangman/db/install.php';
    check(!mmogame_feedback_schema_ready(),'Old quiz schema not ready');
    mmogame_upgrade_feedback_schema();
    check($version==='1.0.11'&&mmogame_feedback_schema_ready(),'Feedback migration finishes at 1.0.11, not 1.0.12');
    mmogame_upgrade_hangman_schema();
    check($version==='1.0.11'&&mmogame_feedback_schema_ready()&&!mmogame_hangman_schema_ready(),'Failed Hangman creation does not disable quiz or advance version');
    $wpdb->canInstall=true;
    mmogame_upgrade_hangman_schema();
    check($version==='1.0.12'&&mmogame_hangman_schema_ready(),'Successful table verification advances version');
    mmogame_upgrade_hangman_schema();
    check($version==='1.0.12','Idempotent migration');
    mmogame_upgrade_hangman_modes_schema();
    check($version==='1.0.12' && !mmogame_hangman_modes_ready() && mmogame_hangman_schema_ready(),'Failed modes upgrade preserves Alone');
    $wpdb->canModes=true;
    mmogame_upgrade_hangman_modes_schema();
    check($version==='1.0.13' && mmogame_hangman_modes_ready(),'Modes migration completed');
    mmogame_upgrade_hangman_modes_schema();
    check($version==='1.0.13','Modes idempotence');
    require_once $root.'/type/anagram/db/install.php';
    mmogame_upgrade_anagram_schema();
    check($version==='1.0.13' && !mmogame_anagram_schema_ready() && mmogame_hangman_modes_ready(),'Failed Anagram migration preserves Hangman');
    $wpdb->canAnagram=true;$wpdb->anagramUnique=false;
    mmogame_upgrade_anagram_schema();
    check($version==='1.0.13','Missing unique index prevents upgrade');
    $wpdb->anagramUnique=true;
    mmogame_upgrade_anagram_schema();
    check($version==='1.0.14' && mmogame_anagram_schema_ready(),'Anagram migration verified');
    mmogame_upgrade_anagram_schema();
    check($version==='1.0.14','Anagram upgrade idempotent');
    echo "PASS: mock additive migration 1.0.10 -> 1.0.11 -> 1.0.12 -> 1.0.13 -> 1.0.14 and failure guard\n";
} finally {
    unlink($tmp.'/wp-admin/includes/upgrade.php');
    rmdir($tmp.'/wp-admin/includes');rmdir($tmp.'/wp-admin');rmdir($tmp);
}
