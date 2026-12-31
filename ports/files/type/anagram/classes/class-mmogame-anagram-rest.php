<?php
/** Dedicated REST route; client submits tile indices, never trusted answer or score. @package OctopusLearningGames */
defined( 'ABSPATH' ) || exit;
require_once dirname( __DIR__, 3 ) . '/classes/local/wordgame/wordgame-permission.php';

function mmogame_anagram_request( WP_REST_Request $request ): WP_REST_Response {
	$input=$request->get_json_params();
	$error=static function(string $code): WP_REST_Response { return new WP_REST_Response(array('data'=>array('errorcode'=>$code)),200); };
	if (!mmogame_anagram_schema_ready()) { return $error('schema_pending'); }
	if (!is_array($input) || !isset($input['id']) || !is_int($input['id']) || $input['id']<=0) { return $error('invalid_parameter'); }
	$seat=$input['seat']??0; $revision=$input['revision']??0; $order=$input['order']??array();
	if (!is_int($seat) || $seat<0 || $seat>8 || !is_int($revision) || $revision<0 || !is_array($order) || count($order)>MmoGame_Anagram_Rules::MAX_TILES) {
		return $error('invalid_parameter');
	}
	foreach ($order as $index) { if (!is_int($index) || $index<0 || $index>=MmoGame_Anagram_Rules::MAX_TILES) { return $error('invalid_tiles'); } }
	foreach (array('action'=>16,'guid'=>32,'session'=>32,'sessionkey'=>64,'nickname'=>200,'attemptkey'=>64) as $field=>$limit) {
		if (isset($input[$field]) && (!is_string($input[$field]) || strlen($input[$field])>$limit)) { return $error('invalid_parameter'); }
	}
	$id=$input['id']; $action=$input['action']??'';
	if ('start'===$action && true!==mmogame_validate_game_session($id,$input['session']??'')) { return $error('invalid_session'); }
	$nickname=sanitize_text_field($input['nickname']??'');
	preg_match('/^.{0,50}/us',$nickname,$matches);
	try {
		$service=new MmoGame_Anagram_Service(new MmoGame_Anagram_Store());
		$data=$service->play($id,$action,$input['guid']??'',$input['sessionkey']??'',$matches[0]??'',$input['attemptkey']??'',$revision,$order,$seat);
		return new WP_REST_Response(array('data'=>$data),200);
	} catch (Throwable $exception) {
		return $error('storage_error');
	}
}
add_action('rest_api_init',static function () {
	register_rest_route('octopus-learning-games/v1','/anagram',array('methods'=>'POST','permission_callback'=>'mmogame_wordgame_permission','callback'=>'mmogame_anagram_request'));
});
