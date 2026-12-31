<?php
/** Snakes station orchestration and teacher-period isolation. */
defined( 'ABSPATH' ) || exit;
require_once dirname(__DIR__, 3) . '/classes/local/mmogame-list.php';

final class MmoGame_Snakes_Request_Error extends RuntimeException {}

final class MmoGame_Snakes_Service {
    public function __construct(private MmoGame_Snakes_Store $store) {}

    private function game(int $id): stdClass {
        $game = $this->store->game($id);
        if (!$game || $game->type !== 'snakes' || $game->kinduser !== 'guid' ||
            (string)$game->qbank !== 'WordPress' || (int)$game->qbankparams<=0 || empty($game->enabled) || !isset(MmoGame_Snakes_Options::MODES[$game->mode])) {
            throw new MmoGame_Snakes_Request_Error('game_unavailable');
        }
        return $game;
    }

    private function run(int $id, callable $work): array {
        try {
            return $this->store->transactional($id,$work);
        } catch (MmoGame_Snakes_Request_Error $e) {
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
            $options = MmoGame_Snakes_Options::get($game->mode,(string)$game->modeparams);
            if (!MmoGame_Snakes_Options::valid_count($game->mode,$options,$count)) {
                throw new MmoGame_Snakes_Request_Error('invalid_parameter');
            }
            $keys = [];
            for ($i=0; $i<$count; $i++) {
                $keys[] = $this->store->start_seat($id,$guid,$i)->sessionkey;
            }
            return ['mode'=>$game->mode,'settings'=>$options,'sessionkeys'=>$keys,'avatars'=>$this->store->avatars()];
        });
    }

    private function actors(stdClass $game, array $keys, array $options): array {
        if (!\mmogame_has_list_keys($keys) || !MmoGame_Snakes_Options::valid_count($game->mode,$options,count($keys))) {
            throw new MmoGame_Snakes_Request_Error('invalid_session');
        }
        $actors = [];
        foreach ($keys as $seat=>$key) {
            if (!is_string($key) || !preg_match('/^[a-f0-9]{64}$/D',$key)) {
                throw new MmoGame_Snakes_Request_Error('invalid_session');
            }
            $actor = $this->store->player_seat((int)$game->id,$key,$seat);
            if (!$actor || ($seat>0 && (int)$actor->instanceid !== (int)$actors[0]->instanceid)) {
                throw new MmoGame_Snakes_Request_Error('invalid_session');
            }
            $actors[$seat] = $actor;
        }
        return $actors;
    }

    public function play(int $id, string $action, array $keys, int $seat=0, string $attemptkey='', int $revision=0,
            int $choice=-1, string $response='', array $avatarids=[]): array {
        if ($id<=0 || !in_array($action,['open','sync','answer','next'],true) || $seat<0 || $seat>8 || $revision<0 ||
            count($keys)>9 || count($keys)<1 || !\mmogame_has_list_keys($avatarids) ||
            $choice < -1 || $choice > 7 || strlen($response)>1000 || !preg_match('/^.{0,250}$/usD',$response) ||
            (in_array($action,['answer','next'],true) && !preg_match('/^[a-f0-9]{64}$/D',$attemptkey))) {
            return ['errorcode'=>'invalid_parameter'];
        }
        return $this->run($id,function() use ($id,$action,$keys,$seat,$attemptkey,$revision,$choice,$response,$avatarids): array {
            $game = $this->game($id);
            $options = MmoGame_Snakes_Options::get($game->mode,(string)$game->modeparams);
            $actors = $this->actors($game,$keys,$options);
            if (!isset($actors[$seat])) { throw new MmoGame_Snakes_Request_Error('invalid_session'); }
            $state = (int)$game->numgame>0 ? (int)$game->playstate : 0;
            $out = ['state'=>$state,'period'=>(int)$game->numgame,'mode'=>$game->mode,'settings'=>$options,'boards'=>[],'map'=>MmoGame_Snakes_Board::describe($options),'feedback'=>''];
            if ($state===1) {
                $sets = $game->mode==='split' ? array_map(static fn($i)=>[$i],array_keys($actors)) : [array_keys($actors)];
                // Validate all selected avatars against the exact admission choices.
                if ($action==='open' && $avatarids) {
                    $allowed = array_column($this->store->avatars(),'id');
                    if (count($avatarids)!==count($actors)) { throw new MmoGame_Snakes_Request_Error('invalid_parameter'); }
                    foreach ($avatarids as $avatar) {
                        if (!is_int($avatar) || !in_array($avatar,$allowed,true)) { throw new MmoGame_Snakes_Request_Error('invalid_parameter'); }
                    }
                }
                $pool=$this->store->pool($game);
                if (!$pool) { $out['feedback']='emptybank'; }
                foreach ($pool ? $sets : [] as $seats) {
                    $active = in_array($seat,$seats,true);
                    $command = $action==='open' || $active ? $action : 'sync';
                    $boards=$this->station($game,$actors,$seats,$options,$pool,$command,$seat,$attemptkey,$revision,$choice,$response,$out['feedback']);
                    array_push($out['boards'],...$boards);
                }
                if ($pool && $action==='open' && $avatarids) {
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
            string $key, int $revision, int $choice, string $response, string &$feedback): array {
        $round = null;
        $lastno = 0;
        $present = 0;
        foreach ($seats as $i) {
            $current = $this->store->current($game,(int)$actors[$i]->id);
            if (!$current) { continue; }
            $lastno = max($lastno,(int)$current->roundno);
            if ((int)$current->retired) { continue; }
            if ($round && (int)$round->id !== (int)$current->id) {
                throw new MmoGame_Snakes_Request_Error('invalid_session');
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
            throw new MmoGame_Snakes_Request_Error('invalid_session');
        }
        foreach ($members as $i=>$member) {
            if ((int)$member->auserid!==(int)$actors[$i]->id) { throw new MmoGame_Snakes_Request_Error('invalid_session'); }
        }
        $state = $this->store->layout($round);
        if ($state['seats']!==$seats || $state['mode']!==$game->mode || $state['options']!==$options) {
            throw new MmoGame_Snakes_Request_Error('settings_changed');
        }
        // A bank edit invalidates the pinned deck. Never grade an obsolete request.
        if (!MmoGame_Snakes_Round_Rules::valid($state['plan'],$pool)) {
            if (in_array($action,['answer','next'],true) && !hash_equals($members[$seat]->attemptkey,$key) &&
                !$this->store->prior_key($game,(int)$members[$seat]->auserid,$key)) {
                throw new MmoGame_Snakes_Request_Error('invalid_attempt');
            }
            $this->store->retire($round);
            $round=$this->store->create($game,$actors,$seats,$options,(int)$round->roundno+1,$pool);
            $members=$this->store->members($round);
            $state=$this->store->layout($round);
            $feedback='stale';
        } elseif (in_array($action,['answer','next'],true)) {
            $member=$members[$seat];
            if (!hash_equals($member->attemptkey,$key)) {
                if (!$this->store->prior_key($game,(int)$member->auserid,$key)) {
                    throw new MmoGame_Snakes_Request_Error('invalid_attempt');
                }
                $feedback='stale';
            } elseif ((int)$member->revision!==$revision) {
                $feedback='stale';
            } elseif ($action==='next') {
                if ($seat!==$seats[0] || !$state['review']) {
                    throw new MmoGame_Snakes_Request_Error('invalid_attempt');
                }
                if ($state['complete']) {
                    $round=$this->store->create($game,$actors,$seats,$options,(int)$round->roundno+1,$pool);
                    $members=$this->store->members($round);
                    $state=$this->store->layout($round);
                } else {
                    $state['review']=false;
                    $state['pending']=$state['moves']=[];
                    foreach ($members as $m) { $m->revision=(int)$m->revision+1; $this->store->save_member($m); }
                    $this->store->save_round($round,$state);
                }
            } else {
                $index=$state['steps'];
                $groups=MmoGame_Snakes_Round_Rules::groups($game->mode,$seats,(int)$round->roundno,$index);
                $active=array_merge(...array_column($groups,'active'));
                if ($state['review'] || $state['complete'] || !in_array($seat,$active,true) || isset($state['pending'][$seat])) {
                    $feedback='turnwait';
                } else {
                    $draw=MmoGame_Snakes_Round_Rules::draw($state['plan'],$index,$pool);
                    try {
                        $state['pending'][$seat]=MmoGame_Snakes_Bank::answer($pool[$draw['id']],$draw['order'],$choice,$response,!empty($game->specificfeedback));
                    } catch (InvalidArgumentException $e) { throw new MmoGame_Snakes_Request_Error('invalid_parameter'); }
                    // The individual answer is server-graded now, even if the group is still waiting.
                    $context='individual';
                    foreach ($groups as $g) {
                        if (in_array($seat,$g['members'],true) && count($g['members'])>1) { $context='shared';break; }
                    }
                    $correct=(int)$state['pending'][$seat]['correct'];
                    $this->store->learning_event($game,$round,$member,'snakes',$revision,0,'answer',$correct?'correct':'wrong',
                        $context,(int)$draw['id'],$index,$choice>=0?(int)$draw['order'][$choice]:null,$correct);
                    if (count($state['pending'])===count($active)) {
                        $map=MmoGame_Snakes_Board::describe($options);
                        foreach ($groups as $g=>$group) {
                            $yes=0;
                            foreach ($group['active'] as $i) {
                                $correct=$state['pending'][$i]['correct'];
                                $m=$members[$i];
                                $m->points=(int)$m->points+(int)$correct;
                                $m->mistakes=(int)$m->mistakes+(int)!$correct;
                                $yes+=(int)$correct;
                                $this->store->record_answer($game,(int)$m->auserid,$draw['id'],$correct);
                            }
                            $move=MmoGame_Snakes_Board::move($map,$options['rules'],$state['squares'][$g],$draw['die'],$yes*2>count($group['active']));
                            $state['moves'][$g]=$move;
                            $state['squares'][$g]=$move['to'];
                            $state['complete']=$state['complete'] || $move['finished'];
                        }
                        $state['steps']++;
                        $state['review']=true;
                        $state['complete']=$state['complete'] || ($options['limit']>0 && $state['steps'] >= $options['limit']);
                        foreach ($members as $m) {
                            $m->revision=(int)$m->revision+1;
                            $this->store->save_member($m);
                            $this->store->sync_grade($game,(int)$m->auserid);
                        }
                    } else {
                        $member->revision=(int)$member->revision+1;
                        $this->store->save_member($member);
                    }
                    $this->store->save_round($round,$state);
                }
            }
        }
        return $this->project($round,$state,$members,$pool);
    }

    private function project(stdClass $round,array $state,array $members,array $pool): array {
        $index=$state['steps']-(int)$state['review'];
        $draw=MmoGame_Snakes_Round_Rules::draw($state['plan'],$index,$pool);
        $item=$pool[$draw['id']];
        $groups=MmoGame_Snakes_Round_Rules::groups($state['mode'],$state['seats'],(int)$round->roundno,$index);
        $scores=[];
        foreach ($groups as $g=>$group) {
            $score=0;
            foreach ($group['members'] as $i) { $score+=(int)$members[$i]->points; }
            $scores[$g]=['square'=>$state['squares'][$g],'steps'=>$state['steps'],'score'=>$score,'move'=>$state['moves'][$g]??[]];
        }
        $places=$state['complete']?MmoGame_Snakes_Round_Rules::places($scores):[];
        $out=[];
        foreach ($groups as $g=>$group) {
            foreach ($group['members'] as $i) {
                $m=$members[$i];
                $board=['seat'=>$i,'key'=>$m->attemptkey,'revision'=>(int)$m->revision,'number'=>(int)$round->roundno,
                    'score'=>(int)$m->points,'mistakes'=>(int)$m->mistakes,'complete'=>$state['complete'],'review'=>$state['review'],
                    'step'=>$index+1,'active'=>in_array($i,$group['active'],true),'locked'=>isset($state['pending'][$i]),
                    'group'=>$g,'square'=>$state['squares'][$g],'die'=>$draw['die'],'question'=>$item['prompt'],
                    'choices'=>array_map(static fn($n)=>$item['choices'][$n],$draw['order'])];
                if ($state['review']) {
                    $board+=['solution'=>implode(' / ',$item['solutions']),'answer'=>$state['pending'][$i]??null,
                        'move'=>$state['moves'][$g],'place'=>$places[$g]??0];
                }
                $out[]=$board;
            }
        }
        return $out;
    }
}
