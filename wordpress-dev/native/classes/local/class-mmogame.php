<?php
/**
 * Core Octopus Learning Games model and gameplay session manager.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// use mmogame\local\qbank\MmoGame_Qbank;
/**
 * Represents one Octopus Learning Games instance and coordinates users, state, selection and question bank access.
 */
abstract class MmoGame {
	/**
	 * Database to be used.
	 *
	 * @var MmoGame_Database $db
	 */
	protected MmoGame_Database $db;
	/**
	 * The record of table mmogame.
	 *
	 * @var stdClass $rgame
	 */
	protected stdClass $rgame;
	/**
	 * The user (table mmogame_aa_users).
	 *
	 * @var int $auserid
	 */
	protected int $auserid = 0;
	/**
	 * The user (table mmogame_aa_users).
	 *
	 * @var ?stdClass $auser:
	 */
	protected ?stdClass $auser;
	/**
	 * Question bank to be used.
	 *
	 * @var MmoGame_Qbank $qbank
	 */
	protected MmoGame_Qbank $qbank;

	/**
	 * Question bank to be used.
	 *
	 * @var ?stdClass $rgrade
	 */
	protected ?stdClass $rgrade;

	/**
	 * Saves the error code.
	 *
	 * @var string $error
	 */
	protected string $error = '';

	/**
	 * Maximum time in seconds for answer.
	 *
	 * @var int $timelimit
	 */
	protected int $timelimit = 0;

	/**
	 * The record of table mmogame_aa_states.
	 *
	 * @var ?stdClass $rstate:
	 */
	protected ?stdClass $rstate;

	/**
	 * The algorithm for question selection.
	 *
	 * @var MmoGame_Selection $selection
	 */
	protected MmoGame_Selection $selection;

	/**
	 * Create a game instance.
	 *
	 * @param MmoGame_Database $db  : The database.
	 * @param stdClass         $rgame       : A record from table mmogame.
	 * @throws MmoGame_Invalid_Parameter_Exception     : Exception to developer.
	 */
	public function __construct( MmoGame_Database $db, stdClass $rgame ) {
		$this->db = $db;

		// Starting a period is an explicit administrative action; do not
		// silently recycle period 1 when a legacy game has numgame=0.
		if ( (int) $rgame->numgame <= 0 ) {
			throw new MmoGame_Invalid_Parameter_Exception( 'Create a new game session before playing.' );
		}

		$this->rgame = $rgame;

		$this->rstate = $this->db->get_record_select(
			'mmogame_aa_states',
			'mmogameid=? AND numgame=?',
			array( $this->rgame->id, $this->rgame->numgame )
		);
		if ( null === $this->rstate ) {
			$id           = $this->db->insert_record(
				'mmogame_aa_states',
				array(
					'mmogameid' => $this->rgame->id,
					'numgame'   => $this->rgame->numgame,
					'state'     => 0,
					'statetime' => 0,
					'hashcompute' => '',
					'countqueries' => 0,
				)
			);
			if ( null === $id ) {
				throw new MmoGame_Invalid_Parameter_Exception( 'Unable to initialize the game state.' );
			}
			$this->rstate = $this->db->get_record_select( 'mmogame_aa_states', 'id=?', array( $id ) );
		}

		$qbank = $rgame->qbank;
		if ( '' !== $qbank ) {
			$qbank_classes = array( 'WordPress' => 'MmoGame_Qbank_WordPress' );
			$qbank_lower   = strtolower( $qbank );
			$classname     = null;

			foreach ( $qbank_classes as $key => $class ) {
				if ( strtolower( $key ) === $qbank_lower ) {
					$classname = $class;
					break;
				}
			}

			if ( null === $classname ) {
				throw new MmoGame_Invalid_Parameter_Exception( 'Invalid question bank class.' );
			}

			if ( ! class_exists( $classname ) || ! is_subclass_of( $classname, 'MmoGame_Qbank' ) ) {
				throw new MmoGame_Invalid_Parameter_Exception( 'Invalid question bank class.' );
			}
			$this->qbank = new $classname( $this );
		}

		$this->set_selection( $rgame->selection );
	}

	/**
	 * Creates a sessionkey or attemptkey with length = 32.
	 */
	public static function createkey(): string {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * Sets the variable code.
	 *
	 * @param string $errorcode     : The errorcode.
	 */
	public function set_errorcode( string $errorcode ): void {
		$this->error = $errorcode;
	}

	/**
	 * Returns the variable timelimit.
	 *
	 * @return int
	 */
	public function get_timelimit(): int {
		return $this->timelimit;
	}

	/**
	 * Return the variable db.
	 *
	 * @return MmoGame_Database
	 */
	public function get_db(): MmoGame_Database {
		return $this->db;
	}

	/**
	 * Return the variable rgame.
	 *
	 * @return stdClass
	 */
	public function get_rgame(): stdClass {
		return $this->rgame;
	}

	/**
	 * Return the variable rstate.
	 *
	 * @return stdClass
	 */
	public function get_rstate(): stdClass {
		return $this->rstate;
	}

	/**
	 * Return the variable rgame->id.
	 *
	 * @return int
	 */
	public function get_id(): int {
		return $this->rgame->id;
	}

	/**
	 * Return the variable rgame->numgame.
	 *
	 * @return int
	 */
	public function get_numgame(): int {
		return $this->rgame->numgame;
	}

	/**
	 * Return the variable rstate->state.
	 *
	 * @return int
	 */
	public function get_state(): int {
		return false !== $this->rstate ? $this->rstate->state : 0;
	}

	/**
	 * Return the variable rstate->statetime. Tells in how many seconds state will go to next state.
	 *
	 * @return float
	 */
	public function get_statetime(): float {
		if ( false === $this->rstate ) {
			return 0;
		}
		$statetime = $this->rstate->statetime;
		if ( 0 === $statetime ) {
			return 0;
		}

		$time = microtime( true );
		return ( $time > $statetime ? $time - $statetime : 0 );
	}

	/**
	 * Return the variable qbank.
	 *
	 * @return MmoGame_Qbank
	 */
	public function get_qbank(): MmoGame_Qbank {
		return $this->qbank;
	}

	/**
	 * Return the variable auserid.
	 */
	public function get_auserid(): ?int {
		return $this->auserid;
	}

	/**
	 * Returns the member variable $auser.
	 *
	 * @return stdClass
	 */
	public function get_auser(): stdClass {
		if ( null === $this->auser ) {
			return $this->auser;
		}

		return $this->db->get_record_select( 'mmogame_aa_users', 'id=?', array( $this->auserid ) );
	}

	/**
	 * Returns the attempts table name.
	 *
	 * Base implementation returns an empty string and is overridden by game types.
	 */
	public static function get_table_attempts(): string {
		return '';
	}

	/**
	 * Return corresponding auserid from guid (login without a password).
	 *
	 * @param MmoGame_Database $db  : The database.
	 * @param int              $mmogameid        : The mmogameid.
	 * @param string           $guid          : The guid.
	 * @param bool             $create          : True if have to create on missing.
	 * @param int              $split            : The split.
	 * @return ?stdClass
	 */
	public static function get_auser_from_guid(
		MmoGame_Database $db,
		int $mmogameid,
		string $guid,
		bool $create,
		int $split
	): ?stdClass {
		$rec = $db->get_record_select( 'mmogame_aa_users_guid', 'guid=?', array( $guid ) );
		if ( null === $rec ) {
			if ( ! $create ) {
				return null;
			}
			$userid = $db->insert_record(
				'mmogame_aa_users_guid',
				array(
					'guid'      => $guid,
					'lastlogin' => time(),
				)
			);
		} else {
			$userid = $rec->id;
		}
		return self::get_auser_from_db( $db, $mmogameid, 'guid', $userid, $create, $split );
	}

	/**
	 * Return corresponding auserid from a users in the table mmogame_aa_users_code.
	 *
	 * @param MmoGame_Database $db  : The database.
	 * @param int              $mmogameid        : The mmogameid.
	 * @param string           $code          : The code.
	 * @param int              $split            : The split.
	 * @return ?stdClass
	 */
	public static function get_auser_from_usercode( MmoGame_Database $db, int $mmogameid, string $code, int $split ): ?stdClass {
		$rec = $db->get_record_select( 'mmogame_aa_users_code', 'code=?', array( $code ) );
		if ( false === $rec ) {
			return null;
		}

		return self::get_auser_from_db( $db, $mmogameid, 'usercode', $rec->id, true, $split );
	}

	/**
	 * Return the corresponding auserid from a user.
	 *
	 * @param MmoGame_Database $db  : The database.
	 * @param int              $mmogameid        : The mmogameid.
	 * @param string           $kind          : The kind of user, for example guid.
	 * @param int              $userid           : The userid.
	 * @param bool             $create          : True if have to create on missing.
	 * @param int              $split            : The split.
	 * @return ?stdClass
	 */
	public static function get_auser_from_db(
		MmoGame_Database $db,
		int $mmogameid,
		string $kind,
		int $userid,
		bool $create,
		int $split
	): ?stdClass {
		$rec = $db->get_record_select(
			'mmogame_aa_users',
			'mmogameid = ? AND kind = ? AND instanceid=? AND splitnum=?',
			array( $mmogameid, $kind, $userid, $split )
		);
		if ( null !== $rec ) {
			if ( $create && ( (int) $rec->sessionexpires < time() || ! preg_match( '/^[a-f0-9]{64}$/D', $rec->sessionkey ) ) ) {
				$rec->sessionkey = self::createkey();
				$rec->sessionexpires = time() + 86400;
				$db->update_record( 'mmogame_aa_users', array(
					'id' => $rec->id, 'sessionkey' => $rec->sessionkey, 'sessionexpires' => $rec->sessionexpires,
				) );
			}
			return $rec;
		}
		if ( ! $create ) {
			return null;
		}
		$id = $db->insert_record(
			'mmogame_aa_users',
			array(
				'kind'           => $kind,
				'mmogameid'      => $mmogameid,
				'instanceid'     => $userid,
				'splitnum'       => $split,
				'lastlogin'      => time(),
				'sessionkey'     => self::createkey(),
				'sessionexpires' => time() + 86400,
			)
		);

		return $db->get_record_select( 'mmogame_aa_users', 'id=?', array( $id ) );
	}

	/**
	 * Return the corresponding user record from database.
	 *
	 * @param MmoGame_Database $db      : The database.
	 * @param string           $sessionkey        : The sessionkey.
	 * @return ?stdClass
	 */
	public static function get_auser_from_sessionkey( MmoGame_Database $db, string $sessionkey ): ?stdClass {
		$rec = $db->get_record_select( 'mmogame_aa_users', 'sessionkey=?', array( $sessionkey ) );
		if ( null === $rec ) {
			return null;
		}
		if ( $rec->sessionexpires < time() ) {
			return null;
		}

		return $rec;
	}

	/**
	 * Return corresponding auserid from input parameters.
	 *
	 * @param MmoGame_Database $db  : The database.
	 * @param int              $mmogameid        : The mmogameid.
	 * @param string           $kinduser      : The kinduser e.g. guid.
	 * @param string           $user          : The user (depends on kinduser).
	 * @param bool             $create          : True if have to create on missing.
	 * @param int              $split            : The split.
	 * @return ?stdClass            : The rec of table mmogame_aa_users.
	 */
	public static function get_auser_from_kinduser(
		MmoGame_Database $db,
		int $mmogameid,
		string $kinduser,
		string $user,
		bool $create,
		int $split
	): ?stdClass {
		if ( 'usercode' === $kinduser ) {
			return self::get_auser_from_usercode( $db, $mmogameid, $user, $split );
		} elseif ( 'guid' === $kinduser ) {
			return self::get_auser_from_guid( $db, $mmogameid, $user, $create, $split );
		} else {
			return self::get_auser_from_db( $db, $mmogameid, $kinduser, $user, $create, $split );
		}
	}

	/**
	 * Returns an array for auserids.
	 *
	 * @param string $kinduser      : The kinduser e.g. guid.
	 * @param string $user          : The user (depends on kinduser).
	 * @return ?array
	 */
	public function get_ausers_split( string $kinduser, string $user ): ?array {
		if ( 'guid' === $kinduser ) {
			$rec = $this->db->get_record_select( 'mmogame_aa_users_guid', 'guid=?', array( $user ) );
			if ( null === $rec ) {
				return null;
			}
			$instanceid = $rec->id;
		} else {
			$instanceid = intval( $user );
		}

		if ( 0 === $instanceid ) {
			return null;
		}

		$recs = $this->db->get_records_select( 'mmogame_aa_users', 'mmogameid=? AND kind=? AND instanceid=?', array( $this->get_id(), $kinduser, $instanceid ) );
		$ret  = array();
		foreach ( $recs as $rec ) {
			$ret[] = $rec->id;
		}

		return $ret;
	}

	/**
	 * Marks user as logged in.
	 *
	 * @param stdClass $auser   : The auser.
	 */
	public function login_user( stdClass $auser ): void {
		$this->db->update_record(
			'mmogame_aa_users',
			array(
				'id'             => $auser->id,
				'lastlogin'      => time(),
				'sessionexpires' => time() + 86400,
			),
		);

		$this->auser   = $auser;
		$this->auserid = $auser->id;
	}

	/**
	 * Returns a mmogame
	 *
	 * @param MmoGame_Database $db      : The database.
	 * @param int              $id                   : The id.
	 * @return ?mmogame
	 * @throws MmoGame_Invalid_Parameter_Exception         : Class doesn't exists.
	 */
	public static function create( MmoGame_Database $db, int $id ): ?mmogame {
		$id = absint( $id );

		if ( $id <= 0 ) {
			return null;
		}

		$rgame = $db->get_record_select(
			'mmogame',
			'id = ?',
			array( $id )
		);

		if ( null === $rgame || (int) $rgame->numgame <= 0 ) {
			return null;
		}

		$type = isset( $rgame->type ) ? sanitize_key( (string) $rgame->type ) : '';
		$mode = isset( $rgame->mode ) ? sanitize_key( (string) $rgame->mode ) : '';

		if ( '' === $type || '' === $mode ) {
			throw new MmoGame_Invalid_Parameter_Exception(
				esc_html__( 'Invalid game type or mode.', 'octopus-learning-games' )
			);
		}

		$classname = sprintf(
			'MmoGame_%1$s_%2$s',
			ucfirst( $type ),
			ucfirst( $mode )
		);

		if ( ! class_exists( $classname ) ) {
			throw new MmoGame_Invalid_Parameter_Exception(
				sprintf(
					/* translators: 1: PHP class name, 2: game type. */
					esc_html__( 'Class %1$s does not exist for game type: %2$s.', 'octopus-learning-games' ),
					esc_html( $classname ),
					esc_html( $type )
				)
			);
		}

		if ( ! is_subclass_of( $classname, self::class ) ) {
			throw new MmoGame_Invalid_Parameter_Exception(
				esc_html__( 'Invalid game class.', 'octopus-learning-games' )
			);
		}

		return new $classname( $db, $rgame );
	}

	/**
	 * Returns the next numattempt of the current game.
	 *
	 * @param string $table     : The table.
	 * @param int    $auserid      : The auserid.
	 * @return int
	 */
	public function compute_next_numattempt( string $table, int $auserid ): int {
		$rec = $this->db->get_record_select(
			$table,
			'mmogameid=? AND numgame=? AND auserid=?',
			array( $this->rgame->id, $this->rgame->numgame, $auserid ),
			'MAX(numattempt) as maxnum'
		);
		return $rec->maxnum + 1;
	}

	/**
	 * Returns the default avatar for user auserid
	 *
	 * @return int
	 */
	protected function get_avatar_default(): int {
		// Compute default avatar.
		$db = $this->db;

		// Ones that are not used in this numgame.
		$sql  = 'SELECT a.id, a.numused
            FROM {mmogame_aa_avatars} a
            LEFT JOIN {mmogame_aa_grades} g ON g.avatarid=a.id AND g.mmogameid=? AND g.numgame=?
            WHERE g.id IS NULL
            ORDER BY a.numused,a.randomkey';
		$recs = $db->get_records_sql( $sql, array( $this->rgame->id, $this->rgame->numgame ), 0, 1 );
		if ( count( $recs ) === 0 ) {
			// All avatars are used in this numgame (players > avatars).
			$recs = $db->get_records_select( 'mmogame_aa_avatars', '', null, 'numused, randomkey', '*', 0, 1 );
			if ( 0 === count( $recs ) ) {
				return 0;
			}
		}
		$rec = reset( $recs );
		$db->update_record(
			'mmogame_aa_avatars',
			array(
				'id'        => $rec->id,
				'numused'   => $rec->numused + 1,
				'randomkey' => wp_rand(),
			)
		);

		return $rec->id;
	}

	/**
	 * Retrieves avatar and color palette information for the selection UI.
	 *
	 * @param int  $auserid              : The auserid.
	 * @param bool $computepalette      : True if have to compute palettes.
	 * @param bool $create              : True if have to create on missing.
	 * @return stdClass|null            : Avatar and color palette data.
	 */
	public function get_avatar_info( int $auserid, bool $computepalette = true, bool $create = false ): ?stdClass {
		for ( $step = 1; $step <= 2; $step++ ) {
			$sql = 'SELECT g.*, a.directory, a.filename, a.id as aid';
			if ( $computepalette ) {
				$sql .= ', c.color1, c.color2, c.color3, c.color4, c.color5';
			}
			$sql .= ' FROM {mmogame_aa_grades} g
                    LEFT JOIN {mmogame_aa_avatars} a ON g.avatarid=a.id';
			if ( $computepalette ) {
				$sql .= ' LEFT JOIN {mmogame_aa_colorpalettes} c ON c.id=g.colorpaletteid ';
			}
			$sql   .= ' WHERE g.mmogameid=? AND g.numgame=? AND g.auserid=?';
			$rgrade = $this->db->get_record_sql( $sql, array( $this->rgame->id, $this->rgame->numgame, $auserid ) );

			if ( null === $rgrade ) {
				if ( false === $create ) {
					return null;
				}
				$this->get_rgrade( $auserid, true );
				continue;
			}
			$rgrade->avatar = $rgrade->directory . '/' . $rgrade->filename;
			if ( $computepalette ) {
				$rgrade->colors = array( $rgrade->color1, $rgrade->color2, $rgrade->color3, $rgrade->color4, $rgrade->color5 );
			}

			return $rgrade;
		}

		return null;
	}

	/**
	 * Retrieves the ranking data for a game session.
	 *
	 * @param mixed  $value      : The value.
	 * @param string $field     : The field.
	 * @return int              : Ranking rows.
	 */
	public function get_rank( $value, string $field ): int {
		return $this->db->count_records_select(
			'mmogame_aa_grades',
			"mmogameid=? AND numgame=? AND $field > ?",
			array( $this->rgame->id, $this->rgame->numgame, $value )
		) + 1;
	}


	/**
	 * Retrieves the available avatar records.
	 *
	 * @param int|null $auserid     : The auserid.
	 * @return array<int, object>   : Avatar rows.
	 */
	public function get_avatars( ?int $auserid ): array {
		$where  = '';
		$params = array();
		if ( null !== $auserid ) {
			$where  = 'id NOT IN (SELECT avatarid
                FROM {mmogame_aa_grades} WHERE mmogameid=? AND numgame=? AND auserid<>?)';
			$params = array( $this->rgame->id, $this->rgame->numgame, $auserid );
		}
		$grades = $this->db->get_records_select( 'mmogame_aa_avatars', $where, $params );
		$ret    = array();
		foreach ( $grades as $grade ) {
			$ret[ $grade->id ] = $grade->directory . '/' . $grade->filename;
		}

		return $ret;
	}

	/**
	 * Returns the available color palettes for the user auserid.
	 *
	 * @return array with id in key and 5 colors at value
	 */
	public function get_palettes(): array {
		$recs = $this->db->get_records_select( 'mmogame_aa_colorpalettes', '', null, 'hue' );
		$ret  = array();
		foreach ( $recs as $rec ) {
			$ret[ $rec->id ] = array( $rec->colorsort1, $rec->colorsort2, $rec->colorsort3, $rec->colorsort4, $rec->colorsort5 );
		}

		return $ret;
	}

	/**
	 * Update state in database.
	 *
	 * @param int $state    : The state.
	 */
	public function update_state( int $state ): void {
		$this->rstate->state = $state;
		$this->db->update_record(
			'mmogame_aa_states',
			array(
				'id'    => $this->rstate->id,
				'state' => $state,
			)
		);
	}

	/**
	 * Deletes info for a given MmoGame and auser
	 *
	 * @param MmoGame_Database $db      : The database.
	 * @param stdClass         $rgame           : The of table mmogame.
	 * @param ?int             $auserid             : The auserid.
	 */
	public static function delete_auser( MmoGame_Database $db, stdClass $rgame, ?int $auserid ): void {
        if ('quiz' === $rgame->type && in_array($rgame->mode, \OLG\Collaboration\Engine::MODES,true)) {
            throw new LogicException('Experimental shared classroom data cannot be erased through individual legacy operations.');
        }
        if ( 'anagram' === $rgame->type && mmogame_anagram_shared_schema_ready() ) {
            ( new MmoGame_Anagram_Shared_Store() )->erase( (int) $rgame->id, $auserid );
        }
        if ( 'wordsearch' === $rgame->type && mmogame_wordsearch_schema_ready() ) {
            ( new MmoGame_WordSearch_Store() )->erase( (int) $rgame->id, $auserid );
        }
        if ( 'syllable' === $rgame->type && mmogame_syllable_schema_ready() ) {
            ( new MmoGame_Syllable_Store() )->erase( (int) $rgame->id, $auserid );
        }
        if ( 'snakes' === $rgame->type && mmogame_snakes_schema_ready() ) {
            ( new MmoGame_Snakes_Store() )->erase( (int) $rgame->id, $auserid );
        }
        if ( 'pwn' === $rgame->type && mmogame_pwn_schema_ready() ) {
            ( new MmoGame_Pwn_Store() )->erase( (int) $rgame->id, $auserid );
        }
		if ( 'crossword' === $rgame->type && mmogame_crossword_schema_ready() ) {
			( new MmoGame_Crossword_Store() )->erase( (int) $rgame->id, $auserid );
		}

		$select = 'mmogameid=?';
		$params = array( $rgame->id );

		if ( null !== $auserid ) {
			$select  .= ' AND auserid=?';
			$params[] = $auserid;
		}

		$db->delete_records_select( 'mmogame_aa_grades', $select, $params );
		$db->delete_records_select( 'mmogame_aa_stats', $select, $params );

		if ( 'hangman' === $rgame->type && mmogame_hangman_schema_ready() ) {
			$db->delete_records_select( 'mmogame_hangman_attempts', $select, $params );
			if ( mmogame_hangman_modes_ready() ) {
				( new MmoGame_Hangman_Store() )->erase_series( (int) $rgame->id, $auserid );
			}
		}

		if ( 'anagram' === $rgame->type && mmogame_anagram_schema_ready() ) {
			$db->delete_records_select( 'mmogame_anagram_attempts', $select, $params );
			( new MmoGame_Anagram_Store() )->erase_rounds( (int) $rgame->id, $auserid );
		}

		$select = 'mmogameid=?';
		$params = array( $rgame->id );

		if ( null !== $auserid ) {
			$select  .= ' AND (auserid1=? OR auserid2=?)';
			$params[] = $auserid;
			$params[] = $auserid;
		}

		$db->delete_records_select( 'mmogame_am_aduel_pairs', $select, $params );

		// WordPress uses global game classes, not the Moodle component namespace.
		if ( 'quiz' === $rgame->type ) {
			MmoGame_Quiz::delete_auser( $db, $rgame, $auserid );
		}

        if ( function_exists('mmogame_learning_events_schema_ready') && mmogame_learning_events_schema_ready() ) {
            ( new MmoGame_Wordgame_Store() )->erase_learning_history((int)$rgame->id,$auserid);
        } elseif ( null !== $auserid ) {
            $db->delete_records_select( 'mmogame_aa_users', 'mmogameid=? AND id=?', array( $rgame->id,$auserid ) );
        }
	}

	/**
	 * Starts one or more gameplay sessions for the requested Octopus Learning Games instance.
	 *
	 * @param int    $countsplit       : Count of splits.
	 * @param int    $countpalettes    : Count of color palettes.
	 * @param int    $countavatars     : Count of avatars.
	 * @param array  $sessionkeys    : The session keys.
	 * @param array  $retpalettes    : The palettes returned.
	 * @param array  $retavatars     : The avatars returned.
	 * @param int    $maxavatars       : The maxavatars returned.
	 * @param string $kinduser      : The kinduser e.g. guid.
	 * @param string $user          : The user (depends on kinduser).
	 * @return void
	 */
	public function start_sessions(
		int $countsplit,
		int $countpalettes,
		int $countavatars,
		array &$sessionkeys,
		array &$retpalettes,
		array &$retavatars,
		int &$maxavatars,
		string $kinduser,
		string $user
	): void {
		$db = $this->db;

		// Reads info from database.
		$recs     = $db->get_records_select( 'mmogame_aa_colorpalettes', '' );
		$palettes = array();
		foreach ( $recs as $rec ) {
			$palettes[ $rec->id ] = array( $rec->colorsort1, $rec->colorsort2, $rec->colorsort3, $rec->colorsort4, $rec->colorsort5 );
		}

		$retpalettes = array();
		$random = array_keys( $palettes );
		shuffle( $random );
		$random = array_slice( $random, 0, max( 0, $countpalettes ) );
		foreach ( $random as $r ) {
			$retpalettes[ $r ] = $palettes[ $r ];
		}

		$avatars = array();
		$recs    = $db->get_records_select( 'mmogame_aa_avatars', '' );
		foreach ( $recs as $rec ) {
			$avatars[ $rec->id ] = $rec->directory . '/' . $rec->filename;
		}

		$currentids   = array();
		$currentfiles = array();
		for ( $i = 0; $i < $countsplit; ++$i ) {
			$rec = self::get_auser_from_kinduser( $this->db, $this->get_id(), $kinduser, $user, true, $i );
			if ( null !== $rec ) {
				$sessionkeys[ $i ] = $rec->sessionkey;
				$info              = $this->get_avatar_info( $rec->id, false, true );
				$avatarid          = (int) ( $info->avatarid ?? 0 );
				if ( array_key_exists( $avatarid, $avatars ) ) {
					$currentids[ $i ]   = $avatarid;
					$currentfiles[ $i ] = $avatars[ $avatarid ];
					unset( $avatars[ $avatarid ] );
				}
				$this->login_user( $rec );
			}
		}
		$maxavatars = count( $avatars );
		$retavatars = array();
		$avatars2   = array();
		for ( $i = 0; $i < $countsplit; ++$i ) {
			if ( array_key_exists( $i, $currentids ) ) {
				$set = array( $currentids[ $i ] => $currentfiles[ $i ] );
			} else {
				$set = array();
			}

			$maxcount = min( $maxavatars, $countavatars );
			$count    = count( $set );
			while ( $count < $maxcount ) {
				$n = min( $maxcount - count( $set ), count( $avatars ) );
				if ( 0 === $n ) {
					break;
				}
				$keys = array_rand( $avatars, $n );
				if ( 1 === $n ) {
					$keys = array( $keys );
				}
				shuffle( $keys );

				$temp = array();
				foreach ( $keys as $key ) {
					$temp[]           = $key;
					$value            = $avatars[ $key ];
					$avatars2[ $key ] = $value;
					$set[ $key ]      = $value;
				}
				foreach ( $temp as $key ) {
					unset( $avatars[ $key ] );
				}

				if ( 0 === count( $avatars ) ) {
					$avatars  = $avatars2;
					$avatars2 = array();
				}
			}
			$retavatars[] = $set;
		}
	}

	/**
	 * Return the variable rgame->type.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return $this->rgame->type;
	}


	/**
	 * Return the variable rgame->mode.
	 *
	 * @return string
	 */
	public function get_mode(): string {
		return $this->rgame->mode;
	}

	/**
	 * Appends one value to a JSON-encoded array field.
	 *
	 * @param array         $ret                : The returing array.
	 * @param stdClass|null $attempt    : Row of table attempt e.g. mmogame_quiz_attempts.
	 * @param string        $subcommand        : The subcommand e.g. tool1.
	 * @return stdClass|null            : Updated JSON array string.
	 */
	abstract public function append_json( array &$ret, ?stdClass $attempt, string $subcommand = '' ): ?stdClass;

	/**
	 * Assigns the selection queries algorithm
	 *
	 * @param ?string $selection    : The selection.
	 * @return void
	 * @throws MmoGame_Invalid_Parameter_Exception     : Class doesn't exists.
	 */
	private function set_selection( ?string $selection ) {
		$classname = 'MmoGame_Selection_' . ( 'irt' === $selection ? 'irt' : 'heuristic' );

		if ( ! class_exists( $classname ) ) {
			throw new MmoGame_Invalid_Parameter_Exception( esc_html__( 'Class selection does not exist', 'octopus-learning-games' ) );
		}
		$this->selection = new $classname( $this );
	}

	/**
	 * Return mmogame_aa_grades record
	 *
	 * @param int  $auserid      : The auserid.
	 * @param bool $create      : True if have to create on missing.
	 * @return ?stdClass
	 */
	public function get_rgrade( int $auserid, bool $create = false ): ?stdClass {
		if ( isset( $this->rgrade->auserid ) && $this->rgrade->auserid === $auserid ) {
			return $this->rgrade;
		}

		$db = $this->db;

		$this->rgrade = $db->get_record_select(
			'mmogame_aa_grades',
			'mmogameid=? AND numgame=? AND auserid=?',
			array( $this->rgame->id, $this->rgame->numgame, $auserid )
		);
		if ( null !== $this->rgrade ) {
			return $this->rgrade;
		}

		if ( ! $create ) {
			return null;
		}

		$grades = $db->get_records_select(
			'mmogame_aa_grades',
			'mmogameid=? AND auserid=? AND numgame < ?',
			array( $this->rgame->id, $auserid, $this->rgame->numgame ),
			'numgame DESC',
			'*',
			1
		);
		$a      = array(
			'mmogameid'    => $this->rgame->id,
			'numgame'      => $this->rgame->numgame,
			'auserid'      => $auserid,
			'timemodified' => time(),
			'grade'        => 0,
		);
		if ( count( $grades ) > 0 ) {
			$rgrade              = reset( $grades );
			$a['avatarid']       = $rgrade->avatarid;
			$a['usercode']       = $rgrade->usercode;
			$a['nickname']       = $rgrade->nickname;
			$a['colorpaletteid'] = $rgrade->colorpaletteid;
		} else {
			$a['avatarid']       = $this->get_avatar_default();
			$recs                = $db->get_records_select( 'mmogame_aa_colorpalettes', '', array(), 'id', 'id', 1 );
			$a['colorpaletteid'] = reset( $recs )->id;

			$user = $db->get_record_select( 'mmogame_aa_users', 'id=?', array( $auserid ) );
			if ( null !== $user ) {
				if ( 'usercode' === $user->kind ) {
					$rec = $db->get_record_select( 'mmogame_aa_users_code', 'id=?', array( $user->instanceid ) );
					if ( false !== $rec && 0 !== $rec->code ) {
						$a['usercode'] = $rec->code;
					}
				}
			}
		}
		$id = $db->insert_record( 'mmogame_aa_grades', $a );

		$this->rgrade = $db->get_record_select( 'mmogame_aa_grades', 'id=?', array( $id ) );

		return $this->rgrade;
	}

	/**
	 * Returns selection queries algorithm.
	 *
	 * @return MmoGame_Selection
	 */
	public function get_selection(): MmoGame_Selection {
		return $this->selection;
	}
}
