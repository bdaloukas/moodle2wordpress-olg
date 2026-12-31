<?php
/** Shared WordPress persistence primitives for word games. @package OctopusLearningGames */
defined( 'ABSPATH' ) || exit;

class MmoGame_Wordgame_Store {
	/** Every period-owned table in the reviewed WordPress schema (including retired modes). */
	const PERIOD_TABLES = array(
		'_aa_states', '_aa_grades', '_aa_stats', '_as_heuristic', '_as_irt', '_am_aduel_pairs',
		'_quiz_attempts', '_quiz_collaboration', '_hangman_attempts', '_hangman_series',
		'_anagram_attempts', '_anagram_rounds', '_anagram_shared_words', '_anagram_shared_seats',
		'_crossword_rounds', '_crossword_members', '_pwn_rounds', '_pwn_members',
		'_snakes_rounds', '_snakes_members', '_syllable_rounds', '_syllable_members',
		'_wordsearch_rounds', '_wordsearch_members', '_learning_events',
	);
	protected $db;
	protected $prefix;
	private ?bool $learning_recording = null;
	public function __construct() {
		global $wpdb;
		$this->db = $wpdb;
		$this->prefix = $wpdb->prefix;
	}

	protected function table( string $name ): string {
		return $this->prefix . 'mmogame' . $name;
	}

	protected function check(): void {
		if ( $this->db->last_error ) {
			throw new RuntimeException( 'Word game database operation failed' );
		}
	}

	protected function rows( string $sql, array $args ): array {
		$rows = $this->db->get_results( $this->db->prepare( $sql, $args ) );
		$this->check();
		return (array) $rows;
	}

	protected function row( string $sql, array $args ): ?stdClass {
		return $this->rows( $sql, $args )[0] ?? null;
	}

	protected function insert( string $name, array $values ): int {
		if ( false === $this->db->insert( $this->table( $name ), $values ) || ! $this->db->insert_id ) {
			throw new RuntimeException( 'Word game insert failed' );
		}
		return (int) $this->db->insert_id;
	}

	protected function update( string $name, int $id, array $values ): void {
		if ( false === $this->db->update( $this->table( $name ), $values, array( 'id'=>$id ) ) ) {
			throw new RuntimeException( 'Word game update failed' );
		}
	}


    /**
     * Append a server-accepted action under the caller's existing transaction and game lock.
     * Revision is the validated pre-mutation revision; batch index distinguishes shared inputs.
     * No text entered by a player, session key, device identifier, or board state is retained.
     */
    public function learning_event(stdClass $game,stdClass $round,stdClass $member,string $source,
            int $revision,int $index,string $action,string $outcome,string $scope,
            ?int $queryid=null,?int $position=null,?int $choice=null,?int $correct=null): void {
        // Keep a single setting snapshot for this request, including a shared batch.
        $this->learning_recording ??= function_exists('mmogame_learning_events_enabled') && mmogame_learning_events_enabled();
        if (!$this->learning_recording) {
            return;
        }
        $actions=[
            'crossword'=>['submit','reveal'],
            'snakes'=>['answer'],
            'syllable'=>['select','reveal'],
            'wordsearch'=>['select','reveal'],
            'pwn'=>['drop'],
            'anagram_shared'=>['pick','undo','vote','unvote','submit','skip'],
        ];
        $outcomes=['correct','wrong','revealed','miss','accepted','submitted','skipped','waiting','revote','resolved'];
        $type=$source==='anagram_shared'?'anagram':$source;
        $unlinked=$source==='pwn' || ($source==='wordsearch' && $outcome==='miss');
        if ($game->type!==$type || !isset($actions[$source]) || !in_array($action,$actions[$source],true) ||
            !in_array($outcome,$outcomes,true) || !in_array($scope,['individual','shared'],true) ||
            !preg_match('/^[a-z][a-z0-9_]{0,29}$/D',(string)$game->mode) ||
            (int)$game->id<=0 || (int)$game->numgame<=0 || (int)$round->id<=0 || (int)$member->id<=0 ||
            (int)$member->auserid<=0 || (int)$member->seat<0 || (int)$member->seat>8 ||
            (int)$round->mmogameid!==(int)$game->id || (int)$round->numgame!==(int)$game->numgame ||
            (int)$member->mmogameid!==(int)$game->id || (int)$member->numgame!==(int)$game->numgame ||
            (int)$member->roundid!==(int)$round->id || $revision<0 || $index<0 || $index>799 ||
            ($unlinked ? ($queryid!==null || $correct!==null) : ($queryid===null || $queryid<=0)) ||
            (in_array($outcome,['correct','wrong'],true) && $correct===null) ||
            ($position!==null && $position<0) || ($choice!==null && ($choice<0 || $choice>32767)) ||
            ($correct!==null && (!in_array($correct,[0,1],true) || $queryid===null ||
                $outcome!==($correct?'correct':'wrong')))) {
            throw new InvalidArgumentException('Invalid learning event');
        }
        $this->insert('_learning_events',[
            'mmogameid'=>(int)$game->id,'numgame'=>(int)$game->numgame,'source_type'=>$source,'mode'=>(string)$game->mode,
            'roundid'=>(int)$round->id,'memberid'=>(int)$member->id,'auserid'=>(int)$member->auserid,'seat'=>(int)$member->seat,
            'revision'=>$revision,'event_index'=>$index,'event_type'=>$action,'outcome'=>$outcome,'scopekind'=>$scope,
            'queryid'=>$queryid,'positionnum'=>$position,'choiceindex'=>$choice,'iscorrect'=>$correct,
            'recordedms'=>(int)floor(microtime(true)*1000),
        ]);
    }

    /** Only explicit erasure removes events. Not a period reset or recording toggle. */
    protected function erase_event_rows(int $gameid,?int $user,?string $source=null): void {
        if (!function_exists('mmogame_learning_events_schema_ready') || !mmogame_learning_events_schema_ready()) {
            return;
        }
        $where=['mmogameid'=>$gameid];
        if ($user!==null) {
            $where['auserid']=$user;
        }
        if ($source!==null) {
            $where['source_type']=$source;
        }
        if (false===$this->db->delete($this->table('_learning_events'),$where)) {
            throw new RuntimeException('Learning event erasure failed');
        }
    }

    /** Sweep historic source types as well, even if the configured game type changed. */
    public function erase_learning_history(int $gameid,?int $user): void {
        if (!function_exists('mmogame_learning_events_schema_ready') || !mmogame_learning_events_schema_ready()) {
            return;
        }
        $result=$this->locked($gameid,function() use ($gameid,$user): array {
            if (false===$this->db->query('START TRANSACTION')) {
                throw new RuntimeException('Learning erasure transaction failed');
            }
            try {
                $this->erase_event_rows($gameid,$user);
                // Remove the identity while holding the gameplay lock, so the
                // erased identity cannot append a new event between these writes.
                if ($user!==null && false===$this->db->delete($this->table('_aa_users'),['mmogameid'=>$gameid,'id'=>$user])) {
                    throw new RuntimeException('Learning identity erasure failed');
                }
                if (false===$this->db->query('COMMIT')) {
                    throw new RuntimeException('Learning erasure commit failed');
                }
                return ['ok'=>true];
            } catch (Throwable $e) {
                $this->db->query('ROLLBACK');
                throw $e;
            }
        });
        if (empty($result['ok'])) {
            throw new RuntimeException('Learning history is busy; retry deletion');
        }
    }

	/** Serialize start/guess/next within one game, including concurrent browser tabs. */
	public function locked( int $gameid, callable $work ): array {
		$key = 'olg_' . substr( hash( 'sha256', DB_NAME . ':' . $this->prefix . ':' . $gameid ), 0, 60 );
		$got = $this->db->get_var( $this->db->prepare( 'SELECT GET_LOCK(%s,5)', $key ) );
		if ( '1' !== (string) $got ) {
			return array( 'errorcode'=>'busy' );
		}
		try {
			return $work();
		} finally {
			$this->db->get_var( $this->db->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
		}
	}

	/** Must be called under the matching game lock, never from a browser-provided period number. */
	protected function next_period_number( stdClass $game ): ?int {
		$max = max( 0, (int) $game->numgame );
		foreach ( self::PERIOD_TABLES as $suffix ) {
			$row = $this->row( 'SELECT MAX(numgame) AS n FROM %i WHERE mmogameid=%d', array( $this->table($suffix), (int) $game->id ) );
			$max = max( $max, (int) ( $row->n ?? 0 ) );
		}
		return PHP_INT_MAX === $max ? null : $max + 1;
	}

	/** Append a fresh waiting state before advancing; never overwrite existing history. */
	protected function append_period( int $id, int $next ): void {
		$this->insert( '_aa_states', array(
			'mmogameid'=>$id, 'numgame'=>$next, 'state'=>0, 'statetime'=>0, 'hashcompute'=>'', 'countqueries'=>0,
		) );
		$this->update( '', $id, array( 'numgame'=>$next ) );
	}

	public function game( int $id ): ?stdClass {
		return $this->row( 'SELECT g.*, s.state AS playstate FROM %i g LEFT JOIN %i s ON s.mmogameid=g.id AND s.numgame=g.numgame WHERE g.id=%d',
			array( $this->table(''), $this->table('_aa_states'), $id ) );
	}

	public function player( int $id, string $key ): ?stdClass {
		return $this->player_seat( $id, $key, 0 );
	}

	public function player_seat( int $id, string $key, int $seat ): ?stdClass {
		return $this->row( 'SELECT id,sessionkey,instanceid,splitnum FROM %i WHERE mmogameid=%d AND sessionkey=%s AND kind=%s AND splitnum=%d AND sessionexpires >= %d',
			array( $this->table('_aa_users'), $id, $key, 'guid', $seat, time() ) );
	}

	public function start_player( int $id, string $guid ): stdClass {
		return $this->start_seat( $id, $guid, 0 );
	}

	/** One GUID identifies a browser/device per game; splitnum distinguishes its seats. */
	public function start_seat( int $id, string $guid, int $seat ): stdClass {
		$identity = $this->row( 'SELECT id FROM %i WHERE guid=%s', array( $this->table('_aa_users_guid'), $guid ) );
		$uid = $identity ? (int) $identity->id : $this->insert( '_aa_users_guid', array( 'guid'=>$guid, 'lastlogin'=>time() ) );
		$user = $this->row( 'SELECT id,sessionkey,instanceid,splitnum,sessionexpires FROM %i WHERE mmogameid=%d AND kind=%s AND instanceid=%d AND splitnum=%d',
			array( $this->table('_aa_users'), $id, 'guid', $uid, $seat ) );
		if ( $user ) {
			$values = array( 'lastlogin'=>time(), 'sessionexpires'=>time()+86400 );
			if ( (int) $user->sessionexpires < time() || ! preg_match( '/^[a-f0-9]{64}$/D', $user->sessionkey ) ) {
				$values['sessionkey'] = bin2hex( random_bytes( 32 ) );
				$user->sessionkey = $values['sessionkey'];
			}
			$this->update( '_aa_users', (int) $user->id, $values );
			$user->sessionexpires = $values['sessionexpires'];
			return $user;
		}
		$key = bin2hex( random_bytes( 32 ) );
		$auserid = $this->insert( '_aa_users', array(
			'mmogameid'=>$id, 'kind'=>'guid', 'instanceid'=>$uid, 'splitnum'=>$seat, 'lastlogin'=>time(),
			'sessionkey'=>$key, 'sessionexpires'=>time()+86400, 'hashcompute'=>'',
		) );
		return (object) array( 'id'=>$auserid, 'sessionkey'=>$key, 'instanceid'=>$uid, 'splitnum'=>$seat );
	}

}
