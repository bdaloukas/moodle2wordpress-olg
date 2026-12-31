<?php
/** Server-authoritative Crossword play for independent and shared-screen modes. */
defined( 'ABSPATH' ) || exit;
final class MmoGame_Crossword_Service {
    private MmoGame_Crossword_Store $store;
    public function __construct( MmoGame_Crossword_Store $store ) { $this->store=$store; }
    private static function error( string $code ): array { return array('errorcode'=>$code); }
    private function own( array $members, int $user ): ?stdClass {
        foreach ($members as $m) { if ((int)$m->auserid===$user) { return $m; } }
        return null;
    }
    private function visible( stdClass $game, array $members, stdClass $mine ): array {
        if ('cooperative'!==$game->mode) { return $this->store->results($mine); }
        $all=array();
        foreach ($members as $m) { $all+=$this->store->results($m); }
        return $all;
    }
    private static function finished( array $members ): bool {
        return $members && !array_filter($members,static fn($m)=>(int)$m->finishorder===0);
    }
    public function play( int $id, string $action, string $guid, string $key, string $nickname, string $attemptkey,
        int $revision, int $word, string $answer, int $seat ): array {
        if ($id<=0 || $seat<0 || $seat>8 || $revision<0 || !in_array($action,array('start','current','submit','reveal','next'),true)) { return self::error('invalid_parameter'); }
        if ('start'===$action?!preg_match('/^[a-f0-9]{32}$/D',$guid):!preg_match('/^[a-f0-9]{64}$/D',$key)) { return self::error('invalid_session'); }
        if (in_array($action,array('submit','reveal','next'),true) && !preg_match('/^[a-f0-9]{64}$/D',$attemptkey)) { return self::error('invalid_attempt'); }
        return $this->store->transactional($id,function() use ($id,$action,$guid,$key,$nickname,$attemptkey,$revision,$word,$answer,$seat): array {
            $game=$this->store->game($id);
            if (!$game || 'crossword'!==$game->type || !in_array($game->mode,MmoGame_Crossword_Rules::MODES,true) ||
                'guid'!==$game->kinduser || 'WordPress'!==$game->qbank || empty($game->enabled)) { return self::error('game_unavailable'); }
            $mode=$game->mode;$group=MmoGame_Crossword_Rules::group($mode);
            $limit='split'===$mode?9:MmoGame_Crossword_Rules::count_seats($game);
            if ($seat >= $limit) { return self::error('invalid_parameter'); }
            if ((int)$game->numgame<=0 || (int)$game->playstate!==1) { return self::error('game_waiting'); }
            if ('start'===$action) {
                if ($group) { for ($i=0;$i<$limit;++$i) { $this->store->start_seat($id,$guid,$i); } }
                $player=$this->store->start_seat($id,$guid,$seat);
            } else { $player=$this->store->player_seat($id,$key,$seat); }
            if (!$player) { return self::error('invalid_session'); }
            $user=(int)$player->id;
            $round=$this->store->current($game,$user);
            $pool=$this->store->pool($game);
            if ($round && !(int)$round->retired) {
                $members=$this->store->members($round);
                if (!self::finished($members) && !$this->store->compatible($this->store->grid($round),$pool)) { $this->store->retire($round); }
            }
            if (!$round || (int)$round->retired) {
                if (in_array($action,array('submit','reveal'),true)) { return self::error('stale_attempt'); }
                if ('next'===$action && !$this->store->prior_key($game,$user,$attemptkey)) { return self::error('stale_attempt'); }
                $round=$this->store->assign($game,$player,$seat,$pool);
            }
            if (!$round) { return self::error('no_words'); }
            $grid=$this->store->grid($round);$members=$this->store->members($round);$mine=$this->own($members,$user);
            if (!$mine) { throw new RuntimeException('Missing Crossword membership'); }
            $result='';
            if (in_array($action,array('submit','reveal','next'),true)) {
                if (!hash_equals($mine->attemptkey,$attemptkey)) {
                    if ('next'!==$action || !$this->store->prior_key($game,$user,$attemptkey)) { return self::error('stale_attempt'); }
                    // Replay of a completed next operation: expose current board without creating another.
                } elseif ('next'===$action) {
                    if (!(int)$mine->finishorder || ($group && !self::finished($members))) { return self::error('finish_grid'); }
                    $round=$this->store->assign($game,$player,$seat,$pool);
                    if (!$round) { return self::error('no_words'); }
                    $grid=$this->store->grid($round);$members=$this->store->members($round);$mine=$this->own($members,$user);
                    if (!$mine) { throw new RuntimeException('Missing Crossword membership'); }
                } elseif ($revision===(int)$mine->revision && !(int)$mine->finishorder) {
                    $update=MmoGame_Crossword_Rules::answer($grid,$this->store->results($mine),$this->visible($game,$members,$mine),$word,$action,$answer);
                    if (isset($update['errorcode'])) { return $update; }
                    $result=$update['result'];
                    if ('already'!==$result) {
                        $mine->results=json_encode($update['results'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
                        $mine->points=MmoGame_Crossword_Rules::score($update['results']);
                        ++$mine->revision;
                        if (MmoGame_Crossword_Rules::complete($update['results'])) {
                            $mine->finishorder=1+max(array_map(static fn($m)=>(int)$m->finishorder,$members));
                        }
                        $this->store->save($mine);
                        // Only the accepted, revision-changing answer/reveal is recorded.
                        $correct=$action==='submit'?(int)($result==='correct'):null;
                        $this->store->learning_event($game,$round,$mine,'crossword',$revision,0,$action,$result,
                            $group&&count($members)>1?'shared':'individual',$word,null,null,$correct);
                        if ('aduel'===$mode && count($members)===2 && self::finished($members)) {
                            foreach ($members as $i=>$m) {
                                $m->bonus=MmoGame_Crossword_Rules::bonus($this->store->results($m),$this->store->results($members[1-$i]));
                                $this->store->save($m);
                                $this->store->sync_grade($game,(int)$m->auserid);
                            }
                        }
                    }
                }
            }
            $members=$this->store->members($round);$mine=$this->own($members,$user);
            $done=(int)$mine->finishorder>0;$all=self::finished($members);
            $visible=$this->visible($game,$members,$mine);
            $locked=MmoGame_Crossword_Rules::locked($grid,$visible);
            if ('splitrace'===$mode && $done && !$all) { $locked=array(); }
            $stats=$this->store->sync_grade($game,$user,'start'===$action?$nickname:'');
            $opponent=null;
            if ('aduel'===$mode && $all && count($members)===2) {
                foreach ($members as $m) { if ((int)$m->auserid!==$user) { $opponent=(int)$m->points+(int)$m->bonus; } }
            }
            $data=array('attemptkey'=>$mine->attemptkey,'revision'=>(int)$mine->revision,'gridid'=>(int)$round->id,
                'grid'=>MmoGame_Crossword_Rules::public_grid($grid,$visible,$mode,$seat),'locked'=>(object)$locked,
                'done'=>$done,'canNext'=>$done&&(!$group||$all),'result'=>$result,'seat'=>$seat,'mode'=>$mode,'round'=>(int)$game->numgame,
                'points'=>(int)$mine->points,'bonus'=>(int)$mine->bonus,'total'=>$stats->total,'mastered'=>$stats->mastered,
                'opponent'=>$opponent,'lastDuel'=>'aduel'===$mode?$this->store->last_duel($game,$user):null,'team'=>array_sum(array_map(static fn($m)=>(int)$m->points,$members)),
                'ranks'=>'splitrace'===$mode&&$all?MmoGame_Crossword_Rules::ranks($members):array());
            if ('start'===$action) { $data['sessionkey']=$player->sessionkey; }
            return $data;
        });
    }
}
