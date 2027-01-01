<?php
defined('ABSPATH') || exit;
/** Independent shortcode session + high-entropy station credential; no public teacher operations. */
function mmogame_quiz_collaboration_request(WP_REST_Request $request): WP_REST_Response {
    $reply=static function(array $data,int $status=200,int $retry=0): WP_REST_Response {
        $response=new WP_REST_Response(['data'=>$data],$status);
        $response->header('Cache-Control','no-store, private');
        if($retry>0)$response->header('Retry-After',(string)$retry);
        return $response;
    };
    $error=static fn($code)=>$reply(['errorcode'=>$code]);
    if(!mmogame_quiz_collaboration_enabled())return $error('schema_unavailable');
    $rawpeer=isset($_SERVER['REMOTE_ADDR'])&&is_string($_SERVER['REMOTE_ADDR'])?sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])):'';
    $peer=\OLG\Collaboration\Security::peer($rawpeer);
    if(!\OLG\Collaboration\Security::transport(is_ssl(),$peer,home_url(),rest_url())){
        return $reply(['errorcode'=>'secure_transport_required'],403);
    }
    if(strlen($request->get_body())>4096)return $reply(['errorcode'=>'invalid_parameter'],413);
    $in=$request->get_json_params();
    if(!is_array($in)||!isset($in['id'],$in['session'],$in['secret'],$in['action'])||
        !is_int($in['id'])||$in['id']<=0||!is_string($in['session'])||!is_string($in['secret'])||
        !preg_match('/^[a-f0-9]{64}$/D',$in['secret'])||!in_array($in['action'],['join','sync','vote','next'],true)||
        true!==mmogame_validate_game_session($in['id'],$in['session']))return $error('invalid_session');
    $in+=['period'=>0,'code'=>'','size'=>2,'phase'=>'','rev'=>0,'seat'=>0,'entry'=>0,'attempt'=>0,'answer'=>0];
    foreach(['period'=>PHP_INT_MAX,'size'=>4,'rev'=>PHP_INT_MAX,'seat'=>3,'entry'=>PHP_INT_MAX,'attempt'=>1000000,'answer'=>PHP_INT_MAX] as $k=>$max) {
        if(!is_int($in[$k])||$in[$k]<0||$in[$k]>$max)return $error('invalid_parameter');
    }
    if(!is_string($in['code'])||strlen($in['code'])>12||!is_string($in['phase'])||strlen($in['phase'])>32)return $error('invalid_parameter');
    try {
        $now=time();
        if(!\OLG\Collaboration\Security::allow($in['id'],$peer,$in['secret'],$in['action'],$now)){
            $retry=60-$now%60;
            return $reply(['errorcode'=>'rate_limited','retryafter'=>$retry],429,$retry);
        }
        $service=new \OLG\Collaboration\Service(new \OLG\Collaboration\Store());
        return $reply($service->player($in['id'],$in));
    } catch(Throwable $e) {return $error('storage_error');}
}
add_action('rest_api_init',static function(){
    register_rest_route('octopus-learning-games/v1','/quiz-collaboration',[
        'methods'=>'POST','permission_callback'=>'mmogame_wordgame_permission','callback'=>'mmogame_quiz_collaboration_request']);
});
