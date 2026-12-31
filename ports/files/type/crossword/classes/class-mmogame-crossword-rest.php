<?php
/** Dedicated Crossword REST endpoint; client cannot set results or score. */
defined( 'ABSPATH' ) || exit;
require_once dirname( __DIR__, 3 ) . '/classes/local/wordgame/wordgame-permission.php';
function mmogame_crossword_request( WP_REST_Request $request ): WP_REST_Response {
    $in=$request->get_json_params();
    $error=static fn(string $code): WP_REST_Response=>new WP_REST_Response(array('data'=>array('errorcode'=>$code)),200);
    if (!mmogame_crossword_schema_ready()) { return $error('schema_pending'); }
    if (!is_array($in)||!isset($in['id'])||!is_int($in['id'])||$in['id']<=0) { return $error('invalid_parameter'); }
    foreach (array('seat'=>8,'word'=>PHP_INT_MAX,'revision'=>PHP_INT_MAX) as $name=>$max) {
        if (isset($in[$name]) && (!is_int($in[$name])||$in[$name]<0||$in[$name]>$max)) { return $error('invalid_parameter'); }
    }
    foreach (array('action'=>16,'guid'=>32,'session'=>32,'sessionkey'=>64,'nickname'=>200,'attemptkey'=>64,'answer'=>256) as $name=>$max) {
        if (isset($in[$name])&&(!is_string($in[$name])||strlen($in[$name])>$max)) { return $error('invalid_parameter'); }
    }
    $id=$in['id'];$action=$in['action']??'';
    if ('start'===$action && true!==mmogame_validate_game_session($id,$in['session']??'')) { return $error('invalid_session'); }
    $name=sanitize_text_field($in['nickname']??'');preg_match('/^.{0,50}/us',$name,$matches);
    try {
        $service=new MmoGame_Crossword_Service(new MmoGame_Crossword_Store());
        return new WP_REST_Response(array('data'=>$service->play($id,$action,$in['guid']??'',$in['sessionkey']??'',$matches[0]??'',
            $in['attemptkey']??'',$in['revision']??0,$in['word']??0,$in['answer']??'',$in['seat']??0)),200);
    } catch (Throwable $e) { return $error('storage_error'); }
}
add_action('rest_api_init',static function() {
    register_rest_route('octopus-learning-games/v1','/crossword',array('methods'=>'POST','permission_callback'=>'mmogame_wordgame_permission','callback'=>'mmogame_crossword_request'));
});
