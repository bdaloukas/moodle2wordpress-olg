<?php
/** PWN station orchestration and teacher-period isolation. */
defined( 'ABSPATH' ) || exit;
require_once dirname(__DIR__, 3) . '/classes/local/mmogame-list.php';

final class MmoGame_Pwn_Request_Error extends RuntimeException {}

final class MmoGame_Pwn_Service {
    public function __construct(private MmoGame_Pwn_Store $store) {}

    private function game(int $id): stdClass {
        $game = $this->store->game($id);
        if (!$game || $game->type !== 'pwn' || $game->kinduser !== 'guid' ||
            (string)$game->qbank !== '' || empty($game->enabled) || !isset(MmoGame_Pwn_Options::MODES[$game->mode])) {
            throw new MmoGame_Pwn_Request_Error('game_unavailable');
        }
        return $game;
    }

    private function run(int $id, callable $work): array {
        try {
            return $this->store->transactional($id,$work);
        } catch (MmoGame_Pwn_Request_Error $e) {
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
            $options = MmoGame_Pwn_Options::get($game->mode,(string)$game->modeparams);
            if (!MmoGame_Pwn_Options::valid_count($game->mode,$options,$count)) {
                throw new MmoGame_Pwn_Request_Error('invalid_parameter');
            }
            $keys = [];
            for ($i=0; $i<$count; $i++) {
                $keys[] = $this->store->start_seat($id,$guid,$i)->sessionkey;
            }
            return ['mode'=>$game->mode,'settings'=>$options,'sessionkeys'=>$keys,'avatars'=>$this->store->avatars()];
        });
    }

    private function actors(stdClass $game, array $keys, array $options): array {
        if (!\mmogame_has_list_keys($keys) || !MmoGame_Pwn_Options::valid_count($game->mode,$options,count($keys))) {
            throw new MmoGame_Pwn_Request_Error('invalid_session');
        }
        $actors = [];
        foreach ($keys as $seat=>$key) {
            if (!is_string($key) || !preg_match('/^[a-f0-9]{64}$/D',$key)) {
                throw new MmoGame_Pwn_Request_Error('invalid_session');
            }
            $actor = $this->store->player_seat((int)$game->id,$key,$seat);
            if (!$actor || ($seat>0 && (int)$actor->instanceid !== (int)$actors[0]->instanceid)) {
                throw new MmoGame_Pwn_Request_Error('invalid_session');
            }
            $actors[$seat] = $actor;
        }
        return $actors;
    }

    public function play(int $id, string $action, array $keys, int $seat=0, string $attemptkey='', int $revision=0,
            int $column=0, array $avatarids=[]): array {
        if ($id<=0 || !in_array($action,['open','sync','drop','next'],true) || $seat<0 || $seat>8 || $revision<0 ||
            count($keys)>9 || count($keys)<1 || !\mmogame_has_list_keys($avatarids) ||
            ($action==='drop' && ($column<1 || $column>9)) ||
            (in_array($action,['drop','next'],true) && !preg_match('/^[a-f0-9]{64}$/D',$attemptkey))) {
            return ['errorcode'=>'invalid_parameter'];
        }
        return $this->run($id,function() use ($id,$action,$keys,$seat,$attemptkey,$revision,$column,$avatarids): array {
            $game = $this->game($id);
            $options = MmoGame_Pwn_Options::get($game->mode,(string)$game->modeparams);
            $actors = $this->actors($game,$keys,$options);
            if (!isset($actors[$seat])) { throw new MmoGame_Pwn_Request_Error('invalid_session'); }
            $state = (int)$game->numgame>0 ? (int)$game->playstate : 0;
            $out = ['state'=>$state,'period'=>(int)$game->numgame,'mode'=>$game->mode,'settings'=>$options,'tables'=>[],'feedback'=>''];
            if ($state===1) {
                $sets = $game->mode==='split' ? array_map(static fn($i)=>[$i],array_keys($actors)) : [array_keys($actors)];
                // Validate all selected avatars against the exact admission choices.
                if ($action==='open' && $avatarids) {
                    $allowed = array_column($this->store->avatars(),'id');
                    if (count($avatarids)!==count($actors)) { throw new MmoGame_Pwn_Request_Error('invalid_parameter'); }
                    foreach ($avatarids as $avatar) {
                        if (!is_int($avatar) || !in_array($avatar,$allowed,true)) { throw new MmoGame_Pwn_Request_Error('invalid_parameter'); }
                    }
                }
                foreach ($sets as $seats) {
                    $active = in_array($seat,$seats,true);
                    $command = $action==='open' || $active ? $action : 'sync';
                    $table = $this->station($game,$actors,$seats,$options,$command,$seat,$attemptkey,$revision,$column,$out['feedback']);
                    if ($table !== null) { $out['tables'][] = $table; }
                }
                if ($action==='open' && $avatarids) {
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

    private function station(stdClass $game, array $actors, array $seats, array $options, string $action, int $seat,
            string $key, int $revision, int $column, string &$feedback): ?array {
        $round = null;
        $lastno = 0;
        $present = 0;
        foreach ($seats as $i) {
            $current = $this->store->current($game,(int)$actors[$i]->id);
            if (!$current) { continue; }
            $lastno = max($lastno,(int)$current->roundno);
            if ((int)$current->retired) { continue; }
            if ($round && (int)$round->id !== (int)$current->id) {
                throw new MmoGame_Pwn_Request_Error('invalid_session');
            }
            $round = $current;
            $present++;
        }
        if (!$round) {
            if ($action==='sync') { return null; }
            if ($action!=='open') { throw new MmoGame_Pwn_Request_Error('stale_attempt'); }
            $round = $this->store->create($game,$actors,$seats,$options,$lastno+1);
            $present = count($seats);
        }
        $members = $this->store->members($round);
        if ($present!==count($seats) || array_keys($members)!==$seats ||
            (int)$round->device!==(int)$actors[$seats[0]]->instanceid) {
            throw new MmoGame_Pwn_Request_Error('invalid_session');
        }
        foreach ($members as $i=>$member) {
            if ((int)$member->auserid!==(int)$actors[$i]->id) { throw new MmoGame_Pwn_Request_Error('invalid_session'); }
        }
        $state = $this->store->layout($round);
        if ($state['seats']!==$seats || $state['mode']!==$game->mode || $state['options']!==$options) {
            throw new MmoGame_Pwn_Request_Error('settings_changed');
        }
        if ($action==='drop' || $action==='next') {
            $member = $members[$seat];
            if (!hash_equals($member->attemptkey,$key)) {
                if (!$this->store->prior_key($game,(int)$member->auserid,$key)) {
                    throw new MmoGame_Pwn_Request_Error('invalid_attempt');
                }
                $feedback = 'stale'; // Request replay from a completed previous round.
            } elseif ((int)$member->revision!==$revision) {
                $feedback = 'stale';
            } elseif ($action==='next') {
                if ($seat!==$seats[0] || $state['end']==='' || $game->mode==='classchallenge') {
                    throw new MmoGame_Pwn_Request_Error('invalid_attempt');
                }
                $round = $this->store->create($game,$actors,$seats,$options,(int)$round->roundno+1);
                $members = $this->store->members($round);
                $state = $this->store->layout($round);
            } else {
                $turn=(int)$state['turn'];
                try {
                    $feedback = MmoGame_Pwn_Engine::commit($state,$seat,$column);
                } catch (InvalidArgumentException $e) {
                    throw new MmoGame_Pwn_Request_Error('invalid_parameter');
                }
                // A drop is a proposal; a resolved vote need not choose this player's column.
                $eventoutcome=$feedback==='placed'?'resolved':$feedback;
                $this->store->learning_event($game,$round,$member,'pwn',$revision,0,'drop',$eventoutcome,
                    count($seats)>1?'shared':'individual',null,$turn,$column,null);
                $this->store->save_round($round,$state);
                foreach ($members as $i=>$m) {
                    if ($feedback!=='waiting' || $i===$seat) {
                        $m->revision = (int)$m->revision+1;
                        if ($feedback==='placed') {
                            [$m->points,$m->steps,$m->lost] = MmoGame_Pwn_Engine::result($state,$i);
                        }
                        $this->store->save_member($m);
                        if ($feedback==='placed') { $this->store->sync_grade($game,(int)$m->auserid); }
                    }
                }
            }
        }
        $users = [];
        foreach ($members as $i=>$m) { $users[] = ['seat'=>$i,'key'=>$m->attemptkey,'revision'=>(int)$m->revision]; }
        $table = MmoGame_Pwn_Engine::project($state) + ['users'=>$users,'leader'=>$seats[0]];
        if ($game->mode==='sprint') {
            $table['best'] = $this->store->best($game,(int)$actors[$seats[0]]->id,$state['goal']);
        }
        return $table;
    }
}
