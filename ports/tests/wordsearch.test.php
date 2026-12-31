<?php
require_once __DIR__.'/wp-platform-stubs.php';
/** Source-engine and WordPress station contract tests; memory store, no live database. */
if (PHP_SAPI!=='cli') { exit(1); }
define('ABSPATH',__DIR__);
function check($ok,$msg) { if (!$ok) { throw new RuntimeException($msg); } }
function add_action(...$a) {}
function mmogame_wordsearch_schema_ready() { return true; }
function mmogame_validate_game_session($id,$key) { return $id===1 && $key===str_repeat('s',32); }
class WP_REST_Request {
    public function __construct(private $input) {}
    public function get_json_params() { return $this->input; }
}
class WP_REST_Response {
    public function __construct(public $data, $status) {}
}
$root=rtrim($argv[1],'/\\');
foreach (['unicode','word-bank','puzzle','round-rules','options','bank','store','service','rest'] as $name) {
    require_once $root.'/type/wordsearch/classes/class-mmogame-wordsearch-'.$name.'.php';
}
require_once __DIR__.'/learning-event-capture.php';
class MemoryWordSearchStore extends MmoGame_WordSearch_Store {
    use Learning_Event_Capture;
    public $g,$rounds=[],$memberRows=[],$users=[],$seq=0;
    public $cards=[];
    public function pool(stdClass $game): array { return $this->cards; }
    public function record_answer(stdClass $game,int $user,int $question,bool $correct): void {}
    public function __construct(string $mode='alone',array $opts=[]) {
        $this->g=(object)['id'=>1,'numgame'=>1,'type'=>'wordsearch','mode'=>$mode,'kinduser'=>'guid','qbank'=>'WordPress','qbankparams'=>'1','specificfeedback'=>1,
          'enabled'=>1,'playstate'=>1,'modeparams'=>json_encode((object)$opts)];
        $this->prefix='wp_';
        $rows=[];
        foreach (['ΜΠΑΝΑΝΑ','ΚΑΡΑΒΙ','ΠΑΙΔΙ','ΒΙΒΛΙΟ','ΜΑΤΙΑ','ΠΟΔΗΛΑΤΟ','ΜΑΜΑ','ΣΑΛΑΤΑ'] as $i=>$word) {
            $rows[]=(object)['queryid'=>$i+1,'qtype'=>'shortanswer','questiontext'=>'Clue '.($i+1),
                'questioncategoryid'=>1,'answertext'=>$word,'fraction'=>1];
        }
        $this->cards=MmoGame_WordSearch_Bank::pool($rows);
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
        if($name==='_wordsearch_rounds') { $this->rounds[$values['id']]=(object)$values; }
        elseif($name==='_wordsearch_members') { $this->memberRows[$values['id']]=(object)$values; }
        else { throw new RuntimeException('Unexpected insert'); }
        return $values['id'];
    }
    protected function update(string $name,int $id,array $values): void {
        $row=$name==='_wordsearch_rounds'?$this->rounds[$id]:$this->memberRows[$id];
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
function command($service,$keys,$board,string $action,int $clue=-1,array $line=[-1,-1]): array {
    $res=$service->play(1,$action,$keys,$board['seat'],$board['key'],$board['revision'],$clue,$line[0],$line[1]);
    check(!isset($res['errorcode']),'Command '.$action.' '.json_encode($res));
    return $res;
}
function solution($store,$board,$clue): array {
    $word=null;
    foreach ($store->cards as $entry) {
        if ($entry['clue']===$board['clues'][$clue]['text']) { $word=$entry['word']; break; }
    }
    if ($word===null) { throw new RuntimeException('Missing test solution'); }
    // Locate from the public grid like a player. This also covers incidental occurrences.
    $size=$board['size'];$length=count(MmoGame_WordSearch_Unicode::letters($word));
    for ($a=0;$a<$size*$size;$a++) {
        for ($b=0;$b<$size*$size;$b++) {
            $line=MmoGame_WordSearch_Puzzle::path($size,$a,$b);
            if (count($line)===$length && implode('',array_map(fn($pos)=>$board['cells'][$pos],$line))===$word) { return [$a,$b]; }
        }
    }
    throw new RuntimeException('Missing grid word');
}
function solve($service,$store,$keys,$board,$clue): array {
    return command($service,$keys,$board,'select',-1,array_reverse(solution($store,$board,$clue)));
}
function board($res,$seat): array { return array_column($res['boards'],null,'seat')[$seat]; }
check(count(MmoGame_WordSearch_Options::MODES)===7,'Seven modes');
check(MmoGame_WordSearch_Word_Bank::plain('<p>Αθήνα</p><script>hidden</script><style>body{}</style>')==='Αθήνα','Script and style contents excluded from plain words');

foreach ([
    ['μπανάνα','ΜΠΑΝΑΝΑ'],['Μαΐου','ΜΑΙΟΥ'],["Μαι\u{0308}\u{0301}ου",'ΜΑΙΟΥ'],
    ['Αθή-νας','ΑΘΗΝΑΣ'],['BA-NA-NA','BANANA'],['café','CAFE'],['école','ECOLE'],
    ["Μα ’ μα",'ΜΑΜΑ'],['<b>Σπάρτη</b>','ΣΠΑΡΤΗ']
] as [$input,$word]) { check(MmoGame_WordSearch_Word_Bank::normalise($input)===$word,'Normalise '.$input); }
foreach (['MAGΑ','ΜΑ2','Μ*Α','ΠΑ','ABCDEFGHIJKLMNOPQ'] as $bad) {
    check(MmoGame_WordSearch_Word_Bank::normalise($bad)==='','Reject '.$bad);
}
$rows=[];
foreach (['Αθήνα','ΑΘΗΝΑ','ΑΝΗΘΑ','αθή-να','ΜΠΑΝΑΝΑ','café'] as $i=>$word) {
    $rows[]=(object)['queryid'=>$i+1,'qtype'=>'shortanswer','questiontext'=>'Clue '.$i,
        'questioncategoryid'=>1,'answertext'=>$word,'fraction'=>1];
}
$pool=MmoGame_WordSearch_Bank::pool($rows);
check(count($pool)===3,'Normalisation and reverse deduplication');
foreach ([2,3,8] as $directions) {
    for ($repeat=0;$repeat<3;$repeat++) {
        $layout=MmoGame_WordSearch_Puzzle::build($pool,$directions);
        check($layout['size']>=8 && $layout['size']<=16 && count($layout['cells'])===$layout['size']**2,'Grid bounds');
        check(MmoGame_WordSearch_Puzzle::valid($layout,$pool),'Valid generated grid');
        $view=MmoGame_WordSearch_Puzzle::visible($layout,$pool);
        foreach ($view['clues'] as $clue) { check(!array_intersect_key($clue,array_flip(['start','end','word'])),'Unsolved answers hidden'); }
        foreach ($layout['targets'] as $i=>$target) {
            check(MmoGame_WordSearch_Puzzle::match($layout,$pool,$target['start'],$target['end'])===$i,'Forward line');
            check(MmoGame_WordSearch_Puzzle::match($layout,$pool,$target['end'],$target['start'])===$i,'Reverse line');
        }
    }
}
check(MmoGame_WordSearch_Puzzle::path(8,7,9)===[],'Reject row wrapping');
check(MmoGame_WordSearch_Puzzle::path(8,0,18)===[0,9,18],'Diagonal');
check(MmoGame_WordSearch_Puzzle::path(8,18,0)===[18,9,0],'Reverse diagonal');
check(MmoGame_WordSearch_Puzzle::path(8,0,64)===[],'Reject out of bounds');

foreach (MmoGame_WordSearch_Options::MODES as $mode=>$bounds) {
    $opt=MmoGame_WordSearch_Options::get($mode);
    $store=new MemoryWordSearchStore($mode);
    $service=new MmoGame_WordSearch_Service($store);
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
    if ($mode==='splitrace' || $mode==='splitteamrace') { check(!isset(board($after,$b['seat'])['clues'][0]['start']),'Hide race answer'); }
    if ($mode==='splitrelay') { check($after['round']['groups'][0]['turn']!==$b['seat'],'Rotate only after resolution'); }
}
// A free selection that does not match any target counts only as a miss;
// the relay keeps its active role until a word is resolved.
$store=new MemoryWordSearchStore('splitrelay',['words'=>2,'seats'=>2]);
$service=new MmoGame_WordSearch_Service($store);
[$keys,$res]=enter($service,str_repeat('a',32),2);
$b=board($res,0);
$state=$store->layout(end($store->rounds));
$line=[];
for ($row=0;$row<$b['size'] && !$line;$row++) {
    for ($col=0;$col<$b['size']-2;$col++) {
        $a=$row*$b['size']+$col;
        if (MmoGame_WordSearch_Puzzle::match($state['layouts'][0],$store->cards,$a,$a+2)===null) { $line=[$a,$a+2];break; }
    }
}
check((bool)$line,'A valid non-target line');
$miss=command($service,$keys,$b,'select',-1,$line);
check($miss['feedback']==='miss' && $miss['grades']===[0,0] && $miss['round']['groups'][0]['turn']===0,'Miss does not change grade or turn');
check(board($miss,0)['revision']===$b['revision']+1,'Miss advances revision');
$e=reset($store->captured_events);
check(count($store->captured_events)===1 && $e['outcome']==='miss' && $e['queryid']===null && $e['correct']===null,'Miss is not a fabricated wrong response');

// First racer finishes via reveals; second racer wins by finding a word.
$store=new MemoryWordSearchStore('splitrace',['words'=>1,'seats'=>2]);
$service=new MmoGame_WordSearch_Service($store);
[$keys,$res]=enter($service,str_repeat('a',32),2);
check(board($res,0)['cells']===board($res,1)['cells'],'Race uses identical grids');
$res=command($service,$keys,board($res,0),'reveal',0);
check(!$res['round']['done'] && !isset(board($res,0)['clues'][0]['word']),'Hold revealed word until all finish');
check(command($service,$keys,board($res,0),'next')['feedback']==='roundwait','Cannot start next round early');
$res=solve($service,$store,$keys,board($res,1),0);
check($res['round']['done'] && $res['round']['groups'][1]['place']===1 && isset(board($res,0)['clues'][0]['word']),'Correct count beats speed and final results reveal');

$store=new MemoryWordSearchStore('cooperative',['words'=>2,'seats'=>2]);
$service=new MmoGame_WordSearch_Service($store);
[$keys,$res]=enter($service,str_repeat('a',32),2);
$b=board($res,1);
$blocked=command($service,$keys,$b,'reveal',0);
check($blocked['feedback']==='otherclue','Respect clue ownership');
$blocked=solve($service,$store,$keys,$b,0);
check($blocked['feedback']==='otherclue','Cannot find another seat’s clue');
$invalid=$service->play(1,'select',$keys,1,$b['key'],$b['revision'],-1,0,255);
check($invalid['errorcode']==='invalid_parameter','Reject out-of-grid endpoint');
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

$store=new MemoryWordSearchStore('aduel',['words'=>2]);
$service=new MmoGame_WordSearch_Service($store);
[$keys,$res]=enter($service,str_repeat('a',32),1);
$res=solve($service,$store,$keys,board($res,0),0);
$res=command($service,$keys,board($res,0),'reveal',1);
check(board($res,0)['complete'],'First duel board complete');
$first=$store->current($store->g,1);
[$rival,$res]=enter($service,str_repeat('b',32),1);
$paired=end($store->rounds);
check($paired->duelid===$first->id,'Claim completed board');
check(board($res,0)['cells']===$store->layout($first)['layouts'][0]['cells'],'Same layout');
$firstLayout=$store->layout($first)['layouts'][0];$secondLayout=$store->layout($paired)['layouts'][0];
check($firstLayout['targets'][0]['placed']===[$secondLayout['targets'][0]['start'],$secondLayout['targets'][0]['end']],'Challenger receives original placement');
$res=command($service,$rival,board($res,0),'reveal',0);
$res=solve($service,$store,$rival,board($res,0),1);
check($res['grades']===[2] && $store->score($store->g,1)[0]===2,'Exclusive-word bonus awarded once to both');
$last=command($service,$rival,board($res,0),'next');
check($last['grades']===[2],'Bonus persists');
check(mmogame_wordsearch_request(new WP_REST_Request(['id'=>1,'action'=>'admit','session'=>'wrong']))->data['data']['errorcode']==='invalid_session','REST admission guard');
echo "PASS: WordSearch Greek/Latin normalisation, bounded grid and reverse line, seven modes, ownership, race masking, revisions, period and ADuel bonus\n";
