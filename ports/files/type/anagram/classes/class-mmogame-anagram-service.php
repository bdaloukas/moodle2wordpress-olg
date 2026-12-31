<?php
/** Independent Anagram state machine, including idempotent retries and asynchronous duels. @package OctopusLearningGames */
defined( 'ABSPATH' ) || exit;

final class MmoGame_Anagram_Service {
	private MmoGame_Anagram_Store $store;
	public function __construct( MmoGame_Anagram_Store $store ) { $this->store=$store; }
	private static function error( string $code ): array { return array('errorcode'=>$code); }

	public function play( int $id, string $action, string $guid, string $key, string $nickname, string $attemptkey, int $revision, array $order, int $seat ): array {
		if ($id<=0 || $seat<0 || $seat>8 || $revision<0 || !in_array($action,array('start','current','submit','skip','next'),true)) { return self::error('invalid_parameter'); }
		if ('start'===$action ? !preg_match('/^[a-f0-9]{32}$/D',$guid) : !preg_match('/^[a-f0-9]{64}$/D',$key)) { return self::error('invalid_session'); }
		if (in_array($action,array('submit','skip','next'),true) && !preg_match('/^[a-f0-9]{64}$/D',$attemptkey)) { return self::error('invalid_attempt'); }
		return $this->store->locked($id,function() use ($id,$action,$guid,$key,$nickname,$attemptkey,$revision,$order,$seat): array {
			$game=$this->store->game($id);
			if (!$game || 'anagram'!==$game->type || !in_array($game->mode,array('alone','split','aduel'),true) ||
				'guid'!==$game->kinduser || 'WordPress'!==$game->qbank || empty($game->enabled)) { return self::error('game_unavailable'); }
			if ($seat>0 && 'split'!==$game->mode) { return self::error('invalid_parameter'); }
			if ((int)$game->numgame<=0 || (int)$game->playstate!==1) { return self::error('game_waiting'); }
			$player='start'===$action?$this->store->start_seat($id,$guid,$seat):$this->store->player_seat($id,$key,$seat);
			if (!$player) { return self::error('invalid_session'); }
			$user=(int)$player->id;
			$round=$this->store->current_round($game,$user);
			if (!$round) {
				if (!in_array($action,array('start','current'),true)) { return self::error('stale_attempt'); }
				$round=$this->store->assign_round($game,$player,null);
			}
			if (!$round) { return self::error('no_words'); }
			$row=$this->store->latest($game,$user,(int)$round->id);
			if (!$row) {
				if (in_array($action,array('submit','skip'),true) || ('next'===$action && !$this->store->completed($game,$user,$attemptkey))) {
					return self::error('stale_attempt');
				}
				$row=$this->store->attempt($game,$user,$round,1);
			} elseif (in_array($action,array('submit','skip','next'),true)) {
				if (!hash_equals($row->attemptkey,$attemptkey)) {
					if ('next'!==$action || !$this->store->completed($game,$user,$attemptkey)) { return self::error('stale_attempt'); }
				} elseif ('next'===$action) {
					if (!(int)$row->timeanswer) { return self::error('finish_word'); }
					$position=(int)$row->positionnum+1;
					if ($position>(int)$round->wordcount) {
						$round=$this->store->assign_round($game,$player,$row);
						if (!$round) { return self::error('no_words'); }
						$position=1;
					}
					$row=$this->store->attempt($game,$user,$round,$position);
				} elseif (!(int)$row->timeanswer && $revision===(int)$row->revision) {
					$puzzle=$this->store->words($round)[(int)$row->positionnum-1];
					if ('skip'===$action) {
						$row->result='skipped'; $row->submitted=''; $row->timeanswer=time();
					} else {
						$letters=json_decode($row->board,true,512,JSON_THROW_ON_ERROR);
						$word=MmoGame_Anagram_Rules::assemble($letters,$order);
						if (null===$word) { return self::error('invalid_tiles'); }
						$row->submitted=$word;
						if (MmoGame_Anagram_Rules::matches($puzzle->answers,$word)) {
							$row->result='correct'; $row->timeanswer=time();
						} elseif ('aduel'===$game->mode) {
							$row->result='wrong'; $row->timeanswer=time();
						} else {
							// Same word, new revision and board. Never expose the solution on a retry.
							$shuffled=MmoGame_Anagram_Rules::shuffle($letters,$puzzle->answers);
							if ($shuffled) { $row->board=json_encode($shuffled,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); }
						}
					}
					++$row->revision;
					$this->store->save($row);
				}
				// Duplicate or out-of-date revisions return the persisted state without another write.
			}
			$puzzle=$this->store->words($round)[(int)$row->positionnum-1];
			$done=(int)$row->timeanswer>0;
			$opponent='aduel'===$game->mode?$this->store->opponent($game,$round,$row):null;
			$bonus=$opponent && 'correct'===$row->result && 'correct'!==$opponent->result?1:0;
			if ($opponent) { $this->store->sync_grade($game,(int)$opponent->auserid,''); }
			$stats=$this->store->sync_grade($game,$user,'start'===$action?$nickname:'');
			$state=array(
				'attemptkey'=>$row->attemptkey,'revision'=>(int)$row->revision,'letters'=>json_decode($row->board,true,512,JSON_THROW_ON_ERROR),
				'clue'=>$puzzle->clue,'hint'=>$puzzle->hint,'done'=>$done,'result'=>$row->result,
				'retry'=>!$done && (int)$row->revision>0,'position'=>(int)$row->positionnum,'wordcount'=>(int)$round->wordcount,
				'round'=>(int)$game->numgame,'seat'=>$seat,'mode'=>$game->mode,
				'points'=>'correct'===$row->result?1+$bonus:0,'total'=>(int)$stats->total,'mastered'=>(int)$stats->mastered,
				'roundpoints'=>(int)$this->store->stats($game,$user,(int)$round->id)->total,
				'opponent'=>$opponent?('correct'===$opponent->result?1:0):null,'bonus'=>$bonus,
			);
			if ($done) { $state['solution']=$puzzle->answers[0]; $state['submitted']=$row->submitted; }
			if ('start'===$action) { $state['sessionkey']=$player->sessionkey; }
			return $state;
		});
	}
}
