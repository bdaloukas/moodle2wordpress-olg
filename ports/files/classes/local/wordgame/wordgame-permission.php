<?php
/** Shared REST permission for word games. @package OctopusLearningGames */
defined( 'ABSPATH' ) || exit;

function mmogame_wordgame_permission( WP_REST_Request $request ) {
	if ( is_user_logged_in() && ! wp_verify_nonce( $request->get_header('X-WP-Nonce'), 'wp_rest' ) ) {
		return new WP_Error( 'invalid_nonce', __( 'Invalid REST nonce.', 'octopus-learning-games' ), array( 'status'=>403 ) );
	}
	// The callback independently verifies the shortcode launch token or live session.
	return true;
}
