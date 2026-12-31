<?php
/**
 * Returns high score data for MMOGame quiz mode through the REST external API.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * REST handler endpoint for retrieving quiz high score data.
 */
class MmoGame_Quiz_Get_Highscore extends MmoGame_External_Api {
	/**
	 * Returns description of method parameters
	 *
	 * @return MmoGame_External_Function_Parameters
	 */
	public static function execute_parameters(): MmoGame_External_Function_Parameters {
		return new MmoGame_External_Function_Parameters(
			array(
				'sessionkey' => new mmogame_external_value( MMOGAME_TYPE_ALPHANUM, 'Session key' ),
				'count'      => new mmogame_external_value( MMOGAME_TYPE_INT, 'How many users' ),
			)
		);
	}

	/**
	 * Implements the service logic.
	 *
	 * @param string $sessionkey        : The sessionkey.
	 * @param int    $count                : The count of users to return.
	 * @return string
	 * @throws MmoGame_Invalid_Parameter_Exception         : Exception to developer (class doesn't exists).
	 */
	public static function execute( string $sessionkey, int $count ): string {
		// Validate the parameters.
		self::validate_parameters(
			self::execute_parameters(),
			array(
				'sessionkey' => $sessionkey,
				'count'      => $count,
			)
		);

		if ( $count <= 0 || $count > 50 ) {
			return self::error( 'invalid_count' );
		}

		$sessionkey = trim( $sessionkey );

		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $sessionkey ) ) {
			return self::error( 'invalid_sessionkey' );
		}

		$db    = new MmoGame_Database_WordPress();
		$auser = mmogame::get_auser_from_sessionkey( $db, $sessionkey );
		if ( null === $auser ) {
			return self::error( 'no_user' );
		}

		$gameid = (int) $auser->mmogameid;
		$ret = MmoGame_Quiz_Feedback::with_lock( $db, $gameid, function () use ( $db, $gameid, $sessionkey, $count ): array {
			$auser = mmogame::get_auser_from_sessionkey( $db, $sessionkey );
			if ( ! $auser || (int) $auser->mmogameid !== $gameid ||
				! mmogame_rest_quiz_game_matches( $db, $gameid, array( 'alone', 'aduel' ) ) ) {
				return array( 'errorcode'=>'invalid_game' );
			}
			$mmogame = mmogame::create( $db, $gameid );
			if ( ! ( $mmogame instanceof MmoGame_Quiz_Alone ) || empty( $mmogame->get_rgame()->enabled ) ) {
				return array( 'errorcode'=>'invalid_game' );
			}
			$mmogame->login_user( $auser );
			$ret = array();
			$mmogame->get_highscore( $count, $ret );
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
	 * @param string $error     : The error that be reported.
	 *
	 * @return string
	 */
	private static function error( string $error ): string {
		return mmogame_json_encode( array( 'errorcode' => $error ) );
	}
}
