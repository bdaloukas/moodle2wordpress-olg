<?php
/** Standalone report/reducer contract checks. */
define('ABSPATH',__DIR__.'/');
$root=rtrim($argv[1],'/\\');
require_once $root.'/admin/includes/class-mmogame-admin-research-reports.php';
function ensure($condition,string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
class LearningMock extends MmoGame_Admin_Research_Reports {
    public array $records=[];
    public array $queries=[];
    public bool $drift=false;
    public function __construct() { $this->prefix='wp_'; }
    public function periods(stdClass $game): array {
        $counts=[];
        foreach ($this->records as $table=>$rows) {
            $counts[substr($table,strlen('wp_mmogame'))]=count($rows);
        }
        if ($this->drift) ++$counts['_quiz_attempts'];
        return [9=>$counts,10=>[]];
    }
    private static function key(stdClass $row): array {
        return [(int)$row->auserid,(int)$row->queryid,(int)$row->timeanswer,(int)$row->id];
    }
    protected function rows(string $sql,array $args): array {
        ensure($args[1]===10 && $args[2]===9,'exact game and period scope');
        ensure(strpos($sql,'WHERE mmogameid=%d AND numgame=%d')!==false,'scope SQL');
        ensure(strpos($sql,'ORDER BY auserid,queryid,timeanswer,id LIMIT 500')!==false,'chronology SQL');
        ensure(!preg_match('/\b(?:attemptkey|sessionkey|roundkey|guid|device|nickname)\b/i',$sql),'secret selection');
        $this->queries[]=$args;
        $rows=$this->records[$args[0]]??[];
        usort($rows,static fn($a,$b)=>self::key($a)<=>self::key($b));
        if (count($args)>3) {
            ensure(strpos($sql,'(auserid,queryid,timeanswer,id)>(%d,%d,%d,%d)')!==false,'keyset');
            $cursor=array_slice($args,3);
            $rows=array_values(array_filter($rows,static fn($r)=>self::key($r)>$cursor));
        }
        return array_slice($rows,0,500);
    }
}
function export_learning(LearningMock $s,stdClass $game,string $dataset,int $period=9): array {
    $stream=fopen('php://temp','w+b');
    try {
        $s->research_csv($stream,$game,$period,$dataset);
        rewind($stream);
        ensure(fread($stream,3)==="\xEF\xBB\xBF",'UTF-8 BOM');
        $head=fgetcsv($stream,0,',','"','');
        $result=[];
        while (($r=fgetcsv($stream,0,',','"',''))!==false) {
            ensure(count($r)===count($head),'row width');
            $result[]=array_combine($head,$r);
        }
        return $result;
    } finally { fclose($stream); }
}
function bykey(array $rows,string $source,string $field,int $value,?int $query=null): array {
    foreach ($rows as $row) {
        if ($row['source_type']===$source && (int)$row[$field]===$value &&
            ($query===null || (int)$row['queryid']===$query)) return $row;
    }
    throw new RuntimeException('Missing report row');
}
$game=(object)['id'=>10,'type'=>'quiz'];
$s=new LearningMock();
$id=0;
$quiz=static function(int $user,int $query,int $end,?int $correct,array $extra=[]) use ($s,&$id): void {
    $s->records['wp_mmogame_quiz_attempts'][]=(object)($extra+[
        'id'=>++$id,'auserid'=>$user,'queryid'=>$query,'timeanswer'=>$end,'started'=>90,
        'timeclose'=>0,'useranswerid'=>42,'useranswer'=>null,'iscorrect'=>$correct,'tools'=>0,
        'attemptkey'=>'must not export'
    ]);
};
// One pair crosses the 500-record page boundary.
for ($i=0;$i<500;$i++) $quiz(1,1,0,null);
$quiz(1,1,100,0);$quiz(1,1,101,1,['tools'=>8]);$quiz(1,1,102,0);
$quiz(1,2,100,1);$quiz(1,2,101,0);$quiz(1,2,102,1);
$quiz(2,1,100,0);$quiz(2,1,101,1,['tools'=>null,'started'=>102]);
$quiz(2,2,100,1);$quiz(2,2,101,0);
$quiz(3,1,100,1);
// Every exclusion is kept in the audit, not counted as an incorrect response.
$quiz(4,1,102,0,['tools'=>2,'useranswerid'=>0]);
$quiz(4,1,102,0,['timeclose'=>100]);
$quiz(4,1,102,0,['useranswerid'=>0]);
$quiz(4,1,102,null);
$quiz(4,1,0,0);
$quiz(5,1,100,0);$quiz(5,1,100,1);
$quiz(6,2,100,0);$quiz(6,2,100,0);
$quiz(0,1,101,1);
$s->records['wp_mmogame_hangman_attempts']=[
    (object)['id'=>1,'auserid'=>1,'queryid'=>1,'timeanswer'=>100,'started'=>95,'iscorrect'=>0,'errors'=>3],
    (object)['id'=>2,'auserid'=>1,'queryid'=>1,'timeanswer'=>101,'started'=>95,'iscorrect'=>0,'errors'=>6],
    (object)['id'=>3,'auserid'=>1,'queryid'=>1,'timeanswer'=>111,'started'=>110,'iscorrect'=>1,'errors'=>2],
];
$s->records['wp_mmogame_anagram_attempts']=[
    (object)['id'=>1,'auserid'=>1,'queryid'=>1,'timeanswer'=>100,'started'=>95,'result'=>'skipped'],
    (object)['id'=>2,'auserid'=>1,'queryid'=>1,'timeanswer'=>101,'started'=>95,'result'=>'wrong'],
    (object)['id'=>3,'auserid'=>1,'queryid'=>1,'timeanswer'=>111,'started'=>110,'result'=>'correct'],
];
$options=LearningMock::datasets($game,$s->periods($game)[9]);
ensure(isset($options['learning_audit'],$options['learning_players'],$options['learning_items'],$options['learning_player_items']),'four reports');
ensure(!isset(LearningMock::datasets((object)['type'=>'pwn'],[])['learning_audit']),'no unsupported inferred outcomes');
ensure(!isset(LearningMock::datasets((object)['type'=>'quiz','mode'=>'arguegraph'],['_quiz_collaboration'=>4])['learning_audit']),'collaborative quiz has separate report');
ensure(!isset(LearningMock::datasets((object)['type'=>'anagram','mode'=>'splitrace'],['_anagram_shared_words'=>4])['learning_audit']),'shared Anagram not fabricated individual trials');
ensure(isset(LearningMock::datasets((object)['type'=>'anagram','mode'=>'splitrace'],['_anagram_attempts'=>4])['learning_audit']),'historic individual source remains available');
$pairs=export_learning($s,$game,'learning_player_items');
$p=bykey($pairs,'quiz','auserid',1,1);
ensure($p['records']==='503' && $p['valid_attempts']==='3' && $p['open_attempts']==='500','pair crosses page');
ensure($p['transition']==='0_0' && $p['ever_recovered']==='1','transient recovery distinguished');
ensure($p['aided_attempts']==='1' && $p['first_tools']==='0' && $p['last_tools']==='0','aid accounting');
ensure($p['elapsed_n']==='3' && abs((float)$p['mean_elapsed_seconds']-11)<0.001,'elapsed');
$p=bykey($pairs,'quiz','auserid',1,2);
ensure($p['transition']==='1_1' && $p['ever_lost']==='1' && $p['ever_recovered']==='','transient loss/maintenance');
$p=bykey($pairs,'quiz','auserid',2,1);
ensure($p['transition']==='0_1' && $p['elapsed_n']==='1' && $p['unknown_tool_attempts']==='1','invalid timing and missing tool mask');
$p=bykey($pairs,'quiz','auserid',3,1);
ensure($p['transition']==='single' && $p['comparable_repeated']==='0' && $p['ever_lost']==='','single observation not maintenance');
$p=bykey($pairs,'quiz','auserid',4,1);
ensure($p['transition']==='no_valid' && $p['valid_attempts']==='0' && $p['first_correct']==='' && $p['attempt_accuracy_pct']==='','missing outcomes');
foreach (['skipped','timeout','no_answer','unscored','open'] as $x) ensure($p[$x.'_attempts']==='1','exclusion '.$x);
$p=bykey($pairs,'quiz','auserid',5,1);
ensure($p['transition']==='ambiguous' && $p['conflicting_timestamp_groups']==='1' && $p['first_correct']==='' && $p['comparable_repeated']==='0','conflicting timestamps');
$p=bykey($pairs,'quiz','auserid',6,2);
ensure($p['transition']==='0_0' && $p['conflicting_timestamp_groups']==='0','same second same outcome');
$p=bykey($pairs,'hangman','auserid',1,1);
ensure($p['incomplete_attempts']==='1' && $p['transition']==='0_1' && $p['aided_attempts']==='','forced close excluded');
$p=bykey($pairs,'anagram','auserid',1,1);
ensure($p['skipped_attempts']==='1' && $p['transition']==='0_1','Anagram explicit skip excluded');

$players=export_learning($s,$game,'learning_players');
$p=bykey($players,'quiz','auserid',1);
ensure($p['pairs']==='2' && $p['transition_00']==='1' && $p['transition_11']==='1','player grain');
ensure((float)$p['final_recovery_pct']===0.0 && (float)$p['ever_recovery_pct']===100.0 && (float)$p['final_maintenance_pct']===100.0,'separate denominators');
$p=bykey($players,'quiz','auserid',2);
ensure($p['transition_01']==='1' && $p['transition_10']==='1' && (float)$p['change_repeated_pp']===0.0,'paired percent point change');
$p=bykey($players,'quiz','auserid',3);
ensure($p['final_maintenance_pct']==='' && $p['initial_accuracy_repeated_pct']==='' && (float)$p['initial_accuracy_all_pct']===100.0,'zero denominator blank');
$items=export_learning($s,$game,'learning_items');
$p=bykey($items,'quiz','queryid',1);
ensure($p['pairs']==='5' && $p['pairs_with_valid']==='4' && $p['comparable_repeated_pairs']==='2','item grain');
ensure((float)$p['final_recovery_pct']===50.0 && (float)$p['ever_recovery_pct']===100.0,'item recovery');
$audit=export_learning($s,$game,'learning_audit');
ensure(count($audit)===3 && $audit[0]['source_type']==='quiz','audit by source, not pooled');
$a=$audit[0];
ensure((int)$a['source_records']===count($s->records['wp_mmogame_quiz_attempts']) && $a['unlinked_records']==='1' &&
    (int)$a['records']+1===(int)$a['source_records'],'reconciled input');
ensure((int)$a['records']===(int)$a['valid_attempts']+(int)$a['open_attempts']+(int)$a['skipped_attempts']+
    (int)$a['timeout_attempts']+(int)$a['no_answer_attempts']+(int)$a['unscored_attempts']+(int)$a['incomplete_attempts'],'disjoint classifications');
ensure($a['transition_00']==='2' && $a['transition_01']==='1' && $a['transition_10']==='1' &&
    $a['transition_11']==='1' && $a['comparable_repeated_pairs']==='5' && $a['ambiguous_pairs']==='1','audit transition accounting');
ensure($a['initially_wrong_repeated']==='3' && $a['initially_correct_repeated']==='2','conditional denominators');

try { export_learning($s,$game,'learning_audit',8); throw new LogicException('invalid period accepted'); }
catch (InvalidArgumentException $expected) {}
$s->drift=true;
try { export_learning($s,$game,'learning_audit'); throw new LogicException('changed source accepted'); }
catch (RuntimeException $expected) { ensure($expected->getMessage()==='Learning source changed during capture','source drift rejected'); }

echo "PASS: learning metrics, exclusions, 500-row boundary, conditional denominators, ambiguity, source reconciliation and report scope\n";
