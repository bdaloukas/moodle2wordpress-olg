<?php
require_once __DIR__.'/wp-platform-stubs.php';
/** Source-engine and WordPress station contract tests; memory store, no live database. */
if (PHP_SAPI!=='cli') { exit(1); }
define('ABSPATH',__DIR__);
function check($ok,$msg) { if (!$ok) { throw new RuntimeException($msg); } }
function add_action(...$a) {}
function mmogame_syllable_schema_ready() { return true; }
function mmogame_validate_game_session($id,$key) { return $id===1 && $key===str_repeat('s',32); }
class WP_REST_Request {
    public function __construct(private $input) {}
    public function get_json_params() { return $this->input; }
}
class WP_REST_Response {
    public function __construct(public $data, $status) {}
}
$root=rtrim($argv[1],'/\\');
foreach (['unicode','segmenter','puzzle','round-rules','options','bank','store','service','rest'] as $name) {
    require_once $root.'/type/syllable/classes/class-mmogame-syllable-'.$name.'.php';
}
require_once __DIR__.'/learning-event-capture.php';
class MemorySyllableStore extends MmoGame_Syllable_Store {
    use Learning_Event_Capture;
    public $g,$rounds=[],$memberRows=[],$users=[],$seq=0;
    public $cards=[];
    public function pool(stdClass $game): array { return $this->cards; }
    public function record_answer(stdClass $game,int $user,int $question,bool $correct): void {}
    public function __construct(string $mode='alone',array $opts=[]) {
        $this->g=(object)['id'=>1,'numgame'=>1,'type'=>'syllable','mode'=>$mode,'kinduser'=>'guid','qbank'=>'WordPress','qbankparams'=>'1','specificfeedback'=>1,
          'enabled'=>1,'playstate'=>1,'modeparams'=>json_encode((object)$opts)];
        $this->prefix='wp_';
        $rows=[];
        foreach (['ΜΠΑ-ΝΑ-ΝΑ','ΚΑ-ΡΑ-ΒΙ','ΠΑΙ-ΔΙ','ΒΙ-ΒΛΙ-Ο','ΜΑ-ΤΙΑ','ΠΟ-ΔΗ-ΛΑ-ΤΟ','ΜΑ-ΜΑ','ΣΑ-ΛΑ-ΤΑ'] as $i=>$word) {
            $rows[]=(object)['queryid'=>$i+1,'qtype'=>'shortanswer','questiontext'=>'Clue '.($i+1),
                'questioncategoryid'=>1,'answertext'=>$word,'fraction'=>1];
        }
        $this->cards=MmoGame_Syllable_Bank::pool($rows,false);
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
        if($name==='_syllable_rounds') { $this->rounds[$values['id']]=(object)$values; }
        elseif($name==='_syllable_members') { $this->memberRows[$values['id']]=(object)$values; }
        else { throw new RuntimeException('Unexpected insert'); }
        return $values['id'];
    }
    protected function update(string $name,int $id,array $values): void {
        $row=$name==='_syllable_rounds'?$this->rounds[$id]:$this->memberRows[$id];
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
        foreach($this->memberRows as $m) { if($m->numgame===$game->numgame && $m->auserid===$user) { $total+=$m->points+$m->bonus; } }
        return [$total,1];
    }
    protected function row(string $sql,array $args): ?stdClass {
        if (str_contains($sql,'finished>0 AND retired=0')) {
            [,$id,$game,$period,$kind]=$args;
            $r=$this->rounds[$id]??null;
            return $r && $r->mmogameid===$game && $r->numgame===$period && $r->kind===$kind && $r->finished && !$r->retired ? clone $r : null;
        }
        throw new RuntimeException('Unexpected row');
    }
    public function duel(stdClass $game,int $user): array { return ['status'=>'']; }
}

function enter($service,string $guid,int $count): array {
    $admission=$service->admit(1,$guid,$count);
    check(isset($admission['sessionkeys']),'Admit seats');
    $keys=$admission['sessionkeys'];$res=$service->play(1,'open',$keys);
    check(!isset($res['errorcode']),'Open '.json_encode($res));
    return [$keys,$res];
}
function command($service,$keys,$board,string $action,int $clue=-1,array $order=[]): array {
    $res=$service->play(1,$action,$keys,$board['seat'],$board['key'],$board['revision'],$clue,$order);
    check(!isset($res['errorcode']),'Command '.$action.' '.json_encode($res));
    return $res;
}
function solution($store,$board,$clue): array {
    foreach ($store->cards as $entry) {
        if ($entry['clue']===$board['clues'][$clue]['text']) {
            return array_map(static fn($s)=>array_search($s,$board['tiles'],true),$entry['parts']);
        }
    }
    throw new RuntimeException('Missing test solution');
}
function solve($service,$store,$keys,$board,$clue): array {
    return command($service,$keys,$board,'select',$clue,solution($store,$board,$clue));
}
function board($res,$seat): array { return array_column($res['boards'],null,'seat')[$seat]; }
check(count(MmoGame_Syllable_Options::MODES)===7,'Seven modes');
foreach ([
    ['μπανάνα',['ΜΠΑ','ΝΑ','ΝΑ']],['ΜΑΤΙΑ',['ΜΑ','ΤΙΑ']],['μα-μά',['ΜΑ','ΜΑ']],
    ['Μαΐου',['ΜΑ','Ϊ','ΟΥ']],["Μαι\u{0308}\u{0301}ου",['ΜΑ','Ϊ','ΟΥ']],
    ['ΚΑ-ΡΑ-ΒΙ',['ΚΑ','ΡΑ','ΒΙ']],['BA-NA-NA',['BA','NA','NA']],['ΣΧΟΛΕΙΟ',['ΣΧΟ','ΛΕΙ','Ο']]
] as [$word,$parts]) { check(MmoGame_Syllable_Segmenter::split($word)===$parts,'Segment '.$word); }
check(MmoGame_Syllable_Segmenter::split('μπανάνα',true)===[],'Manual only');
foreach (['ΜΑ--ΜΑ','MAGΑ','ΜΑ2','Μ*Α','ΜΜ-ΝΑ','ΠΑ'] as $bad) { check(MmoGame_Syllable_Segmenter::split($bad)===[],'Reject '.$bad); }
$pool=MmoGame_Syllable_Bank::pool([
    (object)['queryid'=>1,'qtype'=>'shortanswer','questiontext'=>'Fruit','questioncategoryid'=>1,'answertext'=>'ΜΠΑ-ΝΑ-ΝΑ','fraction'=>1],
    (object)['queryid'=>2,'qtype'=>'shortanswer','questiontext'=>'Fruit duplicate','questioncategoryid'=>1,'answertext'=>'μπανάνα','fraction'=>1],
],false);
check(count($pool)===1,'Deduplicate word');
$layout=MmoGame_Syllable_Puzzle::build($pool);
$v=MmoGame_Syllable_Puzzle::visible($layout,$pool);
check(count($v['tiles'])===2 && max($v['counts'])===2 && !isset($v['clues'][0]['parts']),'Repeated syllable count and hidden order');
check(MmoGame_Syllable_Puzzle::matches($layout,$pool,0,$layout['targets'][0]['order']),'Exact order');
$bad=$layout['targets'][0]['order'];$bad[0]=$bad[1];
try { MmoGame_Syllable_Puzzle::matches($layout,$pool,0,$bad);throw new RuntimeException('Expected invalid tile'); }
catch (InvalidArgumentException $expected) {}

foreach (MmoGame_Syllable_Options::MODES as $mode=>$bounds) {
    $opt=MmoGame_Syllable_Options::get($mode);
    $store=new MemorySyllableStore($mode);
    $service=new MmoGame_Syllable_Service($store);
    [$keys,$res]=enter($service,str_repeat('a',32),$opt['seats']);
    check(count($res['boards'])===$opt['seats'],'Seat count '.$mode);
    $b=board($res,0);
    $i=0;
    if (isset($res['round'])) {
        $group=$res['round']['groups'][0];
        if ($group['turn']>=0) { $b=board($res,$group['turn']); }
        if (isset($b['clues'][0]['owner'])) { $b=board($res,$b['clues'][0]['owner']); }
    }
    $after=solve($service,$store,$keys,$b,$i);
    check($after['feedback']==='correct' && $after['grades'][$b['seat']]===1,'First answer '.$mode.' '.json_encode($after));
    $repeat=command($service,$keys,$b,'select',$i,solution($store,$b,$i));
    check($repeat['feedback']==='stale' && $repeat['grades']===$after['grades'],'Replay ignored '.$mode);
    check(count($store->captured_events)===1,'One accepted event '.$mode);
    $e=reset($store->captured_events);
    check($e['queryid']>0 && $e['correct']===1 && $e['outcome']==='correct','Linked event '.$mode);
    if ($mode==='split') { check(board($after,1)['clues'][0]['status']==='','Independent Split'); }
    if ($mode==='splitrace' || $mode==='splitteamrace') { check(!isset(board($after,$b['seat'])['clues'][0]['parts']),'Hide race answer'); }
    if ($mode==='splitrelay') { check($after['round']['groups'][0]['turn']!==$b['seat'],'Rotate only after resolution'); }
}
$store=new MemorySyllableStore('cooperative',['words'=>2,'seats'=>2]);
$service=new MmoGame_Syllable_Service($store);
[$keys,$res]=enter($service,str_repeat('a',32),2);
$b=board($res,1);
$blocked=command($service,$keys,$b,'reveal',0);
check($blocked['feedback']==='otherclue','Respect clue ownership');
$res=solve($service,$store,$keys,board($res,0),0);
check(board($res,1)['clues'][0]['status']==='found' && $res['grades']===[1,0],'Shared progress and individual mark');
$res=command($service,$keys,board($res,1),'reveal',1);
check($res['round']['done'] && $res['grades']===[1,0],'Confirmed reveal, no point');
$b=board($res,0);
$next=command($service,$keys,$b,'next');
check(board($next,0)['number']===2 && board($next,0)['clues'][0]['owner']===1,'New round rotates assignment');
$store->g->playstate=2;
check($service->play(1,'sync',$keys)['boards']===[],'Teacher pause');
$store->g->playstate=1;$store->g->numgame=2;
check($service->play(1,'sync',$keys)['boards']===[],'Period isolation');
$store->g->numgame=1;
foreach ($store->cards as &$card) { $card['version']='edited'; } unset($card);
$res=$service->play(1,'sync',$keys);
check($res['feedback']==='stale' && board($res,0)['key']!==board($next,0)['key'],'Bank changed');
$store->cards=array_slice($store->cards,0,1,true);
check($service->play(1,'sync',$keys)['feedback']==='shortbank','Minimum bank');

$store=new MemorySyllableStore('aduel',['words'=>2]);
$service=new MmoGame_Syllable_Service($store);
[$keys,$res]=enter($service,str_repeat('a',32),1);
$res=solve($service,$store,$keys,board($res,0),0);
$res=command($service,$keys,board($res,0),'reveal',1);
check(board($res,0)['complete'],'First duel board complete');
$first=$store->current($store->g,1);
[$rival,$res]=enter($service,str_repeat('b',32),1);
$paired=end($store->rounds);
check($paired->duelid===$first->id,'Claim completed board');
check(board($res,0)['tiles']===$store->layout($first)['layouts'][0]['tiles'],'Same layout');
$res=command($service,$rival,board($res,0),'reveal',0);
$res=solve($service,$store,$rival,board($res,0),1);
check($res['grades']===[2] && $store->score($store->g,1)[0]===2,'Exclusive-word bonus awarded once to both');
$last=command($service,$rival,board($res,0),'next');
check($last['grades']===[2],'Bonus persists');
check(mmogame_syllable_request(new WP_REST_Request(['id'=>1,'action'=>'admit','session'=>'wrong']))->data['data']['errorcode']==='invalid_session','REST admission guard');
echo "PASS: Syllable Greek/English segmentation, repeated tiles, seven modes, ownership, race masking, revisions, period and ADuel bonus\n";
