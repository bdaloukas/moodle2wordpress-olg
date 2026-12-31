<?php
/** WordPress REST route for Hangman. @package OctopusLearningGames */
defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 3 ) . '/classes/local/wordgame/wordgame-permission.php';

function mmogame_hangman_permission( WP_REST_Request $request ) {
	return mmogame_wordgame_permission( $request );
}

function mmogame_hangman_request( WP_REST_Request $request ): WP_REST_Response {
	$input = $request->get_json_params();
	$error = static function ( string $code ): WP_REST_Response {
		return new WP_REST_Response( array( 'data'=>array( 'errorcode'=>$code ) ), 200 );
	};
	if ( ! mmogame_hangman_schema_ready() ) {
		return $error( 'schema_pending' );
	}
	if ( ! is_array($input) || ! isset($input['id']) || ! is_int($input['id']) || $input['id'] <= 0 ) {
		return $error( 'invalid_parameter' );
	}
	$id = $input['id'];
	$seat = $input['seat'] ?? 0;
	if (!is_int($seat) || !in_array($seat,array(0,1),true)) { return $error('invalid_parameter'); }
	$fields = array( 'action'=>16, 'guid'=>32, 'session'=>32, 'sessionkey'=>64, 'nickname'=>200, 'attemptkey'=>64, 'letter'=>16 );
	foreach ( $fields as $field=>$limit ) {
		if ( isset($input[$field]) && ( ! is_string($input[$field]) || strlen($input[$field]) > $limit ) ) {
			return $error( 'invalid_parameter' );
		}
	}
	$action = $input['action'] ?? '';
	if ( 'start' === $action && true !== mmogame_validate_game_session( $id, $input['session'] ?? '' ) ) {
		return $error( 'invalid_session' );
	}
	$nickname = sanitize_text_field( $input['nickname'] ?? '' );
	// Limit by Unicode characters, including on installations without mbstring.
	preg_match( '/^.{0,50}/us', $nickname, $matches );
	$nickname = $matches[0] ?? '';
	try {
		$service = new MmoGame_Hangman_Service( new MmoGame_Hangman_Store() );
		$data = $service->play( $id, $action, $input['guid'] ?? '', $input['sessionkey'] ?? '', $nickname,
			$input['attemptkey'] ?? '', $input['letter'] ?? '', $seat );
		return new WP_REST_Response( array('data'=>$data), 200 );
	} catch ( Throwable $exception ) {
		// Do not return DB errors, private words or credentials in browser responses.
		return $error( 'storage_error' );
	}
}

add_action( 'rest_api_init', static function () {
	register_rest_route( 'octopus-learning-games/v1', '/hangman', array(
		'methods'=>'POST', 'permission_callback'=>'mmogame_hangman_permission', 'callback'=>'mmogame_hangman_request',
	) );
} );
