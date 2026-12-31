<?php
/** Service-level mock tests for the new mode state machines, using no real DB. */
if (PHP_SAPI !== 'cli') { exit(1); }
function mmogame_hangman_modes_ready() { return true; }
require __DIR__.'/hangman.test.php';
class ModesStore extends MemoryHangmanStore {
    public $mode='split', $series=array(), $grades=array();
    public function game(int $id): ?stdClass { $g=parent::game($id); if ($g) {$g->mode=$this->mode;} return $g; }
    public function start_player(int $id,string $guid): stdClass { return $this->start_seat($id,$guid,0); }
    public function start_seat(int $id,string $guid,int $seat): stdClass {
        foreach ($this->users as $p) { if ($p->gameid===$id && $p->guid===$guid && $p->splitnum===$seat) return $p; }
        $p=(object)array('id'=>count($this->users)+1,'guid'=>$guid,'gameid'=>$id,'instanceid'=>hexdec(substr($guid,0,4)),
            'splitnum'=>$seat,'sessionkey'=>bin2hex(random_bytes(32)));
        $this->users[$p->sessionkey]=$p;
        return $p;
    }
    public function player(int $id,string $key): ?stdClass {return $this->player_seat($id,$key,0);}
    public function player_seat(int $id,string $key,int $seat): ?stdClass {
        $p=parent::player($id,$key); return $p && $p->splitnum===$seat?$p:null;
    }
    public function words(stdClass $series): array {return $series->words;}
    public function duel_for(stdClass $game,int $user): ?stdClass {
        $latest=null;$max=0;
        foreach ($this->series as $s) {
            if ($s->kind!=='aduel'||$s->numgame!==$game->numgame) continue;
            $seq=$s->player1===$user?$s->sequence1:($s->player2===$user?$s->sequence2:0);
            if ($seq>$max) {$max=$seq;$latest=$s;}
        } return $latest;
    }
    public function assign_duel(stdClass $game,stdClass $player): ?stdClass {
        $p=$this->duel_for($game,$player->id);
        $seq=$p?1+($p->player1===$player->id?$p->sequence1:$p->sequence2):1;
        foreach ($this->series as $s) {
            if ($s->kind==='aduel' && $s->numgame===$game->numgame && !$s->player2 && $s->device1!==$player->instanceid) {
                $last=$this->series_latest($game,$s->player1,$s->id);
                if ($last && $last->positionnum===4 && $last->timeanswer) {
                    $s->player2=$player->id;$s->sequence2=$seq;return $s;
                }
            }
        }
        if ($this->omitWords) return null;
        return $this->make_series($game,'aduel',array('CAT','DOG','BIRD','FISH'),$player->id,$player->instanceid,$seq,0);
    }
    private function make_series($game,$kind,$words,$user,$device,$seq,$round) {
        $s=(object)array('id'=>count($this->series)+1,'numgame'=>$game->numgame,'kind'=>$kind,'player1'=>$user,'player2'=>0,'device1'=>$device,
            'sequence1'=>$seq,'sequence2'=>0,'roundno'=>$round,'closed'=>0,'words'=>array());
        foreach ($words as $i=>$w) {$s->words[]=(object)array('queryid'=>$i+1,'concept'=>$w,'lang'=>'en','clue'=>'Clue '.$w[0]);}
        $this->series[$s->id]=$s; return $s;
    }
    public function series_latest(stdClass $game,int $user,int $series): ?stdClass {
        foreach (array_reverse($this->rows) as $r) {
            if (($r->seriesid??0)===$series && $r->auserid===$user && $r->numgame===$game->numgame) return clone $r;
        } return null;
    }
    public function series_attempt(stdClass $game,int $user,stdClass $series,int $position): stdClass {
        foreach ($this->rows as $r) {if (($r->seriesid??0)===$series->id && $r->positionnum===$position && $r->auserid===$user) return clone $r;}
        $r=parent::new_attempt($game,$user,0);$w=$series->words[$position-1];
        foreach (get_object_vars($w) as $k=>$v) $r->$k=$v;
        $r->seriesid=$series->id;$r->positionnum=$position;$this->rows[$r->id]=clone $r; return $r;
    }
    public function opponent(stdClass $game,stdClass $series,stdClass $row): ?stdClass {
        if (!$row->timeanswer) return null;
        foreach ($this->rows as $r) {if (($r->seriesid??0)===$series->id && $r->auserid!==$row->auserid && $r->positionnum===$row->positionnum && $r->timeanswer) return clone $r;}
        return null;
    }
    public function duel_stats(stdClass $game,int $user,?int $series=null): stdClass {
        $total=0;
        foreach ($this->rows as $r) {if ($r->numgame===$game->numgame && $r->auserid===$user && ($series===null || $r->seriesid===$series)) {
            $o=$this->opponent($game,$this->series[$r->seriesid],$r);
            $total+=$r->score+($o && $r->score>$o->score?2:0);
        }}
        return (object)array('total'=>$total,'mastered'=>0);
    }
    public function sync_grade(stdClass $game,int $user,string $nickname): int {
        return $this->grades[$user]=$game->mode==='aduel'?(int)$this->duel_stats($game,$user)->total:parent::sync_grade($game,$user,$nickname);
    }
    public function latest_step(stdClass $game): ?stdClass {
        foreach (array_reverse($this->series) as $s) {if ($s->kind==='step' && $s->numgame===$game->numgame) return $s;}
        return null;
    }
    public function new_step(stdClass $game,?stdClass $previous): ?stdClass {
        return $this->make_series($game,'step',array($previous?'DOG':'CAT'),0,0,0,$previous?$previous->roundno+1:1);
    }
    public function close_step(stdClass $game,stdClass $series): void {
        $series->closed=time();
        foreach ($this->rows as $r) if (($r->seriesid??0)===$series->id && !$r->timeanswer) $r->timeanswer=$series->closed;
    }
}
function begin_seat($service,$guid,$seat=0) {return $service->play(1,'start',$guid,'','','','',$seat);}
function act($service,$key,$state,$action,$letter='',$seat=0) {return $service->play(1,$action,'',$key,'',$state['attemptkey']??'',$letter,$seat);}
$store=new ModesStore();$svc=new MmoGame_Hangman_Service($store);$g=str_repeat('a',32);
$l=begin_seat($svc,$g);$r=begin_seat($svc,$g,1);
check($l['sessionkey']!==$r['sessionkey'] && $l['attemptkey']!==$r['attemptkey'],'Separate seats');
check(act($svc,$l['sessionkey'],$l,'guess','C',1)['errorcode']==='invalid_session','Cross-seat key denied');
check(act($svc,$r['sessionkey'],$l,'guess','C',1)['errorcode']==='stale_attempt','Cross-seat attempt denied');
check(act($svc,$r['sessionkey'],$r,'guess','C',1)['used']==='C','Right seat');
check(act($svc,$l['sessionkey'],$l,'current')['used']==='','Left untouched');
$store=new ModesStore();$store->mode='aduel';$svc=new MmoGame_Hangman_Service($store);
$s=begin_seat($svc,$g);$k=$s['sessionkey'];$initial=$s;
foreach (array('CAT','DOG','BIRD','FISH') as $i=>$word) {
    check($s['position']===$i+1 && $s['opponentscore']===null,'Progress and no opponent leak');
    foreach (str_split($word) as $ch) $s=act($svc,$k,$s,'guess',$ch);
    check($s['won'] && $s['points']===6,'Solved with full score');
    if ($i<3) { $prior=$s;$s=act($svc,$k,$s,'next');check(act($svc,$k,$prior,'next')['attemptkey']===$s['attemptkey'],'Duplicate next'); }
}
$r=begin_seat($svc,$g,1);check(count($store->series)===2,'Same device cannot be paired');
$t=begin_seat($svc,str_repeat('b',32));$tk=$t['sessionkey'];
check(count($store->series)===2 && $t['position']===1 && $t['opponentscore']===null,'Different device matches historical completed duel');
foreach(str_split('BDEFGH') as $ch) $t=act($svc,$tk,$t,'guess',$ch);
check($t['done'] && !$t['won'] && $t['opponentscore']===6,'Opponent comparison only on completion');
check($store->grades[1]===26,'First player receives derived bonus after second player finishes');
$store=new ModesStore();$store->mode='step';$svc=new MmoGame_Hangman_Service($store);
$a=begin_seat($svc,$g);$ak=$a['sessionkey'];check($a['stepstate']==='waiting','Wait before teacher start');
check($svc->teacher(1,1,0,'start')['ok'],'Teacher starts');$round=$store->series[1];
$a=act($svc,$ak,$a,'current');$b=begin_seat($svc,str_repeat('b',32));$bk=$b['sessionkey'];
check($a['word']===$b['word'] && $a['clue']===$b['clue'],'Shared word, separate attempts');
foreach (str_split('BDEFGH') as $ch) $a=act($svc,$ak,$a,'guess',$ch);
check($a['stepstate']==='finished' && $a['word']==='___','No early reveal after failure');
check(act($svc,$ak,$a,'next')['stepround']===1,'Player cannot advance');
check($svc->teacher(1,1,1,'reveal')['ok'],'Teacher reveals');
$a=act($svc,$ak,$a,'current');check($a['stepstate']==='reveal' && $a['word']==='CAT','Revealed solution');
$c=begin_seat($svc,str_repeat('c',32));check($c['attemptkey']==='' && $c['points']===0,'Late join no credit');
check($svc->teacher(1,1,1,'next')['ok'],'Teacher advances');
check($svc->teacher(1,1,1,'next')['errorcode']==='stale_round','Stale teacher action');
$b=act($svc,$bk,$b,'guess','D');check($b['stepround']===2 && $b['used']==='','Stale guess cannot affect new round');
echo "PASS: separate seats, asynchronous ADuel, teacher-controlled Step (service mocks)\n";
