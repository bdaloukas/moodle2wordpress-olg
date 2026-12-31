<?php
/** Persistence and match assignment. Word snapshots keep a round consistent across reloads. @package OctopusLearningGames */
defined( 'ABSPATH' ) || exit;
require_once dirname( __DIR__, 3 ) . '/classes/local/wordgame/class-mmogame-wordgame-store.php';

class MmoGame_Anagram_Store extends MmoGame_Wordgame_Store {
	public function pool( stdClass $game ): array {
		$categories = $this->rows( 'SELECT id,parent FROM %i', array($this->table('_qb_questioncategories')) );
		$ids = MmoGame_Anagram_Bank::categories( (int)$game->qbankparams, $categories, ! empty($game->subcategories) );
		$rows = array();
		foreach ( array_chunk( $ids, 300 ) as $chunk ) {
			$in = implode( ',', array_fill( 0, count($chunk), '%d' ) );
			$rows = array_merge( $rows, $this->rows(
				"SELECT q.id AS queryid,q.questiontext,q.generalfeedback,a.answertext FROM %i q JOIN %i a ON a.questionid=q.id WHERE q.qtype=%s AND a.fraction>=1 AND q.questioncategoryid IN ($in) ORDER BY q.id,a.id",
				array_merge(array($this->table('_qb_questions'),$this->table('_qb_questions_answers'),'shortanswer'),$chunk)
			) );
		}
		return MmoGame_Anagram_Bank::eligible($rows);
	}
	public function words( stdClass $round ): array {
		$words = json_decode( $round->words, false, 512, JSON_THROW_ON_ERROR );
		if ( ! is_array($words) || count($words) !== (int)$round->wordcount || ! $words || count($words)>4 ) { throw new RuntimeException('Invalid anagram round'); }
		foreach ($words as $puzzle) {
			if ( ! isset($puzzle->queryid,$puzzle->clue,$puzzle->hint,$puzzle->answers,$puzzle->letters) || ! is_array($puzzle->answers) || ! is_array($puzzle->letters) || ! $puzzle->answers || ! $puzzle->letters ) {
				throw new RuntimeException('Invalid anagram puzzle');
			}
		}
		return $words;
	}
	public function current_round( stdClass $game, int $user ): ?stdClass {
		return $this->row( 'SELECT * FROM %i WHERE mmogameid=%d AND numgame=%d AND kind=%s AND (player1=%d OR player2=%d) ORDER BY CASE WHEN player1=%d THEN sequence1 ELSE sequence2 END DESC,id DESC LIMIT 1',
			array($this->table('_anagram_rounds'),$game->id,$game->numgame,$game->mode,$user,$user,$user) );
	}
	public function latest( stdClass $game, int $user, int $roundid ): ?stdClass {
		return $this->row( 'SELECT * FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d AND roundid=%d ORDER BY positionnum DESC LIMIT 1',
			array($this->table('_anagram_attempts'),$game->id,$game->numgame,$user,$roundid) );
	}
	public function completed( stdClass $game, int $user, string $key ): bool {
		return null !== $this->row('SELECT id FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d AND attemptkey=%s AND timeanswer>0',
			array($this->table('_anagram_attempts'),$game->id,$game->numgame,$user,$key));
	}
	private function counts( stdClass $game, int $user ): array {
		$counts=array();
		foreach ($this->rows('SELECT queryid,COUNT(*) AS n FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d GROUP BY queryid',
			array($this->table('_anagram_attempts'),$game->id,$game->numgame,$user)) as $row) {
			$counts[(int)$row->queryid]=(int)$row->n;
		}
		return $counts;
	}
	private function same_puzzle( stdClass $a, stdClass $b ): bool {
		$aa=array_map(array(MmoGame_Anagram_Rules::class,'fold'),$a->answers);
		$bb=array_map(array(MmoGame_Anagram_Rules::class,'fold'),$b->answers);
		sort($aa); sort($bb);
		return $a->clue===$b->clue && $a->hint===$b->hint && $aa===$bb &&
			MmoGame_Anagram_Rules::signature($a->letters)===MmoGame_Anagram_Rules::signature($b->letters);
	}
	/** One word for Alone; up to four different questions in Split/ADuel. */
	public function assign_round( stdClass $game, stdClass $player, ?stdClass $previous ): ?stdClass {
		$user=(int)$player->id; $device=(int)$player->instanceid;
		$prior=$this->current_round($game,$user);
		$seq=$prior ? 1+(int)((int)$prior->player1===$user?$prior->sequence1:$prior->sequence2) : 1;
		$pool=$this->pool($game);
		if (!$pool) { return null; }
		$grade=$this->row('SELECT grade FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d',
			array($this->table('_aa_grades'),$game->id,$game->numgame,$user));
		$rank=(float)($grade->grade??0);
		if ('aduel'===$game->mode) {
			$matches=$this->rows(
				'SELECT r.* FROM %i r WHERE r.mmogameid=%d AND r.numgame=%d AND r.kind=%s AND r.retired=0 AND r.player2=0 AND r.player1>0 AND r.player1<>%d AND r.device1<>%d AND (SELECT COUNT(*) FROM %i a WHERE a.mmogameid=r.mmogameid AND a.numgame=r.numgame AND a.roundid=r.id AND a.auserid=r.player1 AND a.timeanswer>0)=r.wordcount ORDER BY ABS(r.rankvalue-%f),r.id LIMIT 40',
				array($this->table('_anagram_rounds'),$game->id,$game->numgame,'aduel',$user,$device,$this->table('_anagram_attempts'),$rank));
			foreach ($matches as $match) {
				$valid=true;
				foreach ($this->words($match) as $puzzle) {
					if (!isset($pool[$puzzle->queryid]) || !$this->same_puzzle($puzzle,$pool[$puzzle->queryid])) { $valid=false; break; }
				}
				if (!$valid) {
					$this->update('_anagram_rounds',(int)$match->id,array('retired'=>1));
					continue;
				}
				$this->update('_anagram_rounds',(int)$match->id,array('player2'=>$user,'device2'=>$device,'sequence2'=>$seq));
				$match->player2=$user; $match->device2=$device; $match->sequence2=$seq;
				return $match;
			}
		}
		$words=MmoGame_Anagram_Bank::choose($pool,$this->counts($game,$user),(int)($previous->queryid??0),'alone'===$game->mode?1:4);
		if (!$words) { return null; }
		$data=array('mmogameid'=>(int)$game->id,'numgame'=>(int)$game->numgame,'kind'=>$game->mode,
			'player1'=>$user,'player2'=>0,'device1'=>$device,'device2'=>0,'sequence1'=>$seq,'sequence2'=>0,
			'words'=>json_encode($words,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'wordcount'=>count($words),'rankvalue'=>$rank,'created'=>time(),'retired'=>0);
		$data['id']=$this->insert('_anagram_rounds',$data);
		return (object)$data;
	}
	public function attempt( stdClass $game, int $user, stdClass $round, int $position ): stdClass {
		$words=$this->words($round);
		if (!isset($words[$position-1])) { throw new RuntimeException('Invalid anagram position'); }
		$existing=$this->row('SELECT * FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d AND roundid=%d AND positionnum=%d',
			array($this->table('_anagram_attempts'),$game->id,$game->numgame,$user,$round->id,$position));
		if ($existing) { return $existing; }
		$data=array('mmogameid'=>(int)$game->id,'numgame'=>(int)$game->numgame,'auserid'=>$user,'roundid'=>(int)$round->id,
			'positionnum'=>$position,'queryid'=>(int)$words[$position-1]->queryid,'attemptkey'=>bin2hex(random_bytes(32)),
			'revision'=>0,'board'=>json_encode($words[$position-1]->letters,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
			'submitted'=>'','result'=>'open','timecreated'=>time(),'timeanswer'=>0);
		$data['id']=$this->insert('_anagram_attempts',$data);
		return (object)$data;
	}
	public function save( stdClass $row ): void {
		$this->update('_anagram_attempts',(int)$row->id,array('revision'=>$row->revision,'board'=>$row->board,'submitted'=>$row->submitted,
			'result'=>$row->result,'timeanswer'=>$row->timeanswer));
	}
	public function opponent( stdClass $game, stdClass $round, stdClass $row ): ?stdClass {
		$other=(int)$round->player1===(int)$row->auserid?(int)$round->player2:(int)$round->player1;
		if (!$other || !(int)$row->timeanswer) { return null; }
		return $this->row('SELECT auserid,result FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d AND roundid=%d AND positionnum=%d AND timeanswer>0',
			array($this->table('_anagram_attempts'),$game->id,$game->numgame,$other,$round->id,$row->positionnum));
	}
	/** Scores are derived, not incremented by requests, so retries cannot award twice. */
	public function stats( stdClass $game, int $user, ?int $roundid = null ): stdClass {
		$table=$this->table('_anagram_attempts');
		$duel='aduel'===$game->mode;
		$score=$duel?"CASE WHEN a.result='correct' THEN 1+CASE WHEN b.timeanswer>0 AND b.result<>'correct' THEN 1 ELSE 0 END ELSE 0 END":"CASE WHEN a.result='correct' THEN 1 ELSE 0 END";
		$sql="SELECT COALESCE(SUM($score),0) AS total FROM %i a";
		$args=array($table);
		if ($duel) {
			$sql.=' LEFT JOIN %i b ON b.mmogameid=a.mmogameid AND b.numgame=a.numgame AND b.roundid=a.roundid AND b.positionnum=a.positionnum AND b.auserid<>a.auserid';
			$args[]=$table;
		}
		$sql.=' WHERE a.mmogameid=%d AND a.numgame=%d AND a.auserid=%d';
		array_push($args,$game->id,$game->numgame,$user);
		if (null!==$roundid) { $sql.=' AND a.roundid=%d'; $args[]=$roundid; }
		$total=$this->row($sql,$args);
		$mastered=$this->row("SELECT COUNT(*) AS mastered FROM %i a WHERE a.mmogameid=%d AND a.numgame=%d AND a.auserid=%d AND a.result='correct' AND NOT EXISTS (SELECT 1 FROM %i newer WHERE newer.mmogameid=a.mmogameid AND newer.numgame=a.numgame AND newer.auserid=a.auserid AND newer.queryid=a.queryid AND newer.id>a.id AND (newer.timeanswer>0 OR newer.revision>0))",
			array($table,$game->id,$game->numgame,$user,$table));
		return (object) array('total'=>(int)($total->total??0),'mastered'=>(int)($mastered->mastered??0));
	}
	public function sync_grade( stdClass $game, int $user, string $nickname ): stdClass {
		$stats=$this->stats($game,$user);
		$insertname=''!==$nickname?$nickname:'Player '.$user;
		$sql=$this->db->prepare('INSERT INTO %i (mmogameid,numgame,auserid,timemodified,avatarid,nickname,grade,countmastered) VALUES (%d,%d,%d,%d,0,%s,%d,%d) ON DUPLICATE KEY UPDATE grade=%d,countmastered=%d,timemodified=%d,nickname=IF(%s=%s,nickname,%s)',
			$this->table('_aa_grades'),$game->id,$game->numgame,$user,time(),$insertname,$stats->total,$stats->mastered,$stats->total,$stats->mastered,time(),$nickname,'',$nickname);
		if (false===$this->db->query($sql)) { throw new RuntimeException('Anagram grade update failed'); }
		return $stats;
	}
	public function erase_rounds( int $gameid, ?int $user ): void {
		$table=$this->table('_anagram_rounds');
		if (null===$user) {
			$sql=$this->db->prepare('DELETE FROM %i WHERE mmogameid=%d',$table,$gameid);
		} else {
			$sql=$this->db->prepare('UPDATE %i SET device1=IF(player1=%d,0,device1), device2=IF(player2=%d,0,device2),player1=IF(player1=%d,0,player1),player2=IF(player2=%d,0,player2),retired=1 WHERE mmogameid=%d AND (player1=%d OR player2=%d)',
				$table,$user,$user,$user,$user,$gameid,$user,$user);
		}
		if (false===$this->db->query($sql)) { throw new RuntimeException('Anagram round erase failed'); }
	}
}
