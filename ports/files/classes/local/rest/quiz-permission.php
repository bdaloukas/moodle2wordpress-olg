<?php
/**
 * Admission and seat authorization for the legacy Quiz REST transport.
 * @package OctopusLearningGames
 */
defined( 'ABSPATH' ) || exit;

/** One contract for the dispatcher and its permission callback. */
function mmogame_rest_quiz_methods(): array {
	return array(
		'mmogame_start_session'            => array( 'admission', array( 'alone', 'aduel' ) ),
		'mmogame_start_sessions'           => array( 'admission', array( 'split' ) ),
		'mmogame_quiz_get_attempt'         => array( 'single', array( 'alone', 'aduel' ) ),
		'mmogame_quiz_set_answer'          => array( 'single', array( 'alone', 'aduel' ) ),
		'mmogame_quiz_get_highscore'       => array( 'single', array( 'alone', 'aduel' ) ),
		'mmogame_quiz_get_attempts_split'  => array( 'split_read', array( 'split' ) ),
		'mmogame_quiz_send_answers_split'  => array( 'split_write', array( 'split' ) ),
	);
}

function mmogame_rest_quiz_error( string $code, string $message, int $status = 403 ): WP_Error {
	return new WP_Error( $code, $message, array( 'status' => $status ) );
}

/** Parse JSON without silently transforming method names, IDs or credentials. */
function mmogame_rest_quiz_envelope( WP_REST_Request $request ) {
	$body = $request->get_json_params();
	if ( ! is_array( $body ) || ! is_string( $body['methodname'] ?? null ) ||
		! is_array( $body['args'] ?? null ) ) {
		return mmogame_rest_quiz_error( 'mmogame_invalid_request', __( 'Invalid game request.', 'octopus-learning-games' ), 400 );
	}
	foreach ( array_keys( $body['args'] ) as $field ) {
		if ( ! is_string( $field ) ) {
			return mmogame_rest_quiz_error( 'mmogame_invalid_request', __( 'Invalid game request.', 'octopus-learning-games' ), 400 );
		}
	}
	if ( ! isset( mmogame_rest_quiz_methods()[ $body['methodname'] ] ) ) {
		return mmogame_rest_quiz_error( 'mmogame_forbidden_method', __( 'Forbidden method.', 'octopus-learning-games' ) );
	}
	return $body;
}

/** Accept positive integers and their canonical decimal string representation. */
function mmogame_rest_positive_id( $value ): ?int {
	if ( is_int( $value ) ) {
		return $value > 0 ? $value : null;
	}
	if ( ! is_string( $value ) || ! preg_match( '/^[1-9][0-9]*$/D', $value ) ||
		(string) (int) $value !== $value ) {
		return null;
	}
	return (int) $value;
}

/** Word-game admission uses the same server-generated launch token. */
function mmogame_validate_game_session( int $mmogameid, $session ) {
	if ( $mmogameid <= 0 || ! is_string( $session ) || ! preg_match( '/^[A-Za-z0-9]{32}$/D', $session ) ) {
		return mmogame_rest_quiz_error( 'mmogame_invalid_session', __( 'Invalid game session.', 'octopus-learning-games' ) );
	}
	$data = get_transient( 'mmogame_session_' . $session );
	if ( ! is_array( $data ) || mmogame_rest_positive_id( $data['mmogameid'] ?? null ) !== $mmogameid ) {
		return mmogame_rest_quiz_error( 'mmogame_invalid_session', __( 'Invalid game session.', 'octopus-learning-games' ) );
	}
	return true;
}

function mmogame_rest_quiz_game_matches( MmoGame_Database_WordPress $db, int $id, array $modes ): bool {
	$row = $db->get_record_select( 'mmogame', 'id=?', array( $id ), 'type,mode,enabled,numgame' );
	return $row && 'quiz' === $row->type && ! empty( $row->enabled ) && (int) $row->numgame > 0 && in_array( $row->mode, $modes, true );
}

/** Read the current credential from storage, never from an authorization cache. */
function mmogame_rest_get_auser_from_sessionkey( string $sessionkey ): ?stdClass {
	if ( ! preg_match( '/^[a-f0-9]{64}$/D', $sessionkey ) ) {
		return null;
	}
	$db = new MmoGame_Database_WordPress();
	return $db->get_record_select(
		'mmogame_aa_users', 'sessionkey = ? AND sessionexpires >= ?',
		array( $sessionkey, time() ), 'id,mmogameid,kind,instanceid,splitnum,sessionexpires'
	);
}

function mmogame_rest_permission_callback( WP_REST_Request $request ) {
	$nonce = $request->get_header( 'X-WP-Nonce' );
	if ( is_user_logged_in() && ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) ) {
		return mmogame_rest_quiz_error( 'mmogame_invalid_nonce', __( 'Invalid REST nonce.', 'octopus-learning-games' ) );
	}
	$body = mmogame_rest_quiz_envelope( $request );
	if ( is_wp_error( $body ) ) {
		return $body;
	}
	$args = $body['args'];
	list( $access, $modes ) = mmogame_rest_quiz_methods()[ $body['methodname'] ];
	$invalid = mmogame_rest_quiz_error( 'mmogame_invalid_sessionkey', __( 'Invalid game session key.', 'octopus-learning-games' ) );
	$mismatch = mmogame_rest_quiz_error( 'mmogame_session_game_mismatch', __( 'Game sessions do not match.', 'octopus-learning-games' ) );

	// Explicit IDs must agree with each other and with the eventual handler.
	$id = null;
	foreach ( array( 'mmogameid', 'id' ) as $field ) {
		if ( array_key_exists( $field, $args ) ) {
			$value = mmogame_rest_positive_id( $args[ $field ] );
			if ( null === $value || ( null !== $id && $id !== $value ) ) {
				return $mismatch;
			}
			$id = $value;
		}
	}
	$db = new MmoGame_Database_WordPress();
	if ( 'admission' === $access ) {
		if ( ! isset( $args['mmogameid'] ) || ! is_string( $args['session'] ?? null ) ||
			array_key_exists( 'sessionkey', $args ) || array_key_exists( 'sessionkeys', $args ) ||
			array_key_exists( 'returnsessionkey', $args ) ) {
			return $invalid;
		}
		$valid = mmogame_validate_game_session( $id, $args['session'] );
		if ( true !== $valid ) {
			return $valid;
		}
	} else {
		// The browser may still attach its launch token. Established gameplay
		// depends only on the current seat credential, not on token freshness.
		if ( 'single' === $access ) {
			if ( ! is_string( $args['sessionkey'] ?? null ) ||
				array_key_exists( 'sessionkeys', $args ) || array_key_exists( 'returnsessionkey', $args ) ) {
				return $invalid;
			}
			$keys = array( $args['sessionkey'] );
		} else {
			$limit = 'split_read' === $access ? 9 : 100;
			$csv = $args['sessionkeys'] ?? null;
			if ( array_key_exists( 'sessionkey', $args ) || ! is_string( $csv ) ||
				strlen( $csv ) > 65 * $limit - 1 || '' === $csv ) {
				return $invalid;
			}
			$keys = explode( ',', $csv );
			if ( count( $keys ) > $limit ) {
				return $invalid;
			}
			if ( 'split_write' === $access ) {
				if ( ! is_string( $args['returnsessionkey'] ?? null ) ) {
					return $invalid;
				}
				$keys[] = $args['returnsessionkey'];
			} elseif ( array_key_exists( 'returnsessionkey', $args ) || count( $keys ) !== count( array_unique( $keys ) ) ) {
				return $invalid;
			}
		}

		$actor = null;
		foreach ( array_unique( $keys ) as $key ) {
			$row = mmogame_rest_get_auser_from_sessionkey( $key );
			if ( ! $row || 'guid' !== $row->kind || (int) $row->instanceid <= 0 ||
				(int) $row->splitnum < 0 || (int) $row->splitnum > ( 'single' === $access ? 0 : 8 ) ) {
				return $invalid;
			}
			$gameid = (int) $row->mmogameid;
			if ( $gameid <= 0 || ( null !== $id && $gameid !== $id ) ||
				( null !== $actor && (int) $actor->instanceid !== (int) $row->instanceid ) ) {
				return $mismatch;
			}
			$actor = $row;
			$id = $gameid;
		}
	}
	if ( null === $id || ! mmogame_rest_quiz_game_matches( $db, $id, $modes ) ) {
		return mmogame_rest_quiz_error( 'mmogame_wrong_game_type', __( 'Invalid or disabled game.', 'octopus-learning-games' ) );
	}
	return true;
}
