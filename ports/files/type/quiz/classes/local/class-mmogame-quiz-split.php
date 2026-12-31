<?php
/**
 * Split quiz game type implementation for Octopus Learning Games.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Handles split-mode quiz attempts, answers, grading and query ranks.
 */
class MmoGame_Quiz_Split extends MmoGame {
	/**
	 * Number of queries that contain one group of queries.
	 *
	 * @var int $numqueries
	 */
	protected int $numqueries = 4;

	/**
	 * Maximum number of questions that a user can play without an opponent.
	 *
	 * @var int $maxalone
	 */
	protected int $maxalone = -1;

	/**
	 * Constructor.
	 *
	 * @param MmoGame_Database $db  : The database.
	 * @param stdClass         $rgame       : A record from table mmogame.
	 * @throws MmoGame_Invalid_Parameter_Exception     : Exception to developer (class doesn't exists).
	 */
	public function __construct( MmoGame_Database $db, stdClass $rgame ) {
		$rgame->usemultichoice = true;

		parent::__construct( $db, $rgame );

		$this->timelimit = 300;
	}

	/**
	 * Saves to array $ret information about the $attempt.
	 *
	 * @param array     $ret            : Returns info about the current attempt.
	 * @param ?stdClass $attempt    : The mmogame_quiz_attempts row.
	 * @param string    $subcommand    : Subcomamnd e.g. tool1.
	 * @return ?stdClass
	 */
	public function append_json( array &$ret, ?stdClass $attempt, string $subcommand = '' ): ?stdClass {
		return null;
	}

	/**
	 * Returns the attempts.
	 *
	 * @param array $ausers     : List of auserid.
	 * @return ?array           : Array of attempts, array of countmastered.
	 * @throws MmoGame_Invalid_Parameter_Exception : Exception to developer.
	 */
	public function get_attempts( array $ausers ): ?array {
		$ids = null;

		$ret           = array();
		$queryranks    = array();
		$countmastered = array();
		foreach ( $ausers as $auser ) {
			$this->login_user( $auser );
			$newplayer2 = false;
			$newplayer1 = false;

			$aduel = MmoGame_Mode_Aduel::get_aduel( $this, $this->maxalone, $newplayer1, $newplayer2, false );
			if ( null === $aduel ) {
				$this->set_errorcode( 'no_rivals' );
				return null;
			}

			$rgrade          = $this->get_rgrade( $auser->id );
			$countmastered[] = null !== $rgrade->countmastered ? $rgrade->countmastered : 0;

			if ( ! $newplayer1 ) {
				// Continue previous attempt.
				// Reads attempts from database.
				$recs = MmoGame_Mode_Aduel::get_attempts( $this, $aduel );
				if ( count( $recs ) > 0 ) {
					$ret[] = $recs;
					$this->compute_queryranks( $recs, $queryranks );
					continue;
				} else {
					// Have to repair.
					MmoGame_Mode_Aduel::close_user1( $this, $aduel->id, $rgrade );
					$newplayer1 = true;
				}
			}

			if ( null === $ids ) {
				// Get the ids of all the queries.
				$ids = $this->qbank->get_queries_ids();
				if ( null === $ids || 0 === count( $ids ) ) {
					return null;
				}
			}

			if ( $newplayer1 ) {
				$ret[] = $this->get_attempts_new1( $ids, $aduel );
			}
		}
		return array( $ret, $countmastered );
	}

	/**
	 * Deletes an attempt from database.
	 *
	 * @param int $attemptid    : The if of mmogame_quiz_attmepts.
	 */
	public function delete_attempt( int $attemptid ): void {
		$this->db->delete_records_select( 'mmogame_quiz_attempts', 'id=?', array( $attemptid ) );
	}

	/**
	 * Creates a new attempt for the first player. Also select which question will be contained in the attempt.
	 *
	 * @param array    $ids        // Array of id.
	 * @param stdClass $aduel   // The mmogame_am_duel reocrd.
	 * @return ?array (a new attempt of false if no attempt)
	 */
	protected function get_attempts_new1( array $ids, stdClass $aduel ): ?array {
		$numattempt = $this->compute_next_numattempt( 'mmogame_quiz_attempts', $aduel->auserid1 );

		$queries = $this->selection->get_queries( $ids, $this->numqueries, $numattempt );

		if ( 0 === count( $queries ) ) {
			return null;
		}
		$a   = array();
		$ids = array();
		foreach ( $queries as $queryid ) {
			$a['mmogameid']  = $this->rgame->id;
			$a['numgame']    = $this->rgame->numgame;
			$a['numteam']    = $aduel->id;
			$a['auserid']    = $this->auserid;
			$a['numattempt'] = $numattempt++;
			$a['queryid']    = $queryid;
			$a['timestart']  = count( $ids ) === 0 ? time() : 0;  // Only the first starts.
			$a['timeanswer'] = 0;
			$a['timeclose']  = 0;
			$a['attemptkey'] = mmogame::createkey();
			$ids[]           = $this->db->insert_record( 'mmogame_quiz_attempts', $a );
		}

		[$insql, $inparams] = $this->db->get_in_or_equal( $ids );
		$sql                = "SELECT * FROM {mmogame_quiz_attempts} WHERE id $insql ORDER BY id";
		return $this->db->get_records_sql( $sql, $inparams );
	}

	/**
	 * Returns question types that uses (multichoice).
	 *
	 * @return string[]
	 */
	public function get_qtypes(): array {
		return array( 'multichoice' );
	}

	/**
	 * Set answer mode.
	 *
	 * @param array   $ret            : The ret array.
	 * @param ?string $attemptkey   : Unique key in table mmogame_quiz_attempts.
	 * @param ?string $answer       : The answer of user.
	 * @param int     $timestart        : Time that started.
	 * @param int     $timeanswer       : Time that answered.
	 * @param ?int    $answerid        : The selected answer.
	 * @param ?string $subcommand   : The subcommand that is used instead tool1.
	 * @return ?stdClass
	 */
	public function set_answer_mode(
		array &$ret,
		?string $attemptkey,
		?string $answer,
		int $timestart,
		int $timeanswer,
		?int $answerid = null,
		?string $subcommand = ''
	): ?stdClass {

		// The session key is part of the lookup condition so answers can only be
		// saved for attempts owned by the current anonymous/user session.
		$attempt = $this->db->get_record_select(
			'mmogame_quiz_attempts',
			'mmogameid=? AND auserid=? AND attemptkey=?',
			array( $this->get_id(), $this->auserid, $attemptkey )
		);
		if ( null === $attempt ) {
			// Invalid or expired game session.
			return null;
		}

		if (
			(int) $attempt->auserid !== $this->get_auserid() || (int) $attempt->mmogameid !== $this->get_id()
			|| (int) $attempt->numgame !== $this->get_numgame()
		) {
			return null;
		}
		$aduel = $this->db->get_record_select( 'mmogame_am_aduel_pairs', 'id=?', array( $attempt->numteam ) );

		$query = $this->qbank->load( $attempt->queryid );
		if ( null === $query || null === $aduel || $timeanswer <= 0 || (int) $attempt->timeanswer > 0 ) {
			return null;
		}
		if ( isset( $subcommand ) && 'tool2' === $subcommand ) {
			$ret['tool2'] = 1;
		}

		$this->set_answer(
			$attempt,
			$query,
			$answer,
			$timestart,
			$timeanswer,
			$answerid,
			(int) $subcommand,
			$ret,
			$aduel
		);

		$ret['iscorrect'] = $attempt->iscorrect ? 1 : 0;

		return $attempt;
	}

	/**
	 * Processes the user's answer for a quiz question, with optional auto-grading and statistics updates.
	 *
	 * @param stdClass $attempt     : The record of table mmogame_quiz_attempts.
	 * @param stdClass $query       : The query.
	 * @param ?string  $useranswer   : The aswer of user.
	 * @param int      $timestart        : Time that started.
	 * @param int      $timeanswer       : Time that answered.
	 * @param ?int     $useranswerid    : The id of selected answer.
	 * @param int      $tools            : Tools that are used (Binary).
	 * @param array    $ret            : Will contain all information.
	 */
	public function set_answer_alone(
		stdClass $attempt,
		stdClass $query,
		?string $useranswer,
		int $timestart,
		int $timeanswer,
		?int $useranswerid,
		int $tools,
		array &$ret
	): void {
		// Check if the answer is correct and set iscorrect.
		$fraction           = 0.0;
		$attempt->iscorrect = $this->qbank->is_correct( $query, $useranswer, $this, $fraction ) ? 1 : 0;

		$a = array( 'id' => $attempt->id );

		if ( $this->qbank->is_multichoice( $query ) ) {
			// Handle multiple-choice answers.
			$attempt->useranswerid = $useranswerid;
			$a['useranswerid']     = $useranswerid;
			$a['useranswer']       = null;
		} else {
			// Handle other question types.
			$attempt->useranswer = $useranswer;
			$a['useranswer']     = $useranswer;
			$a['useranswerid']   = null;
		}

		$a['timestart']      = $timestart;
		$attempt->timeanswer = $timeanswer;
		$a['timeanswer']     = $timeanswer;

		// Update the score based on the correctness of the answer.
		$attempt->grade = ( $tools & 2 ) ? 0 : $this->get_grade_query( $attempt->iscorrect, $query );
		$a['grade']     = $attempt->grade;

		// Update statistics for the user and the question.
		$addnextattempt   = $this->selection->compute_addnextattempt( $attempt->queryid, $attempt->iscorrect );
		$addcountmastered = 0;
		$this->qbank->update_stats(
			null,
			$attempt->queryid,
			1 === $attempt->iscorrect ? 1 : 0,
			0 === $attempt->iscorrect ? 1 : 0,
			$attempt->numattempt + $addnextattempt,
			$addcountmastered
		);

		$ret['addgrade'] = $attempt->grade >= 0 ? '+' . $attempt->grade : $attempt->grade;

		$a['iscorrect'] = $attempt->iscorrect;
		$a['tools']     = $tools;

		// Update the database record for the attempt (IRT only).
		$theta      = null;
		$difficulty = null;
		$this->get_selection()->update( $attempt->queryid, $attempt->iscorrect, $theta, $difficulty );
		$a['theta']      = $theta;
		$a['difficulty'] = $difficulty;

		$this->db->update_record( 'mmogame_quiz_attempts', $a );

		$this->qbank->update_grades( $attempt->auserid, $attempt->grade, $addcountmastered );
	}

	/**
	 * Saves information about the user's answer.
	 *
	 * @param stdClass $attempt     : The quiz attempt object.
	 * @param stdClass $query       : The query object related to the quiz.
	 * @param ?string  $useranswer   : The user's answer as a string.
	 * @param int      $timestart        : Time that started.
	 * @param int      $timeanswer       : Time that answered.
	 * @param ?int     $useranswerid    : Optional user answer ID.
	 * @param int      $tools            : Tools that are used (binary).
	 * @param array    $ret            : Output array for additional information.
	 * @param stdClass $aduel       : Output array for additional information.
	 */
	public function set_answer(
		stdClass $attempt,
		stdClass $query,
		?string $useranswer,
		int $timestart,
		int $timeanswer,
		?int $useranswerid,
		int $tools,
		array &$ret,
		stdClass $aduel
	): void {
		$this->set_answer_alone( $attempt, $query, $useranswer, $timestart, $timeanswer, $useranswerid, $tools, $ret );

		$ret['iscorrect'] = $attempt->iscorrect;
		if ( (int) $this->auserid === (int) $aduel->auserid1 ) {
			$recs = $this->db->get_records_select(
				'mmogame_quiz_attempts',
				'mmogameid=? AND numgame=? AND numteam=? AND timeanswer = 0 AND auserid=?',
				array( $attempt->mmogameid, $attempt->numgame, $aduel->id, $this->auserid ),
				'id',
				'*',
				0,
				1
			);
			$rec  = reset( $recs );
			if ( false === $rec ) {
				// We finished.
				MmoGame_Mode_Aduel::close_user1(
					$this,
					$aduel->id,
					$this->get_rgrade( $this->auserid )
				);
			}

			return;
		}
		// Adjust the attempt score if negative.
		if ( $attempt->grade < 0 ) {
			$attempt->grade = 0;
		}
		$opposite = $this->db->get_record_select(
			'mmogame_quiz_attempts',
			'mmogameid=? AND numgame=? AND numteam=? AND numattempt=? AND auserid = ?',
			array( $attempt->mmogameid, $attempt->numgame, $aduel->id, $attempt->numattempt, $aduel->auserid1 )
		);
		if ( null !== $opposite ) {
			if ( 1 === $attempt->iscorrect ) {
				// Check the answer of opposite. If is wrong duplicate my points.
				if ( 0 === $opposite->iscorrect ) {
					$attempt->grade *= 2;
					if ( $aduel->tool3numattempt2 === $attempt->numattempt ) {
						// The wizard tool.
						$attempt->grade -= 2;
					}
					$ret['addgrade'] = '+' . $attempt->grade;
					$this->db->update_record(
						'mmogame_quiz_attempts',
						array(
							'id'    => $attempt->id,
							'grade' => $attempt->grade,
						)
					);
					$this->qbank->update_grades( $attempt->auserid, $attempt->grade, 0 );
				}
			} elseif ( 0 === $attempt->iscorrect ) {
				// Check the answer of opposite. If is right duplicate other points.
				if ( $opposite->iscorrect ) {
					$this->db->update_record(
						'mmogame_quiz_attempts',
						array(
							'id'    => $opposite->id,
							'grade' => 2 * $opposite->grade,
						)
					);
					$this->qbank->update_grades( $opposite->auserid, $opposite->grade, 0 );
				}
			}
		} elseif ( $aduel->tool3numattempt2 === $attempt->numattempt ) {
			// The wizard tool.
			$attempt->grade -= 1;
			$ret['addgrade'] = '+' . $attempt->grade;
			$this->db->update_record(
				'mmogame_quiz_attempts',
				array(
					'id'    => $attempt->id,
					'grade' => $attempt->grade,
				)
			);
			$this->qbank->update_grades( $attempt->auserid, -1, 0 );
		}

		$recs = $this->db->get_records_select(
			'mmogame_quiz_attempts',
			'mmogameid =? AND numgame=? AND numteam=? AND timeanswer = 0 AND auserid=?',
			array( $attempt->mmogameid, $attempt->numgame, $aduel->id, $aduel->auserid2 ),
			'id',
			'id',
			0,
			1
		);
		if ( 0 === count( $recs ) ) {
			// We finished.
			$this->db->update_record(
				'mmogame_am_aduel_pairs',
				array(
					'id'        => $aduel->id,
					'isclosed2' => 1,
				)
			);
		}
	}

	/**
	 * Return the score of user's answer.
	 *
	 * @param bool   $iscorrect   : True if it is correct.
	 * @param object $query     : The qyery.
	 * @return int (now uses negative grading, in the future user will change it)
	 */
	protected function get_grade_query( bool $iscorrect, object $query ): int {
		return $this->get_grade_query_negative( $iscorrect, $query );
	}

	/**
	 * Return the score with negative values. If "n" is the number of answers, if it corrects returns (n-1) else returns (-1)
	 *
	 * @param bool     $iscorrect       : True if it is correct.
	 * @param stdClass $query       : The query record.
	 * @return int
	 */
	protected function get_grade_query_negative( bool $iscorrect, stdClass $query ): int {
		if ( ! $this->qbank->is_multichoice( $query ) ) {
			return $iscorrect ? 1 : 0;
		}

		return $iscorrect ? count( $query->answers ) - 1 : -1;
	}

	/**
	 * Computes queryranks (how many queries are with smaller difficulty plus one).
	 *
	 * @param array $recs           : Array of queries.
	 * @param array $queryranks     : The returned queryranks.
	 * @return void
	 */
	private function compute_queryranks( array $recs, array &$queryranks ): void {
		$queryids = array();

		foreach ( $recs as $rec ) {
			$queryids[] = $rec->queryid;
		}
		[$insql, $inparams] = $this->db->get_in_or_equal( $queryids );

		$sql      = "SELECT queryid,
            1 + (SELECT COUNT(*)
                FROM {mmogame_as_irt} irt2
                WHERE irt2.mmogameid=irt.mmogameid AND irt.numgame=irt2.numgame
                    AND irt2.difficulty < irt.difficulty) as c
            FROM {mmogame_as_irt} irt
            WHERE mmogameid=? AND numgame=? AND queryid $insql";
		$recranks = $this->db->get_records_sql(
			$sql,
			array_merge( array( $this->get_id(), $this->get_numgame() ), $inparams )
		);
		$map      = array();
		foreach ( $recranks as $recrank ) {
			$map[ $recrank->queryid ] = (int) $recrank->c;
		}

		foreach ( $recs as $rec ) {
			if ( isset( $map[ $rec->queryid ] ) ) {
				$queryranks[] = $map[ $rec->queryid ];
			} else {
				$queryranks[] = null;
			}
		}
	}

	/**
	 * Return the name of table attempts.
	 */
	public static function get_table_attempts(): string {
		return 'mmogame_quiz_attempts';
	}
}
