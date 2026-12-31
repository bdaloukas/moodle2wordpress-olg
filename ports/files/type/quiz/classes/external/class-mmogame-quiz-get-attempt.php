<?php
/**
 * Returns a quiz attempt for MMOGame through the REST external API.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * REST handler endpoint for retrieving one quiz attempt.
 */
class MmoGame_Quiz_Get_Attempt extends MmoGame_External_Api {
	/**
	 * Returns description of method parameters
	 *
	 * @return MmoGame_External_Function_Parameters
	 */
	public static function execute_parameters(): MmoGame_External_Function_Parameters {
		return new MmoGame_External_Function_Parameters(
			array(
				'sessionkey'     => new mmogame_external_value( MMOGAME_TYPE_ALPHANUMEXT, 'The session of the user' ),
				'nickname'       => new mmogame_external_value( MMOGAME_TYPE_TEXT, 'The nickname of the user', MMOGAME_VALUE_IS_DEFAULT, '', true ),
				'avatarid'       => new mmogame_external_value( MMOGAME_TYPE_INT, 'The ID of the avatar', MMOGAME_VALUE_IS_DEFAULT, 0, true ),
				'colorpaletteid' => new mmogame_external_value( MMOGAME_TYPE_INT, 'The ID of the color palette', MMOGAME_VALUE_IS_DEFAULT, 0, true ),
				'subcommand'     => new mmogame_external_value( MMOGAME_TYPE_ALPHANUMEXT, 'Subcommands like tool1, tool2, tool3', MMOGAME_VALUE_IS_DEFAULT, '', false ),
			)
		);
	}

	/**
	 * Implements the service logic.
	 *
	 * @param string      $sessionkey            : The sessionkey.
	 * @param string|null $nickname         : The nickname.
	 * @param int|null    $avatarid            : The avatarid.
	 * @param int|null    $colorpaletteid      : The colorpaletteid.
	 * @param string      $subcommand            : The subcommand e.g. tool1.
	 * @return string
	 * @throws MmoGame_Invalid_Parameter_Exception             : Exception to developer (class doesn't exists).
	 */
	public static function execute(
		string $sessionkey,
		?string $nickname = null,
		?int $avatarid = null,
		?int $colorpaletteid = null,
		string $subcommand = ''
	): string {
		$nickname       = $nickname ?? '';
		$avatarid       = $avatarid ?? 0;
		$colorpaletteid = $colorpaletteid ?? 0;
		$subcommand     = $subcommand ?? '';

		// Validate the parameters.
		self::validate_parameters(
			self::execute_parameters(),
			array(
				'sessionkey'     => $sessionkey,
				'nickname'       => $nickname,
				'avatarid'       => $avatarid,
				'colorpaletteid' => $colorpaletteid,
				'subcommand'     => $subcommand,
			)
		);

		$sessionkey = trim( $sessionkey );
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $sessionkey ) ) {
			return self::error( 'invalid_sessionkey' );
		}

		$allowedsubcommands = array( '', 'answer', 'tool', 'clear', 'tool1', 'tool2', 'tool3' );

		if ( ! in_array( $subcommand, $allowedsubcommands, true ) ) {
			return self::error( 'bad_subcommand' );
		}

		if ( null !== $avatarid && $avatarid < 0 ) {
			return self::error( 'invalid_avatarid' );
		}

		if ( null !== $colorpaletteid && $colorpaletteid < 0 ) {
			return self::error( 'invalid_colorpaletteid' );
		}

		$ret = array();

		$db    = new MmoGame_Database_WordPress();
		$auser = mmogame::get_auser_from_sessionkey( $db, $sessionkey );
		if ( null === $auser ) {
			return self::error( 'no_user' );
		}
		$mmogameid = (int) $auser->mmogameid;

		$ret = MmoGame_Quiz_Feedback::with_lock( $db, $mmogameid, function () use (
			$db, $mmogameid, $sessionkey, $nickname, $avatarid, $colorpaletteid, $subcommand
		): array {
			$auser = mmogame::get_auser_from_sessionkey( $db, $sessionkey );
			if ( null === $auser || (int) $auser->mmogameid !== (int) $mmogameid ||
				! mmogame_rest_quiz_game_matches( $db, $mmogameid, array( 'alone', 'aduel' ) ) ) {
				return array( 'errorcode' => 'invalid_game' );
			}
			$ret = array();
			// From this point on, mmogameid/auserid are trusted only from the validated session.
			$mmogame = mmogame::create( $db, $mmogameid );
			if ( ! ( $mmogame instanceof MmoGame_Quiz_Alone ) || empty( $mmogame->get_rgame()->enabled ) ) {
				return array( 'errorcode' => 'invalid_game' );
			}
			$mmogame->login_user( $auser );

			// No selection of avatar and colorpalettes yet.
			$rgrade = $mmogame->get_rgrade( $auser->id, true );
			if ( null === $rgrade ) {
				return array( 'errorcode' => 'no_rgrade' );
			}

			if ( '' !== $nickname && $avatarid > 0 && $colorpaletteid > 0 ) {
				$rgrade->nickname       = mb_substr( $nickname, 0, 50 );
				$rgrade->avatarid       = $avatarid;
				$rgrade->colorpaletteid = $colorpaletteid;
				$mmogame->get_db()->update_record(
					'mmogame_aa_grades',
					array(
						'id'             => $rgrade->id,
						'nickname'       => $rgrade->nickname,
						'avatarid'       => $rgrade->avatarid,
						'colorpaletteid' => $rgrade->colorpaletteid,
					)
				);
			}
			if ( 0 !== $mmogame->get_state() ) {
				$attempt = $mmogame->get_attempt();
			} else {
				$attempt = false;
			}

			$mmogame->append_json( $ret, false !== $attempt ? $attempt : null, $subcommand );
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
	 * @param string $error    : The error that be reported.
	 *
	 * @return string
	 */
	private static function error( string $error ): string {
		return mmogame_json_encode( array( 'errorcode' => $error ) );
	}
}
