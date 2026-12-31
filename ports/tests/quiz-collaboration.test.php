<?php
require_once __DIR__.'/wp-platform-stubs.php';
if(PHP_SAPI!=='cli')exit(1);
define('ABSPATH',__DIR__.'/');
$root=rtrim($argv[1],'/\\');
$dir=$root.'/type/quiz/classes/collaboration/';
foreach(['mmogame_collaborative_round','mmogame_collaborative_question','mmogame_arguegraph_matching','mmogame_arguegraph_roster',
    'mmogame_selection','mmogame_selection_heuristic','mmogame_selection_irt','mmogame_arguegraph_practice','mmogame_arguegraph_phase2',
    'mmogame_arguegraph_scoring','class-mmogame-quiz-collaboration-engine'] as $name)require_once $dir.$name.'.php';
use OLG\Collaboration\Engine;
use OLG\Collaboration\mmogame_collaborative_round as Round;
use OLG\Collaboration\mmogame_collaborative_question as Question;
use OLG\Collaboration\mmogame_arguegraph_matching as Matching;
use OLG\Collaboration\mmogame_arguegraph_scoring as Score;
use OLG\Collaboration\mmogame_arguegraph_phase2 as Phase2;
use OLG\Collaboration\mmogame_arguegraph_practice as Practice;
function ok($x,$msg){if(!$x)throw new RuntimeException($msg);}
function rejects(callable $f){try{$f();}catch(LogicException $e){return;}throw new RuntimeException('Request incorrectly accepted');}
function q(int $id):array {return ['entryid'=>$id,'questionid'=>$id,'text'=>'Ερώτηση '.$id,'options'=>[['id'=>$id*10+1,'text'=>'A'],['id'=>$id*10+2,'text'=>'B']], 'correctid'=>$id*10+1,'feedback'=>[$id*10+2=>'Try again']];}
function choose(array $s,int $station,int $seat,int $entry,int $answer,int $attempt=0):array {
    return Engine::play($s,$station,'vote',$s['phase'],$s['stations'][$station]['rev'],$seat,$entry,$attempt,$answer);
}
function advance(array $s,int $station):array {
    $p=$s['stations'][$station];return Engine::play($s,$station,'next',$s['phase'],$p['rev'],0,$p['round']['entryid'],$p['roundno'],0);
}
function enroll(array $s,int $n,int $size):array {return Engine::enroll($s,str_repeat(dechex($n),64),$s['joincode'],$size);}
$bank=[q(1),q(2)];$strategy=Matching::MIN_MOVES;
ok(Round::threshold(4,'majority')===3 && Round::threshold(3,'unanimity')===3,'Thresholds from Moodle');
$answer=[(object)['id'=>1,'answer'=>'one','fraction'=>1],(object)['id'=>2,'answer'=>'two','fraction'=>0]];
ok(Question::snapshot(1,1,'<p>Text</p>',$answer)['correctid']===1,'Binary snapshot');
rejects(fn()=>Question::snapshot(1,1,'<img src=x>',$answer));
$bad=[(object)['id'=>1,'answer'=>'one','fraction'=>1],(object)['id'=>2,'answer'=>'two','fraction'=>1]];
rejects(fn()=>Question::snapshot(1,1,'Text',$bad));
$s=Engine::setup('majority',1,2,$strategy,$bank,true,'heuristic');
rejects(fn()=>Engine::enroll($s,str_repeat('a',64),'wrong',3));
$s=enroll($s,1,3);
ok(Engine::station($s,str_repeat('1',64))===1 && Engine::station($s,str_repeat('2',64))===null,'Station credential');
$s=Engine::teacher($s,'start');
$s=choose($s,1,0,1,11,1);$view=Engine::projection($s,1);
ok($view['round']['current']===null && $view['round']['correctanswerid']===0 && !$view['round']['graded'],'No early answer disclosure');
rejects(fn()=>Engine::play($s,1,'vote','voting',0,1,1,1,11));
rejects(fn()=>choose($s,1,0,1,12,1)); // first answer immutable
$s=choose($s,1,1,1,11,1);ok($s['stations'][1]['round']['phase']==='initial','Wait for all');
$s=choose($s,1,2,1,12,1);$v=Engine::projection($s,1);
ok($v['round']['graded']&&$v['round']['groupscore']===1&&$v['round']['slotscores'][2]['initialfeedback']==='Try again','Majority feedback');
$s=advance($s,1);$s=choose($s,1,0,2,21,2);
$s=Engine::teacher($s,'stop');$v=Engine::projection($s,1);
ok($s['phase']==='complete'&&$v['score']===1&&$v['scored']===1,'Unresolved not scored');
$u=Engine::setup('unanimity',1,1,$strategy,[q(1)],true,'heuristic');$u=enroll($u,1,2);$u=Engine::teacher($u,'start');
$u=choose($u,1,0,1,12,1);$u=choose($u,1,1,1,11,1);
ok($u['stations'][1]['round']['phase']==='discussion' && Engine::projection($u,1)['round']['correctanswerid']===0,'Unanimity discussion');
$u=choose($u,1,0,1,11,1);
ok($u['stations'][1]['round']['phase']==='agreed','Unanimity revision');
$u=advance($u,1);ok($u['phase']==='complete','Bank exhausted');
$match=Matching::solve_partial([[1=>11],[1=>12]],[[1=>11],[1=>12]],[1=>11],$strategy);
ok($match['right_for_left']===[1,0]&&$match['moves']===2&&$match['total_disagreement']===2,'Exact optimal relocation');
$match=Matching::solve([[0,0],[0,0]],$strategy);ok($match['moves']===0,'Minimize moves on ties');
$g=Engine::setup('arguegraph',2,0,$strategy,$bank,true,'irt');
$g=enroll($g,1,2);rejects(fn()=>Engine::teacher($g,'start'));$g=enroll($g,2,2);
$g=Engine::teacher($g,'start');rejects(fn()=>Engine::teacher($g,'match'));
$g=choose($g,1,0,1,11);$g=choose($g,1,1,1,11);$g=choose($g,2,0,1,12);$g=choose($g,2,1,1,12);
$g=Engine::teacher($g,'match');ok($g['solution']['right_for_left']===[1,0],'Frozen initial matching');
rejects(fn()=>choose($g,1,0,2,21));
ok(Engine::projection($g,1)['destination']===2,'Station relocation');
$g=Engine::teacher($g,'release');$g=Engine::teacher($g,'collaborate',0,0,[2=>q(2),3=>q(3)]);
$v=Engine::projection($g,1);ok($v['phase2']['question']['entryid']===1 && !isset($v['phase2']['question']['correctid']),'Disagreement queue does not expose key');
$g=choose($g,1,0,1,11,1);$g=choose($g,1,1,1,12,1);
ok(Engine::projection($g,1)['phase2']['attempt']===2,'Bilateral revote required');
$g=choose($g,1,0,1,11,2);$g=choose($g,1,1,1,11,2);
$p=Phase2::project($g,1,true);ok(!empty($p['question']['practice']),'Additional practice distinct from original');
$id=$p['question']['entryid'];$a=$p['attempt'];
$g=choose($g,1,0,$id,$id*10+2,$a);ok(!isset(Phase2::project($g,1,true)['practicefeedback']),'No early correctness in extra ballot');
$g=choose($g,1,1,$id,$id*10+2,$a);
ok(Phase2::project($g,1,true)['practicefeedback']['correct']===[false,false],'Extra feedback after both ballots');
$g=Engine::teacher($g,'stop');
$result=Score::calculate($g,true);
ok($result['totals']['disagreements']===2&&$result['totals']['moves']===2&&$result['totals']['unresolved']===2,'Terminal unresolved and relocation counts');
ok(Engine::projection($g,1)['final']['groupcorrect']===1,'Local final result');
echo "PASS: Quiz collaboration snapshots, initial privacy, majority, unanimity, frozen ArgueGraph matching, bilateral practice, stopping and scoring\n";

require_once $root.'/classes/local/wordgame/class-mmogame-wordgame-store.php';
require_once $dir.'class-mmogame-quiz-collaboration-store.php';
require_once $dir.'class-mmogame-quiz-collaboration-service.php';
class CollabMemoryStore extends \OLG\Collaboration\Store {
    private array $records=[];
    public stdClass $active;
    public function __construct() {
        $this->active=(object)['id'=>10,'type'=>'quiz','mode'=>'majority','qbank'=>'WordPress',
            'kinduser'=>'guid','numgame'=>1,'enabled'=>1];
    }
    public function transaction(int $id,callable $work): array {return $work();}
    public function game(int $id): ?stdClass {return $id===10?clone $this->active:null;}
    public function record(int $game,int $period): ?stdClass {return $this->records[$period]??null;}
    public function state(stdClass $row): array {return $row->state;}
    public function create(stdClass $g,array $s): void {
        $this->records[$g->numgame]=(object)['numgame'=>$g->numgame,'state'=>$s];
    }
    public function save(stdClass $row,array $s): void {$row->state=$s;}
    public function periods(int $id): array {return array_values($this->records);}
    public function new_period(stdClass $g): int {return ++$this->active->numgame;}
}
$store=new CollabMemoryStore();
$original=Engine::setup('majority',2,1,$strategy,[q(1)],true,'heuristic');
$store->create($store->active,$original);
$service=new \OLG\Collaboration\Service($store);
$secret=str_repeat('a',64);
$other=str_repeat('b',64);
$req=['action'=>'join','period'=>0,'secret'=>$secret,'code'=>'wrong','size'=>2,'phase'=>'','rev'=>0,
    'seat'=>0,'entry'=>0,'answer'=>0,'attempt'=>0];
ok($service->player(10,$req)['errorcode']==='enrollment','Reject wrong join code');
$req['code']=$original['joincode'];
ok($service->player(10,$req)['view']['station']===1,'Join first station');
ok($service->player(10,array_replace($req,['secret'=>$other]))['view']['station']===2,'Join second station');
ok($service->teacher(10,1,0,'start')['ok'],'Teacher starts after enrollment');
$req=array_replace($req,['action'=>'vote','period'=>1,'phase'=>'voting','rev'=>0,'entry'=>1,'attempt'=>1,'answer'=>11]);
ok($service->player(10,$req)['view']['round']['submitted']===[true,false],'Local seat accepted');
ok($service->player(10,$req)['errorcode']==='stale','Reject stale device revision');
ok($service->player(10,array_replace($req,['secret'=>str_repeat('c',64)]))['errorcode']==='join_required','Reject forged credential');
ok($service->player(10,array_replace($req,['secret'=>$other,'period'=>2]))['errorcode']==='period_changed','Reject stale period');
ok($service->player(10,array_replace($req,['action'=>'sync','secret'=>$other]))['view']['round']['submitted']===[false,false],'No cross-station votes');
rejects(fn()=> $service->teacher(10,1,1,'close',['station'=>1,'entry'=>1,'stationrev'=>0]));
$store->active->enabled=0;
ok($service->player(10,array_replace($req,['action'=>'sync']))['errorcode']==='disabled','Disabled game cannot play');
$store->active->enabled=1;
ok($service->teacher(10,1,1,'stop')['ok'],'Teacher closes session');
$saved=$store->record(10,1)->state;
ok($service->teacher(10,1,2,'restart')['period']===2,'New period starts separately');
ok($store->record(10,1)->state===$saved&&$store->record(10,2)===null,'Immutable prior period');
ok($service->player(10,$req)['errorcode']==='period_changed','Reject pre-restart vote');
function add_action(...$args): void {}
require_once $dir.'class-mmogame-quiz-collaboration-admin.php';
$f=fopen('php://temp','w+');mmogame_collab_csv($saved,$f);rewind($f);$csv=stream_get_contents($f);fclose($f);
ok(str_contains($csv,'S1-1')&&!str_contains($csv,$original['joincode'])&&!str_contains($csv,hash('sha256',$secret)),'CSV contains only pseudonymous results');
echo "PASS: Quiz collaboration mock service, admission, independent stations, stale requests, teacher guard, saved period and CSV\n";
