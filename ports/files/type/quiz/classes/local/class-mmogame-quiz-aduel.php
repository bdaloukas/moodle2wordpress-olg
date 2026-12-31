<?php
/**
 * Duel quiz game type implementation for Octopus Learning Games.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Handles duel quiz attempts, answer submission and tool visibility.
 */
class MmoGame_Quiz_Aduel extends MmoGame_Quiz_Alone {
	/**
	 * Number of queries that contain one group of queries.
	 *
	 * @var int $numqueries
	 */
	protected int $numqueries = 4;
	/**
	 * ADuel object or false if no object yet.
	 *
	 * @var ?stdClass $aduel
	 */
	protected ?stdClass $aduel = null;

	/**
	 * Maximum number of questions that a user can play without an opponent.
	 *
	 * @var int $maxalone
	 */
	protected int $maxalone = 200;

	public const TOOL_5050   = 'tool1';
	public const TOOL_SKIP   = 'tool2';
	public const TOOL_WIZARD = 'tool3';
	/**
	 * Constructor.
	 *
	 * @param MmoGame_Database $db  : The database.
	 * @param stdClass         $rgame       : A record from table mmogame.
	 * @throws MmoGame_Invalid_Parameter_Exception     : Exception to developer (missing classname).
	 */
	public function __construct( MmoGame_Database $db, stdClass $rgame ) {
		$rgame->usemultichoice = true;

		parent::__construct( $db, $rgame );

		$this->timelimit = 300;
	}

	/**
	 * Loads the aduel record from table mmogame_am_aduel_pairs.
	 *
	 * @param stdClass $attempt     : The attempt row.
	 */
	public function set_attempt( stdClass $attempt ): void {
		$this->aduel = $this->db->get_record_select( 'mmogame_am_aduel_pairs', 'id=?', array( $attempt->numteam ) );
	}

	/**
	 * Tries to find an attempt of open games, otherwise creates a new attempt.
	 *
	 * @return ?stdClass            : A  new attempt of false if no attempt)
	 * @throws MmoGame_Invalid_Parameter_Exception     : Exception to developer (class doesn't exists).
	 */
	public function get_attempt(): ?stdClass {
		if ( MMOGAME_QUIZ_STATE_PLAY !== (int) $this->rstate->state ) {
			return null;
		}
		$newplayer1 = false;
		$newplayer2 = false;

		$this->aduel = MmoGame_Mode_Aduel::get_aduel( $this, $this->maxalone, $newplayer1, $newplayer2, true );
		if ( null === $this->aduel ) {
			$this->set_errorcode( 'no_rivals' );
			return null;
		}
		if ( ! $newplayer1 && ! $newplayer2 ) {
			$rec = MmoGame_Mode_Aduel::get_attempt( $this, $this->aduel );
			if ( null !== $rec ) {
				if ( 0 === $rec->timestart ) {
					$rec->timestart = time();
					$this->db->update_record(
						'mmogame_quiz_attempts',
						array(
							'id'        => $rec->id,
							'timestart' => $rec->timestart,
						)
					);
				}
				return $rec;
			} else {
				// Have to close this.
				$this->db->update_record(
					'mmogame_am_aduel_pairs',
					array(
						'id'        => $this->aduel->id,
						'isclosed1' => 1,
						'isclosed2' => 1,
						'timeclose' => time(),
					)
				);
				return $this->get_attempt_new1();
			}
		}
		if ( $newplayer1 ) {
			return $this->get_attempt_new1();
		} else {
			return $this->get_attempt_new2();
		}
	}

	/**
	 * Creates a new attempt for the first player. Also select which question will be contained in the attempt.
	 *
	 * @return ?stdClass        : A new attempt of false if no attempt.
	 * @throws MmoGame_Invalid_Parameter_Exception : Exception to develeloper.
	 */
	protected function get_attempt_new1(): ?stdClass {
		$num = $this->compute_next_numattempt( 'mmogame_quiz_attempts', $this->get_auserid() );
		$a   = $this->qbank->get_attempt_new( $this->numqueries, $num );
		if ( null === $a ) {
			$this->set_errorcode( 'no_queries' );
			return null;
		}
		$queries = $a['queries'];
		unset( $a['queries'] );
		$ret           = 0;
		$numqueryround = 1;
		foreach ( $queries as $queryid ) {
			$a['numattempt']    = $num++;
			$a['numqueryround'] = $numqueryround++;
			$a['queryid']       = $queryid;
			$a['numteam']       = $this->aduel->id;
			$a['layout']        = $this->qbank->get_layout_queryid( $queryid );
			$a['attemptkey']    = $this->createkey();
			$id                 = $this->db->insert_record( $this->get_table_attempts(), $a );
			if ( 0 === $ret ) {
				$ret = $id;
			}
		}

		return $this->db->get_record_select( $this->get_table_attempts(), 'id=?', array( $ret ) );
	}


	/**
	 * Creates a new attempt for the second player.
	 *
	 * @return ?stdClass    : A new attempt of false if no attempt.
	 */
	protected function get_attempt_new2(): ?stdClass {
		$table = 'mmogame_quiz_attempts';

		$recs       = $this->db->get_records_select(
			$table,
			'mmogameid=? AND numgame=? AND numteam=? AND auserid=?',
			array( $this->rgame->id, $this->rgame->numgame, $this->aduel->id, $this->aduel->auserid1 ),
			'numattempt'
		);
		$ret        = 0;
		$numattempt = $this->compute_next_numattempt( 'mmogame_quiz_attempts', $this->aduel->auserid2 );
		foreach ( $recs as $rec ) {
			$a              = array(
				'mmogameid'     => $this->get_id(),
				'auserid'       => $this->aduel->auserid2,
				'queryid'       => $rec->queryid,
				'numgame'       => $rec->numgame,
				'timestart'     => 0,
				'numteam'       => $rec->numteam,
				'numattempt'    => $numattempt++,
				'numqueryround' => $rec->numqueryround,
				'layout'        => $rec->layout,
				'timeanswer'    => 0,
				'attemptkey'    => mmogame::createkey(),
			);
			$a['timeclose'] = 0 === $ret ? time() + $this->aduel->timelimit : 0;
			$id             = $this->db->insert_record( $table, $a );
			if ( 0 === $ret ) {
				// Returns the first id.
				$ret = $id;
			}
		}

		return $this->db->get_record_select( $table, 'id=?', array( $ret ) );
	}

	/**
	 * Saves information about the user's answer.
	 *
	 * @param stdClass $attempt     : The quiz attempt object.
	 * @param stdClass $query       : The query object related to the quiz.
	 * @param ?string  $useranswer   : The user's answer as a string.
	 * @param array    $ret            : Output array for additional information.
	 */
	public function set_answer(
		stdClass $attempt,
		stdClass $query,
		?string $useranswer,
		array &$ret
	): void {
		parent::set_answer( $attempt, $query, $useranswer, $ret );

		$ret['iscorrect'] = $attempt->iscorrect;
		if ( (int) $this->auserid === (int) $this->aduel->auserid1 ) {
			$recs = $this->db->get_records_select(
				'mmogame_quiz_attempts',
				'mmogameid=? AND numgame=? AND numteam=? AND timeanswer = 0 AND auserid=?',
				array( $attempt->mmogameid, $attempt->numgame, $this->aduel->id, $this->auserid ),
				'id'
			);
			$rec  = reset( $recs );
			if ( false === $rec ) {
				// We finished.
				$rankvalue1 = $this->get_rankvalue1( $this->auserid );
				$this->db->update_record(
					'mmogame_am_aduel_pairs',
					array(
						'id'         => $this->aduel->id,
						'isclosed1'  => 1,
						'rankvalue1' => $rankvalue1,
					)
				);
			}

			return;
		}

		// Auser2.

		// Adjust the attempt grade if negative.
		if ( $attempt->grade < 0 ) {
			$attempt->grade = 0;
		}
		$opposite = $this->db->get_record_select(
			'mmogame_quiz_attempts',
			'mmogameid=? AND numgame=? AND numteam=? AND numqueryround=? AND auserid = ?',
			array( $attempt->mmogameid, $attempt->numgame, $this->aduel->id, $attempt->numqueryround, $this->aduel->auserid1 )
		);
		if ( null !== $opposite ) {
			if ( 1 === (int) $attempt->iscorrect && 0 === (int) $opposite->iscorrect ) {
				// The challenger answered correctly and the first player did not.
				if ( $this->award_duel_bonus( $attempt ) > 0 ) {
					$ret['addgrade'] = '+' . $attempt->grade;
				}
			} elseif ( 0 === (int) $attempt->iscorrect && 1 === (int) $opposite->iscorrect ) {
				// Award the first player the same bonus retroactively.
				$this->award_duel_bonus( $opposite );
			}
		}

		$recs = $this->db->get_record_select(
			'mmogame_quiz_attempts',
			'mmogameid =? AND numgame=? AND numteam=? AND timeanswer = 0 AND auserid=?',
			array( $attempt->mmogameid, $attempt->numgame, $this->aduel->id, $this->aduel->auserid2 ),
			'id'
		);
		if ( null === $recs ) {
			// We finished.
			$this->db->update_record(
				'mmogame_am_aduel_pairs',
				array(
					'id'        => $this->aduel->id,
					'isclosed2' => 1,
				)
			);
		}
	}

	/**
	 * Double the winning answer's points without adding its base score twice.
	 * The answer submission is already guarded against replay by the REST layer.
	 *
	 * @param stdClass $winner The correct attempt (base score already awarded).
	 * @return int Additional points awarded, or zero when a tool was used.
	 */
	private function award_duel_bonus( stdClass $winner ): int {
		$bonus = (int) $winner->grade;
		// WordPress database records may contain numeric strings.
		if ( 0 !== (int) $winner->tools || $bonus <= 0 ) {
			return 0;
		}

		$winner->grade = 2 * $bonus;
		$this->db->update_record(
			'mmogame_quiz_attempts',
			array(
				'id'    => $winner->id,
				'grade' => $winner->grade,
			)
		);
		$this->qbank->update_grades( (int) $winner->auserid, $bonus, 0 );

		return $bonus;
	}

	/**
	 * Saves to array $ret information about the $attempt.
	 *
	 * @param array     $ret            : Returns info about the current attempt.
	 * @param ?stdClass $attempt    : Row of mmogame_quiz_attempts.
	 * @param string    $subcommand    : Subcommand e.g. tool1.
	 * @return ?stdClass
	 */
	public function append_json( array &$ret, ?stdClass $attempt, string $subcommand = '' ): ?stdClass {
		$query = parent::append_json( $ret, $attempt );

		$auserid = $this->get_auserid();

		if ( null === $this->aduel || null === $query ) {
			return null;
		}

		if ( self::TOOL_5050 === $subcommand ) {
			$this->update_tool( $attempt, MMOGAME_QUIZ_TOOL_5050 );
		} elseif ( self::TOOL_WIZARD === $subcommand ) {
			$this->update_tool( $attempt, MMOGAME_QUIZ_TOOL_WIZARD );
		}

		$ret['time']         = round( 1000 * microtime( true ) );
		$ret['timestart']    = null !== $attempt ? $attempt->timestart : 0;
		$ret['timeclose']    = null !== $attempt ? $attempt->timeclose : 0;
		$ret['aduelAttempt'] = null !== $attempt ? $attempt->numattempt : 0;

		if ( null === $this->aduel ) {
			return null;
		}

		$player             = intval( $this->aduel->auserid1 ) === $auserid ? 1 : 2;
		$ret['aduelPlayer'] = $player;

		if ( 2 === $player ) {
			$info                      = $this->get_avatar_info( $this->aduel->auserid1 );
			$ret['aduelGrade']         = $info->grade;
			$ret['aduelAvatar']        = $info->avatar;
			$ret['aduelNickname']      = $info->nickname;
			$ret['aduelRank']          = $this->get_rank( $info->grade, 'grade' );
			$ret['aduelCountMastered'] = $info->countmastered;
			$ret['aduelRankMastered']  = $this->get_rank( $info->countmastered, 'countmastered' );
			$ret['colors']             = implode( ',', $info->colors );     // Get the colors of opposite.
		}

		$ret[ self::TOOL_5050 ]   = $this->isvisibletool( MMOGAME_QUIZ_TOOL_5050, $attempt ) ? 1 : 0;
		$ret[ self::TOOL_SKIP ]   = $this->isvisibletool( MMOGAME_QUIZ_TOOL_SKIP, $attempt ) ? 1 : 0;
		$ret[ self::TOOL_WIZARD ] = $this->isvisibletool( MMOGAME_QUIZ_TOOL_WIZARD, $attempt ) ? 1 : 0;

		$attemptid = false !== $attempt ? $attempt->id : 0;
		$check1    = ( 1 === $player ) && ( $this->aduel->tools1 & MMOGAME_QUIZ_TOOL_5050 );
		$check2    = ( 2 === $player ) && ( $this->aduel->tools2 & MMOGAME_QUIZ_TOOL_5050 );
		$check1w   = ( 1 === $player ) && ( $this->aduel->tools1 & MMOGAME_QUIZ_TOOL_WIZARD );
		$check2w   = ( 2 === $player ) && ( $this->aduel->tools2 & MMOGAME_QUIZ_TOOL_WIZARD );
		if ( $check1 || $check2 ) {
			if ( self::TOOL_5050 === $subcommand ) {
				$this->append_json_5050( $ret, $query, $attemptid );
			}
		} elseif ( $check1w || $check2w ) {
			if ( self::TOOL_WIZARD === $subcommand ) {
				$this->append_json_wizard( $ret, $query );
			}
		}

		return null;
	}

	/**
	 * Saves to array $ret information about the $attempt (only when using tool1=50x50).
	 *
	 * @param array    $ret        : Returns info about the current attempt.
	 * @param stdClass $query   : The query.
	 * @param int      $attemptid    : The attemptid.
	 */
	protected function append_json_5050( array &$ret, stdClass $query, int $attemptid ): void {
		$correctid = $query->correctid;
		$ids       = array();
		foreach ( $query->answers as $answer ) {
			if ( $answer->id !== $correctid ) {
				$ids[] = $answer->id;
			}
		}

		$pos       = $attemptid % count( $ids );
		$answerid2 = $ids[ $pos ];

		$answers   = array();
		$answerids = array();
		$count     = count( $ret['answers'] );
		for ( $i = 0; $i < $count; $i++ ) {
			$id = $ret['answerids'][ $i ];
			if ( $id === $correctid || $id === $answerid2 ) {
				$answers[]   = $ret['answers'][ $i ];
				$answerids[] = $ret['answerids'][ $i ];
			}
		}

		$ret['answers']   = $answers;
		$ret['answerids'] = $answerids;
	}

	/**
	 * Adds wizard-tool data to the response array.
	 *
	 * @param array  $ret    : Returns info about the current attempt.
	 * @param object $query : The query objct.
	 */
	protected function append_json_wizard( array &$ret, object $query ): void {
		$correctid = $query->correctid;

		$count = count( $ret['answers'] );
		for ( $i = 0; $i < $count; $i++ ) {
			$id = $ret['answerids'][ $i ];
			if ( $id === $correctid ) {
				$ret['answers']   = array( $ret['answers'][ $i ] );
				$ret['answerids'] = array( $ret['answerids'][ $i ] );
				return;
			}
		}
	}

	/**
	 * Updates the database and array $ret about the correctness of user's answer
	 *
	 * @param array   $ret            : The ret array.
	 * @param ?string $attemptkey   : The attemptkey.
	 * @param ?string $answer       : The answer of user.
	 * @param string  $subcommand    : The subcommand e.g. tool1.
	 * @return ?stdClass            : Returns the attempt.
	 */
	public function set_answer_mode(
		array &$ret,
		?string $attemptkey,
		?string $answer,
		string $subcommand = ''
	): ?stdClass {
		$attempt = parent::set_answer_mode( $ret, $attemptkey, $answer, $subcommand );
		if ( null === $attempt ) {
			return null;
		}

		$aduel = $this->aduel;

		$player             = ( (int) $aduel->auserid1 === (int) $this->auserid ? 1 : 2 );
		$ret['aduelPlayer'] = $player;

		if ( self::TOOL_SKIP === $subcommand ) {
			$field = 'tool2numattempt' . $player;
			if ( 0 === $aduel->$field ) {
				$this->db->update_record(
					'mmogame_am_aduel_pairs',
					array(
						'id'   => $aduel->id,
						$field => $attempt->numattempt,
					)
				);
				$aduel->$field = $attempt->numattempt;
			}

			if ( 0 !== $aduel->$field && null !== $aduel->$field ) {
				$ret[ self::TOOL_SKIP ] = $aduel->$field;
			}
		}

		if ( (int) $aduel->auserid1 === (int) $this->auserid ) {
			return null;
		}

		$attempt1 = $this->db->get_record_select(
			'mmogame_quiz_attempts',
			'mmogameid=? AND auserid=? AND numteam=? AND numqueryround=?',
			array( $aduel->mmogameid, $aduel->auserid1, $aduel->id, $attempt->numqueryround )
		);

		if ( null !== $attempt1 ) {
			if ( (int) $aduel->auserid2 === (int) $this->auserid ) {
				$ret['aduelIscorrect']  = $attempt1->iscorrect;
				$ret['aduelUseranswer'] = $attempt1->useranswer;
			}

			$query          = $this->qbank->load( $attempt->queryid );
			$ret['correct'] = $query->concept;
		}
		if ( $aduel->isclosed2 ) {
			$ret['endofgame'] = 1;
		}
		$info                     = $this->get_avatar_info( $aduel->auserid1 );
		$ret['aduelGrade']        = $info->grade;
		$ret['aduelRank']         = $this->get_rank( $info->grade, 'grade' );
		$ret['aduelMastered']     = $info->countmastered;
		$ret['aduelMasteredRank'] = $this->get_rank( $info->countmastered, 'countmastered' );

		return $attempt;
	}

	/**
	 *  Check if a tool have to be visible or not
	 *
	 * @param int      $tool             : The tool.
	 * @param stdClass $attempt     : The attempt.
	 * @return bool
	 */
	private function isvisibletool( int $tool, stdClass $attempt ): bool {
		if ( MMOGAME_QUIZ_TOOL_WIZARD === $tool ) {
			return 0 === $attempt->id % 8;
		}

		if ( MMOGAME_QUIZ_TOOL_5050 === $tool ) {
			return 5 === $attempt->id % 8;
		}

		if ( MMOGAME_QUIZ_TOOL_SKIP === $tool ) {
			return 6 === $attempt->id % 8;
		}

		return false;
	}

	/**
	 * Return the value used for comparing users to find the nearest one
	 *
	 * @param int $auserid      : The auserid.
	 * @return ?float
	 */
	public function get_rankvalue1( int $auserid ): ?float {
		$rgrade = $this->get_rgrade( $auserid );

		$name = $this->get_selection()->get_field_rankvalue1();

		return null !== $rgrade ? $rgrade->$name : null;
	}

	/**
	 * Updates mmogame_am_aduel with tools used.
	 *
	 * @param stdClass|null $attempt    : The attmempt.
	 * @param int           $tool                 : The tool.
	 * @return void
	 */
	private function update_tool( ?stdClass $attempt, int $tool ) {
		$player = ( $this->auserid === $this->aduel->auserid2 ) ? 2 : 1;

		$name = 'tools' . ( 2 === $player ? 2 : 1 );
		if ( $this->aduel->$name & $tool ) {
			return;
		}

		// First user press tool.
		$this->aduel->$name |= $tool;
		$this->db->update_record(
			'mmogame_am_aduel_pairs',
			array(
				'id'  => $this->aduel->id,
				$name => $this->aduel->$name,
			)
		);
		$attempt->tools |= $tool;
		$this->db->update_record(
			'mmogame_quiz_attempts',
			array(
				'id'    => $attempt->id,
				'tools' => $attempt->tools,
			),
		);
	}
}
