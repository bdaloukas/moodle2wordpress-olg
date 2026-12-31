<?php
/** Standalone report tests: no WordPress server or actual student records. */
define('ABSPATH',__DIR__.'/');
$root=rtrim($argv[1],'/\\');
require_once $root.'/admin/includes/class-mmogame-admin-research-reports.php';
function ensure($condition,string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
class ResearchMock extends MmoGame_Admin_Research_Reports {
    public array $records=[];
    public array $queries=[];
    public array $counts=[];
    public function __construct() { $this->prefix='wp_'; }
    public function periods(stdClass $game): array { return [2=>[],9=>$this->counts]; }
    protected function rows(string $sql,array $args): array {
        ensure($args[1]===10 && $args[2]===9,'game/period scope');
        ensure(strpos($sql,'WHERE mmogameid=%d AND numgame=%d AND id>%d ORDER BY id ASC LIMIT 500')!==false,'stable page');
        ensure(!preg_match('/\b(?:attemptkey|sessionkey|roundkey|guid|device|nickname)\b/i',$sql),'secret selection');
        $this->queries[]=$args;
        return array_slice(array_values(array_filter($this->records[$args[0]]??[],fn($r)=>$r->id>$args[3])),0,500);
    }
}
function exported(ResearchMock $s,stdClass $game,string $dataset,int $period=9): array {
    $stream=fopen('php://temp','w+b');
    try {
        $s->research_csv($stream,$game,$period,$dataset);
        rewind($stream);
        ensure(fread($stream,3)==="\xEF\xBB\xBF",'UTF-8 BOM');
        $headers=fgetcsv($stream,0,',','"','');
        $result=[];
        while (($r=fgetcsv($stream,0,',','"',''))!==false) {
            ensure(count($r)===count($headers),'row width');
            $result[]=array_combine($headers,$r);
        }
        return $result;
    } finally { fclose($stream); }
}
$game=(object)['id'=>10,'type'=>'quiz'];
$s=new ResearchMock();
$s->counts=['_quiz_attempts'=>501,'_crossword_members'=>1,'_wordsearch_rounds'=>2,'_syllable_rounds'=>1,'_anagram_shared_words'=>3,'_learning_events'=>1];
$datasets=ResearchMock::datasets($game,$s->counts);
ensure(isset($datasets['quiz_attempts'],$datasets['question_stats'],$datasets['crossword_words'],$datasets['anagram_race_submissions']),'historic and current datasets');
ensure(!isset($datasets['pwn_rounds']),'unrelated dataset');
$template=['auserid'=>12,'numteam'=>0,'numattempt'=>1,'numqueryround'=>1,'queryid'=>5,
    'useranswerid'=>null,'useranswer'=>"\xEF\xBB\xBF=SUM(1,2)",'iscorrect'=>0,'timestart'=>100,'timeclose'=>0,'timeanswer'=>102,
    'grade'=>-0.25,'theta'=>null,'difficulty'=>'1.5e-2','tools'=>0,'attemptkey'=>'DO NOT EXPORT'];
for ($i=1;$i<=501;$i++) {
    $r=(object)(['id'=>$i]+$template);
    if ($i===2) { $r->timeanswer=0;$r->iscorrect=null; }
    if ($i===3) { $r->timeanswer=99; }
    if ($i===4) { $r->timeanswer=100; }
    $s->records['wp_mmogame_quiz_attempts'][]=$r;
}
$r=exported($s,$game,'quiz_attempts');
ensure(count($r)===501 && count($s->queries)===2 && $s->queries[1][3]===500,'pagination');
ensure($r[500]['id']==='501' && $r[0]['game_id']==='10' && $r[0]['period']==='9','identifiers');
ensure($r[0]['useranswer']==="'".$template['useranswer'] && $r[0]['grade']==='-0.25','formula and negative numeric');
ensure($r[0]['iscorrect']==='0' && $r[1]['iscorrect']==='' && $r[0]['theta']==='','zero vs missing');
ensure($r[0]['elapsed_seconds']==='2' && $r[1]['elapsed_seconds']==='' && $r[2]['elapsed_seconds']==='' && $r[3]['elapsed_seconds']==='0','elapsed semantics');
$s->records['wp_mmogame_crossword_members']=[(object)['id'=>2,'roundid'=>3,'auserid'=>12,'seat'=>0,
    'results'=>'{"51":{"status":"correct","errors":2,"first":0},"52":{"status":"open","errors":0,"first":null}}']];
$r=exported($s,$game,'crossword_words');
ensure(count($r)===2 && $r[0]['queryid']==='51' && $r[0]['errors']==='2' && $r[0]['first_correct']==='0' && $r[1]['first_correct']==='','word results');
$s->records['wp_mmogame_wordsearch_rounds']=[(object)['id'=>7,'kind'=>'splitcoop','retired'=>0,
    'layout'=>'{"layouts":[{"targets":[{"id":42,"resolved":"found","time":200,"by":1,"version":"not exported"},{"id":43,"resolved":"","time":0}]}]}']];
$s->records['wp_mmogame_wordsearch_rounds'][]=(object)['id'=>8,'kind'=>'cooperative','retired'=>1,'layout'=>'{}'];
$s->records['wp_mmogame_syllable_rounds']=[(object)['id'=>9,'kind'=>'cooperative','retired'=>1,'layout'=>'{}']];
ensure(exported($s,$game,'syllable_targets')===[],'erased syllable targets are absent');
$r=exported($s,$game,'wordsearch_targets');
ensure(count($r)===2 && $r[0]['by_seat']==='1' && $r[0]['resolved_time']==='200' && $r[1]['by_seat']==='' && $r[1]['resolved_time']==='0','target projection');
$layout='{"submissions":[{"answer":"ΜΗΛΟ","skip":false,"batch":2,"points":2,"result":"racefirst"},null],"answers":["private solution"]}';
$s->records['wp_mmogame_anagram_shared_words']=[(object)['id'=>1,'kind'=>'splitrace','queryid'=>7,'layout'=>$layout,'finished'=>0,'retired'=>0],
    (object)['id'=>2,'kind'=>'splitrace','queryid'=>7,'layout'=>$layout,'finished'=>500,'retired'=>0],
    (object)['id'=>3,'kind'=>'splitrace','queryid'=>7,'layout'=>'{}','finished'=>600,'retired'=>1]];
$r=exported($s,$game,'anagram_race_submissions');
ensure(count($r)===2 && $r[0]['points']==='' && $r[0]['answer']==='ΜΗΛΟ' && $r[1]['points']==='2','provisional vs terminal race');
// Missing live payload is corruption, not an empty valid report.
$s->records['wp_mmogame_anagram_shared_words'][2]->retired=0;
try { exported($s,$game,'anagram_race_submissions'); throw new LogicException('missing live submissions accepted'); }
catch (RuntimeException $expected) { ensure($expected->getMessage()==='Invalid research submissions','live guard'); }
$s->records['wp_mmogame_anagram_shared_words'][2]->retired=1;
$s->records['wp_mmogame_wordsearch_rounds'][1]->retired=0;
try { exported($s,$game,'wordsearch_targets'); throw new LogicException('missing live layouts accepted'); }
catch (RuntimeException $expected) { ensure($expected->getMessage()==='Invalid research layouts','live guard'); }
$s->records['wp_mmogame_wordsearch_rounds'][1]->retired=1;

$s->records['wp_mmogame_learning_events']=[(object)['id'=>10,'source_type'=>'wordsearch','mode'=>'alone',
    'roundid'=>2,'memberid'=>4,'auserid'=>12,'seat'=>0,'revision'=>1,'event_index'=>0,'event_type'=>'select',
    'outcome'=>'miss','scopekind'=>'individual','queryid'=>null,'positionnum'=>null,'choiceindex'=>null,
    'iscorrect'=>null,'recordedms'=>1798460000123]];
$r=exported($s,$game,'learning_events');
ensure(count($r)===1 && $r[0]['queryid']==='' && $r[0]['iscorrect']==='' && $r[0]['outcome']==='miss' &&
    $r[0]['recordedms']==='1798460000123','Unlinked events are not wrong answers');
ensure(exported($s,$game,'question_stats')===[],'empty report retains header');
foreach ([['pwn_rounds',9],['../../unsafe',9],['quiz_attempts',8]] as [$dataset,$period]) {
    try { exported($s,$game,$dataset,$period); throw new LogicException('invalid dataset accepted'); }
    catch (InvalidArgumentException $expected) {}
}
echo "PASS: research CSV scope, 501 rows, timestamps, formula guards, projections, empty and invalid dataset checks\n";
