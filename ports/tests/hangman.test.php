<?php
/** CLI-only logic, service, GIFT and REST contract tests; no live WordPress calls. */
if ( PHP_SAPI !== 'cli' ) { exit(1); }
define('ABSPATH', __DIR__);
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
function add_action(...$args) {}
function wp_kses_post($text) { return $text; }
function wp_strip_all_tags($text) { return strip_tags($text); }
function sanitize_text_field($text) { return trim(strip_tags($text)); }
function esc_html__($text,$domain) { return $text; }
function esc_html($text) { return $text; }
function __($text,$domain) { return $text; }
function mmogame_feedback_schema_ready() { return true; }
function mmogame_hangman_schema_ready() { return true; }
function mmogame_validate_game_session($id,$key) { return $id === 1 && $key === str_repeat('s',32); }
function is_user_logged_in() { return false; }
class WP_REST_Request {
    private $input;
    function __construct($input) { $this->input=$input; }
    function get_json_params() { return $this->input; }
}
class WP_REST_Response {
    public $data;
    function __construct($data,$status) { $this->data=$data; }
}
$root = rtrim($argv[1] ?? dirname(__DIR__).'/files','/\\');
foreach (array('rules','bank','store','service','rest') as $file) {
    require_once $root.'/type/hangman/classes/class-mmogame-hangman-'.$file.'.php';
}
check(MmoGame_Hangman_Rules::fold('Άλφα, ήλιος, ΐ')==='ΑΛΦΑ, ΗΛΙΟΣ, Ι','Greek fold');
check(MmoGame_Hangman_Rules::fold("α\u{0301}")==='Α','Decomposed accent');
check(MmoGame_Hangman_Rules::language('Αθήνα')==='el','Greek answer');
check(MmoGame_Hangman_Rules::language('New York')==='en','English phrase');
foreach (array('Α*','Α2','ABΓ','', '---','café',str_repeat('a',81)) as $bad) {
    check(MmoGame_Hangman_Rules::language($bad)===null,'Invalid word: '.$bad);
}
check(MmoGame_Hangman_Rules::mask('Αθήνα-Α','Α')==='Α___Α-Α','Repeat letters and separators');
$word=(object)array('concept'=>'CAT','clue'=>'Pet','lang'=>'en','letters'=>'','errors'=>0,'timeanswer'=>0,'iscorrect'=>0,'score'=>0,'attemptkey'=>str_repeat('a',64));
check(!MmoGame_Hangman_Rules::guess($word,'Θ'),'Foreign alphabet invalid');
check(MmoGame_Hangman_Rules::guess($word,'x') && $word->errors===1,'Incorrect letter increments');
check(!MmoGame_Hangman_Rules::guess($word,'X') && $word->errors===1,'Repeated letter no-op');
foreach (str_split('CAT') as $char) { MmoGame_Hangman_Rules::guess($word,$char); }
check($word->score===5 && $word->iscorrect===1 && $word->timeanswer>0,'Won with correct score');
check(!MmoGame_Hangman_Rules::guess($word,'Z') && $word->score===5,'Finished immutable');
$lost=(object)array('concept'=>'CAT','lang'=>'en','letters'=>'','errors'=>0,'timeanswer'=>0,'iscorrect'=>0,'score'=>0);
foreach (str_split('BDEFGH') as $char) { MmoGame_Hangman_Rules::guess($lost,$char); }
check($lost->errors===6 && $lost->score===0 && $lost->timeanswer>0 && $lost->iscorrect===0,'Loss at sixth error');
$cats=array((object)array('id'=>1,'parent'=>3),(object)array('id'=>2,'parent'=>1),(object)array('id'=>3,'parent'=>2),(object)array('id'=>4,'parent'=>0));
check(MmoGame_Hangman_Bank::categories(1,$cats,true)===array(1,2,3),'Category cycle terminates');
check(MmoGame_Hangman_Bank::categories(1,$cats,false)===array(1),'No descendants');
check(MmoGame_Hangman_Bank::categories(9,$cats,true)===array(),'Missing category');
$input=array();
foreach (array(array(1,'<p>Clue</p>','Αθήνα'),array(2,'Another','ΑΘΗΝΑ'),array(3,'Valid','CAT'),array(4,'Invalid','A*'),array(5,'','DOG')) as $r) {
    $input[]=(object)array('queryid'=>$r[0],'questiontext'=>$r[1],'answertext'=>$r[2]);
}
$pool=MmoGame_Hangman_Bank::eligible($input);
check(array_keys($pool)===array(1,3),'Deduplication and invalid clues/answers');
check(MmoGame_Hangman_Bank::choose($pool,array(1=>0,3=>10),1)->queryid===3,'Avoid repeat');
check(MmoGame_Hangman_Bank::choose($pool,array(1=>3,3=>0),0)->queryid===3,'Less practised first');

class MemoryHangmanStore extends MmoGame_Hangman_Store {
    public $rows=array(), $users=array(), $enabled=true, $playing=true, $round=1, $writes=0, $omitWords=false, $gradeFail=false;
    public function __construct() {}
    public function locked(int $gameid,callable $work): array { return $work(); }
    public function game(int $id): ?stdClass {
        if ($id!==1 && $id!==2) { return null; }
        return (object)array('id'=>$id,'numgame'=>$this->round,'type'=>'hangman','mode'=>'alone','kinduser'=>'guid','qbank'=>'WordPress','enabled'=>$this->enabled,'playstate'=>$this->playing ? 1:0);
    }
    public function player(int $id,string $key): ?stdClass {
        $p=$this->users[$key]??null;
        return $p && $p->gameid===$id ? $p:null;
    }
    public function start_player(int $id,string $guid): stdClass {
        foreach ($this->users as $p) { if ($p->gameid===$id && $p->guid===$guid) { return $p; } }
        $p=(object)array('id'=>count($this->users)+1,'guid'=>$guid,'gameid'=>$id,'sessionkey'=>bin2hex(random_bytes(32)));
        $this->users[$p->sessionkey]=$p;
        return $p;
    }
    public function latest(stdClass $game,int $user): ?stdClass {
        foreach (array_reverse($this->rows) as $row) {
            if ($row->mmogameid===$game->id && $row->numgame===$game->numgame && $row->auserid===$user) { return clone $row; }
        }
        return null;
    }
    public function completed(stdClass $game,int $user,string $key): bool {
        foreach ($this->rows as $row) {
            if ($row->mmogameid===$game->id && $row->numgame===$game->numgame && $row->auserid===$user && $row->attemptkey===$key && $row->timeanswer) { return true; }
        }
        return false;
    }
    public function new_attempt(stdClass $game,int $user,int $previous): ?stdClass {
        if ($this->omitWords) { return null; }
        $id=count($this->rows)+1;
        $row=(object)array('id'=>$id,'mmogameid'=>$game->id,'numgame'=>$game->numgame,'auserid'=>$user,'queryid'=>$previous===10?11:10,
            'attemptkey'=>bin2hex(random_bytes(32)),'concept'=>$previous===10?'Αθήνα':'CAT','clue'=>'Clue','lang'=>$previous===10?'el':'en',
            'letters'=>'','errors'=>0,'timeanswer'=>0,'iscorrect'=>0,'score'=>0);
        $this->rows[$id]=clone $row;
        return $row;
    }
    public function save_guess(stdClass $row): void { $this->rows[$row->id]=clone $row; ++$this->writes; }
    public function sync_grade(stdClass $game,int $user,string $nickname): int {
        if ($this->gradeFail) { throw new RuntimeException('mock database failure'); }
        $total=0;
        foreach ($this->rows as $row) {
            if ($row->mmogameid===$game->id && $row->numgame===$game->numgame && $row->auserid===$user) { $total+=$row->score; }
        }
        return $total;
    }
}
$store=new MemoryHangmanStore();
$service=new MmoGame_Hangman_Service($store);
$guid=str_repeat('a',32);
$store->playing=false;
check($service->play(1,'start',$guid,'','','','')['errorcode']==='game_waiting','Waiting game');
check(!$store->users,'No user created while waiting');
$store->playing=true;
$start=$service->play(1,'start',$guid,'','test','','');
$key=$start['sessionkey']; $attempt=$start['attemptkey'];
check($start['word']==='___' && !isset($start['concept']) && !isset($start['queryid']) && $start['total']===0,'No solution leak');
check($service->play(1,'start',$guid,'','','','')['attemptkey']===$attempt,'Resume does not create word');
check($service->play(1,'next','',$key,'',$attempt,'')['errorcode']==='finish_word','Cannot skip');
$other=$service->play(1,'start',str_repeat('b',32),'','','','');
check($service->play(1,'guess','',$other['sessionkey'],'',$attempt,'C')['errorcode']==='stale_attempt','Other player key forbidden');
check($service->play(2,'guess','',$key,'',$attempt,'C')['errorcode']==='invalid_session','Other game key forbidden');
check($service->play(1,'guess','',$key,'',$attempt,'X')['errors']===1,'Wrong letter');
check($service->play(1,'guess','',$key,'',$attempt,'X')['errors']===1 && $store->writes===1,'Duplicate guess avoids write');
foreach (str_split('CA') as $char) { $service->play(1,'guess','',$key,'',$attempt,$char); }
$store->gradeFail=true;
try { $service->play(1,'guess','',$key,'',$attempt,'T'); check(false,'Expected failure'); }
catch (RuntimeException $e) { check($e->getMessage()==='mock database failure','Storage failure after saved guess'); }
$store->gradeFail=false;
$won=$service->play(1,'guess','',$key,'',$attempt,'T');
check($won['total']===5 && $won['done'] && $won['won'] && $store->writes===4,'Retry recomputes rather than adding');
$next=$service->play(1,'next','',$key,'',$attempt,'');
check($next['lang']==='el' && $next['total']===5 && $next['word']==='_____' && $attempt!==$next['attemptkey'],'Next word');
check($service->play(1,'next','',$key,'',$attempt,'')['attemptkey']===$next['attemptkey'],'Duplicate next does not skip');
check($service->play(1,'guess','',$key,'',$attempt,'C')['errorcode']==='stale_attempt','Older attempt unavailable');
$store->round=2;
check($service->play(1,'guess','',$key,'',$next['attemptkey'],'Α')['errorcode']==='stale_attempt','Round isolation');
check($service->play(1,'current','',$key,'','','')['total']===0,'New round score starts at zero');
$store->enabled=false;
check($service->play(1,'current','',$key,'','','')['errorcode']==='game_unavailable','Disabled game');
$store->enabled=true; $store->round=3; $store->omitWords=true;
check($service->play(1,'current','',$key,'','','')['errorcode']==='no_words','Empty pool');
check(mmogame_hangman_request(new WP_REST_Request(array('id'=>1,'action'=>'start','session'=>'wrong')))->data['data']['errorcode']==='invalid_session','Bad launch token');
check(mmogame_hangman_request(new WP_REST_Request(array('id'=>1,'action'=>array())))->data['data']['errorcode']==='invalid_parameter','REST malformed input');
// The importer registers itself on load. Supply only a no-I/O database stub;
// the following parser tests must not use a real WordPress database.
class MmoGame_Database_WordPress {}
require_once $root.'/admin/class-mmogame-gift-importer.php';
$importer=(new ReflectionClass('MmoGame_Gift_Importer'))->newInstanceWithoutConstructor();
$method=new ReflectionMethod($importer,'parse_question_block'); $method->setAccessible(true);
$short=$method->invoke($importer,'::Capital::Capital of Greece {=Αθήνα}',array());
check($short['qtype']==='shortanswer' && $short['answers'][0]['answertext']==='Αθήνα','Shortanswer GIFT');
$quiz=$method->invoke($importer,'::Quiz::Which? {=A ~B#Wrong}',array());
check($quiz['qtype']==='multichoice' && count($quiz['answers'])===2 && $quiz['answers'][1]['feedback']==='Wrong','Inline MC GIFT');
$escaped=$method->invoke($importer,'::Escaped::Which? {=A\\=B ~C#Try \\~ again}',array());
check($escaped['answers'][0]['answertext']==='A=B' && $escaped['answers'][1]['feedback']==='Try ~ again','Escaped GIFT markers');
echo "PASS: Hangman rules, pool, mock service, request guards and GIFT contract checks\n";
