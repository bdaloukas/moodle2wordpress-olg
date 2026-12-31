<?php
/**
 * Submits split-mode quiz answers through the REST external API.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * REST handler endpoint for saving answers from split-mode quiz attempts.
 */
class MmoGame_Quiz_Send_Answers_Split extends MmoGame_External_Api {
	/**
	 * Returns description of method parameters
	 *
	 * @return MmoGame_External_Function_Parameters
	 */
	public static function execute_parameters(): MmoGame_External_Function_Parameters {
		return new MmoGame_External_Function_Parameters(
			array(
				'sessionkeys'      => new mmogame_external_value( MMOGAME_TYPE_TEXT, 'Comma-separated session keys' ),
				'attemptkeys'      => new mmogame_external_value( MMOGAME_TYPE_TEXT, 'Comma-separated attempt keys' ),
				'answers'          => new mmogame_external_value( MMOGAME_TYPE_TEXT, 'Comma-separated answer IDs' ),
				'timestarts'       => new mmogame_external_value( MMOGAME_TYPE_TEXT, 'Comma-separated Unix timestamps' ),
				'timeanswers'      => new mmogame_external_value( MMOGAME_TYPE_TEXT, 'Comma-separated Unix timestamps' ),
				'returnsessionkey' => new mmogame_external_value( MMOGAME_TYPE_TEXT, 'Return session key' ),
				'tools'            => new mmogame_external_value( MMOGAME_TYPE_TEXT, 'Comma-separated tool flags' ),
				'feedbackonly'     => new mmogame_external_value( MMOGAME_TYPE_INT, 'Save and return selected feedback only', MMOGAME_VALUE_IS_DEFAULT, 0 ),
			)
		);
	}

	/**
	 * Implements the service logic.
	 *
	 * @param string      $sessionkeys               : The sessionkeys (comma separated).
	 * @param string|null $attemptkeys          : The attemptkeys.
	 * @param ?string     $answers                  : The answers.
	 * @param ?string     $timestarts               : The timestarts.
	 * @param string      $timeanswers               : The timeanswers (comma separated).
	 * @param string|null $returnsessionkey     : The returnsessionkey.
	 * @param ?string     $tools                    : The tools useds (comma separated).
	 * @return array
	 * @throws MmoGame_Invalid_Parameter_Exception                 : Exception to developer (class doesn't exists).
	 */
	public static function execute(
		string $sessionkeys,
		?string $attemptkeys,
		?string $answers = null,
		?string $timestarts = '',
		string $timeanswers = '',
		?string $returnsessionkey = null,
		?string $tools = null,
		int $feedbackonly = 0
	): array {
		// The REST dispatcher validates the schema. Keep direct calls bounded as well.
		if ( ! in_array( $feedbackonly, array( 0, 1 ), true ) || null === $attemptkeys ||
			null === $answers || null === $timestarts || null === $tools || null === $returnsessionkey ||
			! preg_match( '/^[a-f0-9]{64}$/D', $returnsessionkey ) ) {
			return self::error( 'invalid_parameter' );
		}
		$sessions = self::clean_sessionkey_list( $sessionkeys, 'sessionkeys' );
		$attempts = self::clean_sessionkey_list( $attemptkeys, 'attemptkeys' );
		$answers = self::clean_nonnegative_int_list( $answers, 'answers', 100 );
		$starts = self::clean_nonnegative_int_list( $timestarts, 'timestarts', 100 );
		$times = self::clean_nonnegative_int_list( $timeanswers, 'timeanswers', 100 );
		$tools = self::clean_nonnegative_int_list( $tools, 'tools', 100 );
		$count = count( $attempts );
		if ( $count < 1 || $count > 100 || count( array_unique( $attempts ) ) !== $count ) {
			return self::error( 'invalid_parameter' );
		}
		foreach ( array( $sessions, $answers, $starts, $times, $tools ) as $list ) {
			if ( count( $list ) !== $count ) {
				return self::error( 'invalid_parameter' );
			}
		}

		$db = new MmoGame_Database_WordPress();
		$returnactor = mmogame::get_auser_from_sessionkey( $db, $returnsessionkey );
		if ( null === $returnactor ) {
			return self::error( 'no_user' );
		}
		$gameid = (int) $returnactor->mmogameid;
		return MmoGame_Quiz_Feedback::with_lock( $db, $gameid, function () use (
			$db, $returnsessionkey, $gameid, $sessions, $attempts, $answers, $starts, $times, $tools, $feedbackonly
		): array {
			// Recheck session, mode, state and all attempts inside the write lock.
			$returnactor = mmogame::get_auser_from_sessionkey( $db, $returnsessionkey );
			$game = mmogame::create( $db, $gameid );
			if ( null === $returnactor || (int) $returnactor->mmogameid !== $gameid ||
				! ( $game instanceof MmoGame_Quiz_Split ) || 1 !== $game->get_state() ||
				empty( $game->get_rgame()->enabled ) ) {
				return self::error( 'invalid_game' );
			}
			if ( $feedbackonly && ! MmoGame_Quiz_Feedback::enabled( $game ) ) {
				return self::error( 'feedback_disabled' );
			}
			$actors = array();
			$records = array();
			foreach ( $attempts as $pos => $key ) {
				$session = $sessions[ $pos ];
				if ( ! preg_match( '/^[a-f0-9]{64}$/D', $session ) ||
					( $feedbackonly && $session !== $returnsessionkey ) ||
					$times[ $pos ] <= 0 || ! in_array( $tools[ $pos ], array( 0, 1, 2 ), true ) ||
					( $starts[ $pos ] > $times[ $pos ] ) ) {
					return self::error( 'invalid_parameter' );
				}
				$actor = mmogame::get_auser_from_sessionkey( $db, $session );
				if ( null === $actor || (int) $actor->mmogameid !== $gameid ||
					$actor->kind !== $returnactor->kind || (int) $actor->instanceid !== (int) $returnactor->instanceid ) {
					return self::error( 'invalid_sessionkey' );
				}
				$attempt = MmoGame_Quiz_Feedback::attempt( $game, (int) $actor->id, $key );
				if ( null === $attempt ||
					( 2 === $tools[ $pos ] ? 0 !== $answers[ $pos ] :
						null === MmoGame_Quiz_Feedback::option( $game, (int) $attempt->queryid, $answers[ $pos ] ) ) ||
					( (int) $attempt->timeanswer > 0 &&
						(int) $attempt->useranswerid !== $answers[ $pos ] ) ) {
					return self::error( 'invalid_attempt' );
				}
				$actors[] = $actor;
				$records[] = $attempt;
			}
			$savedkeys = array();
			$feedback = '';
			foreach ( $attempts as $pos => $key ) {
				$game->login_user( $actors[ $pos ] );
				if ( (int) $records[ $pos ]->timeanswer <= 0 ) {
					$ret = array();
					$game->set_answer_mode(
						$ret, $key, (string) $answers[ $pos ], $starts[ $pos ], $times[ $pos ],
						$answers[ $pos ], (string) $tools[ $pos ]
					);
				}
				$saved = MmoGame_Quiz_Feedback::attempt( $game, (int) $actors[ $pos ]->id, $key );
				if ( null === $saved || (int) $saved->timeanswer <= 0 || null === $saved->iscorrect ||
					(int) $saved->useranswerid !== $answers[ $pos ] ) {
					return self::error( 'answer_not_saved' );
				}
				$savedkeys[] = $key;
				if ( $feedbackonly ) {
					$feedback = MmoGame_Quiz_Feedback::for_attempt( $game, $saved, $answers[ $pos ], 2 === $tools[ $pos ] );
				}
			}
			if ( $feedbackonly ) {
				return array(
					'feedbackenabled' => 1, 'feedbacksaved' => 1,
					'specificfeedback' => $feedback, 'savedattemptkeys' => $savedkeys,
					'state' => $game->get_state(), 'statetime' => $game->get_statetime(),
				);
			}
			$result = MmoGame_Quiz_Get_Attempts_Split::execute( $returnsessionkey );
			$result['savedattemptkeys'] = $savedkeys;
			return $result;
		} );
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
				'feedbacksaved' => new mmogame_external_value( MMOGAME_TYPE_INT, 'Answer saved', MMOGAME_VALUE_IS_OPTIONAL ),
				'specificfeedback' => new mmogame_external_value( MMOGAME_TYPE_TEXT, 'Saved answer explanation', MMOGAME_VALUE_IS_OPTIONAL ),
				'savedattemptkeys' => new mmogame_external_multiple_structure( new mmogame_external_value( MMOGAME_TYPE_RAW, 'Saved key' ) ),
				'avatars'          => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'Avatar IDs' ), '', MMOGAME_VALUE_IS_OPTIONAL
				),
				'attemptkeys'      => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'Attempt keys' ), '', MMOGAME_VALUE_IS_OPTIONAL
				),
				'attemptqueryids'  => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'Query IDs of attempts' ), '', MMOGAME_VALUE_IS_OPTIONAL
				),
				'numattempts'      => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'num attempts' ), '', MMOGAME_VALUE_IS_OPTIONAL
				),
				'querydefinitions' => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'Query definitions' ), '', MMOGAME_VALUE_IS_OPTIONAL
				),
				'querytips'        => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'Query tips' ), '', MMOGAME_VALUE_IS_OPTIONAL
				),
				'queryanswerids'   => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'Answer IDs' ), '', MMOGAME_VALUE_IS_OPTIONAL
				),
				'answertexts'      => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'Answer texts' ), '', MMOGAME_VALUE_IS_OPTIONAL
				),
				'queryanswerids0'  => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_RAW, 'Answer IDs original' ), '', MMOGAME_VALUE_IS_OPTIONAL
				),
				'grades'           => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_FLOAT, 'Grades per user' ), '', MMOGAME_VALUE_IS_OPTIONAL
				),
				'countqueries'     => new mmogame_external_value(
					MMOGAME_TYPE_INT,
					'Total number of questions', MMOGAME_VALUE_IS_OPTIONAL
				),
				'countmastered'    => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_INT, 'Total number of corrects' ), '', MMOGAME_VALUE_IS_OPTIONAL
				),
				'islastcorrect'    => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_INT, 'Correct answers array' ), '', MMOGAME_VALUE_IS_OPTIONAL
				),
				'ranks'            => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_INT, 'Rank array' ), '', MMOGAME_VALUE_IS_OPTIONAL
				),
				'queryranks'       => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_INT, 'Rank array' ), '', MMOGAME_VALUE_IS_OPTIONAL
				),
				'state'            => new mmogame_external_value(
					MMOGAME_TYPE_INT,
					'Has idea'
				),
				'statetime'        => new mmogame_external_value(
					MMOGAME_TYPE_FLOAT,
					'Has idea'
				),
			)
		);
	}

	/**
	 * Returns error code
	 *
	 * @param string $error     : The error to be reported.
	 *
	 * @return array
	 */
	private static function error( string $error ): array {
		return array( 'errorcode' => $error );
	}
}
