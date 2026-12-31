<?php
require_once __DIR__.'/wp-platform-stubs.php';
if (PHP_SAPI!=='cli') { exit(1); }
define('ABSPATH',__DIR__.'/');
$root=rtrim($argv[1],'/\\');
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
function rejects(callable $fn){try{$fn();}catch(InvalidArgumentException $e){return;}throw new RuntimeException('Invalid move accepted');}
require_once $root.'/type/syllable/classes/class-mmogame-syllable-unicode.php';
foreach (['rules','shared-puzzle','shared-rules','shared-engine'] as $name) {
    require_once $root.'/type/anagram/classes/class-mmogame-anagram-'.$name.'.php';
}
class_alias(MmoGame_Anagram_Shared_Engine::class,'Engine');
class_alias(MmoGame_Anagram_Shared_Rules::class,'Rules');
class_alias(MmoGame_Anagram_Shared_Puzzle::class,'Puzzle');
$word=(object)['letters'=>['Ο','Λ','Μ','Η'],'answers'=>['ΜΗΛΟ'],'queryid'=>1,'version'=>'v1','clue'=>'Φρούτο','hint'=>''];
$right=[2,3,1,0];$wrong=[0,1,2,3];
function vote($seat,$order){return ['seat'=>$seat,'order'=>$order,'skip'=>!$order];}
function move($seat,$op,$tile=-1){return ['seat'=>$seat,'op'=>$op,'tile'=>$tile];}
function board($mode,$size){global $word;return Engine::create($mode,$size,1,$word);}
function build($b,$order,$side=0){$owners=Rules::owners($b,$side,count($b->teams));return array_map(fn($i)=>move($owners[$i],'pick',$i),$order);}
check(Puzzle::letters("Μη\u{0301}λο")===['Μ','ή','λ','ο'],'NFC Greek');
check(Puzzle::matches(['ΣΥΣ'],false,'συς'),'Final sigma');
check(!Engine::permitted('splitteamrace',3) && Engine::permitted('splitteamrace',8),'Roster limits');
$b=board('splitrace',3);
$b=Engine::apply($b,'submit',[vote(0,$wrong),vote(1,$right)]);
$v=Engine::project($b);check(!$v['closed'] && $v['solution']==='' && !isset($v['players'][1]['answer']),'Race masking');
$b=Engine::apply($b,'submit',[vote(2,$right)]);
check(array_column($b->submissions,'points')===[0,2,1],'Earliest correct, not earliest guess');
$b=Engine::apply(board('splitrace',2),'submit',[vote(0,$right),vote(1,$right)]);
check(array_column($b->submissions,'points')===[2,2],'Race simultaneous');
$b=board('splitrace',2);rejects(fn()=>Engine::apply($b,'submit',[vote(0,$right),vote(1,[0,0,1,2])]));
check($b->revision===0 && $b->submissions===[null,null],'Atomic invalid batch');
$b=board('splitcoop',2);$owners=Rules::owners($b,0,1);
rejects(fn()=>Engine::apply($b,'move',[move(1-$owners[0],'pick',0)]));
$b=Engine::apply($b,'move',build($b,$wrong));
check(!$b->closed && $b->teams[0]->mistakes===1 && !$b->teams[0]->order,'Wrong coop retries');
$b=Engine::apply($b,'move',[move(0,'vote')]);
$b=Engine::apply($b,'move',[move($owners[2],'pick',2)]);
check(!$b->teams[0]->votes,'Pick clears consent');
$b=Engine::apply($b,'move',[move($owners[2],'undo')]);
$b=Engine::apply($b,'move',build($b,$right));
check($b->closed && $b->scorea===1,'Coop correct');
$b=Engine::apply(board('splitcoop',2),'move',[move(0,'vote'),move(1,'vote')]);
check($b->closed && $b->scorea===0,'All pass');
$b=board('splitteamrace',4);$a=build($b,$right,0);$c=build($b,$right,1);
$b=Engine::apply($b,'move',array_merge($a,$c));
check($b->closed && $b->scorea===2 && $b->scoreb===2,'Team tie');
$b=board('splitteamrace',4);$b=Engine::apply($b,'move',build($b,$right,0));
$v=Engine::project($b);
check(!$v['closed'] && $v['teams'][0]['finished'] && !$v['teams'][0]['order'] && !$v['teams'][0]['answer'],'Team finish masked');
$b=Engine::apply($b,'move',build($b,$right,1));check($b->scorea===2 && $b->scoreb===1,'Team later score');
$b=board('splitrelay',3);rejects(fn()=>Engine::apply($b,'submit',[vote(1,$right)]));
$b=Engine::apply($b,'submit',[vote(0,$wrong)]);
check($b->seat===1 && !$b->closed,'Wrong relay hands over');
$b=Engine::apply($b,'submit',[vote(1,[])]);
$b=Engine::apply($b,'submit',[vote(2,$right)]);
check($b->closed && $b->scorea===1 && Engine::create('splitrelay',3,2,$word,$b)->seat===0,'Relay rotates');
$b=board('majority',3);
$b=Engine::apply($b,'submit',[vote(0,$right),vote(1,$right)]);
check(!Engine::project($b)['closed'] && !Engine::project($b)['proposals'],'Wait for all voters');
$b=Engine::apply($b,'submit',[vote(2,$wrong)]);
check($b->closed && $b->scorea===1 && $b->support===2,'Strict majority');
$b=Engine::apply(board('unanimity',2),'submit',[vote(0,$right),vote(1,$wrong)]);
check(!$b->closed && $b->round===2 && count(Engine::project($b)['proposals'])===2,'Discuss and revote');
$b=Engine::apply($b,'submit',[vote(0,[]),vote(1,[])]);
check($b->closed && !$b->scorea && $b->result==='skipped','Unanimous pass');
echo "PASS: Anagram six shared modes, atomic batches, ownership, race masking and scores, relay, consensus\n";
require_once $root.'/type/anagram/classes/class-mmogame-anagram-shared-store.php';
require_once $root.'/type/anagram/classes/class-mmogame-anagram-shared-service.php';
require_once __DIR__.'/learning-event-capture.php';
class MemoryAnagramShared extends MmoGame_Anagram_Shared_Store {
    use Learning_Event_Capture;
    public stdClass $g;
    public array $users=[],$rounds=[],$rosters=[];
    public int $writes=0;
    public string $version='v1';
    public function __construct(){
        $this->g=(object)['id'=>1,'type'=>'anagram','mode'=>'splitrace','kinduser'=>'guid','qbank'=>'WordPress',
            'qbankparams'=>1,'enabled'=>1,'numgame'=>1,'playstate'=>1];
    }
    public function transactional(int $id,callable $work): array {return $work();}
    public function game(int $id): ?stdClass {return $id===1?$this->g:null;}
    public function start_seat(int $id,string $guid,int $seat): stdClass {
        $key=hash('sha256',$guid.':'.$seat);
        if (!isset($this->users[$key])) {
            $this->users[$key]=(object)['id'=>count($this->users)+1,'sessionkey'=>$key,'instanceid'=>$guid[0]==='a'?1:2,'splitnum'=>$seat];
        }
        return $this->users[$key];
    }
    public function player_seat(int $id,string $key,int $seat): ?stdClass {
        $u=$this->users[$key]??null;
        return $u&&$u->splitnum===$seat?$u:null;
    }
    public function avatars(): array {return [['id'=>1,'path'=>'animals/dog.svg']];}
    public function pool(stdClass $game): array {global $word;$copy=clone $word;$copy->version=$this->version;return [1=>$copy];}
    public function current(stdClass $game,int $device): ?stdClass {
        return $this->rounds[$game->numgame.':'.$device]??null;
    }
    public function members(stdClass $round): array {return $this->rosters[$round->id];}
    public function create(stdClass $game,array $actors,array $pool,?stdClass $previous): ?stdClass {
        if (!$pool)return null;
        $number=$previous?(int)$previous->roundno+1:1;
        $device=$actors[0]->instanceid;
        $b=Engine::create($game->mode,count($actors),$number,reset($pool),$previous&&!$previous->retired?$this->layout($previous):null);
        $id=count($this->rosters)+1;
        $row=(object)['id'=>$id,'roundkey'=>hash('sha256','round'.$id),'roundno'=>$number,'kind'=>$game->mode,
            'device'=>$device,'seats'=>count($actors),'numgame'=>$game->numgame,'mmogameid'=>$game->id,
            'queryid'=>$b->queryid,'layout'=>json_encode($b),'retired'=>0,'finished'=>0];
        $this->rounds[$game->numgame.':'.$device]=$row;
        $this->rosters[$id]=[];
        foreach($actors as $seat=>$actor)$this->rosters[$id][]=(object)['id'=>$id*100+$seat,'seat'=>$seat,'auserid'=>$actor->id,'attemptkey'=>hash('sha256','attempt'.$id.':'.$seat)];
        return $row;
    }
    public function save(stdClass $game,stdClass $round,stdClass $b,array $members): void {
        $this->writes++;$round->layout=json_encode($b);$round->finished=(int)$b->closed;
    }
    public function retire(stdClass $round): void {$round->retired=1;}
    public function totals(stdClass $game,int $device): array {return [0,0];}
    public function race_score(stdClass $game,int $user): array {return [0,0];}
    public function sync_race_grade(stdClass $game,int $user,int $avatar): void {}
}
$store=new MemoryAnagramShared();$service=new MmoGame_Anagram_Shared_Service($store);
$keys=$service->admit(1,str_repeat('a',32),2)['sessionkeys'];
$other=$service->admit(1,str_repeat('b',32),2)['sessionkeys'];
check($service->play(1,'open',[$keys[0],$other[1]])['errorcode']==='invalid_session','Reject mixed seats');
$out=$service->play(1,'open',$keys,'',0,[],[1,1]);$v=$out['board'];$rk=$v['key'];$ev=vote(0,$right)+['key'=>$v['players'][0]['key']];
check($service->play(1,'submit',$keys,str_repeat('f',64),0,[$ev])['feedback']==='stale' && !$store->writes,'Reject stale round');
check($service->play(1,'submit',$keys,$rk,0,[vote(0,$right)+['key'=>$v['players'][1]['key']]])['errorcode']==='invalid_attempt','Reject wrong seat key');
$store->g->playstate=0;
check($service->play(1,'submit',$keys,$rk,0,[$ev])['board']===null && !$store->writes,'Teacher pause');
$store->g->playstate=1;
$out=$service->play(1,'submit',$keys,$rk,0,[$ev]);
check($store->writes===1 && $out['board']['revision']===1,'Accepted exact revision');
check($service->play(1,'submit',$keys,$rk,0,[$ev])['feedback']==='stale' && $store->writes===1,'Reject replay');
check(count($store->captured_events)===1,'Only accepted shared submission');
$e=reset($store->captured_events);
check($e['scope']==='shared' && $e['queryid']>0 && $e['correct']===null,'Do not grade a vote as an individual answer');
$three=$service->admit(1,str_repeat('a',32),3)['sessionkeys'];
check($service->play(1,'open',$three)['required']===2,'Roster locked during word');
$store->version='v2';
$out=$service->play(1,'sync',$keys);
check($out['feedback']==='stale' && $out['board']['key']!==$rk && $out['board']['revision']===0,'Revised bank invalidates current word');
$store->g->numgame=2;
check($service->play(1,'sync',$keys)['board']===null,'Period isolation');
$out=$service->play(1,'open',$keys);
check($out['period']===2 && $out['board']['number']===1,'New period starts fresh');
echo "PASS: Anagram station mock admission, revision, seat key, pause, roster, bank and period guards\n";
