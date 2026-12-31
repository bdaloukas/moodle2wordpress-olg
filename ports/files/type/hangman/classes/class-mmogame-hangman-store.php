<?php
/** Server-side WordPress persistence for Hangman. @package OctopusLearningGames */
defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 3 ) . '/classes/local/wordgame/class-mmogame-wordgame-store.php';

class MmoGame_Hangman_Store extends MmoGame_Wordgame_Store {
	public function latest( stdClass $game, int $user ): ?stdClass {
		return $this->row( 'SELECT * FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d ORDER BY id DESC LIMIT 1',
			array( $this->table('_hangman_attempts'), $game->id, $game->numgame, $user ) );
	}

	public function completed( stdClass $game, int $user, string $key ): bool {
		return null !== $this->row( 'SELECT id FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d AND attemptkey=%s AND timeanswer>0',
			array( $this->table('_hangman_attempts'), $game->id, $game->numgame, $user, $key ) );
	}

	public function pool( stdClass $game ): array {
		$categories = $this->rows( 'SELECT id,parent FROM %i', array( $this->table('_qb_questioncategories') ) );
		$ids = MmoGame_Hangman_Bank::categories( (int) $game->qbankparams, $categories, ! empty( $game->subcategories ) );
		if ( ! $ids ) {
			return array();
		}
		$rows = array();
		foreach ( array_chunk( $ids, 300 ) as $chunk ) {
			$in = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$rows = array_merge( $rows, $this->rows(
				"SELECT q.id AS queryid,q.questiontext,a.answertext FROM %i q JOIN %i a ON a.questionid=q.id WHERE q.qtype=%s AND a.fraction>=1 AND q.questioncategoryid IN ($in) ORDER BY q.id,a.id",
				array_merge( array( $this->table('_qb_questions'), $this->table('_qb_questions_answers'), 'shortanswer' ), $chunk )
			) );
		}
		return MmoGame_Hangman_Bank::eligible( $rows );
	}

	public function counts( stdClass $game, int $user ): array {
		$counts = array();
		foreach ( $this->rows( 'SELECT queryid,COUNT(*) AS n FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d GROUP BY queryid',
			array( $this->table('_hangman_attempts'), $game->id, $game->numgame, $user ) ) as $row ) {
			$counts[(int) $row->queryid] = (int) $row->n;
		}
		return $counts;
	}

	public function new_attempt( stdClass $game, int $user, int $previous ): ?stdClass {
		$word = MmoGame_Hangman_Bank::choose( $this->pool($game), $this->counts($game,$user), $previous );
		return $word ? $this->insert_attempt($game,$user,$word) : null;
	}

	private function insert_attempt( stdClass $game, int $user, stdClass $word, ?int $series = null, int $position = 0 ): stdClass {
		$data = array(
			'mmogameid'=>(int) $game->id, 'numgame'=>(int) $game->numgame, 'auserid'=>$user,
			'queryid'=>$word->queryid, 'attemptkey'=>bin2hex( random_bytes(32) ),
			'concept'=>$word->concept, 'clue'=>$word->clue, 'lang'=>$word->lang, 'letters'=>'',
			'errors'=>0, 'timecreated'=>time(), 'timeanswer'=>0, 'iscorrect'=>0, 'score'=>0,
		);
		if ( null !== $series ) { $data['seriesid'] = $series; $data['positionnum'] = $position; }
		$data['id'] = $this->insert( '_hangman_attempts', $data );
		return (object) $data;
	}

	public function save_guess( stdClass $row ): void {
		$this->update( '_hangman_attempts', (int) $row->id, array(
			'letters'=>$row->letters, 'errors'=>$row->errors, 'timeanswer'=>$row->timeanswer,
			'iscorrect'=>$row->iscorrect, 'score'=>$row->score,
		) );
	}

	/** Recompute from durable attempts; retry cannot double-count a completed word. */
	public function sync_grade( stdClass $game, int $user, string $nickname ): int {
		if ( 'aduel' === $game->mode ) {
			$stats = $this->duel_stats($game,$user);
		} else {
			$stats = $this->row( 'SELECT COALESCE(SUM(score),0) AS total,COUNT(DISTINCT CASE WHEN iscorrect=1 THEN queryid END) AS mastered FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d',
				array( $this->table('_hangman_attempts'), $game->id, $game->numgame, $user ) );
		}
		$total = (int) $stats->total;
		$insertname = '' !== $nickname ? $nickname : 'Player ' . $user;
		$sql = $this->db->prepare(
			'INSERT INTO %i (mmogameid,numgame,auserid,timemodified,avatarid,nickname,grade,countmastered) VALUES (%d,%d,%d,%d,0,%s,%d,%d) ON DUPLICATE KEY UPDATE grade=%d,countmastered=%d,timemodified=%d,nickname=IF(%s=%s,nickname,%s)',
			$this->table('_aa_grades'), $game->id, $game->numgame, $user, time(), $insertname, $total, (int) $stats->mastered,
			$total, (int) $stats->mastered, time(), $nickname, '', $nickname
		);
		if ( false === $this->db->query( $sql ) ) {
			throw new RuntimeException( 'Hangman grade update failed' );
		}
		return $total;
	}

	/** Four distinct word snapshots, kept in one durable row before either player starts. */
	private function create_series( stdClass $game, string $kind, array $words, array $fields = array() ): stdClass {
		$data = array(
			'mmogameid'=>(int)$game->id, 'numgame'=>(int)$game->numgame, 'kind'=>$kind,
			'player1'=>0,'player2'=>0,'device1'=>0,'device2'=>0,'sequence1'=>0,'sequence2'=>0,'roundno'=>0,'rankvalue'=>0,
			'words'=>json_encode(array_values($words), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
			'created'=>time(),'closed'=>0,
		);
		$data = array_merge($data,$fields);
		$data['id'] = $this->insert('_hangman_series',$data);
		return (object)$data;
	}

	public function words( stdClass $series ): array {
		$words = json_decode($series->words,false,512,JSON_THROW_ON_ERROR);
		$count = 'aduel' === $series->kind ? 4 : 1;
		if ( ! is_array($words) || count($words) !== $count ) { throw new RuntimeException('Invalid Hangman series'); }
		foreach ($words as $word) {
			if (!is_object($word) || !isset($word->queryid,$word->concept,$word->clue,$word->lang)) {
				throw new RuntimeException('Invalid Hangman word');
			}
		}
		return $words;
	}

	public function duel_for( stdClass $game, int $user ): ?stdClass {
		return $this->row('SELECT * FROM %i WHERE mmogameid=%d AND numgame=%d AND kind=%s AND (player1=%d OR player2=%d) ORDER BY CASE WHEN player1=%d THEN sequence1 ELSE sequence2 END DESC,id DESC LIMIT 1',
			array($this->table('_hangman_series'),$game->id,$game->numgame,'aduel',$user,$user,$user));
	}

	public function assign_duel( stdClass $game, stdClass $player ): ?stdClass {
		$user=(int)$player->id; $device=(int)$player->instanceid;
		$prior=$this->duel_for($game,$user);
		$sequence=$prior ? 1+(int)((int)$prior->player1===$user?$prior->sequence1:$prior->sequence2) : 1;
		$grade=$this->row('SELECT grade FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d',
			array($this->table('_aa_grades'),$game->id,$game->numgame,$user));
		$rank=(float)($grade->grade ?? 0);
		// Pair only with an already completed first player on a different device.
		$match=$this->row(
			'SELECT s.* FROM %i s WHERE s.mmogameid=%d AND s.numgame=%d AND s.kind=%s AND s.closed=0 AND s.player2=0 AND s.player1<>%d AND s.device1<>%d AND s.player1>0 AND s.device1>0 AND (SELECT COUNT(*) FROM %i a WHERE a.mmogameid=s.mmogameid AND a.numgame=s.numgame AND a.seriesid=s.id AND a.auserid=s.player1 AND a.timeanswer>0)=4 ORDER BY ABS(s.rankvalue-%f),s.id LIMIT 1',
			array($this->table('_hangman_series'),$game->id,$game->numgame,'aduel',$user,$device,$this->table('_hangman_attempts'),$rank));
		if ($match) {
			$this->words($match);
			$this->update('_hangman_series',(int)$match->id,array('player2'=>$user,'device2'=>$device,'sequence2'=>$sequence));
			$match->player2=$user; $match->device2=$device; $match->sequence2=$sequence;
			return $match;
		}
		$pool=$this->pool($game);
		if (count($pool)<4) { return null; }
		$counts=$this->counts($game,$user);
		$words=array();
		for ($i=0;$i<4;++$i) {
			$word=MmoGame_Hangman_Bank::choose($pool,$counts,0);
			$words[]=$word; unset($pool[$word->queryid]);
		}
		return $this->create_series($game,'aduel',$words,array('player1'=>$user,'device1'=>$device,'sequence1'=>$sequence,'rankvalue'=>$rank));
	}

	public function series_latest( stdClass $game, int $user, int $series ): ?stdClass {
		return $this->row('SELECT * FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d AND seriesid=%d ORDER BY positionnum DESC LIMIT 1',
			array($this->table('_hangman_attempts'),$game->id,$game->numgame,$user,$series));
	}

	public function series_attempt( stdClass $game, int $user, stdClass $series, int $position ): stdClass {
		$words=$this->words($series);
		if (!isset($words[$position-1])) { throw new RuntimeException('Invalid Hangman position'); }
		$row=$this->row('SELECT * FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d AND seriesid=%d AND positionnum=%d',
			array($this->table('_hangman_attempts'),$game->id,$game->numgame,$user,$series->id,$position));
		return $row ?? $this->insert_attempt($game,$user,$words[$position-1],(int)$series->id,$position);
	}

	public function opponent( stdClass $game, stdClass $series, stdClass $row ): ?stdClass {
		$other=(int)$series->player1===(int)$row->auserid ? (int)$series->player2 : (int)$series->player1;
		if (!$other || !(int)$row->timeanswer) { return null; }
		return $this->row('SELECT auserid,score,errors FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d AND seriesid=%d AND positionnum=%d AND timeanswer>0',
			array($this->table('_hangman_attempts'),$game->id,$game->numgame,$other,$series->id,$row->positionnum));
	}

	/** Bonuses are a derived comparison, not a second potentially duplicated write. */
	public function duel_stats( stdClass $game, int $user, ?int $series = null ): stdClass {
		$table=$this->table('_hangman_attempts');
		$sql='SELECT COALESCE(SUM(a.score+CASE WHEN a.timeanswer>0 AND b.timeanswer>0 AND a.score>b.score THEN 2 ELSE 0 END),0) AS total, COUNT(DISTINCT CASE WHEN a.iscorrect=1 THEN a.queryid END) AS mastered
			FROM %i a LEFT JOIN %i b ON b.mmogameid=a.mmogameid AND b.numgame=a.numgame AND b.seriesid=a.seriesid AND b.positionnum=a.positionnum AND b.auserid<>a.auserid
			WHERE a.mmogameid=%d AND a.numgame=%d AND a.auserid=%d';
		$args=array($table,$table,$game->id,$game->numgame,$user);
		if (null!==$series) { $sql.=' AND a.seriesid=%d'; $args[]=$series; }
		$stats=$this->row($sql,$args);
		if (!$stats) { throw new RuntimeException('Hangman totals unavailable'); }
		return $stats;
	}

	public function latest_step( stdClass $game ): ?stdClass {
		return $this->row('SELECT * FROM %i WHERE mmogameid=%d AND numgame=%d AND kind=%s ORDER BY id DESC LIMIT 1',
			array($this->table('_hangman_series'),$game->id,$game->numgame,'step'));
	}

	public function new_step( stdClass $game, ?stdClass $previous ): ?stdClass {
		$pool=$this->pool($game);
		$past=$this->rows('SELECT words FROM %i WHERE mmogameid=%d AND numgame=%d AND kind=%s ORDER BY id DESC',
			array($this->table('_hangman_series'),$game->id,$game->numgame,'step'));
		$counts=array(); $last=0;
		foreach ($past as $i=>$series) {
			$decoded=json_decode($series->words);
			$id=(int)($decoded[0]->queryid ?? 0);
			if ($id) { $counts[$id]=($counts[$id]??0)+1; if ($i===0) $last=$id; }
		}
		$word=MmoGame_Hangman_Bank::choose($pool,$counts,$last);
		if (!$word) { return null; }
		// Anchor the period in the existing WordPress numgame list.
		$state=$this->row('SELECT id FROM %i WHERE mmogameid=%d AND numgame=%d',
			array($this->table('_aa_states'),$game->id,$game->numgame));
		if (!$state) {
			$this->insert('_aa_states',array('mmogameid'=>(int)$game->id,'numgame'=>(int)$game->numgame,'state'=>0,'statetime'=>0,'hashcompute'=>'','countqueries'=>0));
		}
		return $this->create_series($game,'step',array($word),array('roundno'=>$previous?(int)$previous->roundno+1:1));
	}

	public function close_step( stdClass $game, stdClass $series ): void {
		$when=(int)$series->closed ?: time();
		if (!(int)$series->closed) { $this->update('_hangman_series',(int)$series->id,array('closed'=>$when)); }
		// A repeated close also repairs an interrupted write after the close marker was saved.
		$sql=$this->db->prepare('UPDATE %i SET timeanswer=%d,iscorrect=0,score=0 WHERE mmogameid=%d AND numgame=%d AND seriesid=%d AND timeanswer=0',
			$this->table('_hangman_attempts'),$when,$game->id,$game->numgame,$series->id);
		if (false===$this->db->query($sql)) { throw new RuntimeException('Hangman close failed'); }
	}

	/** Keep remaining pupils' attempts, retire pairs whose partner was erased. */
	public function erase_series( int $gameid, ?int $user ): void {
		$table=$this->table('_hangman_series');
		if (null===$user) {
			$sql=$this->db->prepare('DELETE FROM %i WHERE mmogameid=%d',$table,$gameid);
		} else {
			$sql=$this->db->prepare('UPDATE %i SET device1=IF(player1=%d,0,device1), device2=IF(player2=%d,0,device2),player1=IF(player1=%d,0,player1),player2=IF(player2=%d,0,player2),closed=%d WHERE mmogameid=%d AND kind=%s AND (player1=%d OR player2=%d)',
				$table,$user,$user,$user,$user,time(),$gameid,'aduel',$user,$user);
		}
		if (false===$this->db->query($sql)) { throw new RuntimeException('Hangman series erase failed'); }
	}
}
