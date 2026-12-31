<?php
/** Standalone event analytics tests: actual reducer and CSV path, no real student data. */
define('ABSPATH',__DIR__.'/');
$root=rtrim($argv[1],'/\\');
require_once $root.'/admin/includes/class-mmogame-admin-research-reports.php';
function ensure($ok,string $message): void { if (!$ok) throw new RuntimeException($message); }

class EventMock extends MmoGame_Admin_Research_Reports {
    public array $records=[],$queries=[];
    public bool $drift=false;
    public function __construct() { $this->prefix='wp_'; }
    public function periods(stdClass $game): array {
        return [9=>['_learning_events'=>count($this->records)+(int)$this->drift],10=>[]];
    }
    private static function key(stdClass $row): array { return [(int)$row->auserid,(int)$row->id]; }
    protected function rows(string $sql,array $args): array {
        ensure($args[0]==='wp_mmogame_learning_events' && $args[1]===10 && in_array($args[2],[9,10],true),'scoped table/game/session');
        ensure(strpos($sql,'WHERE mmogameid=%d AND numgame=%d')!==false,'SQL scope');
        ensure(strpos($sql,'ORDER BY auserid,id LIMIT 500')!==false,'bounded deterministic pagination');
        ensure(!preg_match('/\b(?:attemptkey|sessionkey|roundkey|guid|device|nickname|useranswer|layout)\b/i',$sql),'unneeded data');
        $this->queries[]=$args;
        $records=$args[2]===9?$this->records:[];
        usort($records,static fn($a,$b)=>self::key($a)<=>self::key($b));
        if (count($args)===5) {
            $cursor=[$args[3],$args[4]];
            ensure(strpos($sql,'(auserid,id)>(%d,%d)')!==false,'keyset');
            $records=array_values(array_filter($records,static fn($r)=>self::key($r)>$cursor));
        }
        return array_slice($records,0,500);
    }
}
function export_events(EventMock $mock,stdClass $game,string $dataset,int $period=9): array {
    $stream=fopen('php://temp','w+b');
    try {
        $mock->research_csv($stream,$game,$period,$dataset);
        rewind($stream);
        ensure(fread($stream,3)==="\xEF\xBB\xBF",'CSV BOM');
        $head=fgetcsv($stream,0,',','"','');
        ensure(count($head)===count(array_unique($head)),'unique fields');
        $out=[];
        while (($r=fgetcsv($stream,0,',','"',''))!==false) {
            ensure(count($r)===count($head),'row width');
            $out[]=array_combine($head,$r);
        }
        return $out;
    } finally { fclose($stream); }
}
function pick(array $rows,string $source,string $mode,string $scope,?int $user=null,?int $query=null): array {
    $matched=array_values(array_filter($rows,static fn($r)=>$r['source_type']===$source &&
        $r['mode']===$mode && $r['scopekind']===$scope &&
        ($user===null || (int)$r['auserid']===$user) &&
        ($query===null || (int)$r['queryid']===$query)));
    ensure(count($matched)===1,'unique requested grain '.$source.'/'.$mode.'/'.$scope.'/'.$user.'/'.$query);
    return $matched[0];
}
function eq($row,$field,$value): void {
    ensure((string)$value===$row[$field],$field.' expected '.var_export($value,true).' got '.$row[$field]);
}
function partition_check(array $r): void {
    $n=0;
    foreach (['correct','wrong','revealed','miss','accepted','submitted','skipped','waiting','revote','resolved'] as $name) {
        $n+=(int)$r[$name.'_events'];
    }
    ensure($n===(int)$r['events'],'disjoint outcomes');
    ensure((int)$r['events']===(int)$r['linked_events']+(int)$r['unlinked_events'],'link reconciliation');
    ensure((int)$r['events']===(int)$r['scored_events']+(int)$r['unscored_events'],'scoring reconciliation');
    if (isset($r['transition_00'])) {
        $sum=0;
        foreach (['00','01','10','11'] as $x) $sum+=(int)$r['transition_'.$x];
        ensure($sum===(int)$r['comparable_repeated_pairs'],'transition denominator');
        ensure((int)$r['ever_recovered_pairs']<=(int)$r['initially_wrong_repeated'],'recovery denominator');
        ensure((int)$r['recovered_with_intervening_reveal_pairs']<=(int)$r['ever_recovered_pairs'],'reveal denominator');
    }
}

$mock=new EventMock();
$game=(object)['id'=>10,'type'=>'crossword','mode'=>'alone'];
$id=0;
$add=static function(string $source,string $mode,string $scope,int $user,?int $query,string $action,string $outcome,
        ?int $correct,?int $time=null) use($mock,&$id): void {
    $mock->records[]=(object)['id'=>++$id,'source_type'=>$source,'mode'=>$mode,'scopekind'=>$scope,
        'auserid'=>$user,'queryid'=>$query,'event_type'=>$action,'outcome'=>$outcome,'iscorrect'=>$correct,
        'recordedms'=>$time??1798460000000+$id,'sessionkey'=>'must not export'];
};
$cw=static function(int $user,int $query,string $outcome,?int $correct,string $mode='alone',string $scope='individual',?int $time=null)
        use($add): void {
    $add('crossword',$mode,$scope,$user,$query,$outcome==='revealed'?'reveal':'submit',$outcome,$correct,$time);
};
// A player spans multiple pages; repeated pairs are ordered by event ID, even when timestamps tie or regress.
for ($i=0;$i<500;$i++) $cw(1,1,'wrong',0);
$cw(2,1,'wrong',0); // interleaved other player's ID
$cw(1,1,'correct',1,'alone','individual',1798460000001);
$cw(1,1,'wrong',0,'alone','individual',1798460000001);
$cw(1,2,'wrong',0);$cw(1,2,'revealed',null);$cw(1,2,'correct',1);
$cw(1,3,'correct',1);$cw(1,3,'wrong',0);$cw(1,3,'correct',1);
$cw(1,4,'revealed',null);$cw(1,5,'correct',1);
$cw(2,1,'correct',1);$cw(2,2,'correct',1);$cw(2,2,'wrong',0);
// Historic changes of mode and/or scope are separate partitions, even with same IDs.
$cw(1,1,'correct',1,'splitrace','individual');
$cw(1,1,'wrong',0,'splitrace','shared');
$cw(1,1,'correct',1,'splitrace','shared');
$add('snakes','alone','individual',1,1,'answer','wrong',0);
$add('snakes','alone','individual',1,1,'answer','correct',1);
$add('syllable','alone','individual',1,1,'select','wrong',0);
$add('syllable','alone','individual',1,1,'reveal','revealed',null);
$add('syllable','alone','individual',1,1,'select','correct',1);
$add('wordsearch','alone','individual',1,1,'select','correct',1);
$add('wordsearch','alone','individual',1,null,'select','miss',null);
$add('wordsearch','alone','individual',1,1,'select','correct',1);
$add('wordsearch','alone','individual',2,null,'select','miss',null);
$add('wordsearch','alone','individual',3,2,'reveal','revealed',null);
$add('pwn','majority','shared',1,null,'drop','waiting',null);
$add('pwn','majority','shared',1,null,'drop','revote',null);
$add('pwn','majority','shared',1,null,'drop','resolved',null);
$add('anagram_shared','splitcoop','shared',1,1,'pick','accepted',null);
$add('anagram_shared','splitcoop','shared',1,1,'undo','accepted',null);
$add('anagram_shared','majority','shared',2,1,'submit','submitted',null);
$add('anagram_shared','majority','shared',2,1,'skip','skipped',null);
$add('anagram_shared','splitrelay','shared',2,1,'submit','wrong',0);
$add('anagram_shared','splitrelay','shared',2,1,'submit','correct',1);

// Dataset availability, including a historic source and a legitimate zero-row session.
$opts=EventMock::datasets($game,$mock->periods($game)[9]);
foreach (EventMock::EVENT_DATASETS as $d) {
    ensure(isset($opts[$d]) && $opts[$d]['source_records']===count($mock->records),'available aggregate event report');
}
ensure(!isset(EventMock::datasets((object)['type'=>'quiz','mode'=>'alone'],[])['event_audit']),'no irrelevant empty report');
ensure(isset(EventMock::datasets((object)['type'=>'quiz','mode'=>'alone'],['_learning_events'=>1])['event_audit']),'historic source');
ensure(!isset(EventMock::datasets((object)['type'=>'anagram','mode'=>'alone'],[])['event_audit']),'individual Anagram uses existing reports');
ensure(isset(EventMock::datasets((object)['type'=>'anagram','mode'=>'splitcoop'],[])['event_audit']),'empty shared Anagram report');
ensure(export_events($mock,$game,'event_audit',10)===[],'empty report has headers');

$pairs=export_events($mock,$game,'event_player_items');
$p=pick($pairs,'crossword','alone','individual',1,1);
eq($p,'events',502);eq($p,'first_scored_event_id',1);eq($p,'last_scored_event_id',503);
eq($p,'transition','0_0');eq($p,'ever_recovered',1);eq($p,'reveal_between_first_and_later_correct',0);
$p=pick($pairs,'crossword','alone','individual',1,2);
eq($p,'transition','0_1');eq($p,'revealed_events',1);eq($p,'scored_events',2);
eq($p,'reveal_between_first_and_later_correct',1);
$p=pick($pairs,'crossword','alone','individual',1,3);
eq($p,'transition','1_1');eq($p,'ever_lost',1);eq($p,'ever_recovered','');
$p=pick($pairs,'crossword','alone','individual',1,4);
eq($p,'transition','no_scored');eq($p,'first_correct','');eq($p,'scored_action_accuracy_pct','');
$p=pick($pairs,'crossword','alone','individual',1,5);
eq($p,'transition','single');eq($p,'comparable_repeated',0);eq($p,'ever_lost','');
$p=pick($pairs,'crossword','splitrace','shared',1,1);
eq($p,'scored_events',2);eq($p,'transition','shared_context');eq($p,'first_correct','');eq($p,'comparable_repeated',0);
$p=pick($pairs,'wordsearch','alone','individual',1,1);
eq($p,'events',2);eq($p,'correct_events',2);eq($p,'transition','found_only');
eq($p,'scored_action_accuracy_pct','');eq($p,'comparable_repeated',0);eq($p,'first_correct','');
$p=pick($pairs,'anagram_shared','splitrelay','shared',2,1);
eq($p,'scored_events',2);eq($p,'transition','shared_context');
foreach($pairs as $p) {
    partition_check($p);
    ensure((int)$p['queryid']>0 && $p['source_type']!=='pwn','no synthetic item');
}
$players=export_events($mock,$game,'event_players');
$p=pick($players,'crossword','alone','individual',1);
eq($p,'pairs',5);eq($p,'comparable_repeated_pairs',3);eq($p,'transition_00',1);
eq($p,'transition_01',1);eq($p,'transition_11',1);
eq($p,'ever_recovered_pairs',2);eq($p,'recovered_with_intervening_reveal_pairs',1);
ensure((float)$p['final_recovery_pct']===50.0 && (float)$p['ever_recovery_pct']===100.0,'conditional rates');
$p=pick($players,'wordsearch','alone','individual',2);
eq($p,'events',1);eq($p,'miss_events',1);eq($p,'pairs',0);eq($p,'unlinked_events',1);
$p=pick($players,'pwn','majority','shared',1);
eq($p,'events',3);eq($p,'waiting_events',1);eq($p,'revote_events',1);eq($p,'resolved_events',1);
eq($p,'pairs',0);eq($p,'scored_action_accuracy_pct','');eq($p,'final_maintenance_pct','');

$items=export_events($mock,$game,'event_items');
$p=pick($items,'crossword','alone','individual',null,1);
eq($p,'events',504);eq($p,'pairs',2);eq($p,'transition_00',1);eq($p,'transition_01',1);
$p=pick($items,'wordsearch','alone','individual',null,1);
eq($p,'events',2);eq($p,'scored_action_accuracy_pct','');eq($p,'final_maintenance_pct','');

$audit=export_events($mock,$game,'event_audit');
$p=pick($audit,'crossword','alone','individual');
eq($p,'pairs',7);eq($p,'comparable_repeated_pairs',5);
eq($p,'initially_wrong_repeated',3);eq($p,'initially_correct_repeated',2);
eq($p,'transition_00',1);eq($p,'transition_01',2);eq($p,'transition_10',1);eq($p,'transition_11',1);
$p=pick($audit,'wordsearch','alone','individual');
eq($p,'events',5);eq($p,'linked_events',3);eq($p,'unlinked_events',2);
eq($p,'miss_events',2);eq($p,'pairs',2);eq($p,'scored_action_accuracy_pct','');eq($p,'initial_accuracy_all_pct','');
$p=pick($audit,'anagram_shared','splitrelay','shared');
eq($p,'scored_events',2);eq($p,'comparable_repeated_pairs',0);eq($p,'final_recovery_pct','');

// Audit and player counts reconcile every accepted row; item and pair reports reconcile only linked rows.
$sum=static fn(array $rows,string $field): int=>array_sum(array_map(static fn($r)=>(int)$r[$field],$rows));
ensure($sum($audit,'events')===count($mock->records),'full audit reconciliation');
ensure($sum($players,'events')===$sum($audit,'events'),'player reconciliation');
ensure($sum($pairs,'events')===$sum($audit,'linked_events') && $sum($items,'events')===$sum($audit,'linked_events'),'linked item reconciliation');
foreach (array_merge($players,$items,$audit) as $p) partition_check($p);
ensure(count(array_filter($mock->queries,static fn($args)=>count($args)===5))>0,'pagination actually exercised');

try { export_events($mock,$game,'event_audit',8); throw new LogicException('invalid period accepted'); }
catch(InvalidArgumentException $expected) {}
$mock->drift=true;
try { export_events($mock,$game,'event_audit'); throw new LogicException('source drift accepted'); }
catch(RuntimeException $expected) { ensure($expected->getMessage()==='Learning event source changed during capture','source drift fails closed'); }
$mock->drift=false;
$bad=clone $mock->records[0];$bad->id=++$id;$bad->iscorrect=null;
$mock->records[]=$bad;
try { export_events($mock,$game,'event_audit'); throw new LogicException('invalid persisted grade accepted'); }
catch(RuntimeException $expected) { ensure($expected->getMessage()==='Invalid stored learning event','invalid grade fails closed'); }
array_pop($mock->records);
$bad=clone $mock->records[0];$bad->id=++$id;$bad->mode='=1+1';$mock->records[]=$bad;
try { export_events($mock,$game,'event_audit'); throw new LogicException('invalid mode accepted'); }
catch(RuntimeException $expected) { ensure($expected->getMessage()==='Invalid stored learning event','unsafe enum rejected'); }

echo "PASS: event analytics, 500-row boundary, separate contexts, unknown links, WordSearch found-only, transitions, reveal flags, audit and drift\n";
