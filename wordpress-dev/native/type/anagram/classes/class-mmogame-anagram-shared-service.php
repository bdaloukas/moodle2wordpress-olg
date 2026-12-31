<?php
/** Seat admission and transaction boundary for one shared Anagram station. */
defined('ABSPATH') || exit;
require_once dirname(__DIR__, 3) . '/classes/local/mmogame-list.php';
final class MmoGame_Anagram_Shared_Error extends RuntimeException {}
final class MmoGame_Anagram_Shared_Service {
    public function __construct(private MmoGame_Anagram_Shared_Store $store) {}
    private function run(int $id,callable $work): array {
        try { return $this->store->transactional($id,$work); }
        catch(MmoGame_Anagram_Shared_Error $e) { return ['errorcode'=>$e->getMessage()]; }
        catch(InvalidArgumentException $e) { return ['errorcode'=>'invalid_parameter']; }
    }
    private function game(int $id): stdClass {
        $g=$this->store->game($id);
        if (!$g || $g->type!=='anagram' || !isset(MmoGame_Anagram_Shared_Rules::MODES[$g->mode]) ||
            $g->kinduser!=='guid' || $g->qbank!=='WordPress' || (int)$g->qbankparams<=0 || empty($g->enabled)) {
            throw new MmoGame_Anagram_Shared_Error('game_unavailable');
        }
        return $g;
    }
    private static function key(string $key): bool { return (bool)preg_match('/^[a-f0-9]{64}$/D',$key); }
    public function admit(int $id,string $guid,int $count): array {
        if ($id<=0 || !preg_match('/^[a-f0-9]{32}$/D',$guid) || $count<2 || $count>8) { return ['errorcode'=>'invalid_parameter']; }
        return $this->run($id,function() use ($id,$guid,$count): array {
            $g=$this->game($id);
            if (!MmoGame_Anagram_Shared_Engine::permitted($g->mode,$count)) { throw new MmoGame_Anagram_Shared_Error('invalid_parameter'); }
            $keys=[];
            for ($i=0;$i<$count;$i++) { $keys[]=$this->store->start_seat($id,$guid,$i)->sessionkey; }
            return ['mode'=>$g->mode,'sessionkeys'=>$keys,'avatars'=>$this->store->avatars()];
        });
    }
    private function actors(stdClass $g,array $keys): array {
        if (!\mmogame_has_list_keys($keys) || !MmoGame_Anagram_Shared_Engine::permitted($g->mode,count($keys))) { throw new MmoGame_Anagram_Shared_Error('invalid_session'); }
        $actors=[];
        foreach ($keys as $seat=>$key) {
            if (!is_string($key) || !self::key($key)) { throw new MmoGame_Anagram_Shared_Error('invalid_session'); }
            $a=$this->store->player_seat((int)$g->id,$key,$seat);
            if (!$a || ($seat>0 && (int)$a->instanceid!==(int)$actors[0]->instanceid)) { throw new MmoGame_Anagram_Shared_Error('invalid_session'); }
            $actors[]=$a;
        }
        return $actors;
    }
    /** open/sync are read-or-initialize; writes require the exact station word and its revision. */
    public function play(int $id,string $action,array $keys,string $roundkey='',int $revision=0,array $events=[],array $avatars=[]): array {
        if ($id<=0 || !in_array($action,['open','sync','move','submit','next'],true) || $revision<0 ||
            count($keys)>8 || !\mmogame_has_list_keys($events) || count($events)>800 || !\mmogame_has_list_keys($avatars) || count($avatars)>8 ||
            (in_array($action,['move','submit','next'],true) && !self::key($roundkey)) ||
            (in_array($action,['move','submit'],true) !== (bool)$events)) {
            return ['errorcode'=>'invalid_parameter'];
        }
        return $this->run($id,function() use ($id,$action,$keys,$roundkey,$revision,$events,$avatars): array {
            $g=$this->game($id);$actors=$this->actors($g,$keys);$device=(int)$actors[0]->instanceid;$size=count($actors);
            $state=(int)$g->numgame>0?(int)$g->playstate:0;
            $out=['mode'=>$g->mode,'period'=>(int)$g->numgame,'state'=>$state,'board'=>null,'feedback'=>'','required'=>0];
            $row=$this->store->current($g,$device);
            if ($action==='open' && $avatars) {
                $allowed=array_column($this->store->avatars(),'id');
                if (count($avatars)!==$size) { throw new MmoGame_Anagram_Shared_Error('invalid_parameter'); }
                foreach ($avatars as $avatar) {
                    if (!is_int($avatar) || !in_array($avatar,$allowed,true)) { throw new MmoGame_Anagram_Shared_Error('invalid_parameter'); }
                }
            }
            if ($state===1) {
                $board=$row && !(int)$row->retired?$this->store->layout($row):null;
                $write=in_array($action,['move','submit','next'],true);
                // Closed rounds can be displayed from their original snapshot even after bank edits.
                $pool=(!$board || !$board->closed || $action==='next' || ($action==='open' && $board->size!==$size))?$this->store->pool($g):[];
                if ($board && !$board->closed && ($pool[$board->queryid]->version??null)!==$board->version) {
                    $this->store->retire($row);$board=null;$out['feedback']='stale';
                }
                if ($board && $board->size!==$size) {
                    if (!$board->closed || $action!=='open') { $out['required']=$board->size; }
                    else { $board=null; }
                }
                if (!$out['required'] && !$board) {
                    // A stale move never opens a new word implicitly.
                    if ($action==='open' || ($action==='sync' && $row && (int)$row->retired)) {
                        $next=$this->store->create($g,$actors,$pool,$row);
                        if ($next) { $row=$next;$board=$this->store->layout($row); }
                        else { $out['feedback']='emptybank'; }
                    } elseif ($write) { $out['feedback']='stale'; }
                } elseif (!$out['required'] && $board && $write) {
                    $members=$this->checked_members($row,$actors);
                    if (!hash_equals($row->roundkey,$roundkey) || $board->revision!==$revision) {
                        $out['feedback']='stale';
                    } elseif ($action==='next') {
                        if (!$board->closed) { $out['feedback']='roundwait'; }
                        else {
                            $next=$this->store->create($g,$actors,$pool,$row);
                            if ($next) { $row=$next;$board=$this->store->layout($row); }
                            else { $out['feedback']='emptybank'; }
                        }
                    } elseif ($board->closed) { $out['feedback']='stale'; }
                    else {
                        foreach ($events as $e) {
                            if (!is_array($e) || !isset($e['seat'],$e['key']) || !is_int($e['seat']) || !isset($members[$e['seat']]) ||
                                !is_string($e['key']) || !hash_equals($members[$e['seat']]->attemptkey,$e['key'])) {
                                throw new MmoGame_Anagram_Shared_Error('invalid_attempt');
                            }
                        }
                        $board=MmoGame_Anagram_Shared_Engine::apply($board,$action,$events);
                        $this->store->save($g,$row,$board,$members);
                        // Engine validation is all-or-nothing. Each accepted input retains its batch ordinal,
                        // but batch outcomes are not attributed to the last seat to submit.
                        foreach ($events as $index=>$e) {
                            $op=$action==='move'?$e['op']:($e['skip']?'skip':'submit');
                            $outcome=$action==='move'?'accepted':($e['skip']?'skipped':'submitted');
                            $correct=null;
                            if ($action==='submit' && !$e['skip'] && $g->mode==='splitrelay') {
                                $correct=(int)($board->last==='correct');
                                $outcome=$correct?'correct':'wrong';
                            }
                            $this->store->learning_event($g,$row,$members[$e['seat']],'anagram_shared',$revision,$index,
                                $op,$outcome,'shared',(int)$row->queryid,(int)$row->roundno,
                                $op==='pick'?(int)$e['tile']:null,$correct);
                        }
                    }
                }
                if (!$out['required'] && $board) {
                    $members=$this->checked_members($row,$actors);
                    $out['board']=MmoGame_Anagram_Shared_Engine::project($board);
                    $out['board']['key']=$row->roundkey;
                    foreach ($members as $seat=>$member) { $out['board']['players'][$seat]['key']=$member->attemptkey; }
                    if ($g->mode==='splitrace' && $action==='open' && $avatars) {
                        foreach ($actors as $seat=>$actor) { $this->store->sync_race_grade($g,(int)$actor->id,$avatars[$seat]); }
                    }
                }
            }
            $out['teamscores']=$this->store->totals($g,$device);
            $out['scores']=[];$out['mastered']=[];$out['ranks']=[];
            if ($g->mode==='splitrace') {
                foreach ($actors as $actor) {
                    [$points,$mastered]=$this->store->race_score($g,(int)$actor->id);
                    $out['scores'][]=$points;$out['mastered'][]=$mastered;
                }
                $sorted=$out['scores'];rsort($sorted,SORT_NUMERIC);
                foreach ($out['scores'] as $s) { $out['ranks'][]=1+array_search($s,$sorted,true); }
            }
            return $out;
        });
    }
    private function checked_members(stdClass $row,array $actors): array {
        $members=$this->store->members($row);
        if (array_keys($members)!==array_keys($actors) || (int)$row->device!==(int)$actors[0]->instanceid) {
            throw new MmoGame_Anagram_Shared_Error('invalid_session');
        }
        foreach ($actors as $i=>$a) {
            if ((int)$members[$i]->auserid!==(int)$a->id) { throw new MmoGame_Anagram_Shared_Error('invalid_session'); }
        }
        return $members;
    }
}
