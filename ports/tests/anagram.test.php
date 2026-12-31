<?php
require_once __DIR__.'/wp-platform-stubs.php';
/** Anagram rules and service mocks; no WordPress or database connection. */
if (PHP_SAPI!=='cli') {exit(1);}
define('ABSPATH',__DIR__);
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
function add_action(...$args){}
function mmogame_anagram_schema_ready(){return true;}
function mmogame_validate_game_session($id,$key){return $id===1&&$key===str_repeat('s',32);}
function sanitize_text_field($text){return trim(strip_tags($text));}
class WP_REST_Request {private $input;function __construct($input){$this->input=$input;}function get_json_params(){return $this->input;}}
class WP_REST_Response {public $data;function __construct($data,$status){$this->data=$data;}}
$root=rtrim($argv[1]??dirname(__DIR__).'/files','/\\');
foreach(array('rules','bank','store','service','rest') as $f)require_once $root.'/type/anagram/classes/class-mmogame-anagram-'.$f.'.php';
check(MmoGame_Anagram_Rules::letters('μήλο')===array('μ','ή','λ','ο'),'Greek accents preserved');
check(MmoGame_Anagram_Rules::letters("μη\u{0301}λο")===array('μ','ή','λ','ο'),'Decomposed Greek normalized');
check(MmoGame_Anagram_Rules::fold('ΣΟΣ')===MmoGame_Anagram_Rules::fold('σος'),'Greek sigma folded');
check(!MmoGame_Anagram_Rules::matches(array('μήλο'),'μηλο'),'Accents significant');
foreach(array('A*','A\\B','A<B',"A\nB",'AAAA','123',str_repeat('ab',51)) as $bad)check(!MmoGame_Anagram_Rules::letters($bad),'Invalid answer: '.$bad);
check(MmoGame_Anagram_Rules::assemble(array('A','A','B'),array(0,2,1))==='ABA','Repeated tiles distinct');
foreach(array(array(0,0,1),array('0',1,2),array(0,1),array(0,1,3),array(1=>0,2=>1,3=>2)) as $bad)check(null===MmoGame_Anagram_Rules::assemble(array('A','B','C'),$bad),'Malformed permutation');
for($i=0;$i<30;++$i)check(!MmoGame_Anagram_Rules::matches(array('AB'),implode('',MmoGame_Anagram_Rules::shuffle(array('A','B'),array('AB')))),'Never solved board');
check(!MmoGame_Anagram_Rules::shuffle(array('A','B'),array('AB','BA')),'All permutations accepted excludes puzzle');
$rows=array();
foreach(array(array(1,'<p>Clue</p>','<b>Hint</b>','CAT'),array(1,'Clue','Hint','ACT'),array(1,'Clue','Hint','DOG'),array(2,'Clue','','A*'),array(3,'Clue','','μήλο')) as $r){
 $rows[]=(object)array('queryid'=>$r[0],'questiontext'=>$r[1],'generalfeedback'=>$r[2],'answertext'=>$r[3]);
}
$pool=MmoGame_Anagram_Bank::eligible($rows);
check(array_keys($pool)===array(1,3),'Only playable literal questions');
check($pool[1]->answers===array('CAT','ACT')&&$pool[1]->hint==='Hint','Alternate permutations and plain hint');
check(MmoGame_Anagram_Bank::choose($pool,array(1=>0,3=>9),1,1)[0]->queryid===3,'Avoid immediate repeat');
class MemoryAnagramStore extends MmoGame_Anagram_Store {
 public $mode='alone',$users=array(),$rounds=array(),$rows=array(),$grades=array(),$period=1,$playing=true,$enabled=true,$writes=0,$wordsAvailable=true;
 public function __construct(){}
 public function locked(int $gameid,callable $work): array {return $work();}
 public function game(int $id): ?stdClass {return $id===1?(object)array('id'=>1,'numgame'=>$this->period,'type'=>'anagram','mode'=>$this->mode,'kinduser'=>'guid','qbank'=>'WordPress','enabled'=>$this->enabled,'playstate'=>$this->playing?1:0):null;}
 public function start_seat(int $id,string $guid,int $seat): stdClass {
  foreach($this->users as $p)if($p->guid===$guid&&$p->splitnum===$seat)return $p;
  $p=(object)array('id'=>count($this->users)+1,'guid'=>$guid,'splitnum'=>$seat,'instanceid'=>hexdec(substr($guid,0,4)),'sessionkey'=>bin2hex(random_bytes(32)));
  $this->users[$p->sessionkey]=$p;return $p;
 }
 public function player_seat(int $id,string $key,int $seat): ?stdClass {$p=$this->users[$key]??null;return $p&&$p->splitnum===$seat?$p:null;}
 public function words(stdClass $round): array {return $round->words;}
 public function current_round(stdClass $game,int $user): ?stdClass {
  $last=null;$max=0;foreach($this->rounds as $r){
   if($r->numgame!==$game->numgame)continue;
   $seq=$r->player1===$user?$r->sequence1:($r->player2===$user?$r->sequence2:0);
   if($seq>$max){$max=$seq;$last=$r;}
  }return $last;
 }
 public function assign_round(stdClass $game,stdClass $player,?stdClass $previous): ?stdClass {
  if(!$this->wordsAvailable)return null;
  $prior=$this->current_round($game,$player->id);
  $seq=$prior?1+($prior->player1===$player->id?$prior->sequence1:$prior->sequence2):1;
  if($game->mode==='aduel')foreach($this->rounds as $r){
   if($r->numgame!==$game->numgame||$r->player2||$r->device1===$player->instanceid)continue;
   $last=$this->latest($game,$r->player1,$r->id);
   if($last&&$last->positionnum===$r->wordcount&&$last->timeanswer){$r->player2=$player->id;$r->sequence2=$seq;return $r;}
  }
  $words=$game->mode==='alone'?array('CAT'):array('CAT','DOG','FISH','BIRD');
  $r=(object)array('id'=>count($this->rounds)+1,'numgame'=>$game->numgame,'player1'=>$player->id,'player2'=>0,'device1'=>$player->instanceid,'sequence1'=>$seq,'sequence2'=>0,'wordcount'=>count($words),'words'=>array());
  foreach($words as $i=>$w)$r->words[]=(object)array('queryid'=>$i+1,'clue'=>'Clue '.$i,'hint'=>'Hint','answers'=>array($w),'letters'=>array_reverse(str_split($w)));
  $this->rounds[$r->id]=$r;return $r;
 }
 public function latest(stdClass $game,int $user,int $roundid): ?stdClass {
  foreach(array_reverse($this->rows) as $r)if($r->numgame===$game->numgame&&$r->auserid===$user&&$r->roundid===$roundid)return clone $r;return null;
 }
 public function completed(stdClass $game,int $user,string $key): bool {
  foreach($this->rows as $r)if($r->numgame===$game->numgame&&$r->auserid===$user&&$r->attemptkey===$key&&$r->timeanswer)return true;return false;
 }
 public function attempt(stdClass $game,int $user,stdClass $round,int $position): stdClass {
  foreach($this->rows as $r)if($r->auserid===$user&&$r->roundid===$round->id&&$r->positionnum===$position)return clone $r;
  $p=$round->words[$position-1];$r=(object)array('id'=>count($this->rows)+1,'numgame'=>$game->numgame,'auserid'=>$user,'roundid'=>$round->id,'positionnum'=>$position,
   'queryid'=>$p->queryid,'attemptkey'=>bin2hex(random_bytes(32)),'revision'=>0,'board'=>json_encode($p->letters),'result'=>'open','submitted'=>'','timeanswer'=>0);
  $this->rows[$r->id]=clone $r;return $r;
 }
 public function save(stdClass $row): void {$this->rows[$row->id]=clone $row;++$this->writes;}
 public function opponent(stdClass $game,stdClass $round,stdClass $row): ?stdClass {
  if(!$row->timeanswer)return null;
  foreach($this->rows as $r)if($r->roundid===$round->id&&$r->auserid!==$row->auserid&&$r->positionnum===$row->positionnum&&$r->timeanswer)return clone $r;return null;
 }
 public function stats(stdClass $game,int $user,?int $roundid=null): stdClass {
  $total=0;$last=array();
  foreach($this->rows as $r)if($r->numgame===$game->numgame&&$r->auserid===$user){
   if($r->timeanswer||$r->revision)$last[$r->queryid]=$r->result;
   if($roundid!==null&&$r->roundid!==$roundid)continue;
   if($r->result==='correct'){
    $total++;$other=$game->mode==='aduel'?$this->opponent($game,$this->rounds[$r->roundid],$r):null;
    if($other&&$other->result!=='correct')$total++;
   }
  }return (object)array('total'=>$total,'mastered'=>count(array_filter($last,static function($v){return $v==='correct';})));
 }
 public function sync_grade(stdClass $game,int $user,string $nickname): stdClass {return $this->grades[$user]=$this->stats($game,$user);}
}
function start_anagram($svc,$guid,$seat=0){return $svc->play(1,'start',$guid,'','','',0,array(),$seat);}
function act_anagram($svc,$key,$state,$action,$order=array(),$seat=0){return $svc->play(1,$action,'',$key,'',$state['attemptkey']??'',$state['revision']??0,$order,$seat);}
function solution_order($state,$word){$available=$state['letters'];$out=array();foreach(str_split($word) as $letter){$ix=array_search($letter,$available,true);check($ix!==false,'Tile exists');$out[]=$ix;unset($available[$ix]);}return $out;}
$guid=str_repeat('a',32);$store=new MemoryAnagramStore();$svc=new MmoGame_Anagram_Service($store);
$store->playing=false;check(start_anagram($svc,$guid)['errorcode']==='game_waiting','Waiting game');$store->playing=true;
$s=start_anagram($svc,$guid);$key=$s['sessionkey'];check(!isset($s['solution'])&&$s['letters']===array('T','A','C'),'Solution not sent');
check(act_anagram($svc,$key,$s,'submit',array(0,0,1))['errorcode']==='invalid_tiles','Invalid permutation rejected');
$old=$s;$s=act_anagram($svc,$key,$s,'submit',array(0,1,2));check($s['retry']&&!$s['done']&&!isset($s['solution'])&&$s['revision']===1,'Wrong retries same word');
check(act_anagram($svc,$key,$old,'submit',array(0,1,2))['revision']===1&&$store->writes===1,'Replay does not mutate');
check(act_anagram($svc,$key,$s,'next')['errorcode']==='finish_word','Cannot skip with next');
$prior=$s;$order=solution_order($s,'CAT');$s=act_anagram($svc,$key,$s,'submit',$order);
check($s['done']&&$s['result']==='correct'&&$s['total']===1&&$s['mastered']===1,'Correct score');
check(act_anagram($svc,$key,$prior,'submit',$order)['total']===1,'Duplicate cannot score twice');
$old=$s;$s=act_anagram($svc,$key,$s,'next');check($s['attemptkey']!==$old['attemptkey'],'New word');
check(act_anagram($svc,$key,$old,'next')['attemptkey']===$s['attemptkey'],'Duplicate next cannot skip');
check(act_anagram($svc,$key,$s,'skip')['solution']==='CAT','Skip reveals solution');
$store->period=2;check(act_anagram($svc,$key,$s,'submit',$order)['errorcode']==='stale_attempt','Old round rejected');
$store=new MemoryAnagramStore();$store->mode='split';$svc=new MmoGame_Anagram_Service($store);
$l=start_anagram($svc,$guid);$r=start_anagram($svc,$guid,8);
check($l['sessionkey']!==$r['sessionkey']&&$l['attemptkey']!==$r['attemptkey'],'Seats isolated including ninth');
check(act_anagram($svc,$l['sessionkey'],$l,'current',array(),8)['errorcode']==='invalid_session','Cross-seat key denied');
check(act_anagram($svc,$r['sessionkey'],$l,'skip',array(),8)['errorcode']==='stale_attempt','Cross-seat attempt denied');
$r=act_anagram($svc,$r['sessionkey'],$r,'submit',array(0,1,2),8);check($r['retry'],'Split retry');
check(act_anagram($svc,$l['sessionkey'],$l,'current')['revision']===0,'Other seat unaffected');
$store=new MemoryAnagramStore();$store->mode='aduel';$svc=new MmoGame_Anagram_Service($store);
$a=start_anagram($svc,$guid);$ak=$a['sessionkey'];
foreach(array('CAT','DOG','FISH','BIRD') as $i=>$word){
 check($a['position']===$i+1&&$a['opponent']===null,'Opponent hidden before answer');
 $a=act_anagram($svc,$ak,$a,'submit',solution_order($a,$word));check($a['done']&&$a['result']==='correct','Duel correct');
 if($i<3)$a=act_anagram($svc,$ak,$a,'next');
}
check($a['total']===4,'First player has four base points');
$aNext=act_anagram($svc,$ak,$a,'next');check($aNext['position']===1&&count($store->rounds)===2,'First player may continue');
$b=start_anagram($svc,str_repeat('b',32));$bk=$b['sessionkey'];check($b['letters']===array('T','A','C')&&count($store->rounds)===2,'Second player matched original snapshot');
$b=act_anagram($svc,$bk,$b,'submit',array(0,1,2));check($b['done']&&$b['result']==='wrong'&&$b['opponent']===1,'Duel wrong is final');
check($store->grades[1]->total===5,'First player receives derived bonus');
$b=act_anagram($svc,$bk,$b,'next');$b=act_anagram($svc,$bk,$b,'submit',solution_order($b,'DOG'));
check($b['points']===1&&$b['bonus']===0,'Both correct one point');
check(mmogame_anagram_request(new WP_REST_Request(array('id'=>1,'action'=>'start','session'=>'wrong')))->data['data']['errorcode']==='invalid_session','REST launch guard');
check(mmogame_anagram_request(new WP_REST_Request(array('id'=>1,'seat'=>9)))->data['data']['errorcode']==='invalid_parameter','REST seat guard');
check(mmogame_anagram_request(new WP_REST_Request(array('id'=>1,'order'=>array('0'))))->data['data']['errorcode']==='invalid_tiles','REST index type guard');
echo "PASS: Anagram Unicode, alternate answers, permutation guards, retries, seats, ADuel scoring and REST contracts\n";
