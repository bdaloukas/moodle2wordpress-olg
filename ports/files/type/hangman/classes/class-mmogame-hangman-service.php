<?php
/** Hangman mode state machines, using server-owned word snapshots. @package OctopusLearningGames */
defined( 'ABSPATH' ) || exit;

final class MmoGame_Hangman_Service {
	private MmoGame_Hangman_Store $store;
	public function __construct( MmoGame_Hangman_Store $store ) { $this->store=$store; }

	private static function error( string $code ): array { return array('errorcode'=>$code); }

	public function play( int $id, string $action, string $guid, string $key, string $nickname, string $attemptkey, string $letter, int $seat=0 ): array {
		if ($id<=0 || !in_array($action,array('start','current','guess','next'),true) || !in_array($seat,array(0,1),true)) {
			return self::error('invalid_parameter');
		}
		if ('start'===$action ? !preg_match('/^[a-f0-9]{32}$/D',$guid) : !preg_match('/^[a-f0-9]{64}$/D',$key)) {
			return self::error('invalid_session');
		}
		if (in_array($action,array('guess','next'),true) && !preg_match('/^[a-f0-9]{64}$/D',$attemptkey)) {
			return self::error('invalid_attempt');
		}
		if ('guess'===$action && (strlen($letter)>16 || !preg_match('/^\p{L}$/uD',MmoGame_Hangman_Rules::fold($letter)))) {
			return self::error('invalid_letter');
		}
		return $this->store->locked($id,function() use ($id,$action,$guid,$key,$nickname,$attemptkey,$letter,$seat): array {
			$game=$this->store->game($id);
			if (!$game || 'hangman'!==$game->type || !in_array($game->mode,array('alone','split','aduel','step'),true)
				|| 'guid'!==$game->kinduser || 'WordPress'!==$game->qbank || empty($game->enabled)) {
				return self::error('game_unavailable');
			}
			if ('step'===$game->mode && 0!==$seat) { return self::error('invalid_parameter'); }
			if (('alone'!==$game->mode || $seat>0) && !mmogame_hangman_modes_ready()) { return self::error('schema_pending'); }
			if ((int)$game->numgame<=0 || ('step'!==$game->mode && (int)$game->playstate!==1)) { return self::error('game_waiting'); }
			if ('start'===$action) {
				$player=0===$seat?$this->store->start_player($id,$guid):$this->store->start_seat($id,$guid,$seat);
			} else {
				$player=0===$seat?$this->store->player($id,$key):$this->store->player_seat($id,$key,$seat);
			}
			if (!$player) { return self::error('invalid_session'); }
			$user=(int)$player->id;
			if ('aduel'===$game->mode) {
				$state=$this->duel($game,$player,$action,$attemptkey,$letter);
			} elseif ('step'===$game->mode) {
				$state=$this->step($game,$user,$action,$attemptkey,$letter);
			} else {
				$state=$this->alone($game,$user,$action,$attemptkey,$letter);
			}
			if (isset($state['errorcode'])) { return $state; }
			$state['total']=$this->store->sync_grade($game,$user,'start'===$action?$nickname:'');
			$state['round']=(int)$game->numgame;
			$state['seat']=$seat;
			$state['mode']=$game->mode;
			if ('start'===$action) { $state['sessionkey']=$player->sessionkey; }
			return $state;
		});
	}

	private function guess( stdClass $row, string $letter ): void {
		if (MmoGame_Hangman_Rules::guess($row,$letter)) { $this->store->save_guess($row); }
	}

	/** Preserve the original 1.1.0 Alone behavior, independently for each authenticated seat. */
	private function alone( stdClass $game, int $user, string $action, string $attemptkey, string $letter ): array {
		$row=$this->store->latest($game,$user);
		if ('start'===$action || 'current'===$action) {
			if (!$row) { $row=$this->store->new_attempt($game,$user,0); }
		} elseif (!$row || !hash_equals($row->attemptkey,$attemptkey)) {
			if (!$row || 'next'!==$action || !$this->store->completed($game,$user,$attemptkey)) { return self::error('stale_attempt'); }
		} elseif ('guess'===$action) {
			$this->guess($row,$letter);
		} else {
			if (!(int)$row->timeanswer) { return self::error('finish_word'); }
			$row=$this->store->new_attempt($game,$user,(int)$row->queryid);
		}
		return $row ? MmoGame_Hangman_Rules::display($row) : self::error('no_words');
	}

	private function duel( stdClass $game, stdClass $player, string $action, string $attemptkey, string $letter ): array {
		$user=(int)$player->id;
		$series=$this->store->duel_for($game,$user);
		if (!$series) {
			if (!in_array($action,array('start','current'),true)) { return self::error('stale_attempt'); }
			$series=$this->store->assign_duel($game,$player);
		}
		if (!$series) { return self::error('four_words_required'); }
		$row=$this->store->series_latest($game,$user,(int)$series->id);
		if (!$row) {
			if ('guess'===$action || ('next'===$action && !$this->store->completed($game,$user,$attemptkey))) {
				return self::error('stale_attempt');
			}
			$row=$this->store->series_attempt($game,$user,$series,1);
		} elseif (in_array($action,array('guess','next'),true)) {
			if (!hash_equals($row->attemptkey,$attemptkey)) {
				if ('next'!==$action || !$this->store->completed($game,$user,$attemptkey)) { return self::error('stale_attempt'); }
				// Retry of an acknowledged next returns the current word, never skips it.
			} elseif ('guess'===$action) {
				$this->guess($row,$letter);
			} else {
				if (!(int)$row->timeanswer) { return self::error('finish_word'); }
				$position=(int)$row->positionnum+1;
				if ($position>4) {
					$series=$this->store->assign_duel($game,$player);
					if (!$series) { return self::error('four_words_required'); }
					$position=1;
				}
				$row=$this->store->series_attempt($game,$user,$series,$position);
			}
		}
		$state=MmoGame_Hangman_Rules::display($row);
		$state['position']=(int)$row->positionnum;
		$state['duellength']=4;
		$state['duelpoints']=(int)$this->store->duel_stats($game,$user,(int)$series->id)->total;
		$opponent=$this->store->opponent($game,$series,$row);
		$state['opponentscore']=$opponent ? (int)$opponent->score : null;
		$state['bonus']=$opponent && (int)$row->score>(int)$opponent->score ? 2 : 0;
		if ($opponent) {
			// Update the first player's grade even if that player has moved on or closed the browser.
			$this->store->sync_grade($game,(int)$opponent->auserid,'');
		}
		return $state;
	}

	private function step( stdClass $game, int $user, string $action, string $attemptkey, string $letter ): array {
		$series=$this->store->latest_step($game);
		if (!$series) { return array('stepstate'=>'waiting','stepround'=>0); }
		$closed=(int)$series->closed>0;
		$row=$this->store->series_latest($game,$user,(int)$series->id);
		if (!$row && !$closed) { $row=$this->store->series_attempt($game,$user,$series,1); }
		if ($row && $closed && !(int)$row->timeanswer) {
			// Recover an interrupted teacher reveal without allowing another guess.
			$row->timeanswer=(int)$series->closed; $row->iscorrect=0; $row->score=0;
			$this->store->save_guess($row);
		}
		if (!$row) {
			// A late arrival may see the revealed word, but receives no attempt or credit.
			$word=$this->store->words($series)[0];
			$state=array('attemptkey'=>'','lang'=>$word->lang,'clue'=>$word->clue,'word'=>$word->concept,'used'=>'','errors'=>0,'done'=>true,'won'=>false,'points'=>0);
		} else {
			if (!$closed && 'guess'===$action && hash_equals($row->attemptkey,$attemptkey)) { $this->guess($row,$letter); }
			$state=MmoGame_Hangman_Rules::display($row);
			if (!$closed && $state['done'] && !$state['won']) {
				$state['word']=MmoGame_Hangman_Rules::mask($row->concept,$row->letters);
			}
		}
		$state['stepstate']=$closed?'reveal':($state['done']?'finished':'guessing');
		$state['stepround']=(int)$series->roundno;
		return $state;
	}

	/** Called only by the capability/nonce-checked administrator handler. */
	public function teacher( int $id, int $numgame, int $expected, string $action ): array {
		return $this->store->locked($id,function() use ($id,$numgame,$expected,$action): array {
			$game=$this->store->game($id);
			if (!$game || 'hangman'!==$game->type || 'step'!==$game->mode || empty($game->enabled) || (int)$game->numgame!==$numgame || $numgame<=0) {
				return self::error('game_unavailable');
			}
			$series=$this->store->latest_step($game);
			if (($series?(int)$series->id:0)!==$expected) { return self::error('stale_round'); }
			if ('reveal'===$action && $series) {
				$this->store->close_step($game,$series);
				return array('ok'=>true);
			}
			if (('start'===$action && !$series) || ('next'===$action && $series && (int)$series->closed)) {
				if ($series) { $this->store->close_step($game,$series); }
				return $this->store->new_step($game,$series)?array('ok'=>true):self::error('no_words');
			}
			return self::error('invalid_action');
		});
	}
}
