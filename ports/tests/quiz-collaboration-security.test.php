<?php
if(PHP_SAPI!=='cli')exit(1);
define('ABSPATH',__DIR__.'/');
$root=rtrim($argv[1],'/\\');
require_once $root.'/type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-security.php';
use OLG\Collaboration\Security;
function check($condition,$name){if(!$condition)throw new RuntimeException($name);}
function wp_salt($scheme){return 'test-only-isolated-salt';}
check(Security::peer('127.0.0.1')==='127.0.0.1','IPv4');
check(Security::peer('::ffff:127.0.0.1')==='127.0.0.1','Mapped loopback canonicalized');
check(Security::peer('bad')===null,'Invalid peer');
check(Security::transport(true,'203.0.113.1','https://example.test','https://example.test/wp-json/'),'HTTPS allowed');
check(!Security::transport(false,'203.0.113.1','http://example.test','http://example.test/wp-json/'),'Public HTTP rejected');
check(!Security::transport(false,'127.0.0.1','http://example.test','http://example.test/wp-json/'),'Loopback proxy to public site rejected');
check(Security::transport(false,'127.0.0.1','http://localhost/site','http://localhost/site/wp-json/'),'WAMP loopback');
check(!Security::transport(false,'127.0.0.1','http://localhost.evil.test','http://localhost.evil.test/wp-json/'),'No suffix spoofing');
check(!Security::transport(true,null,'https://example.test','https://example.test/wp-json/'),'No usable peer');
class MockRate {
    public $prefix='wp_',$last_error='';
    public $rows=[],$fail=false;
    public function prepare($sql,...$params){return [$sql,$params];}
    public function query($q){
        if($this->fail)return false;
        [$sql,$args]=$q;
        if(str_starts_with($sql,'DELETE')){foreach($this->rows as $k=>$r)if($r[1]<=$args[1])unset($this->rows[$k]);return 1;}
        [$table,$key,$expires,$max]=$args;
        $prior=$this->rows[$key][0]??0;
        $this->rows[$key]=[min($prior+1,$max),$expires];return 1;
    }
    public function get_var($q){return $this->rows[$q[1][1]][0]??null;}
}
$wpdb=new MockRate();
$secret=str_repeat('a',64);
for($i=0;$i<120;$i++)check(Security::allow(10,'192.0.2.1',$secret,'sync',600),'Normal station requests');
check(!Security::allow(10,'192.0.2.1',$secret,'sync',600),'Station quota');
check(Security::allow(10,'192.0.2.1',str_repeat('b',64),'sync',600),'Separate station on school NAT');
check(Security::allow(11,'192.0.2.1',$secret,'sync',600),'Separate activity');
check(Security::allow(10,'192.0.2.1',$secret,'sync',660),'Fresh window');
foreach(array_keys($wpdb->rows) as $key)check(preg_match('/^[a-f0-9]{64}$/D',$key)===1&&!str_contains($key,$secret),'Only HMAC bucket keys');
$wpdb->fail=true;
try{Security::allow(10,'192.0.2.1',$secret,'join',660);throw new LogicException('Storage failure accepted');}
catch(RuntimeException $e){check($e->getMessage()!=='Storage failure accepted','Storage fails closed');}
echo "PASS: Secure transport, canonical peer, hashed atomic bucket contract, school NAT separation, window rollover, fail closed\n";

// Exercise the actual REST callback before touching the gameplay store.
class WP_REST_Request {
    public function __construct(private array $body){}
    public function get_body(){return json_encode($this->body);}
    public function get_json_params(){return $this->body;}
}
class WP_REST_Response {
    public array $headers=[];
    public function __construct(public array $data,public int $status){}
    public function header($name,$value){$this->headers[$name]=$value;}
}
function add_action(...$args){}
function mmogame_quiz_collaboration_enabled(){return true;}
function mmogame_validate_game_session($id,$session){return $session==='valid';}
function sanitize_text_field($s){return $s;}
function wp_unslash($s){return $s;}
function is_ssl(){return ($GLOBALS['test_ssl']??false);}
function home_url(){return 'https://example.test/';}
function rest_url(){return 'https://example.test/wp-json/';}
require_once $root.'/type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-rest.php';
$wpdb=new MockRate();
$_SERVER['REMOTE_ADDR']='192.0.2.9';$_SERVER['HTTP_X_FORWARDED_PROTO']='https';
$base=['id'=>9,'session'=>'valid','secret'=>$secret,'action'=>'sync'];
$r=mmogame_quiz_collaboration_request(new WP_REST_Request($base));
check($r->status===403&&$r->data['data']['errorcode']==='secure_transport_required','Forwarded header cannot grant HTTPS');
$test_ssl=true;
$r=mmogame_quiz_collaboration_request(new WP_REST_Request(array_replace($base,['session'=>'invalid'])));
check($r->data['data']['errorcode']==='invalid_session','Invalid launch rejected');
$now=time();
foreach([$now,$now+60] as $at)for($i=0;$i<120;$i++)check(Security::allow(9,'192.0.2.9',$secret,'sync',$at),'Fill rate window');
$r=mmogame_quiz_collaboration_request(new WP_REST_Request($base));
check($r->status===429&&$r->data['data']['errorcode']==='rate_limited'&&
    isset($r->headers['Retry-After'])&&$r->headers['Cache-Control']==='no-store, private','REST 429 and no-store');
echo "PASS: REST transport, session check and rate-limit response before game transaction\n";
