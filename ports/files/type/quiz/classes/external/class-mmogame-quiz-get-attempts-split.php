<?php
/**
 * Returns split-mode quiz attempts through the REST external API.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * REST handler endpoint for retrieving split-mode quiz attempts.
 */
class MmoGame_Quiz_Get_Attempts_Split extends MmoGame_External_Api {
	/**
	 * Returns description of method parameters
	 *
	 * @return MmoGame_External_Function_Parameters
	 */
	public static function execute_parameters(): MmoGame_External_Function_Parameters {
		return new MmoGame_External_Function_Parameters(
			array(
				'sessionkeys' => new mmogame_external_value( MMOGAME_TYPE_TEXT, 'Comma-separated session keys' ),
				'avatarids'   => new mmogame_external_value( MMOGAME_TYPE_TEXT, 'Comma-separated avatar IDs', MMOGAME_VALUE_IS_DEFAULT, '' ),
			)
		);
	}

	/**
	 * Implements the service logic.
	 *
	 * @param string  $sessionkeys       : The sessionkeys.
	 * @param ?string $avatarids        : The avatarsids.
	 * @return array
	 * @throws MmoGame_Invalid_Parameter_Exception        : Exception to developer (class doesn't exists).
	 */
	public static function execute(
		string $sessionkeys,
		string $avatarids = ''
	): array {
		// Validate the parameters.
		self::validate_parameters(
			self::execute_parameters(),
			array(
				'sessionkeys' => $sessionkeys,
				'avatarids'   => $avatarids,
			)
		);

		$sessionkeys = self::clean_sessionkey_list( $sessionkeys, 'sessionkeys' );
		if ( count( $sessionkeys ) < 1 || count( $sessionkeys ) > 9 || count( array_unique( $sessionkeys ) ) !== count( $sessionkeys ) ) {
			return self::error( 'invalid_sessionkey' );
		}

		$avatarids = null !== $avatarids && '' !== $avatarids ? explode( ',', $avatarids ) : null;

		if ( null !== $avatarids && count( $avatarids ) !== count( $sessionkeys ) ) {
			return self::error( 'invalid_avatarids' );
		}

		$db = new MmoGame_Database_WordPress();
		$first = mmogame::get_auser_from_sessionkey( $db, $sessionkeys[0] );
		if ( ! $first || (int) $first->mmogameid <= 0 ) {
			return self::error( 'no_user' );
		}
		$mmogameid = (int) $first->mmogameid;
		return MmoGame_Quiz_Feedback::with_lock( $db, $mmogameid, function () use ( $db, $mmogameid, $sessionkeys, $avatarids ): array {
			return self::get_for_game( $db, $mmogameid, $sessionkeys, $avatarids );
		} );
	}

	/** Revalidate the seats and generate attempts only while the game lock is held. */
	private static function get_for_game( MmoGame_Database_WordPress $db, int $mmogameid, array $sessionkeys, ?array $avatarids ): array {
		if ( ! mmogame_rest_quiz_game_matches( $db, $mmogameid, array( 'split' ) ) ) {
			return self::error( 'invalid_game' );
		}
		$ausers    = array();
		foreach ( $sessionkeys as $sessionkey ) {
			$auser = mmogame::get_auser_from_sessionkey( $db, $sessionkey );
			if ( null === $auser ) {
				return self::error( 'no_user' );
			}
			if ( $mmogameid !== (int) $auser->mmogameid ) {
				return self::error( 'invalid_sessionkey' );
			}

			if ( ! empty( $ausers ) && ( $ausers[0]->kind !== $auser->kind || (int) $ausers[0]->instanceid !== (int) $auser->instanceid ) ) {
				return self::error( 'invalid_sessionkey' );
			}
			$ausers[] = $auser;
		}
		$mmogame   = mmogame::create( $db, $mmogameid );
		if ( ! ( $mmogame instanceof MmoGame_Quiz_Split ) || empty( $mmogame->get_rgame()->enabled ) ) {
			return self::error( 'invalid_game' );
		}
		$state     = $mmogame->get_state();
		$statetime = $mmogame->get_statetime();
		if ( 0 === count( $ausers ) || 1 !== $state ) {

			return array(
				'avatars'          => array(),
				'attempts'         => array(),
				'attemptkeys'      => array(),
				'attemptqueryids'  => array(),
				'numattempts'      => array(),
				'querydefinitions' => array(),
				'querytips'        => array(),
				'queryanswerids'   => array(),
				'answertexts'      => array(),
				'aduelavatars'     => array(),
				'aduelcorrects'    => array(),
				'queryanswerids0'  => array(),
				'grades'           => array(),
				'countqueries'     => 0,
				'countmastered'    => array(),
				'islastcorrect'    => array(),
				'ranks'            => array(),
				'queryranks'       => array(),
				'hasidea'          => 0,
				'state'            => $state,
				'statetime'        => $statetime,
				'feedbackenabled' => MmoGame_Quiz_Feedback::enabled( $mmogame ),
			);
		}
		if ( ! empty( $avatarids ) ) {
			foreach ( $sessionkeys as $pos => $sessionkey ) {
				$info = $mmogame->get_avatar_info( $ausers[ $pos ]->id, false, true );
				$db->update_record(
					'mmogame_aa_grades',
					array(
						'id'       => $info->id,
						'avatarid' => $avatarids[ $pos ],
					)
				);
			}
		}

		for ( ;; ) {
			$numgame         = 0;
			$attemptids      = array();
			$attemptqueryids = array();
			$attemptnums     = array();
			$definitions     = array();
			$tips            = array();
			$answerids       = array();
			$answertexts     = array();
			$attemptkeys     = array();
			$queryanswerids0 = array();

			$countmastered = array();
			$islastcorrect = array();
			$queryranks    = array();
			$retry         = self::get_attempts(
				$mmogame,
				$ausers,
				$numgame,
				$attemptids,
				$attemptkeys,
				$attemptqueryids,
				$attemptnums,
				$definitions,
				$tips,
				$answerids,
				$answertexts,
				$queryanswerids0,
				$countmastered,
				$islastcorrect,
				$queryranks
			);
			if ( ! $retry ) {
				// Have to compute again. It is not computed in get_attempts.
				break;
			}
		}

		$auserids = array();
		foreach ( $ausers as $auser ) {
			$auserids[] = $auser->id;
		}

		[$grades, $ranks, $avatars] = $mmogame->get_selection()->compute_ranks( $auserids );

		return array(
			'avatars'          => $avatars,
			'attemptkeys'      => $attemptkeys,
			'attemptqueryids'  => $attemptqueryids,
			'numattempts'      => $attemptnums,
			'querydefinitions' => $definitions,
			'querytips'        => $tips,
			'queryanswerids'   => $answerids,
			'answertexts'      => $answertexts,
			'queryanswerids0'  => $queryanswerids0,
			'grades'           => $grades,
			'countqueries'     => $mmogame->get_rstate()->countqueries,
			'countmastered'    => $countmastered,
			'islastcorrect'    => $islastcorrect,
			'ranks'            => $ranks,
			'queryranks'       => $queryranks,
			'hasidea'          => 0,
			'state'            => $state,
			'statetime'        => 0,
			'feedbackenabled' => MmoGame_Quiz_Feedback::enabled( $mmogame ),
		);
	}

	/**
	 * Describe the return types.
	 *
	 * @return mmogame_external_single_structure
	 */
	public static function execute_returns(): mmogame_external_single_structure {
		return new mmogame_external_single_structure(
			array(
				'feedbackenabled' => new mmogame_external_value( MMOGAME_TYPE_INT, 'Answer feedback enabled', MMOGAME_VALUE_IS_OPTIONAL ),
				'avatars'          => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'Avatar IDs' )
				),
				'attemptkeys'      => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'attemptkeys' )
				),
				'attemptqueryids'  => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'attemptqueryids' )
				),
				'querydefinitions' => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'Query definitions' )
				),
				'querytips'        => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'Query tips' )
				),
				'queryanswerids'   => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'Answer IDs' )
				),
				'numattempts'      => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'Answer IDs' )
				),
				'answertexts'      => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'Answer texts' )
				),
				'queryanswerids0'  => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'Original queryids' )
				),
				'grades'           => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_FLOAT, 'Grades per user' )
				),
				'countqueries'     => new mmogame_external_value(
					MMOGAME_TYPE_INT,
					'Total number of questions'
				),
				'countmastered'    => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_INT, 'Total number of corrects' )
				),
				'islastcorrect'    => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_INT, 'Correct answers array' )
				),
				'ranks'            => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_INT, 'Rank array' )
				),
				'queryranks'       => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'Rank array' )
				),
				'hasidea'          => new mmogame_external_value(
					MMOGAME_TYPE_INT,
					'Has idea'
				),
				'state'            => new mmogame_external_value(
					MMOGAME_TYPE_INT,
					'State'
				),
				'statetime'        => new mmogame_external_value(
					MMOGAME_TYPE_FLOAT,
					'State time'
				),
			)
		);
	}

	/**
	 * Call get_attempts of mmogame.
	 *
	 * @param MmoGame $mmogame          : The MmoGame object.
	 * @param array   $ausers             : The array of auserids.
	 * @param int     $numgame              : The numgame.
	 * @param array   $attemptids         : The array of attemptsids.
	 * @param array   $attemptkeys        : The array of attemptkeys.
	 * @param array   $attemptqueryids    : The array of queryids.
	 * @param array   $attemptnums        : The array of attempt nums.
	 * @param array   $definitions        : The array of definitions.
	 * @param array   $tips               : The array of tips.
	 * @param array   $answerids          : The array of answrids.
	 * @param array   $answertexts        : The array of answertexts.
	 * @param array   $queryanswerids0    : The array of queryanswerids0.
	 * @param array   $countmastered      : The array of count of mastered questions.
	 * @param array   $islastcorrect      : The array of islastcorrect.
	 * @param array   $queryranks         : The array of queryranks.
	 * @return bool
	 */
	private static function get_attempts(
		MmoGame $mmogame,
		array $ausers,
		int &$numgame,
		array &$attemptids,
		array &$attemptkeys,
		array &$attemptqueryids,
		array &$attemptnums,
		array &$definitions,
		array &$tips,
		array &$answerids,
		array &$answertexts,
		array &$queryanswerids0,
		array &$countmastered,
		array &$islastcorrect,
		array &$queryranks
	): bool {
		$queryranks             = array();
		$batch = $mmogame->get_attempts( $ausers );
		if ( null === $batch ) {
			return false;
		}
		[$recs, $countmastered] = $batch;

		$queryids        = array();  /* Queries that are used */
		$attemptqueryids = array(); /* Which query has every attempt */
		$attemptids      = array();
		$attemptnums     = array();
		$attemptkeys     = array();
		$querypositions  = array();
		$querytoatttempt = array();
		$numgame         = 0;
		foreach ( $recs as $attempts ) {
			if ( null === $attempts || 0 === count( $attempts ) ) {
				// No questions.
				return false;
			}
			$nums         = array();
			$ids          = array();
			$newids       = array();
			$attemptkeys1 = array();
			$found        = false;
			$numattempt   = 0;
			foreach ( $attempts as $attempt ) {
				if ( ! $found ) {
					$found   = true;
					$numgame = $attempt->numgame;
				}
				if ( array_key_exists( $attempt->queryid, $querypositions ) ) {
					$pos = $querypositions[ $attempt->queryid ];
				} else {
					$pos                                 = count( $querypositions );
					$querypositions[ $attempt->queryid ] = $pos;
				}
				$nums[]                        = ++$numattempt;
				$ids[]                         = $attempt->id;
				$attemptkeys1[]                = $attempt->attemptkey;
				$newids[]                      = $pos;
				$queryids[ $attempt->queryid ] = $attempt->queryid;

				$querytoatttempt[ $attempt->queryid ] = $attempt->id;

				$stat            = $mmogame->get_db()->get_record_select(
					'mmogame_aa_stats',
					'mmogameid=? AND numgame=? AND auserid=? AND queryid=?',
					array( $attempt->mmogameid, $attempt->numgame, $attempt->auserid, $attempt->queryid )
				);
				$islastcorrect[] = null !== $stat ? ( $stat->serialcorrects >= 0 ? 1 : 0 ) : null;
			}
			$attemptnums[]     = implode( ',', $nums );
			$attemptids[]      = implode( ',', $ids );
			$attemptkeys[]     = implode( ',', $attemptkeys1 );
			$attemptqueryids[] = implode( ',', $newids );
		}

		$queries = $mmogame->get_qbank()->load_many( $queryids ) ?? array();

		$definitions     = array();
		$newanserids     = array();
		$answerids       = array();
		$answertexts     = array();
		$tips            = array();
		$queryanswerids0 = array();
		foreach ( $querypositions as $queryid => $position ) {
			if ( ! array_key_exists( $queryid, $queries ) ) {
				// Maybe deleted from question database.
				$mmogame->delete_attempt( $querytoatttempt[ $queryid ] );
				return true;
			}

			$query         = $queries[ $queryid ];
			$definitions[] = $query->definition;
			$tips[]        = $query->generalfeedback;
			$queryranks[]  = $mmogame->get_selection()->get_rankquery( $queryid );

			$a              = array();
			$queryanswerids = array();
			foreach ( $query->answerids as $pos => $answerid ) {
				if ( ! array_key_exists( $answerid, $newanserids ) ) {
					$newid = count( $newanserids );
				} else {
					$newid = $newanserids[ $answerid ];
				}
				$newanserids[ $answerid ]    = $newid;
				$queryanswerids[ $answerid ] = $answerid;
				$answertexts[]               = $query->answers[ $pos ];
				$a[]                         = $newid;
			}
			$answerids[]       = implode( ',', $a );
			$queryanswerids0[] = implode( ',', $queryanswerids );
		}
		return false;
	}

	/**
	 * Returns error code
	 *
	 * @param string $error     : The error to be returned.
	 *
	 * @return array
	 */
	private static function error( string $error ): array {
		return array( 'errorcode' => $error );
	}
}
