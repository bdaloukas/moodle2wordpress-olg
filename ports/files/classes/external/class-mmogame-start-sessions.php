<?php
/**
 * Starts split-mode MMOGame play sessions through the REST external API.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * REST handler endpoint for creating and returning multiple split sessions.
 */
class MmoGame_Start_Sessions extends MmoGame_External_Api {
	/**
	 * Returns description of method parameters
	 *
	 * @return MmoGame_External_Function_Parameters
	 */
	public static function execute_parameters(): MmoGame_External_Function_Parameters {
		return new MmoGame_External_Function_Parameters(
			array(
				'mmogameid'     => new mmogame_external_value( MMOGAME_TYPE_INT, 'The ID of the mmogame' ),
				'kinduser'      => new mmogame_external_value( MMOGAME_TYPE_ALPHA, 'The kind of user' ),
				'user'          => new mmogame_external_value( MMOGAME_TYPE_ALPHANUMEXT, 'The user data' ),
				'countsplit'    => new mmogame_external_value( MMOGAME_TYPE_INT, 'The number of splits' ),
				'countpalettes' => new mmogame_external_value( MMOGAME_TYPE_INT, 'The count of colorpalettes to return' ),
				'countavatars'  => new mmogame_external_value( MMOGAME_TYPE_INT, 'The count of avatars to return' ),
			)
		);
	}

	/**
	 * Implements the service logic.
	 *
	 * @param int    $mmogameid        : The mmogameid.
	 * @param string $kinduser      : The kind of user e.g. guid.
	 * @param string $user          : The user (depends on kinduser).
	 * @param int    $countsplit       : Count of splits.
	 * @param int    $countpalettes    : The count of paletted needed.
	 * @param int    $countavatars     : The count of avatars needed.
	 * @return array                : The returning array.
	 * @throws MmoGame_Invalid_Parameter_Exception     : Exception to developer.
	 */
	public static function execute(
		int $mmogameid,
		string $kinduser,
		string $user,
		int $countsplit,
		int $countpalettes = 0,
		int $countavatars = 0
	): array {
		// Validate the parameters.
		self::validate_parameters(
			self::execute_parameters(),
			array(
				'mmogameid'     => $mmogameid,
				'kinduser'      => $kinduser,
				'user'          => $user,
				'countsplit'    => $countsplit,
				'countpalettes' => $countpalettes ?? 0,
				'countavatars'  => $countavatars ?? 0,
			)
		);

		$user = trim( $user );

		if ( $mmogameid <= 0 ) {
			return self::error( 'invalid_mmogameid' );
		}

		if ( ! preg_match( '/^[A-Za-z0-9_-]{1,50}$/D', $user ) ) {
			return self::error( 'invalid_user' );
		}

		$allowedkindusers = array( 'guid' );

		if ( ! in_array( $kinduser, $allowedkindusers, true ) ) {
			return self::error( 'invalid_kinduser' );
		}

		if ( $countsplit <= 0 || $countsplit > 9 ) {
			return self::error( 'invalid_split_count' );
		}

		if ( $countpalettes < 0 ) {
			return self::error( 'invalid_palette_count' );
		}

		if ( $countpalettes > 64 ) {
			$countpalettes = 64;
		}

		if ( $countavatars < 0 ) {
			return self::error( 'invalid_avatar_count' );
		}

		if ( $countavatars > 50 ) {
			$countavatars = 50;
		}

		$db = new MmoGame_Database_WordPress();
		return MmoGame_Quiz_Feedback::with_lock( $db, $mmogameid, function () use ( $db, $mmogameid, $kinduser, $user, $countsplit, $countpalettes, $countavatars ): array {
			if ( ! mmogame_rest_quiz_game_matches( $db, $mmogameid, array( 'split' ) ) ) {
				return self::error( 'invalid_game' );
			}
			$mmogame     = mmogame::create( $db, $mmogameid );
			if ( null === $mmogame ) {
				return self::error( 'invalid_game' );
			}
			$retpalettes = array();
			$retavatars  = array();
			$maxavatars  = 0;
			$sessionkeys = array();
			$mmogame->start_sessions(
				$countsplit,
				$countpalettes,
				$countavatars,
				$sessionkeys,
				$retpalettes,
				$retavatars,
				$maxavatars,
				$kinduser,
				$user
			);
			if ( count( $sessionkeys ) !== $countsplit ) {
				return self::error( 'no_user' );
			}
			$avatarids  = array();
			$avatars    = array();
			$paletteids = array();
			$palettes   = array();
			foreach ( $retpalettes as $key => $value ) {
				$paletteids[] = $key;
				$palettes[]   = implode( ',', $value );
			}
			$numavatars = array();
			foreach ( $retavatars as $map ) {
				foreach ( $map as $key => $value ) {
					$avatarids[] = $key;
					$avatars[]   = $value;
				}
				$numavatars[] = count( $map );
			}
			return array(
				'avatars'         => $avatars,
				'avatarids'       => $avatarids,
				'colorpalettes'   => $palettes,
				'colorpaletteids' => $paletteids,
				'numavatars'      => $numavatars,
				'sessionkeys'     => $sessionkeys,
			);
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
				'avatars'         => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_TEXT, 'An avatar filename' ),
					'The list of avatar filenames',
					MMOGAME_VALUE_IS_OPTIONAL
				),
				'avatarids'       => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_INT, 'An avatar ID' ),
					'The list of avatar IDs',
					MMOGAME_VALUE_IS_OPTIONAL
				),
				'colorpalettes'   => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_TEXT, 'A color palette' ),
					'The list of color palettes',
					MMOGAME_VALUE_IS_OPTIONAL
				),
				'colorpaletteids' => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_INT, 'A color palette ID' ),
					'The list of color palette IDs',
					MMOGAME_VALUE_IS_OPTIONAL
				),
				'numavatars'      => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_INT, 'The number of avatars' ),
					'The list of count of avatars',
					MMOGAME_VALUE_IS_OPTIONAL
				),
				'sessionkeys'     => new mmogame_external_multiple_structure(
					new mmogame_external_value( MMOGAME_TYPE_ALPHANUM, 'A session key' ),
					'The list of session keys',
					MMOGAME_VALUE_IS_OPTIONAL
				),
			)
		);
	}

	/**
	 * Returns error code
	 *
	 * @param string $error     : The error to be returned.
	 *
	 * @return array            : The returng string array.
	 */
	private static function error( string $error ): array {
		return array( 'errorcode' => $error );
	}
}
