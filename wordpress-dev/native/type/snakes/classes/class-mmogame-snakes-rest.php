<?php
/** Dedicated Snakes JSON REST API. Only credentials, choices and revisions enter the engine. */
defined( 'ABSPATH' ) || exit;
require_once dirname(__DIR__, 3) . '/classes/local/mmogame-list.php';
require_once dirname(__DIR__,3) . '/classes/local/wordgame/wordgame-permission.php';

function mmogame_snakes_request(WP_REST_Request $request): WP_REST_Response {
    $in = $request->get_json_params();
    $error = static fn(string $code): WP_REST_Response=>new WP_REST_Response(['data'=>['errorcode'=>$code]],200);
    if (!mmogame_snakes_schema_ready()) { return $error('schema_pending'); }
    if (!is_array($in) || !isset($in['id'],$in['action']) || !is_int($in['id']) || $in['id']<=0 || !is_string($in['action'])) {
        return $error('invalid_parameter');
    }
    foreach (['seat'=>8,'count'=>9,'revision'=>PHP_INT_MAX] as $name=>$max) {
        if (array_key_exists($name,$in) && (!is_int($in[$name]) || $in[$name]<0 || $in[$name]>$max)) {
            return $error('invalid_parameter');
        }
    }
    if (isset($in['choice']) && (!is_int($in['choice']) || $in['choice']< -1 || $in['choice']>7)) { return $error('invalid_parameter'); }
    foreach (['response'=>1000,'action'=>16,'guid'=>32,'session'=>32,'attemptkey'=>64] as $name=>$max) {
        if (array_key_exists($name,$in) && (!is_string($in[$name]) || strlen($in[$name])>$max)) { return $error('invalid_parameter'); }
    }
    foreach (['sessionkeys','avatarids'] as $name) {
        if (array_key_exists($name,$in) && (!is_array($in[$name]) || !\mmogame_has_list_keys($in[$name]) || count($in[$name])>9)) {
            return $error('invalid_parameter');
        }
    }
    $id = $in['id'];
    $action = $in['action'];
    if ($action==='admit' && true!==mmogame_validate_game_session($id,$in['session']??'')) { return $error('invalid_session'); }
    try {
        $service = new MmoGame_Snakes_Service(new MmoGame_Snakes_Store());
        $out = $action==='admit'
            ? $service->admit($id,$in['guid']??'',$in['count']??0)
            : $service->play($id,$action,$in['sessionkeys']??[],$in['seat']??0,$in['attemptkey']??'',
                $in['revision']??0,$in['choice']??-1,$in['response']??'',$in['avatarids']??[]);
        return new WP_REST_Response(['data'=>$out],200);
    } catch (Throwable $e) {
        return $error('storage_error');
    }
}
add_action('rest_api_init',static function() {
    register_rest_route('octopus-learning-games/v1','/snakes',[
        'methods'=>'POST','permission_callback'=>'mmogame_wordgame_permission','callback'=>'mmogame_snakes_request',
    ]);
});
