<?php
// CLI-only isolated contract checks; no WordPress database is opened.
if ( PHP_SAPI !== 'cli' ) { exit( 1 ); }
define( 'ABSPATH', __DIR__ );
define( 'DB_NAME', 'mock_database' );
foreach ( array('INT'=>'int','TEXT'=>'text','RAW'=>'raw','ALPHANUM'=>'alphanum','ALPHANUMEXT'=>'alphanumext','FLOAT'=>'float','ALPHA'=>'alpha') as $name=>$value ) {
	define( 'MMOGAME_TYPE_' . $name, $value );
}
define( 'MMOGAME_VALUE_IS_REQUIRED', 1 );
define( 'MMOGAME_VALUE_IS_OPTIONAL', 2 );
define( 'MMOGAME_VALUE_IS_DEFAULT', 3 );
function esc_html( $value ) { return $value; }
function wp_unslash( $value ) { return $value; }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function wp_strip_all_tags( $value ) { return strip_tags( preg_replace( '~<(script|style)\b[^>]*>.*?</\1>~is', '', $value ) ); }
function wp_kses_post( $value ) { return $value; }
function add_action( ...$args ) {}
function mmogame_feedback_schema_ready(): bool { return true; }
function check( $condition, string $message ): void {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
}
class MockWpdb {
	public bool $locked = false;
	public function prepare( $query, ...$args ) { return $query; }
	public function get_var( $query ) {
		if ( strpos( $query, 'GET_LOCK' ) !== false ) { $this->locked = true; return '1'; }
		if ( strpos( $query, 'RELEASE_LOCK' ) !== false ) { $this->locked = false; return '1'; }
		return null;
	}
}
$wpdb = new MockWpdb();
class MmoGame_Database_WordPress {
	public string $prefix = 'wp_';
	public static array $attempts = array();
	public function get_record_select( $table, $where, $params, $fields = '*' ): ?stdClass {
		if ( $table === 'mmogame_quiz_attempts' ) {
			$row = self::$attempts[$params[3]] ?? null;
			return $row && (int) $row->mmogameid === $params[0] && (int) $row->numgame === $params[1] && (int) $row->auserid === $params[2] ? clone $row : null;
		}
		if ( $table === 'mmogame_qb_questions' ) { return (object) array('qtype'=>'multichoice'); }
		if ( $table === 'mmogame_qb_questions_answers' && (int) $params[0] === 10 && in_array((int) $params[1],array(20,21),true) ) {
			return (object) array('id'=>$params[1],'fraction'=> (int) $params[1] === 20 ? 0 : 1, 'feedback'=>'<p>Εξήγηση</p><script>NO</script>');
		}
		return null;
	}
}
class MmoGame {
	public static array $actors = array();
	public static bool $enabled = true;
	public static int $state = 1;
	public static int $writes = 0;
	protected int $userid = 0;
	private MmoGame_Database_WordPress $db;
	public function __construct($db) { $this->db = $db; }
	public static function get_auser_from_sessionkey($db,$key) { return self::$actors[$key] ?? null; }
	public static function create($db,$id) { return new MmoGame_Quiz_Split($db); }
	public function get_rgame() { return (object) array('enabled'=>1, 'specificfeedback'=>self::$enabled ? 1 : 0); }
	public function get_db() { return $this->db; }
	public function get_id(): int { return 1; }
	public function get_numgame(): int { return 2; }
	public function get_auserid(): int { return $this->userid; }
	public function get_state(): int { return self::$state; }
	public function get_statetime(): float { return 0; }
	public function login_user($actor) { $this->userid = (int) $actor->id; }
	public function set_answer_mode(&$ret,$key,$answer,$start,$time,$answerid,$tool) {
		$row = MmoGame_Database_WordPress::$attempts[$key];
		$row->timeanswer = $time; $row->useranswerid = $answerid; $row->iscorrect = $answerid === 21 ? 1 : 0; ++self::$writes;
		return $row;
	}
}
class MmoGame_Quiz_Split extends MmoGame {}
class MmoGame_Quiz_Get_Attempts_Split {
	public static int $calls = 0;
	public static function execute($key) { ++self::$calls; return array('state'=>1,'attemptkeys'=>array('new')); }
}
$root = rtrim( $argv[1] ?? dirname(__DIR__) . '/files', '/\\' );
foreach ( array('invalid-parameter-exception','external-value','external-function-parameters','external-single-structure','external-multiple-structure','external-api') as $name ) {
	require_once $root . '/classes/local/rest/class-mmogame-' . $name . '.php';
}
require_once $root . '/type/quiz/classes/local/class-mmogame-quiz-feedback.php';
require_once $root . '/type/quiz/classes/external/class-mmogame-quiz-send-answers-split.php';
$session = str_repeat('a',64); $other = str_repeat('b',64); $foreign = str_repeat('c',64);
$key = str_repeat('d',64); $key2 = str_repeat('e',64);
MmoGame::$actors = array(
	$session => (object) array('id'=>1,'mmogameid'=>1,'kind'=>'guid','instanceid'=>10),
	$other => (object) array('id'=>2,'mmogameid'=>1,'kind'=>'guid','instanceid'=>10),
	$foreign => (object) array('id'=>3,'mmogameid'=>1,'kind'=>'guid','instanceid'=>20)
);
function attempt($id,$key) { return (object) array('id'=>$id,'mmogameid'=>1,'numgame'=>2,'auserid'=>1,'queryid'=>10,'attemptkey'=>$key,'timeanswer'=>0,'useranswerid'=>null,'iscorrect'=>null); }
MmoGame_Database_WordPress::$attempts = array($key=>attempt(1,$key),$key2=>attempt(2,$key2));
function send_answer($session,$key,$answer,$return,$feedback=1,$tools=0) {
	return MmoGame_Quiz_Send_Answers_Split::execute($session,$key,(string)$answer,'100','101',$return,(string)$tools,$feedback);
}
$r=send_answer($session,$key,20,$session);
check(($r['specificfeedback']??'')==='Εξήγηση','Wrong-answer feedback must be plain text');
check(($r['feedbacksaved']??0)===1 && !isset($r['attemptkeys']) && MmoGame_Quiz_Get_Attempts_Split::$calls===0,'Feedback-only must not fetch questions');
check(MmoGame::$writes===1 && !$wpdb->locked,'First write and lock release');
$r=send_answer($session,$key,20,$session);
check(MmoGame::$writes===1 && ($r['feedbacksaved']??0)===1,'Same-answer retry must not grade again');
check(isset(send_answer($session,$key,21,$session)['errorcode']),'Changed answer retry refused');
check(isset(send_answer($other,$key2,20,$session)['errorcode']),'Different seat feedback refused');
check(isset(send_answer($session,$key2,20,$foreign,0)['errorcode']),'Foreign station refused');
check(isset(send_answer($session,$key2,99,$session)['errorcode']),'Foreign answer ID refused');
MmoGame::$enabled=false;
check(isset(send_answer($session,$key2,20,$session)['errorcode']),'Disabled feedback refused');
MmoGame::$enabled=true; MmoGame::$state=0;
check(isset(send_answer($session,$key2,20,$session)['errorcode']),'Stopped game refused');
MmoGame::$state=1;
$r=send_answer($session,$key2,21,$session);
check(($r['specificfeedback']??null)==='' && MmoGame::$writes===2,'Correct response has no explanation per Moodle convention');
$schema=MmoGame_Quiz_Send_Answers_Split::execute_parameters();
$clean=MmoGame_External_Api::validate_parameters($schema,array('sessionkeys'=>$session,'attemptkeys'=>$key,'answers'=>'20','timestarts'=>'100','timeanswers'=>'101','returnsessionkey'=>$session,'tools'=>'0'));
check($clean['feedbackonly']===0,'Legacy requests default to normal mode');
require_once $root . '/admin/class-mmogame-gift-importer.php';
require_once $root . '/admin/class-mmogame-gift-exporter.php';
$importer=(new ReflectionClass('MmoGame_Gift_Importer'))->newInstanceWithoutConstructor();
$exporter=(new ReflectionClass('MmoGame_Gift_Exporter'))->newInstanceWithoutConstructor();
$escape=new ReflectionMethod($exporter,'gift_escape_text'); $escape->setAccessible(true);
$parse=new ReflectionMethod($importer,'parse_answers_block'); $parse->setAccessible(true);
$answer='A # B'; $feedback="Εξήγηση # 2\n{δοκιμή}";
$line='~'.$escape->invoke($exporter,$answer).'#'.$escape->invoke($exporter,$feedback);
$data=$parse->invoke($importer,$line);
check($data[0]['answertext']===$answer && $data[0]['feedback']===$feedback,'GIFT answer/feedback round-trip');
echo "PASS: PHP mock REST, feedback, default parameters and GIFT contract checks\n";
$outer = MmoGame_Quiz_Feedback::with_lock( new MmoGame_Database_WordPress(), 1, function () use ( $wpdb ) {
	check( $wpdb->locked, 'Outer game lock held' );
	$inner = MmoGame_Quiz_Feedback::with_lock( new MmoGame_Database_WordPress(), 1, function () use ( $wpdb ) {
		check( $wpdb->locked, 'Nested Split fetch reuses lock' );
		return ['ok'=>true];
	} );
	check( $inner['ok'] && $wpdb->locked, 'Nested call must not release outer lock' );
	return $inner;
} );
check( $outer['ok'] && !$wpdb->locked, 'Outer lock released' );
echo "PASS: nested Split answer / attempt lock ownership\n";
