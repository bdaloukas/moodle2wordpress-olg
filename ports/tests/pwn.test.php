<?php
/** Source-engine and WordPress station contract tests; memory store, no live database. */
if (PHP_SAPI!=='cli') { exit(1); }
define('ABSPATH',__DIR__);
function check($ok,$msg) { if (!$ok) { throw new RuntimeException($msg); } }
function add_action(...$a) {}
function esc_html($value) { return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function mmogame_pwn_schema_ready() { return true; }
function mmogame_validate_game_session($id,$key) { return $id===1 && $key===str_repeat('s',32); }
class WP_REST_Request {
    public function __construct(private $input) {}
    public function get_json_params() { return $this->input; }
}
class WP_REST_Response {
    public function __construct(public $data, $status) {}
}
$root=rtrim($argv[1],'/\\');
foreach (['engine','options','store','service','rest'] as $name) {
    require_once $root.'/type/pwn/classes/class-mmogame-pwn-'.$name.'.php';
}
function options(string $mode,array $overrides=[]): array {
    return MmoGame_Pwn_Options::get($mode,json_encode((object)$overrides));
}
check(count(MmoGame_Pwn_Options::MODES)===16,'All source modes');
foreach (['height'=>999, 'sum'=>'<script>alert(1)</script>', 'seats'=>999] as $setting=>$bad) {
    try {
        options('alone',[$setting=>$bad]);
        throw new LogicException('Invalid PWN setting accepted');
    } catch (InvalidArgumentException $expected) {
        check($expected->getMessage()==='Invalid PWN option: '.$setting,'Safe diagnostic identifies the fixed setting, not the submitted value');
    }
}

check(MmoGame_Pwn_Engine::match_count([8,3,6],9)===2,'Clear suffix only');
check(MmoGame_Pwn_Engine::match_count([2,8,7],9)===0,'No skipping');
$opt=options('alone',['height'=>6]);
$state=MmoGame_Pwn_Engine::start('alone',$opt,[0],1);
$well=$state['wells'][0];
$well['cols'][0]=[1,1,1,1,1,3];
MmoGame_Pwn_Engine::land($well,$opt,1,6);
check($well['lost'] && $well['score']===0 && count($well['cols'][0])===6,'Overflow precedes clear');
$well=$state['wells'][0];$well['cols'][0]=[8,3];
MmoGame_Pwn_Engine::land($well,$opt,1,6);
check($well['cols'][0]===[8] && $well['score']===2,'Correct score and retained bottom');
foreach (array_keys(MmoGame_Pwn_Options::MODES) as $mode) {
    $opt=options($mode);
    $seats=range(0,$opt['seats']-1);
    if ($mode==='split') { $seats=[0]; }
    $a=MmoGame_Pwn_Engine::start($mode,$opt,$seats,17);
    $b=MmoGame_Pwn_Engine::start($mode,$opt,$seats,17);
    check($a===$b,'Deterministic '.$mode);
    $public=MmoGame_Pwn_Engine::project($a);
    foreach (['seed','w','z','queue','pending','options'] as $key) {
        check(!array_key_exists($key,$public),'Hide private state '.$key);
    }
    foreach (MmoGame_Pwn_Engine::tasks($a) as $seat=>$t) {
        MmoGame_Pwn_Engine::commit($a,$seat,$t['left']);
    }
    check($a['turn']===1,'First complete turn '.$mode);
    if (in_array($mode,MmoGame_Pwn_Engine::MANUAL,true)) { check($public['speed']===0,'Manual fall policy'); }
}
foreach (range(5,20) as $sum) {
    foreach ([1,42,987] as $seed) {
        $p=MmoGame_Pwn_Engine::start('puzzle',options('puzzle',['sum'=>$sum]),[0],$seed);
        for ($i=0;$i<5;$i++) {
            $number=MmoGame_Pwn_Engine::tasks($p)[0]['number']; $col=0;
            foreach ($p['wells'][0]['cols'] as $j=>$stack) {
                if ($stack && MmoGame_Pwn_Engine::match_count([...$stack,$number],$sum)) { $col=$j+1; break; }
            }
            check($col>0,'Solvable puzzle');
            MmoGame_Pwn_Engine::commit($p,0,$col);
        }
        check($p['end']==='solved','Puzzle ends in five turns');
    }
}
foreach (['majority','unanimity'] as $mode) {
    $v=MmoGame_Pwn_Engine::start($mode,options($mode,['seats'=>3]),[0,1,2],1);
    check(MmoGame_Pwn_Engine::commit($v,0,1)==='waiting','Vote waiting');
    check(MmoGame_Pwn_Engine::project($v)['tasks'][0]['locked'],'Voter locked');
    MmoGame_Pwn_Engine::commit($v,1,2);
    check(MmoGame_Pwn_Engine::commit($v,2,3)==='revote' && $v['turn']===0,'No agreement');
    foreach ([0,1,2] as $i) { $result=MmoGame_Pwn_Engine::commit($v,$i,4); }
    check($result==='placed' && $v['turn']===1,'Agreement');
}
$x=MmoGame_Pwn_Engine::start('splitcoop',options('splitcoop'),[0,1],1);
$tasks=MmoGame_Pwn_Engine::tasks($x);
check($tasks[0]['right']<$tasks[1]['left'],'Different sections');
MmoGame_Pwn_Engine::commit($x,0,$tasks[0]['left']);MmoGame_Pwn_Engine::commit($x,1,$tasks[1]['left']);
check(MmoGame_Pwn_Engine::tasks($x)[0]['left']>$tasks[0]['left'],'Rotating sections');
$x=MmoGame_Pwn_Engine::start('splitteamrace',options('splitteamrace'),[0,1,2,3],1);
check(array_keys(MmoGame_Pwn_Engine::tasks($x))===[0,1],'First pair');
MmoGame_Pwn_Engine::commit($x,0,1);MmoGame_Pwn_Engine::commit($x,1,1);
check(array_keys(MmoGame_Pwn_Engine::tasks($x))===[2,3],'Relay team rotation');

require_once __DIR__.'/learning-event-capture.php';
class MemoryPwnStore extends MmoGame_Pwn_Store {
    use Learning_Event_Capture;
    public $g,$rounds=[],$memberRows=[],$users=[],$seq=0;
    public function __construct(string $mode='alone',array $opts=[]) {
        $this->g=(object)['id'=>1,'numgame'=>1,'type'=>'pwn','mode'=>$mode,'kinduser'=>'guid','qbank'=>'',
          'enabled'=>1,'playstate'=>1,'modeparams'=>json_encode((object)$opts)];
        $this->prefix='wp_';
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
        if($name==='_pwn_rounds') { $this->rounds[$values['id']]=(object)$values; }
        elseif($name==='_pwn_members') { $this->memberRows[$values['id']]=(object)$values; }
        else { throw new RuntimeException('Unexpected insert'); }
        return $values['id'];
    }
    protected function update(string $name,int $id,array $values): void {
        $row=$name==='_pwn_rounds'?$this->rounds[$id]:$this->memberRows[$id];
        foreach($values as $key=>$v) { $row->$key=$v; }
    }
    protected function rows(string $sql,array $args): array {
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
    public function best(stdClass $game,int $user,int $goal): int { return 0; }
    public function duel(stdClass $game,int $user): array { return ['status'=>'']; }
}
function enter(MmoGame_Pwn_Service $service,string $guid,int $count): array {
    $admission=$service->admit(1,$guid,$count);
    check(isset($admission['sessionkeys']),'Admit seats');
    $keys=$admission['sessionkeys'];
    $res=$service->play(1,'open',$keys);
    check(!isset($res['errorcode']),'Open '.json_encode($res));
    return [$keys,$res];
}
function move($service,$keys,$table,$seat,$column,$action='drop') {
    $users=array_column($table['users'],null,'seat');
    $u=$users[$seat];
    return $service->play(1,$action,$keys,$seat,$u['key'],$u['revision'],$column);
}
function finish($service,$keys,$res): array {
    for ($i=0;$i<50 && $res['tables'][0]['end']==='';$i++) {
        $t=$res['tables'][0];
        $task=$t['tasks'][0];
        $res=move($service,$keys,$t,$task['seat'],$task['left']);
        check(!isset($res['errorcode']),'Finish round');
    }
    check($res['tables'][0]['end']!=='','Round ends');
    return $res;
}
$a=str_repeat('a',32);$b=str_repeat('b',32);$c=str_repeat('c',32);
foreach (array_keys(MmoGame_Pwn_Options::MODES) as $mode) {
    $store=new MemoryPwnStore($mode);$service=new MmoGame_Pwn_Service($store);
    $count=options($mode)['seats'];[$keys,$opened]=enter($service,$a,$count);
    $table=$opened['tables'][0];$task=$table['tasks'][0];
    $res=move($service,$keys,$table,$task['seat'],$task['left']);
    check(!isset($res['errorcode']),'Service move '.$mode);
    $retry=move($service,$keys,$table,$task['seat'],$task['left']);
    check($retry['feedback']==='stale' && $retry['tables'][0]['users']===$res['tables'][0]['users'],'Retry no extra move '.$mode);
    check(count($store->captured_events)===1,'One accepted proposal '.$mode);
    $e=reset($store->captured_events);
    check($e['queryid']===null && $e['correct']===null && $e['choice']===$task['left'],'No invented PWN correctness '.$mode);
}
$store=new MemoryPwnStore('split',['seats'=>2]);$service=new MmoGame_Pwn_Service($store);
[$keys,$s]=enter($service,$a,2);
check(count($s['tables'])===2 && $s['tables'][0]['users'][0]['key']!==$s['tables'][1]['users'][0]['key'],'Independent split seats');
$t=$s['tables'][0];$s2=move($service,$keys,$t,0,1);
check($s2['tables'][0]['turn']===1 && $s2['tables'][1]['turn']===0,'Separate turns');
[$other,$ignore]=enter($service,$b,2);
check($service->play(1,'sync',[$keys[0],$other[1]])['errorcode']==='invalid_session','Mixed devices rejected');
check($service->play(1,'sync',array_reverse($keys))['errorcode']==='invalid_session','Seat ordering enforced');
$store->g->playstate=0;$paused=move($service,$keys,$s2['tables'][0],0,1);
check($paused['state']===0 && !$paused['tables'],'Teacher pause');
$store->g->playstate=1;$store->g->numgame=2;
check($service->play(1,'sync',$keys)['tables']===[],'No old-period state');
$new=$service->play(1,'open',$keys);
check($new['period']===2 && $new['grades']===[0,0] && $new['tables'][0]['turn']===0,'Period isolation');
$store=new MemoryPwnStore('aduel',['limit'=>10]);$service=new MmoGame_Pwn_Service($store);
[$ka,$sa]=enter($service,$a,1);$sa=finish($service,$ka,$sa);$first=reset($store->rounds);
[$kb,$sb]=enter($service,$b,1);$second=end($store->rounds);
check($second->duelid===$first->id && $store->layout($first)['seed']===$store->layout($second)['seed'],'Same stream asynchronous opponent');
[$kc,$sc]=enter($service,$c,1);$third=end($store->rounds);
check($third->duelid===null,'No second claimant');
$old=$sa['tables'][0];$next=move($service,$ka,$old,0,0,'next');$duplicate=move($service,$ka,$old,0,0,'next');
check($next['tables'][0]['users']===$duplicate['tables'][0]['users'],'Idempotent next');
$store=new MemoryPwnStore('classchallenge',['limit'=>10]);$service=new MmoGame_Pwn_Service($store);
[$ka,$sa]=enter($service,$a,1);[$kb,$sb]=enter($service,$b,1);
check($sa['tables'][0]['tasks'][0]['number']===$sb['tables'][0]['tasks'][0]['number'],'Class common sequence');
$sa=finish($service,$ka,$sa);
check(move($service,$ka,$sa['tables'][0],0,0,'next')['errorcode']==='invalid_attempt','Class single round');
$invalid=mmogame_pwn_request(new WP_REST_Request(['id'=>1,'action'=>'admit','session'=>'wrong']));
check($invalid->data['data']['errorcode']==='invalid_session','Launch token guard');
$invalid=mmogame_pwn_request(new WP_REST_Request(['id'=>1,'action'=>'drop','seat'=>9]));
check($invalid->data['data']['errorcode']==='invalid_parameter','Seat bounds');
$invalid=mmogame_pwn_request(new WP_REST_Request(['id'=>1,'action'=>'open','sessionkeys'=>['seat'=>'x']]));
check($invalid->data['data']['errorcode']==='invalid_parameter','List guard');
echo "PASS: PWN engine (16 modes), puzzle, scoring, voting, seat guards, revisions, class challenge, asynchronous matching and period isolation\n";
