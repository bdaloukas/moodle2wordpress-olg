<?php
require_once __DIR__.'/wp-platform-stubs.php';
/** Pure generator/rules and service contract tests, no WordPress or SQL connection. */
if(PHP_SAPI!=='cli')exit(1);
define('ABSPATH',__DIR__);
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
function add_action(...$a){}
function mmogame_crossword_schema_ready(){return true;}
function mmogame_validate_game_session($id,$key){return $id===1&&$key===str_repeat('s',32);}
function sanitize_text_field($s){return trim(strip_tags($s));}
class WP_REST_Request{private $input;function __construct($x){$this->input=$x;}function get_json_params(){return $this->input;}}
class WP_REST_Response{public $data;function __construct($data,$status){$this->data=$data;}}
$root=rtrim($argv[1],'/\\');
foreach(array('bank','grid','rules','store','service','rest') as $f)require_once $root.'/type/crossword/classes/class-mmogame-crossword-'.$f.'.php';
check(MmoGame_Crossword_Bank::normalise('μή-λο')==='ΜΗΛΟ','Greek accents and hyphens');
check(MmoGame_Crossword_Bank::normalise("Μη\u{0301}λο")==='ΜΗΛΟ','Decomposed Greek');
check(MmoGame_Crossword_Bank::normalise('ΣΟΣ')===MmoGame_Crossword_Bank::normalise('σος'),'Sigma');
foreach(array('A1','AΒ','A*B','A','A<B','123','ΑΒ1','AAAAAAAAAAAAAAAA') as $bad)check(''===MmoGame_Crossword_Bank::normalise($bad),'Reject '.$bad);
$pool=array();
foreach(array('CAT','TAR','RAT','ART','APPLE','PEAR') as $i=>$word)$pool[$i+1]=array('word'=>$word,'clue'=>'Clue '.($i+1),'version'=>hash('sha256',$word));
for($i=0;$i<30;$i++){
    $grid=MmoGame_Crossword_Bank::create($pool,array(),4);
    check(count($grid)>=2&&count($grid)<=4,'Connected grid size');
    $cells=array();$cross=0;
    foreach($grid as $e){
        $letters=MmoGame_Crossword_Bank::letters($e['word']);
        foreach(MmoGame_Crossword_Rules::coords($e) as $j=>$key){
            [$x,$y]=array_map('intval',explode(':',$key));check($x>=0&&$y>=0&&$x<15&&$y<15,'Bounds');
            if(isset($cells[$key])){check($cells[$key]===$letters[$j],'Consistent crossings');++$cross;}
            $cells[$key]=$letters[$j];
        }
    }
    check($cross>=count($grid)-1,'Connected');
}
check(MmoGame_Crossword_Grid::build(array(1=>'AAA',2=>'BBB'),4)===array(),'No crossing');
$grid=MmoGame_Crossword_Bank::create($pool,array(),4);
$fresh=MmoGame_Crossword_Rules::fresh($grid,'alone',0);
$entry=$grid[0];$id=$entry['id'];
$hidden=MmoGame_Crossword_Rules::public_grid($grid,$fresh,'alone',0);
foreach($hidden as $e)check(!isset($e['word'],$e['version']),'No hidden answer field');
$wrong=str_repeat('Z',$entry['length']);
$r=MmoGame_Crossword_Rules::answer($grid,$fresh,$fresh,$id,'submit',$wrong);
check($r['result']==='wrong'&&$r['results'][$id]['errors']===1&&$r['results'][$id]['first']===0,'Wrong retry / first attempt');
$r=MmoGame_Crossword_Rules::answer($grid,$r['results'],$r['results'],$id,'submit',$entry['word']);
check($r['result']==='correct'&&MmoGame_Crossword_Rules::score($r['results'])===1&&$r['results'][$id]['first']===0,'Retry scores once');
check(count(MmoGame_Crossword_Rules::locked($grid,$r['results']))===$entry['length'],'Locked intersections');
$again=MmoGame_Crossword_Rules::answer($grid,$r['results'],$r['results'],$id,'submit',$entry['word']);
check($again['result']==='already','No duplicate award');
$coop=MmoGame_Crossword_Rules::fresh($grid,'cooperative',0);
$down=array_values(array_filter($grid,fn($e)=>$e['dir']==2))[0];
check(MmoGame_Crossword_Rules::answer($grid,$coop,$coop,$down['id'],'reveal','')['errorcode']==='invalid_word','Coop ownership');

require_once __DIR__.'/learning-event-capture.php';
class MockCrosswordStore extends MmoGame_Crossword_Store {
    use Learning_Event_Capture;
    public $g,$bank,$rounds=array(),$memberRows=array(),$users=array(),$sequence=0;
    public function __construct(){global $pool;$this->bank=$pool;$this->g=(object)array('id'=>1,'numgame'=>1,'type'=>'crossword','mode'=>'alone','kinduser'=>'guid','qbank'=>'WordPress','enabled'=>1,'playstate'=>1,'modeparams'=>'{"words":4,"seats":2}');}
    public function transactional(int $id,callable $work): array{return $work();}
    public function game(int $id): ?stdClass{return clone $this->g;}
    public function pool(stdClass $game): array{return $this->bank;}
    public function start_seat(int $id,string $guid,int $seat): stdClass {
        $key=$guid.':'.$seat;if(!isset($this->users[$key]))$this->users[$key]=(object)array('id'=>++$this->sequence,'instanceid'=>hexdec(substr($guid,0,6)),'splitnum'=>$seat,'sessionkey'=>str_pad(dechex($this->sequence),64,'0',STR_PAD_LEFT));return $this->users[$key];
    }
    public function player_seat(int $id,string $key,int $seat): ?stdClass {foreach($this->users as $u)if($u->sessionkey===$key&&$u->splitnum===$seat)return $u;return null;}
    public function current(stdClass $game,int $user): ?stdClass {
        foreach(array_reverse($this->memberRows) as $m)if($m->auserid===$user&&$m->numgame===$game->numgame)return $this->rounds[$m->roundid];return null;
    }
    public function members(stdClass $round): array{return array_values(array_filter($this->memberRows,fn($m)=>$m->roundid===$round->id));}
    public function prior_key(stdClass $game,int $user,string $key): bool {foreach($this->memberRows as $m)if($m->auserid===$user&&$m->attemptkey===$key&&($m->finishorder||$this->rounds[$m->roundid]->retired))return true;return false;}
    public function retire(stdClass $round): void{$round->retired=1;}
    private function member(stdClass $game,stdClass $round,stdClass $p,int $seat): void{
        $id=++$this->sequence;$r=MmoGame_Crossword_Rules::fresh($this->grid($round),$game->mode,$seat);
        $this->memberRows[]=(object)array('id'=>$id,'roundid'=>$round->id,'numgame'=>$game->numgame,'auserid'=>$p->id,'device'=>$p->instanceid,'seat'=>$seat,
            'attemptkey'=>str_pad(dechex($id),64,'0',STR_PAD_LEFT),'revision'=>0,'points'=>0,'bonus'=>0,'finishorder'=>0,'results'=>json_encode($r));
    }
    public function assign(stdClass $game,stdClass $p,int $seat,array $pool): ?stdClass {
        if($game->mode==='aduel')foreach($this->rounds as $r){
            $members=$this->members($r);
            if(!$r->retired&&count($members)===1&&$members[0]->finishorder&&$members[0]->device!==$p->instanceid&&$this->compatible($this->grid($r),$pool)){$this->member($game,$r,$p,$seat);return $r;}
        }
        $grid=MmoGame_Crossword_Bank::create($pool,array(),4);if(!$grid)return null;
        $r=(object)array('id'=>++$this->sequence,'mmogameid'=>1,'numgame'=>$game->numgame,'kind'=>$game->mode,'retired'=>0,'grid'=>json_encode($grid));
        $this->rounds[$r->id]=$r;
        if(MmoGame_Crossword_Rules::group($game->mode)){foreach($this->users as $u)if($u->instanceid===$p->instanceid)$this->member($game,$r,$u,$u->splitnum);}
        else $this->member($game,$r,$p,$seat);return $r;
    }
    public function save(stdClass $member): void{}
    public function history(stdClass $game,int $user): array{return array_values(array_filter($this->memberRows,fn($m)=>$m->auserid===$user&&$m->numgame===$game->numgame));}
    public function sync_grade(stdClass $game,int $user,string $nickname=''): stdClass{return $this->stats($game,$user);}
    public function last_duel(stdClass $game,int $user): ?array{return null;}
}
function start($service,$guid,$seat=0){return $service->play(1,'start',$guid,'','', '',0,0,'',$seat);}
function request($service,$action,$state,$key,$word=0,$answer='',$seat=0){return $service->play(1,$action,'',$key,'',$state['attemptkey'],$state['revision'],$word,$answer,$seat);}
function finish($service,$state,$key,$seat=0,$action='reveal'){
    foreach($state['grid'] as $entry){if($entry['owned']&&$entry['status']==='open'){$state=request($service,$action,$state,$key,$entry['id'],'',$seat);check(!isset($state['errorcode']),'Finish word');}}
    return $state;
}
$a=str_repeat('a',32);$b=str_repeat('b',32);
$store=new MockCrosswordStore();$service=new MmoGame_Crossword_Service($store);
$s=start($service,$a);check(isset($s['sessionkey']),'Start');$key=$s['sessionkey'];
$word=$s['grid'][0]['id'];$secret=$store->grid($store->rounds[$s['gridid']])[0]['word'];
$r=request($service,'submit',$s,$key,$word,$secret);check($r['points']===1&&$r['revision']===1,'Score');
$retry=request($service,'submit',$s,$key,$word,$secret);check($retry['points']===1&&$retry['revision']===1,'Duplicate revision');
check(count($store->captured_events)===1,'One accepted crossword event');
$e=reset($store->captured_events);check($e['queryid']===$word && $e['correct']===1 && $e['revision']===0,'Correct linked answer');
$done=finish($service,$retry,$key);check($done['done']&&$done['canNext'],'Finish');
$next=request($service,'next',$done,$key);$again=request($service,'next',$done,$key);check($next['gridid']===$again['gridid'],'Next retry idempotent');
$store->g->playstate=0;check(request($service,'current',$next,$key)['errorcode']==='game_waiting','Teacher pause');
$store->g->playstate=1;$store->g->numgame=2;$new=start($service,$a);check($new['total']===0&&$new['round']===2,'Period isolation');
$store=new MockCrosswordStore();$store->g->mode='split';$service=new MmoGame_Crossword_Service($store);
$s1=start($service,$a,0);$s2=start($service,$a,1);check($s1['gridid']!==$s2['gridid'],'Independent split seats');
check(request($service,'current',$s1,$s1['sessionkey'],0,'',1)['errorcode']==='invalid_session','Seat token isolation');
$store=new MockCrosswordStore();$store->g->mode='aduel';$service=new MmoGame_Crossword_Service($store);
$s1=start($service,$a);$grid=$store->grid($store->rounds[$s1['gridid']]);$key1=$s1['sessionkey'];
$s1=request($service,'submit',$s1,$key1,$grid[0]['id'],$grid[0]['word']);$s1=finish($service,$s1,$key1);
$s2=start($service,$b);check($s1['gridid']===$s2['gridid'],'Asynchronous common puzzle');
$s2=finish($service,$s2,$s2['sessionkey']);$s1=request($service,'current',$s1,$key1);
check($s1['bonus']===1&&$s1['total']===2&&$s2['total']===0,'Exclusive correct word bonus');
foreach(array('splitrace','cooperative') as $mode){
    $store=new MockCrosswordStore();$store->g->mode=$mode;$service=new MmoGame_Crossword_Service($store);
    $left=start($service,$a,0);$right=start($service,$a,1);check($left['gridid']===$right['gridid'],'Shared starting grid '.$mode);
    $leftkey=$left['sessionkey'];$rightkey=$right['sessionkey'];$left=finish($service,$left,$leftkey,0);
    check(!$left['canNext'],'Wait for all '.$mode);
    $right=finish($service,$right,$rightkey,1);check($right['canNext'],'All complete '.$mode);
    if($mode==='splitrace')check(count($right['ranks'])===2&&$right['ranks'][0]['seat']===0,'Server finish order tie-break');
    else check(count((array)$right['locked'])>0,'Cooperative shared locked letters');
    $next=request($service,'next',$right,$rightkey,0,'',1);$again=request($service,'next',$left,$leftkey,0,'',0);
    check($next['gridid']===$again['gridid'],'Group advance idempotence');
}
$invalid=mmogame_crossword_request(new WP_REST_Request(array('id'=>1,'action'=>'start','session'=>'wrong')));check($invalid->data['data']['errorcode']==='invalid_session','Launch token guard');
$invalid=mmogame_crossword_request(new WP_REST_Request(array('id'=>1,'seat'=>9)));check($invalid->data['data']['errorcode']==='invalid_parameter','Seat bounds');
echo "PASS: Crossword grid, Greek rules, retries, score, seat isolation, ADuel, SplitRace, Cooperative, group next and REST guards\n";
