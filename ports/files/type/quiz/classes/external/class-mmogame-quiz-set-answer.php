<?php
/**
 * Submits one quiz answer through the REST external API.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * REST handler endpoint for saving one quiz answer.
 */
class MmoGame_Quiz_Set_Answer extends MmoGame_External_Api {
	/**
	 * Returns description of method parameters
	 *
	 * @return MmoGame_External_Function_Parameters
	 */
	public static function execute_parameters(): MmoGame_External_Function_Parameters {
		return new MmoGame_External_Function_Parameters(
			array(
				'sessionkey' => new mmogame_external_value( MMOGAME_TYPE_ALPHANUM, 'The sessionkey of the attempt' ),
				'attemptkey' => new mmogame_external_value( MMOGAME_TYPE_ALPHANUM, 'The attemptkey of the attempt' ),
				'answer'     => new mmogame_external_value( MMOGAME_TYPE_TEXT, 'The answer', MMOGAME_VALUE_IS_DEFAULT, '' ),
				'subcommand' => new mmogame_external_value( MMOGAME_TYPE_ALPHANUM, 'Subcommand' ),
			)
		);
	}

	/**
	 * Implements the service logic.
	 *
	 * @param string  $sessionkey        : The sessionkey.
	 * @param string  $attemptkey        : The attemptkey.
	 * @param ?string $answer           : The answer of user.
	 * @param string  $subcommand        : The subcommand e.g. tool1.
	 * @return string
	 * @throws MmoGame_Invalid_Parameter_Exception         : Exception to developer (class doesn't exists).
	 */
	public static function execute(
		string $sessionkey,
		string $attemptkey,
		?string $answer,
		string $subcommand
	): string {
		// Validate the parameters.
		self::validate_parameters(
			self::execute_parameters(),
			array(
				'sessionkey' => $sessionkey,
				'attemptkey' => $attemptkey,
				'answer'     => $answer,
				'subcommand' => $subcommand,
			)
		);
		$answer = trim( (string) $answer );

		$sessionkey = trim( $sessionkey );
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $sessionkey ) ) {
			return self::error( 'invalid_sessionkey' );
		}

		$db    = new MmoGame_Database_WordPress();
		$auser = mmogame::get_auser_from_sessionkey( $db, $sessionkey );
		if ( null === $auser ) {
			return self::error( 'no_user' );
		}
		if ( strlen( $answer ) > 1000 ) {
			return self::error( 'answer_too_long' );
		}
		$gameid = (int) $auser->mmogameid;
		$ret = MmoGame_Quiz_Feedback::with_lock( $db, $gameid, function () use ( $db, $gameid, $sessionkey, $attemptkey, $answer, $subcommand ): array {
			$auser = mmogame::get_auser_from_sessionkey( $db, $sessionkey );
			$game = mmogame::create( $db, $gameid );
			if ( null === $auser || (int) $auser->mmogameid !== $gameid ||
				! ( $game instanceof MmoGame_Quiz_Alone ) || 1 !== $game->get_state() ||
				empty( $game->get_rgame()->enabled ) ) {
				return array( 'errorcode' => 'invalid_game' );
			}
			$attempt = MmoGame_Quiz_Feedback::attempt( $game, (int) $auser->id, $attemptkey );
			if ( null === $attempt || (int) $attempt->timeanswer > 0 ) {
				return array( 'errorcode' => 'invalid_or_answered_attempt' );
			}
			$query = $game->get_qbank()->load( (int) $attempt->queryid );
			if ( null === $query ) {
				return array( 'errorcode' => 'invalid_question' );
			}
			if ( 'multichoice' === $query->qtype && '' !== $answer && '0' !== $answer ) {
				foreach ( explode( ',', $answer ) as $id ) {
					if ( ! preg_match( '/^[1-9][0-9]*$/D', $id ) || (string) (int) $id !== $id ||
						null === MmoGame_Quiz_Feedback::option( $game, (int) $attempt->queryid, (int) $id ) ) {
						return array( 'errorcode' => 'invalid_answer' );
					}
				}
			}
			$game->login_user( $auser );
			$ret = array();
			$game->set_answer_mode( $ret, $attemptkey, $answer, $subcommand );
			$saved = MmoGame_Quiz_Feedback::attempt( $game, (int) $auser->id, $attemptkey );
			if ( null === $saved || (int) $saved->timeanswer <= 0 ) {
				return array( 'errorcode' => 'answer_not_saved' );
			}
			if ( preg_match( '/^[1-9][0-9]*$/D', $answer ) && (string) (int) $answer === $answer ) {
				$ret['specificfeedback'] = MmoGame_Quiz_Feedback::for_attempt( $game, $saved, (int) $answer, 'tool2' === $subcommand );
			}
			return $ret;
		} );
		return mmogame_json_encode( $ret );
	}

	/**
	 * Describe the return types.
	 *
	 * @return mmogame_external_value
	 */
	public static function execute_returns(): mmogame_external_value {
		return new mmogame_external_value( MMOGAME_TYPE_RAW, 'A JSON-encoded object with dynamic keys and values' );
	}

	/**
	 * Returns error code
	 *
	 * @param string $error     : The error to be reported.
	 *
	 * @return string
	 */
	private static function error( string $error ): string {
		return mmogame_json_encode( array( 'errorcode' => $error ) );
	}
}
