<?php
require_once __DIR__.'/wp-platform-stubs.php';
/** Verify additive migration and the actual event persistence contract with a fake DB. */
$dir=sys_get_temp_dir().'/olg-events-'.bin2hex(random_bytes(6));
mkdir($dir.'/wp-admin/includes',0777,true);
file_put_contents($dir.'/wp-admin/includes/upgrade.php','<?php // mock');
define('ABSPATH',$dir.'/');
define('DB_NAME','olg-test');
$root=rtrim($argv[1],'/\\');
$options=['mmogame_db_version'=>'1.0.21'];
$allowed=true;
function get_option($k,$default=false) { global $options;return $options[$k]??$default; }
function update_option($k,$v) { global $options;$options[$k]=$v; }
function current_user_can($cap) { global $allowed;return $allowed && $cap==='manage_options'; }
function add_action(...$args) {}
function dbDelta($sql) { global $wpdb;$wpdb->ddl=$sql; }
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
function mmogame_verify_quiz_collaboration_schema(){return true;}
function ensure($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
class LearningEventDB {
    public string $prefix='wp_', $last_error='', $ddl='', $engine='InnoDB';
    public bool $unique=false,$columns=true;
    public int $insert_id=0;
    public array $rows=[],$deletes=[],$commands=[];
    public function get_charset_collate(){return 'DEFAULT CHARACTER SET utf8mb4';}
    public function prepare($sql,...$args){return $sql;}
    public function get_col($sql){
        return $this->columns?explode(' ','id mmogameid numgame source_type mode roundid memberid auserid seat revision event_index event_type outcome scopekind queryid positionnum choiceindex iscorrect recordedms'):[];
    }
    public function get_results($sql){
        $spec=['PRIMARY'=>[['id'],0],'eventonce'=>[['mmogameid','numgame','source_type','memberid','revision','event_index'],(int)!$this->unique],
            'periodrows'=>[['mmogameid','numgame','id'],1],'player'=>[['mmogameid','auserid','id'],1]];
        $r=[];
        foreach($spec as $name=>[$fields,$n])foreach($fields as $i=>$field)$r[]=(object)['Key_name'=>$name,'Seq_in_index'=>$i+1,'Column_name'=>$field,'Non_unique'=>$n];
        return $r;
    }
    public function get_row($sql){return (object)['Engine'=>$this->engine];}
    public function get_var($sql){$this->commands[]=$sql;return 1;}
    public function query($sql){$this->commands[]=$sql;return true;}
    public function insert($table,$row){
        ensure($table==='wp_mmogame_learning_events','Scoped table');
        $key=implode(':',array_intersect_key($row,array_flip(['mmogameid','numgame','source_type','memberid','revision','event_index'])));
        if(isset($this->rows[$key]))return false;
        $this->rows[$key]=$row;$this->insert_id++;return 1;
    }
    public function delete($table,$where){
        $this->deletes[]=[$table,$where];
        if($table==='wp_mmogame_learning_events')foreach($this->rows as $k=>$r)
            if(!array_diff_assoc($where,array_intersect_key($r,$where)))unset($this->rows[$k]);
        return 1;
    }
}
try {
    $wpdb=new LearningEventDB();
    require_once $root.'/db/install-learning-events.php';
    require_once $root.'/classes/local/wordgame/class-mmogame-wordgame-store.php';
    $allowed=false;mmogame_upgrade_learning_events_schema();ensure(!$wpdb->ddl,'Permission guard');
    $allowed=true;
    $wpdb->columns=false;mmogame_upgrade_learning_events_schema();ensure(!mmogame_learning_events_schema_ready(),'Missing columns');
    $wpdb->columns=true;mmogame_upgrade_learning_events_schema();ensure(!mmogame_learning_events_schema_ready(),'Missing unique index');
    $wpdb->unique=true;$wpdb->engine='MyISAM';mmogame_upgrade_learning_events_schema();ensure(!mmogame_learning_events_schema_ready(),'Nontransactional schema');
    $wpdb->engine='InnoDB';mmogame_upgrade_learning_events_schema();ensure(mmogame_learning_events_schema_ready() && !mmogame_learning_events_enabled(),'Verified schema, opt-in off');
    $game=(object)['id'=>10,'numgame'=>9,'type'=>'wordsearch','mode'=>'alone'];
    $round=(object)['id'=>3,'mmogameid'=>10,'numgame'=>9];
    $member=(object)['id'=>5,'roundid'=>3,'mmogameid'=>10,'numgame'=>9,'auserid'=>12,'seat'=>0];
    $s=new MmoGame_Wordgame_Store();
    $s->learning_event($game,$round,$member,'wordsearch',0,0,'select','miss','individual');
    ensure(!$wpdb->rows,'Disabled captures no rows');
    update_option('mmogame_learning_events_enabled','1');
    $s=new MmoGame_Wordgame_Store();
    $s->learning_event($game,$round,$member,'wordsearch',0,0,'select','miss','individual');
    $s->learning_event($game,$round,$member,'wordsearch',1,0,'select','correct','individual',51,0,null,1);
    $s->learning_event($game,$round,$member,'wordsearch',2,0,'reveal','revealed','individual',52,1);
    $r=array_values($wpdb->rows);
    ensure(count($r)===3 && $r[0]['queryid']===null && $r[0]['iscorrect']===null && $r[1]['iscorrect']===1 && $r[2]['iscorrect']===null,'Unknown vs scored');
    try {$s->learning_event($game,$round,$member,'wordsearch',1,0,'select','correct','individual',51,0,null,1);throw new LogicException('Duplicate accepted');}
    catch(RuntimeException $expected){}
    $wrong=clone $member;$wrong->numgame=8;
    try {$s->learning_event($game,$round,$wrong,'wordsearch',3,0,'select','miss','individual');throw new LogicException('Cross-period write');}
    catch(InvalidArgumentException $expected){}
    $other=clone $member;$other->id=6;$other->auserid=21;
    $s->learning_event($game,$round,$other,'wordsearch',0,0,'select','miss','individual');
    $anotherGame=clone $game;$anotherGame->id=11;
    $anotherRound=clone $round;$anotherRound->mmogameid=11;
    $anotherMember=clone $member;$anotherMember->mmogameid=11;
    $s->learning_event($anotherGame,$anotherRound,$anotherMember,'wordsearch',0,0,'select','miss','individual');
    update_option('mmogame_learning_events_enabled','0');
    $s=new MmoGame_Wordgame_Store();$s->erase_learning_history(10,12);
    ensure(count($wpdb->rows)===2 && $wpdb->deletes[1]===['wp_mmogame_aa_users',['mmogameid'=>10,'id'=>12]],'Scoped erasure with opt-in off');
    ensure(in_array('START TRANSACTION',$wpdb->commands,true) && in_array('COMMIT',$wpdb->commands,true),'Transactional erasure');
    echo "PASS: learning event migration, opt-in, nullable outcomes, duplicate and scope guards, scoped erasure\n";
} finally {
    unlink($dir.'/wp-admin/includes/upgrade.php');rmdir($dir.'/wp-admin/includes');rmdir($dir.'/wp-admin');rmdir($dir);
}
