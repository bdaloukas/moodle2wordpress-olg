<?php
require_once __DIR__.'/wp-platform-stubs.php';
/** Isolated request, legacy session and shared persistence regression tests. */
if ( PHP_SAPI !== 'cli' ) { exit( 1 ); }
define( 'ABSPATH', __DIR__ . '/' );
$root = rtrim( $argv[1], '/\\' );
function __( $message, $domain = '' ) { return $message; }
function is_user_logged_in() { return $GLOBALS['logged_in'] ?? false; }
function wp_verify_nonce( $nonce, $action ) { return 'valid-nonce' === $nonce && 'wp_rest' === $action; }
function get_transient( $key ) { return $GLOBALS['tokens'][ $key ] ?? false; }
class WP_Error {
	public string $code;
	public function __construct( $code, $message, $data ) { $this->code = $code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
class WP_REST_Request {
	private $body;
	private string $header;
	public function __construct( $body, string $header = '' ) { $this->body = $body; $this->header = $header; }
	public function get_json_params() { return $this->body; }
	public function get_header( $name ) { return $this->header; }
}
function check( $condition, string $message ): void {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
}
class MmoGame_Database {
	public static array $games = array();
	public static array $users = array();
	public static array $palettes = array();
	public static array $avatars = array();
	public static int $reads = 0;
	public function get_record_select( $table, $where, $values, $fields = '*' ): ?stdClass {
		if ( 'mmogame' === $table ) { return self::$games[ $values[0] ] ?? null; }
		if ( 'mmogame_aa_users_guid' === $table ) { return (object) array( 'id'=>10 ); }
		if ( 'mmogame_aa_users' === $table ) {
			++self::$reads;
			foreach ( self::$users as $row ) {
				if ( strpos( $where, 'sessionkey' ) !== false && $row->sessionkey === $values[0] &&
					( ! isset( $values[1] ) || $row->sessionexpires >= $values[1] ) ) { return clone $row; }
				if ( strpos( $where, 'splitnum' ) !== false && $row->mmogameid === $values[0] &&
					$row->kind === $values[1] && $row->instanceid === $values[2] && $row->splitnum === $values[3] ) { return clone $row; }
				if ( 'id=?' === $where && $row->id === $values[0] ) { return clone $row; }
			}
		}
		return null;
	}
	public function update_record( $table, $values ): void {
		check( 'mmogame_aa_users' === $table, 'unexpected update' );
		foreach ( $values as $key=>$value ) { self::$users[ $values['id'] ]->$key = $value; }
	}
	public function get_records_select( $table, $where, $values = null, $sort = '' ): array {
		if ( 'mmogame_aa_colorpalettes' === $table ) { return self::$palettes; }
		if ( 'mmogame_aa_avatars' === $table ) { return self::$avatars; }
		check( 'mmogame_aa_users' === $table && 'mmogameid=? AND kind=? AND instanceid=?' === $where, 'unscoped user read' );
		return array_filter( self::$users, static function ( $row ) use ( $values ) {
			return $row->mmogameid === $values[0] && $row->kind === $values[1] && $row->instanceid === $values[2];
		} );
	}
}
class MmoGame_Database_WordPress extends MmoGame_Database {}
require_once $root . '/classes/local/rest/quiz-permission.php';
function actor( int $id, int $game, int $instance, int $seat, string $char ): stdClass {
	return (object) array( 'id'=>$id, 'mmogameid'=>$game, 'kind'=>'guid', 'instanceid'=>$instance,
		'splitnum'=>$seat, 'sessionkey'=>str_repeat( $char, 64 ), 'sessionexpires'=>time()+3600 );
}
function game( string $mode, int $enabled = 1, string $type = 'quiz' ): stdClass {
	return (object) array( 'type'=>$type, 'mode'=>$mode, 'enabled'=>$enabled, 'numgame'=>1 );
}
MmoGame_Database::$games = array( 1=>game('alone'), 2=>game('split'), 3=>game('aduel'), 4=>game('alone',0), 5=>game('alone',1,'anagram') );
MmoGame_Database::$users = array(
	1=>actor(1,1,10,0,'a'), 2=>actor(2,2,10,0,'b'), 3=>actor(3,2,10,1,'c'),
	4=>actor(4,2,11,0,'d'), 5=>actor(5,3,10,0,'e'), 6=>actor(6,4,10,0,'f'),
	7=>actor(7,2,10,9,'1'), 8=>actor(8,5,10,0,'2'),
);
$a=str_repeat('a',64); $b=str_repeat('b',64); $c=str_repeat('c',64); $d=str_repeat('d',64);
$e=str_repeat('e',64); $f=str_repeat('f',64); $token=str_repeat('L',32); $split=str_repeat('S',32);
$GLOBALS['tokens'] = array( 'mmogame_session_'.$token=>array('mmogameid'=>1), 'mmogame_session_'.$split=>array('mmogameid'=>2) );
function permitted( string $method, array $args, bool $expected, string $nonce = '' ): void {
	$result = mmogame_rest_permission_callback( new WP_REST_Request( array('methodname'=>$method,'args'=>$args), $nonce ) );
	check( $expected ? true === $result : $result instanceof WP_Error, $method . ' permission mismatch' );
}
$start='mmogame_start_session'; $starts='mmogame_start_sessions';
$get='mmogame_quiz_get_attempt'; $set='mmogame_quiz_set_answer'; $score='mmogame_quiz_get_highscore';
$read='mmogame_quiz_get_attempts_split'; $write='mmogame_quiz_send_answers_split';
permitted($start,['mmogameid'=>1,'session'=>$token],true);
permitted($start,['mmogameid'=>'1','id'=>1,'session'=>$token],true);
permitted($starts,['mmogameid'=>2,'session'=>$split],true);
permitted($start,['mmogameid'=>2,'session'=>$split],false);
permitted($starts,['mmogameid'=>1,'session'=>$token],false);
permitted($start,['mmogameid'=>2,'id'=>1,'session'=>$token],false);
permitted($start,['id'=>1,'session'=>$token],false);
permitted($start,['mmogameid'=>1,'sessionkey'=>$a],false);
permitted($start,['mmogameid'=>1,'session'=>$token,'sessionkey'=>$a],false);
foreach ( [-1,0,1.0,true,[],null,'01','1e0','999999999999999999999999999'] as $bad ) {
	permitted($start,['mmogameid'=>$bad,'session'=>$token],false);
}
permitted($get,['session'=>$token],false);
permitted($get,['sessionkey'=>$a],true);
MmoGame_Database::$games[1]->numgame=0;
permitted($start,['mmogameid'=>1,'session'=>$token],false);
permitted($get,['sessionkey'=>$a],false);
MmoGame_Database::$games[1]->numgame=1;
permitted($get,['sessionkey'=>$a,'session'=>str_repeat('X',32)],true);
permitted($set,['sessionkey'=>$e],true);
permitted($score,['sessionkey'=>$e],true);
permitted($get,['sessionkey'=>$b],false);
permitted($get,['sessionkey'=>$a,'mmogameid'=>2],false);
permitted($get,['sessionkey'=>$f],false);
permitted($get,['sessionkey'=>str_repeat('2',64)],false);
permitted($get,['sessionkey'=>[$a]],false);
permitted($get,['sessionkey'=>$a."\n"],false);
permitted($get,['sessionkey'=>$a,'sessionkeys'=>$b],false);
permitted($read,['sessionkeys'=>$b.','.$c],true);
permitted($read,['sessionkeys'=>$b.','.$b],false);
permitted($read,['sessionkeys'=>$b.','.$d],false);
permitted($read,['sessionkeys'=>$b.','.$a],false);
permitted($read,['sessionkeys'=>str_repeat('1',64)],false);
permitted($read,['sessionkeys'=>$b.','],false);
permitted($read,['sessionkeys'=>implode(',',array_fill(0,10,$b))],false);
permitted($write,['sessionkeys'=>$b.','.$b,'returnsessionkey'=>$c],true);
permitted($write,['sessionkeys'=>$b,'returnsessionkey'=>$d],false);
permitted($write,['sessionkeys'=>$b],false);
permitted($write,['sessionkeys'=>implode(',',array_fill(0,101,$b)),'returnsessionkey'=>$c],false);
permitted('mmogame_unknown',['sessionkey'=>$a],false);
permitted($get.'<b>',['sessionkey'=>$a],false);
check( is_wp_error( mmogame_rest_permission_callback( new WP_REST_Request( ['methodname'=>[$get],'args'=>[]] ) ) ), 'nonstring method rejected' );
check( is_wp_error( mmogame_rest_permission_callback( new WP_REST_Request( ['methodname'=>$get,'args'=>[$a]] ) ) ), 'nonobject args rejected' );
$GLOBALS['logged_in']=true;
permitted($get,['sessionkey'=>$a],false);
permitted($get,['sessionkey'=>$a],true,'valid-nonce');
$GLOBALS['logged_in']=false;
MmoGame_Database::$users[1]->sessionexpires = time()-1;
permitted($get,['sessionkey'=>$a],false);
MmoGame_Database::$users[1]->sessionexpires = time()+3600;
permitted($get,['sessionkey'=>$a],true);
MmoGame_Database::$users[1]->sessionkey = str_repeat('9',64);
permitted($get,['sessionkey'=>$a],false);
check(true === mmogame_validate_game_session(1,$token),'shared admission token');
check(is_wp_error(mmogame_validate_game_session(1,[$token])),'malformed token');
echo "PASS: Quiz method-specific authorization, mode, enabled flag, identifier, nonce, bounded split credentials and live expiration/revocation\n";

// Exercise the actual legacy session manager and avatar selector.
require_once $root . '/classes/local/class-mmogame.php';
class MmoGame_External_Api {}
require_once $root . '/classes/external/class-mmogame-start-session.php';
class TestGame extends MmoGame {
	public array $available = array();
	public ?stdClass $preferred = null;
	public function __construct() { $this->db = new MmoGame_Database_WordPress(); $this->rgame = (object) array('id'=>2); }
	public function get_avatars( ?int $auserid ): array { return $this->available; }
	public function get_avatar_info( int $auserid, bool $computepalette = true, bool $create = false ): ?stdClass { return $this->preferred; }
	public function append_json( array &$ret, ?stdClass $attempt, string $subcommand = '' ): ?stdClass { return null; }
}
$game = new TestGame();
$selector = new ReflectionMethod( MmoGame_Start_Session::class, 'compute_avatars' );
$selector->setAccessible(true);
$result = array();
$selector->invokeArgs(null,[$game,1,4,&$result]);
check($result['avatarids']===[] && $result['avatars']===[],'empty avatars');
$game->available=[42=>'avatar.svg']; $result=[];
$selector->invokeArgs(null,[$game,1,4,&$result]);
check($result['avatarids']===[42] && $result['avatars']===['avatar.svg'],'single available avatar');
$game->available=[42=>'avatar.svg',43=>'preferred.svg']; $game->preferred=(object)['avatarid'=>43]; $result=[];
$selector->invokeArgs(null,[$game,1,4,&$result]);
check($result['avatarids']===[43,42] && $result['avatars']===['preferred.svg','avatar.svg'],'preferred avatar first, no duplicates');
$db=new MmoGame_Database_WordPress();
$old=MmoGame_Database::$users[2]->sessionkey;
MmoGame_Database::$users[2]->sessionexpires=time()-1;
$rec=MmoGame::get_auser_from_db($db,2,'guid',10,true,0);
check($rec->id===2 && $rec->sessionkey!==$old && $rec->sessionexpires>time(),'expired legacy seat rotates, same user ID');
check(MmoGame::get_auser_from_db($db,2,'guid',10,true,0)->sessionkey===$rec->sessionkey,'active legacy key retained');
check($game->get_ausers_split('guid','device')===[2,3,7],'split user lookup scoped to game');
$game->preferred=null;
foreach ([[],[(object)['id'=>20,'colorsort1'=>1,'colorsort2'=>2,'colorsort3'=>3,'colorsort4'=>4,'colorsort5'=>5]]] as $pals) {
	MmoGame_Database::$palettes=$pals;
	foreach ([0,1,6] as $requested) {
		$sessions=[]; $chosen=[]; $avatars=[]; $max=0;
		$game->start_sessions(2,$requested,0,$sessions,$chosen,$avatars,$max,'guid','device');
		check(count($chosen)===min(count($pals),$requested) && count($sessions)===2,'bounded split palette selection');
	}
}
echo "PASS: legacy seat renewal, scoped users, avatar and split palette edge cases\n";

require_once $root . '/classes/local/wordgame/class-mmogame-wordgame-store.php';
class StoreMock extends MmoGame_Wordgame_Store {
	public stdClass $seat;
	public function __construct() { $this->prefix='wp_'; $this->seat=actor(77,2,10,0,'7'); }
	protected function row( string $sql, array $args ): ?stdClass {
		if ( strpos($sql,'WHERE guid=')!==false ) { return (object)['id'=>10]; }
		check(strpos($sql,'sessionexpires')!==false,'seat expiry is read');
		return clone $this->seat;
	}
	protected function insert( string $name, array $values ): int { throw new RuntimeException('unexpected duplicate identity or seat'); }
	protected function update( string $name, int $id, array $values ): void {
		check($name==='_aa_users' && $id===77,'same wordgame seat');
		foreach ($values as $k=>$v) { $this->seat->$k=$v; }
	}
}
$store=new StoreMock();
$key=$store->seat->sessionkey;
check($store->start_seat(2,'device',0)->sessionkey===$key,'active wordgame key retained');
$store->seat->sessionexpires=time()-1;
$renew=$store->start_seat(2,'device',0);
check($renew->id===77 && $renew->sessionkey!==$key && $renew->sessionkey===$store->seat->sessionkey && $renew->sessionexpires>time(),'expired wordgame key rotated without changing result owner');
echo "PASS: shared wordgame seat renewal and stable result owner\n";
