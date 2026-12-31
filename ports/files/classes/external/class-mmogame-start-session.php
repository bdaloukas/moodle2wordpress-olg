<?php
/**
 * Starts a single MMOGame play session through the REST external API.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * REST handler endpoint for creating and returning one game session.
 */
class MmoGame_Start_Session extends MmoGame_External_Api {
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
				'avatars'       => new mmogame_external_value( MMOGAME_TYPE_INT, 'The count of avatars to return' ),
				'colorpalettes' => new mmogame_external_value( MMOGAME_TYPE_INT, 'The count of colorpalettes to return' ),
			)
		);
	}

	/**
	 * Implements the service logic.
	 *
	 * @param int    $mmogameid        : The mmogameid.
	 * @param string $kinduser      : The kind of user e.g. guid.
	 * @param string $user          : The user (depends on kinduser).
	 * @param int    $avatars          : How many avatars needed.
	 * @param int    $colorpalettes    : How many colorpaletted needed.
	 * @return array                : The returning array.
	 * @throws MmoGame_Invalid_Parameter_Exception     : Exception to developer.
	 */
	public static function execute(
		int $mmogameid,
		string $kinduser,
		string $user,
		int $avatars = 0,
		int $colorpalettes = 0
	): array {
		// Validate the parameters.
		self::validate_parameters(
			self::execute_parameters(),
			array(
				'mmogameid'     => $mmogameid,
				'kinduser'      => $kinduser,
				'user'          => $user,
				'avatars'       => $avatars ?? 0,
				'colorpalettes' => $colorpalettes ?? 0,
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

		if ( $avatars < 0 ) {
			return self::error( 'invalid_avatars_count' );
		}
		if ( $avatars > 64 ) {
			$avatars = 64;
		}

		if ( $colorpalettes > 50 ) {
			$colorpalettes = 50;
		}

		if ( $colorpalettes < 0 ) {
			return self::error( 'invalid_colorpalettes_count' );
		}

		$db = new MmoGame_Database_WordPress();
		return MmoGame_Quiz_Feedback::with_lock( $db, $mmogameid, function () use ( $db, $mmogameid, $kinduser, $user, $avatars, $colorpalettes ): array {
			if ( ! mmogame_rest_quiz_game_matches( $db, $mmogameid, array( 'alone', 'aduel' ) ) ) {
				return self::error( 'invalid_game' );
			}
			$result = array();

			$mmogame = mmogame::create( $db, $mmogameid );
			if ( null === $mmogame ) {
				return self::error( 'invalid_game' );
			}
			$auser   = mmogame::get_auser_from_kinduser( $mmogame->get_db(), $mmogameid, $kinduser, $user, true, 0 );
			if ( null === $auser ) {
				return self::error( 'no_user' );
			}
			$mmogame->login_user( $auser );
			$result['sessionkey'] = $auser->sessionkey;

			// Generate avatars array if avatars > 0.
			if ( $avatars > 0 ) {
				self::compute_avatars( $mmogame, $auser->id, $avatars, $result );
			}
			// Generate colorpalettes array if colorpalettes > 0.
			if ( $colorpalettes > 0 ) {
				self::compute_colorpalettes( $mmogame, $colorpalettes, $result );
			}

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
				'sessionkey'      => new mmogame_external_value(
					MMOGAME_TYPE_ALPHANUM,
					'Session key',
					MMOGAME_VALUE_IS_OPTIONAL
				),
			)
		);
	}

	/**
	 * Returns a list of avatars and corresponding id.
	 *
	 * @param MmoGame $mmogame  : The MmoGame object.
	 * @param ?int    $auserid     : The auserid.
	 * @param int     $count        : How many avatars needed.
	 * @param array   $result     : The result array.
	 * @return void
	 */
	private static function compute_avatars( MmoGame $mmogame, ?int $auserid, int $count, array &$result ): void {
		$info    = null !== $auserid ? $mmogame->get_avatar_info( $auserid ) : null;
		$a       = $mmogame->get_avatars( $auserid );
		$avatars = array();
		$ids     = array();

		if ( $count > 0 && ! empty( $info->avatarid ) && array_key_exists( $info->avatarid, $a ) ) {
			$avatars[] = $a[ $info->avatarid ];
			$ids[]     = $info->avatarid;
			unset( $a[ $info->avatarid ] );
			--$count;
		}
		$keys = array_keys( $a );
		shuffle( $keys );
		foreach ( array_slice( $keys, 0, max( 0, $count ) ) as $key ) {
			$ids[] = $key;
			$avatars[] = $a[ $key ];
		}

		$result['avatars']   = $avatars;
		$result['avatarids'] = $ids;
	}

	/**
	 * Returns a list of color palettes and corresponding id
	 *
	 * @param MmoGame $mmogame  : The MmoGame object.
	 * @param int     $count        : How many palettes to return.
	 * @param array   $result     : The array to put results.
	 * @return void
	 */
	private static function compute_colorpalettes( MmoGame $mmogame, int $count, array &$result ): void {
		$pals = $mmogame->get_palettes();

		$n = count( $pals );
		while ( $n > $count ) {
			$id = array_rand( $pals );
			unset( $pals[ $id ] );
			$n = count( $pals );
		}

		$colorpalettes = array();
		foreach ( $pals as $pal ) {
			$colorpalettes[] = implode( ',', $pal );
		}

		$result['colorpaletteids'] = array_keys( $pals );
		$result['colorpalettes']   = $colorpalettes;
	}

	/**
	 * Returns error code
	 *
	 * @param string $error The error.
	 *
	 * @return array
	 */
	private static function error( string $error ): array {
		return array( 'errorcode' => $error );
	}
}
