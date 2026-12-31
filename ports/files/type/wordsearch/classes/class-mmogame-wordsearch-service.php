<?php
/** WordSearch station orchestration and teacher-period isolation. */
defined( 'ABSPATH' ) || exit;
require_once dirname(__DIR__, 3) . '/classes/local/mmogame-list.php';

final class MmoGame_WordSearch_Request_Error extends RuntimeException {}

final class MmoGame_WordSearch_Service {
    public function __construct(private MmoGame_WordSearch_Store $store) {}

    private function game(int $id): stdClass {
        $game = $this->store->game($id);
        if (!$game || $game->type !== 'wordsearch' || $game->kinduser !== 'guid' ||
            (string)$game->qbank !== 'WordPress' || (int)$game->qbankparams<=0 || empty($game->enabled) || !isset(MmoGame_WordSearch_Options::MODES[$game->mode])) {
            throw new MmoGame_WordSearch_Request_Error('game_unavailable');
        }
        return $game;
    }

    private function run(int $id, callable $work): array {
        try {
            return $this->store->transactional($id,$work);
        } catch (MmoGame_WordSearch_Request_Error $e) {
            return ['errorcode'=>$e->getMessage()];
        }
    }

    /** Shortcode launch token is checked in the REST callback before admitting seats. */
    public function admit(int $id, string $guid, int $count): array {
        if ($id<=0 || !preg_match('/^[a-f0-9]{32}$/D',$guid) || $count<1 || $count>9) {
            return ['errorcode'=>'invalid_parameter'];
        }
        return $this->run($id,function() use ($id,$guid,$count): array {
            $game = $this->game($id);
            $options = MmoGame_WordSearch_Options::get($game->mode,(string)$game->modeparams);
            if (!MmoGame_WordSearch_Options::valid_count($game->mode,$options,$count)) {
                throw new MmoGame_WordSearch_Request_Error('invalid_parameter');
            }
            $keys = [];
            for ($i=0; $i<$count; $i++) {
                $keys[] = $this->store->start_seat($id,$guid,$i)->sessionkey;
            }
            return ['mode'=>$game->mode,'settings'=>$options,'sessionkeys'=>$keys,'avatars'=>$this->store->avatars()];
        });
    }

    private function actors(stdClass $game, array $keys, array $options): array {
        if (!\mmogame_has_list_keys($keys) || !MmoGame_WordSearch_Options::valid_count($game->mode,$options,count($keys))) {
            throw new MmoGame_WordSearch_Request_Error('invalid_session');
        }
        $actors = [];
        foreach ($keys as $seat=>$key) {
            if (!is_string($key) || !preg_match('/^[a-f0-9]{64}$/D',$key)) {
                throw new MmoGame_WordSearch_Request_Error('invalid_session');
            }
            $actor = $this->store->player_seat((int)$game->id,$key,$seat);
            if (!$actor || ($seat>0 && (int)$actor->instanceid !== (int)$actors[0]->instanceid)) {
                throw new MmoGame_WordSearch_Request_Error('invalid_session');
            }
            $actors[$seat] = $actor;
        }
        return $actors;
    }

    public function play(int $id, string $action, array $keys, int $seat=0, string $attemptkey='', int $revision=0,
            int $clue=-1, int $first=-1, int $last=-1, array $avatarids=[]): array {
        if ($id<=0 || !in_array($action,['open','sync','select','reveal','next'],true) || $seat<0 || $seat>8 || $revision<0 ||
            count($keys)>9 || count($keys)<1 || !\mmogame_has_list_keys($avatarids) ||
            $clue < -1 || $clue > 7 || min($first,$last)<-1 || max($first,$last)>255 ||
            ($action==='reveal' && $clue<0) || ($action==='select' && min($first,$last)<0) ||
            (in_array($action,['select','reveal','next'],true) && !preg_match('/^[a-f0-9]{64}$/D',$attemptkey))) {
            return ['errorcode'=>'invalid_parameter'];
        }
        return $this->run($id,function() use ($id,$action,$keys,$seat,$attemptkey,$revision,$clue,$first,$last,$avatarids): array {
            $game = $this->game($id);
            $options = MmoGame_WordSearch_Options::get($game->mode,(string)$game->modeparams);
            $actors = $this->actors($game,$keys,$options);
            if (!isset($actors[$seat])) { throw new MmoGame_WordSearch_Request_Error('invalid_session'); }
            $state = (int)$game->numgame>0 ? (int)$game->playstate : 0;
            $out = ['state'=>$state,'period'=>(int)$game->numgame,'mode'=>$game->mode,'settings'=>$options,'boards'=>[],'feedback'=>''];
            if ($state===1) {
                $sets = $game->mode==='split' ? array_map(static fn($i)=>[$i],array_keys($actors)) : [array_keys($actors)];
                // Validate all selected avatars against the exact admission choices.
                if ($action==='open' && $avatarids) {
                    $allowed = array_column($this->store->avatars(),'id');
                    if (count($avatarids)!==count($actors)) { throw new MmoGame_WordSearch_Request_Error('invalid_parameter'); }
                    foreach ($avatarids as $avatar) {
                        if (!is_int($avatar) || !in_array($avatar,$allowed,true)) { throw new MmoGame_WordSearch_Request_Error('invalid_parameter'); }
                    }
                }
                $pool=$this->store->pool($game);
                if (!$pool) { $out['feedback']='emptybank'; }
                elseif (count($pool)<MmoGame_WordSearch_Options::minimum($game->mode,count($actors))) { $out['feedback']='shortbank'; }
                foreach ($out['feedback']==='' ? $sets : [] as $seats) {
                    $active = in_array($seat,$seats,true);
                    $command = $action==='open' || $active ? $action : 'sync';
                    $station=$this->station($game,$actors,$seats,$options,$pool,$command,$seat,$attemptkey,$revision,$clue,$first,$last,$out['feedback']);
                    array_push($out['boards'],...($station['boards']??[]));
                    if (isset($station['round'])) { $out['round']=$station['round']; }
                }
                if ($out['boards'] && $action==='open' && $avatarids) {
                    foreach ($actors as $i=>$actor) { $this->store->sync_grade($game,(int)$actor->id,$avatarids[$i]); }
                }
            }
            $out['grades'] = [];
            $out['ranks'] = [];
            foreach ($actors as $actor) {
                [$grade,$rank] = $this->store->score($game,(int)$actor->id);
                $out['grades'][] = $grade;
                $out['ranks'][] = $rank;
            }
            if ($game->mode==='aduel') { $out['duel'] = $this->store->duel($game,(int)$actors[0]->id); }
            return $out;
        });
    }

    private function station(stdClass $game, array $actors, array $seats, array $options, array $pool, string $action, int $seat,
            string $key, int $revision, int $clue, int $first, int $last, string &$feedback): array {
        $round = null;
        $lastno = 0;
        $present = 0;
        foreach ($seats as $i) {
            $current = $this->store->current($game,(int)$actors[$i]->id);
            if (!$current) { continue; }
            $lastno = max($lastno,(int)$current->roundno);
            if ((int)$current->retired) { continue; }
            if ($round && (int)$round->id !== (int)$current->id) {
                throw new MmoGame_WordSearch_Request_Error('invalid_session');
            }
            $round = $current;
            $present++;
        }
        if (!$round) {
            if ($action!=='open') { return []; } // Stale command from a prior teacher period: no writes.
            $round = $this->store->create($game,$actors,$seats,$options,$lastno+1,$pool);
            $present = count($seats);
        }
        $members = $this->store->members($round);
        if ($present!==count($seats) || array_keys($members)!==$seats ||
            (int)$round->device!==(int)$actors[$seats[0]]->instanceid) {
            throw new MmoGame_WordSearch_Request_Error('invalid_session');
        }
        foreach ($members as $i=>$member) {
            if ((int)$member->auserid!==(int)$actors[$i]->id) { throw new MmoGame_WordSearch_Request_Error('invalid_session'); }
        }
        $state = $this->store->layout($round);
        if ($state['seats']!==$seats || $state['mode']!==$game->mode || $state['options']!==$options) {
            throw new MmoGame_WordSearch_Request_Error('settings_changed');
        }
        // A changed definition or spelling invalidates the round.
        $valid=true;
        foreach ($state['layouts'] as $layout) {
            if (!MmoGame_WordSearch_Puzzle::valid($layout,$pool)) { $valid=false;break; }
        }
        $write=in_array($action,['select','reveal','next'],true);
        if ($write && !hash_equals($members[$seat]->attemptkey,$key)) {
            if (!$this->store->prior_key($game,(int)$members[$seat]->auserid,$key)) {
                throw new MmoGame_WordSearch_Request_Error('invalid_attempt');
            }
            $feedback='stale';
            $write=false;
        }
        if (!$valid) {
            $this->store->retire($round);
            $round=$this->store->create($game,$actors,$seats,$options,(int)$round->roundno+1,$pool);
            $members=$this->store->members($round);
            $state=$this->store->layout($round);
            $feedback='stale';
        } elseif ($write) {
            $member=$members[$seat];
            if ((int)$member->revision!==$revision) {
                $feedback='stale';
            } elseif ($action==='next') {
                if (!$state['complete']) { $feedback='roundwait'; }
                else {
                    $round=$this->store->create($game,$actors,$seats,$options,(int)$round->roundno+1,$pool);
                    $members=$this->store->members($round);
                    $state=$this->store->layout($round);
                }
            } elseif ($state['complete']) {
                $feedback='already';
            } else {
                $feedback=$this->move($game,$round,$state,$members,$pool,$seat,$clue,$first,$last,$action);
            }
        }
        return $this->project($round,$state,$members,$pool);
    }

    private function teams(array $state): array {
        // Source teams are zero-based; independent Split boards may have any physical seat.
        return array_map(static fn($team)=>array_map(static fn($i)=>$state['seats'][$i],$team),
            MmoGame_WordSearch_Round_Rules::teams($state['mode'],count($state['seats'])));
    }

    private function summary(stdClass $round,array $state,array $members): array {
        $teams=$this->teams($state);
        $rows=[];
        foreach ($teams as $g=>$seats) {
            foreach ($seats as $seat) {
                $rows[$seat]=(object)['grade'=>(int)$members[$seat]->points,'timeanswer'=>(int)($state['finish'][$g]>0),
                    'finishpos'=>$state['finish'][$g],'numattempt'=>(int)$round->roundno,
                    'layout'=>json_encode($state['layouts'][$g],JSON_THROW_ON_ERROR)];
            }
        }
        return MmoGame_WordSearch_Round_Rules::results($teams,$rows,$state['mode']);
    }

    private function move(stdClass $game,stdClass $round,array &$state,array &$members,array $pool,int $seat,int $clue,int $first,int $last,string $action): string {
        $groups=$this->summary($round,$state,$members)['groups'];
        $group=null;$index=null;
        foreach ($groups as $g=>$candidate) {
            if (in_array($seat,$candidate['members'],true)) { $index=$g;$group=$candidate;break; }
        }
        if (!$group || $state['finish'][$index]>0) { return 'already'; }
        if ($group['turn']>=0 && $group['turn']!==$seat) { return 'turnwait'; }
        $layout=&$state['layouts'][$index];
        $found=$action==='select';
        try {
            $clue=$found ? MmoGame_WordSearch_Puzzle::match($layout,$pool,$first,$last) : $clue;
        } catch (InvalidArgumentException $e) { throw new MmoGame_WordSearch_Request_Error('invalid_parameter'); }
        if (!$found && !isset($layout['targets'][$clue])) { throw new MmoGame_WordSearch_Request_Error('invalid_parameter'); }
        $member=$members[$seat];
        if ($clue===null) {
            // A free line has no identified question; count a miss without inventing question statistics.
            $before=(int)$member->revision;
            $member->revision=$before+1;$member->mistakes=(int)$member->mistakes+1;
            $this->store->save_member($member);
            $this->store->learning_event($game,$round,$member,'wordsearch',$before,0,'select','miss',
                count($group['members'])>1?'shared':'individual');
            return 'miss';
        }
        $target=&$layout['targets'][$clue];
        if ($target['resolved']!=='') { return 'already'; }
        if (in_array($state['mode'],['cooperative','splitteamrace'],true) &&
            MmoGame_WordSearch_Round_Rules::role($group['members'],(int)$round->roundno,$clue)!==$seat) { return 'otherclue'; }
        if ($found) {
            // Keep the original placement for an ADuel challenger if an incidental line was selected.
            if ($state['mode']==='aduel' && !$round->duelid) { $target['placed']=[$target['start'],$target['end']]; }
            $target['start']=$first;$target['end']=$last;
        }
        $this->store->learning_event($game,$round,$member,'wordsearch',(int)$member->revision,0,$action,$found?'correct':'revealed',
            count($group['members'])>1?'shared':'individual',(int)$target['id'],$clue,null,$found?1:null);
        $target['resolved']=$found?'found':'shown';$target['time']=time();
        if (count($group['members'])>1) { $target['by']=$seat; }
        if ($found) { $member->points=(int)$member->points+1; }
        $this->store->record_answer($game,(int)$member->auserid,$target['id'],$found);
        if (!in_array('',array_column($layout['targets'],'resolved'),true)) {
            $state['finish'][$index]=1+count(array_filter($state['finish']));
        }
        $state['complete']=!in_array(0,$state['finish'],true);
        foreach ($group['members'] as $i) {
            $m=$members[$i];$m->revision=(int)$m->revision+1;
            $this->store->save_member($m);
        }
        $this->store->sync_grade($game,(int)$member->auserid);
        $this->store->save_round($round,$state);
        if ($state['complete'] && $state['mode']==='aduel') { $this->store->settle($game,$round,$state,$members); }
        return $found?'correct':'shown';
    }

    private function project(stdClass $round,array $state,array $members,array $pool): array {
        $teams=$this->teams($state);
        $summary=$this->summary($round,$state,$members);
        $mask=count($teams)>1 && !$summary['done'];
        $boards=[];
        foreach ($teams as $g=>$seats) {
            $layout=$state['layouts'][$g];
            $view=MmoGame_WordSearch_Puzzle::visible($layout,$pool);
            foreach ($view['clues'] as $i=>&$clue) {
                if ($mask && $clue['status']!=='') { unset($clue['word'],$clue['start'],$clue['end']); }
                if (in_array($state['mode'],['cooperative','splitteamrace'],true)) {
                    $clue['owner']=MmoGame_WordSearch_Round_Rules::role($seats,(int)$round->roundno,$i);
                }
                if (isset($layout['targets'][$i]['by'])) { $clue['by']=$layout['targets'][$i]['by']; }
            }
            unset($clue);
            foreach ($seats as $seat) {
                $m=$members[$seat];
                $boards[$seat]=$view+['seat'=>$seat,'key'=>$m->attemptkey,'number'=>(int)$round->roundno,
                    'revision'=>(int)$m->revision,'won'=>(int)$m->points,'complete'=>$state['finish'][$g]>0];
            }
        }
        ksort($boards);
        $out=['boards'=>array_values($boards)];
        if (MmoGame_WordSearch_Options::grouped($state['mode'])) { $out['round']=$summary; }
        return $out;
    }
}
