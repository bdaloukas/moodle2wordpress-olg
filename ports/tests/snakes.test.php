<?php
require_once __DIR__.'/wp-platform-stubs.php';
/** Source-engine and WordPress station contract tests; memory store, no live database. */
if (PHP_SAPI!=='cli') { exit(1); }
define('ABSPATH',__DIR__);
function check($ok,$msg) { if (!$ok) { throw new RuntimeException($msg); } }
function add_action(...$a) {}
function mmogame_snakes_schema_ready() { return true; }
function mmogame_validate_game_session($id,$key) { return $id===1 && $key===str_repeat('s',32); }
class WP_REST_Request {
    public function __construct(private $input) {}
    public function get_json_params() { return $this->input; }
}
class WP_REST_Response {
    public function __construct(public $data, $status) {}
}
$root=rtrim($argv[1],'/\\');
foreach (['board','round-rules','options','bank','store','service','rest'] as $name) {
    require_once $root.'/type/snakes/classes/class-mmogame-snakes-'.$name.'.php';
}
require_once __DIR__.'/learning-event-capture.php';
class MemorySnakesStore extends MmoGame_Snakes_Store {
    use Learning_Event_Capture;
    public $g,$rounds=[],$memberRows=[],$users=[],$seq=0;
    public $cards=[];
    public function pool(stdClass $game): array { return $this->cards; }
    public function record_answer(stdClass $game,int $user,int $question,bool $correct): void {}
    public function __construct(string $mode='alone',array $opts=[]) {
        $this->g=(object)['id'=>1,'numgame'=>1,'type'=>'snakes','mode'=>$mode,'kinduser'=>'guid','qbank'=>'WordPress','qbankparams'=>'1','specificfeedback'=>1,
          'enabled'=>1,'playstate'=>1,'modeparams'=>json_encode((object)$opts)];
        $this->prefix='wp_';
        $this->cards=MmoGame_Snakes_Bank::pool([
            (object)['queryid'=>1,'qtype'=>'multichoice','questiontext'=>'2 + 2','answertext'=>'4','fraction'=>1,'feedback'=>''],
            (object)['queryid'=>1,'qtype'=>'multichoice','questiontext'=>'2 + 2','answertext'=>'5','fraction'=>0,'feedback'=>'Try adding again.']
        ]);
    }
    public function transactional(int $id,callable $work): array {
        $before=serialize([$this->rounds,$this->memberRows,$this->users,$this->seq]);
        try { return $work(); }
        catch(Throwable $e) { [$this->rounds,$this->memberRows,$this->users,$this->seq]=unserialize($before); throw $e; }
    }
    public function game(int $id): ?stdClass { return $id===1 ? clone $this->g : null; }
    public function avatars(): array { return [['id'=>1,'path'=>'animals/dog.svg']]; }
    public function start_seat(int $id,string $guid,int $seat): stdClass {
        $key=$guid.':'.$seat;
        if(!isset($this->users[$key])) {
            $n=++$this->seq;
            $this->users[$key]=(object)['id'=>$n,'instanceid'=>hexdec(substr($guid,0,6)),'splitnum'=>$seat,'sessionkey'=>str_pad(dechex($n),64,'0',STR_PAD_LEFT)];
        }
        return clone $this->users[$key];
    }
    public function player_seat(int $id,string $key,int $seat): ?stdClass {
        foreach ($this->users as $u) { if ($u->sessionkey===$key && $u->splitnum===$seat) { return clone $u; } }
        return null;
    }
    public function current(stdClass $game,int $user): ?stdClass {
        foreach (array_reverse($this->memberRows) as $m) {
            if ($m->numgame===$game->numgame && $m->auserid===$user && $this->rounds[$m->roundid]->kind===$game->mode) {
                return clone $this->rounds[$m->roundid];
            }
        }
        return null;
    }
    public function members(stdClass $round): array {
        $out=[];
        foreach ($this->memberRows as $m) { if ($m->roundid===$round->id) { $out[$m->seat]=clone $m; } }
        ksort($out); return $out;
    }
    public function prior_key(stdClass $game,int $user,string $key): bool {
        foreach ($this->memberRows as $m) {
            if ($m->numgame===$game->numgame && $m->auserid===$user && $m->attemptkey===$key) {
                return (bool)($this->rounds[$m->roundid]->finished || $this->rounds[$m->roundid]->retired);
            }
        }
        return false;
    }
    protected function insert(string $name,array $values): int {
        $values['id']=++$this->seq;
        if($name==='_snakes_rounds') { $this->rounds[$values['id']]=(object)$values; }
        elseif($name==='_snakes_members') { $this->memberRows[$values['id']]=(object)$values; }
        else { throw new RuntimeException('Unexpected insert'); }
        return $values['id'];
    }
    protected function update(string $name,int $id,array $values): void {
        $row=$name==='_snakes_rounds'?$this->rounds[$id]:$this->memberRows[$id];
        foreach($values as $key=>$v) { $row->$key=$v; }
    }
    protected function rows(string $sql,array $args): array {
        if (str_contains($sql,'countused,counterror')) { return []; }
        check(str_contains($sql,'NOT EXISTS'),'Only production opponent query uses rows in mock');
        [,$id,$period,$kind,$device]=$args;
        $claimed=array_column($this->rounds,'duelid');
        return array_values(array_filter($this->rounds,fn($r)=>$r->mmogameid===$id && $r->numgame===$period &&
            $r->kind===$kind && $r->device!==$device && !$r->retired && $r->finished && !$r->duelid &&
            !in_array($r->id,$claimed,true)));
    }
    public function sync_grade(stdClass $game,int $user,int $avatarid=0): void {}
    public function score(stdClass $game,int $user): array {
        $total=0;
        foreach($this->memberRows as $m) { if($m->numgame===$game->numgame && $m->auserid===$user) { $total+=$m->points; } }
        return [$total,1];
    }
    public function duel(stdClass $game,int $user): array { return ['status'=>'']; }
}

function enter($service,string $guid,int $count): array {
    $admission=$service->admit(1,$guid,$count);
    check(isset($admission['sessionkeys']),'Admit seats');
    $keys=$admission['sessionkeys'];
    $res=$service->play(1,'open',$keys);
    check(!isset($res['errorcode']),'Open '.json_encode($res));
    return [$keys,$res];
}
function answer($service,$keys,$board,bool $correct=true): array {
    $choice=array_search($correct?'4':'5',$board['choices'],true);
    return $service->play(1,'answer',$keys,$board['seat'],$board['key'],$board['revision'],$choice);
}
function options($mode,$overrides=[]): array {
    return MmoGame_Snakes_Options::get($mode,json_encode((object)$overrides));
}
check(count(MmoGame_Snakes_Options::MODES)===7,'Seven modes');
foreach ([1,2,3,4] as $art) {
    $map=MmoGame_Snakes_Board::describe(options('alone',['board'=>$art]));
    check($map['end']===($art%2?64:36),'Board dimensions');
}
$map=MmoGame_Snakes_Board::describe(options('alone',['board'=>0,'cols'=>3,'rows'=>3,'links'=>'L2-5,S4-8']));
check(MmoGame_Snakes_Board::move($map,1,1,1,true)['to']===5,'Ladder');
check(MmoGame_Snakes_Board::move($map,1,8,2,false)['to']===4,'Wrong answer snake');
check(MmoGame_Snakes_Board::move($map,2,6,2,true)['to']===4,'Landing snake');
foreach (MmoGame_Snakes_Options::MODES as $mode=>$bounds) {
    $opt=options($mode);
    $store=new MemorySnakesStore($mode);
    $service=new MmoGame_Snakes_Service($store);
    [$keys,$res]=enter($service,str_repeat('a',32),$opt['seats']);
    $boards=array_column($res['boards'],null,'seat');
    check(count($boards)===$opt['seats'],'Seat count '.$mode);
    check(!isset($boards[0]['solution']) && !isset($boards[0]['answer']),'Private solution');
    if ($mode==='split') {
        $res=answer($service,$keys,$boards[0]);
        $new=array_column($res['boards'],null,'seat');
        check($new[0]['review'] && !$new[1]['review'],'Independent Split');
    } else {
        $active=array_filter($boards,static fn($b)=>$b['active']);
        foreach ($active as $seat=>$b) {
            $res=answer($service,$keys,$b,$seat===0);
            check(!isset($res['errorcode']),'Answer '.$mode.' '.json_encode($res));
        }
        foreach ($res['boards'] as $b) { check($b['review'] && $b['solution']==='4','Review '.$mode); }
        $b=array_column($res['boards'],null,'seat')[0];
        $next=$service->play(1,'next',$keys,0,$b['key'],$b['revision']);
        check(!$next['boards'][0]['review'] && $next['boards'][0]['step']===2,'Next '.$mode);
    }
}
$store=new MemorySnakesStore('cooperative',['seats'=>2]);
$service=new MmoGame_Snakes_Service($store);
[$keys,$res]=enter($service,str_repeat('a',32),2);
$b=array_column($res['boards'],null,'seat');
$wait=answer($service,$keys,$b[0]);
check($wait['boards'][0]['locked'] && !isset($wait['boards'][0]['answer']) && $wait['grades']===[0,0],'No early correctness or score');
$repeat=answer($service,$keys,$b[0]);
check($repeat['feedback']==='stale','Replay ignored');
check(count($store->captured_events)===1,'Single accepted answer before group settlement');
$e=reset($store->captured_events);check($e['scope']==='shared' && $e['correct']===1 && $e['queryid']>0,'Linked shared answer');
$settled=answer($service,$keys,$b[1],false);
check($settled['boards'][0]['square']===1 && $settled['grades']===[1,0],'Tie: pawn stays, individual scoring');
check(count($store->captured_events)===2 && end($store->captured_events)['correct']===0,'Wrong linked answer');
check($settled['boards'][1]['answer']['specificfeedback']==='Try adding again.','Wrong feedback after settlement');
$store->g->playstate=2;
check($service->play(1,'sync',$keys)['boards']===[],'Teacher pause');
$store->g->playstate=1;$store->g->numgame=2;
check($service->play(1,'sync',$keys)['boards']===[],'Period isolation');
$store->g->numgame=1;
$store->cards[1]['version']='edited';
$changed=$service->play(1,'sync',$keys);
check($changed['feedback']==='stale' && $changed['boards'][0]['key']!==$b[0]['key'],'Bank change creates fresh round');
$store=new MemorySnakesStore('aduel',['limit'=>10]);
$service=new MmoGame_Snakes_Service($store);
[$keys,$res]=enter($service,str_repeat('a',32),1);
for ($i=0;$i<10;$i++) {
    $res=answer($service,$keys,$res['boards'][0],false);
    if ($res['boards'][0]['complete']) { break; }
    $board=$res['boards'][0];
    $res=$service->play(1,'next',$keys,0,$board['key'],$board['revision']);
}
check($res['boards'][0]['complete'],'ADuel completes at turn limit');
$first=$store->current($store->g,1);
[$rival,$res]=enter($service,str_repeat('b',32),1);
$paired=end($store->rounds);
check($paired->duelid===$first->id && $store->layout($paired)['plan']===$store->layout($first)['plan'],'ADuel matches the exact pinned plan');
[$third,$res]=enter($service,str_repeat('c',32),1);
check(end($store->rounds)->duelid===null,'Only one rival may claim a board');
$sa=MmoGame_Snakes_Bank::pool([(object)['queryid'=>2,'qtype'=>'shortanswer','questiontext'=>'City','answertext'=>'Πάτρα','fraction'=>1,'feedback'=>'']]);
check(MmoGame_Snakes_Bank::answer($sa[2],[],-1,'ΠΑΤΡΑ',false)['correct']===false,'Accent-sensitive literal');
check(MmoGame_Snakes_Bank::answer($sa[2],[],-1,'Πάτρα',false)['correct'],'Literal answer');
check(mmogame_snakes_request(new WP_REST_Request(['id'=>1,'action'=>'admit','session'=>'wrong']))->data['data']['errorcode']==='invalid_session','REST admission guard');
echo "PASS: Snakes board, seven modes, private responses, settlement, retries, period and bank guards\n";
