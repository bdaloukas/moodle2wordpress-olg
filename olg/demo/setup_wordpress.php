<?php
/**
 * CLI ONLY: new synthetic games/pages on an explicitly disposable loopback site.
 * Uses the plugin's own database adapter, state seeding and classroom service.
 * Never modifies or deletes any existing game/page/account.
 */
if (PHP_SAPI !== 'cli') { exit(1); }
function olg_demo_fail($message) {
    fwrite(STDERR, "Demo setup stopped: ".$message.PHP_EOL);
    exit(1);
}
function olg_demo_loopback_url($value) {
    $parts = parse_url($value);
    return is_array($parts) && in_array(strtolower($parts['scheme']??''), ['http','https'], true)
        && in_array(strtolower($parts['host']??''), ['localhost','127.0.0.1','[::1]','::1'], true)
        && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['query']) && !isset($parts['fragment']);
}
function olg_demo_local_db($value) {
    return is_string($value) && preg_match('/^(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]{1,5})?$/D', $value);
}
try {
    $req=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    if (($req['disposable']??false)!==true || !preg_match('/^[a-f0-9]{12}$/D',$req['token']??'')) {
        olg_demo_fail('Explicit disposable local site consent is required.');
    }
    $root=realpath($req['root']??'');
    if(!$root || !is_readable($root.'/wp-load.php') || !is_readable($root.'/wp-config.php')) {
        olg_demo_fail('Select a folder containing wp-load.php and wp-config.php.');
    }
    // Fail closed on remote/dynamic DB configuration before WordPress connects.
    $config=file_get_contents($root.'/wp-config.php');
    if(!preg_match("/define\s*\(\s*['\"]DB_HOST['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*\)/i",$config,$host)
       || !olg_demo_local_db($host[1])) olg_demo_fail('wp-config.php must contain a literal loopback DB_HOST.');
    unset($config,$host);
    define('WP_USE_THEMES',false);
    require $root.'/wp-load.php';
    if (!defined('DB_HOST') || !olg_demo_local_db(DB_HOST) || !olg_demo_loopback_url(home_url()) || !olg_demo_loopback_url(site_url())) {
        olg_demo_fail('Both WordPress URLs and database must be on loopback.');
    }
    if (!function_exists('mmogame_shortcode') || !defined('MMOGAME_VERSION') ||
        version_compare(MMOGAME_VERSION,'1.12.0','<') || !mmogame_feedback_schema_ready()) {
        olg_demo_fail('Activate Octopus Learning Games 1.12.0 or later and complete its database upgrade first.');
    }
    require_once MMOGAME_DIR.'db/install-seed.php';
    global $wpdb;
    $wpdb->suppress_errors(true);
    $token=$req['token'];
    $label='OLG Demo '.$token;
    $base=rtrim(home_url(),'/');
    $now=time();
    $db=mmogame_seed_db();
    $insert=static function($table,$data)use($db) {
        $id=$db->insert_record($table,$data);
        if(!is_numeric($id)||(int)$id<1)throw new RuntimeException('Insert failed.');
        return (int)$id;
    };
    $categories=[];
    foreach(['words','quiz'] as $kind){
        $categories[$kind]=$insert('mmogame_qb_questioncategories',['name'=>$label.' '.$kind,'parent'=>0]);
    }
    foreach($req['words'] as $item){
        $id=$insert('mmogame_qb_questions',['name'=>$label.' word '.$item[0],'questiontext'=>$item[1],
            'qtype'=>'shortanswer','generalfeedback'=>'','questioncategoryid'=>$categories['words'],'timecreated'=>$now,'timemodified'=>$now]);
        $insert('mmogame_qb_questions_answers',['questionid'=>$id,'answertext'=>$item[0],'fraction'=>1,'feedback'=>'Correct!']);
    }
    foreach($req['quiz'] as $i=>$item){
        $id=$insert('mmogame_qb_questions',['name'=>$label.' quiz '.($i+1),'questiontext'=>$item[0],
            'qtype'=>'multichoice','generalfeedback'=>'','questioncategoryid'=>$categories['quiz'],'timecreated'=>$now,'timemodified'=>$now]);
        for($a=0;$a<4;$a++){
            $insert('mmogame_qb_questions_answers',['questionid'=>$id,'answertext'=>$item[$a+1],'fraction'=>$a===0?1:0,'feedback'=>$a===0?'Correct!':$item[$a+4]]);
        }
    }
    $spec=[
        'quiz-split-2'=>['quiz','split','quiz'],'quiz-split-4'=>['quiz','split','quiz'],
        'appearance'=>['quiz','split','quiz'],'multiinput'=>['quiz','split','quiz'],'feedback'=>['quiz','split','quiz'],
        'quiz'=>['quiz','alone','quiz'],'anagram'=>['anagram','alone','words'],'crossword'=>['crossword','alone','words'],
        'hangman'=>['hangman','alone','words'],'pwn'=>['pwn','alone',null],'snakes'=>['snakes','alone','quiz'],
        'syllable'=>['syllable','alone','words'],'wordsearch'=>['wordsearch','alone','words'],
        'quiz-majority'=>['quiz','majority','quiz'],'quiz-unanimity'=>['quiz','unanimity','quiz'],'quiz-arguegraph'=>['quiz','arguegraph','quiz']
    ];
    $pages=[];$skipped=[];$stations=[];
    foreach($spec as $key=>[$type,$mode,$bank]){
        $collab=$type==='quiz'&&in_array($mode,['majority','unanimity','arguegraph'],true);
        if($collab&&!mmogame_quiz_collaboration_enabled()){
            $skipped[]=['id'=>$key,'reason'=>'Quiz collaboration schema is not ready.'];continue;
        }
        try {
            // PWN generates arithmetic puzzles internally. Its admission service
            // deliberately rejects a game associated with a question bank.
            $id=$insert('mmogame',['name'=>$label.' '.$key,'qbank'=>$bank===null?'':'WordPress','qbankparams'=>$bank===null?'':(string)$categories[$bank],
              'subcategories'=>0,'modeparams'=>'','selection'=>'heuristic','numgame'=>1,'type'=>$type,'mode'=>$mode,
              'kinduser'=>'guid','enabled'=>1,'striptags'=>0,'specificfeedback'=>1]);
            mmogame_seed_insert_state($id);
            if($collab){
                $svc=new \OLG\Collaboration\Service(new \OLG\Collaboration\Store());
                $n=$mode==='arguegraph'?2:1;
                $size=$mode==='majority'?3:2;
                $res=$svc->teacher($id,1,0,'configure',['stations'=>$n,'questions'=>8,'strategy'=>'max_disagreement_min_moves']);
                if(empty($res['ok']))throw new RuntimeException('Configure failed.');
                $state=$svc->inspect($id)['state'];
                for($i=0;$i<$n;$i++){
                    $secret=bin2hex(random_bytes(32));
                    $res=$svc->player($id,['period'=>1,'secret'=>$secret,'action'=>'join','code'=>$state['joincode'],'size'=>$size]);
                    if(empty($res['view']))throw new RuntimeException('Enrollment failed.');
                    if($i===0)$stations[$key]=['id'=>$id,'secret'=>$secret];
                }
                $state=$svc->inspect($id)['state'];
                $res=$svc->teacher($id,1,$state['teacherrevision'],'start');
                if(empty($res['ok']))throw new RuntimeException('Start failed.');
            }
            $page=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>$label.' '.$key,
                'post_name'=>'olg-demo-'.$token.'-'.$key,'post_content'=>'[octopus_learning_games id="'.$id.'"]'],true);
            if(is_wp_error($page)||!$page)throw new RuntimeException('Page creation failed.');
            $pages[$key]=['page_id'=>(int)$page,'game_id'=>$id];
            fwrite(STDERR,'Created demonstration page: '.(int)$page.' ('.$key.')'.PHP_EOL);
        }catch(Throwable $e){
            // A partial demo remains for manual inspection; never delete existing data.
            $skipped[]=['id'=>$key,'reason'=>'Native provisioning failed; inspect this local demo game.'];
            unset($stations[$key]);
        }
    }
    if(!$pages)olg_demo_fail('No pages were created. Check plugin activation and database schema.');
    echo 'OLG_DEMO_RESULT='.json_encode(['base_url'=>$base,'token'=>$token,'pages'=>$pages,'stations'=>$stations,'skipped'=>$skipped],JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){
    olg_demo_fail('Could not provision synthetic WordPress games. Inspect the local disposable site; no automatic deletion.');
}
