<?php
/** CLI-only isolated lifecycle, stored-history and grade CSV checks. */
if ( PHP_SAPI !== 'cli' ) { exit( 1 ); }
define('ABSPATH', __DIR__ . '/');
define('DB_NAME','mock');
$root = rtrim($argv[1], '/\\');
function check( $condition, string $message ): void { if (!$condition) throw new RuntimeException($message); }

require_once $root . '/admin/includes/class-mmogame-admin-history.php';

class HistoryMockDB {
	public bool $locked = false;
	public bool $busy = false;
	public array $deleted = array();
	public function prepare($sql,...$args) { return $sql; }
	public function get_var($sql) {
		if (strpos($sql,'GET_LOCK')!==false) {
			if ($this->busy) return '0';
			check(!$this->locked,'unexpected nested database lock');
			$this->locked=true; return '1';
		}
		if (strpos($sql,'RELEASE_LOCK')!==false) {
			check($this->locked,'release without acquisition'); $this->locked=false; return '1';
		}
		throw new RuntimeException('Unexpected lock query');
	}
	public function delete( $table, $where ): int {
		check($this->locked && $table==='wp_mmogame' && $where['enabled']===0,'unsafe delete');
		$this->deleted[]=$where['id']; return 1;
	}
}

class HistoryMock extends MmoGame_Admin_History {
	public stdClass $active;
	public array $history = array();
	public array $states = array();
	public array $writes = array();
	public bool $open_step = false;
	public bool $fail_read = false;
	public bool $fail_update = false;
	public function __construct() {
		$this->db = new HistoryMockDB();
		$this->prefix = 'wp_';
		$this->active=(object)['id'=>10,'name'=>'=Δοκιμή','type'=>'quiz','mode'=>'alone','numgame'=>2,'enabled'=>1];
	}
	public function mockdb(): HistoryMockDB { return $this->db; }
	public function game(int $id): ?stdClass { return $this->active->id===$id ? clone $this->active : null; }
	protected function rows(string $sql,array $args): array {
		if ($this->fail_read) throw new RuntimeException('Unavailable table');
		if (strpos($sql,'GROUP BY numgame')!==false) {
			$rows=[];
			foreach ($this->history[$args[0]]??[] as $p=>$n) $rows[]=(object)['numgame'=>$p,'n'=>$n];
			if ($args[0]==='wp_mmogame_aa_states') foreach ($this->states as $p=>$s) $rows[]=(object)['numgame'=>$p,'n'=>1];
			return $rows;
		}
		if (strpos($sql,'SELECT g.id,g.auserid')!==false) {
			check($args[2]===10 && $args[3]===9,'grade isolation');
			return [(object)['id'=>3,'auserid'=>12,'nickname'=>" \t=1+1",'grade'=>-1.25,'countmastered'=>2,'numteam'=>0,'timemodified'=>1]];
		}
		throw new RuntimeException('Unexpected rows query');
	}
	protected function row(string $sql,array $args): ?stdClass {
		if ($this->fail_read) throw new RuntimeException('Unavailable table');
		$table=$args[0];check($args[1]===10,'unscoped read');
		if (strpos($sql,'SELECT id,state')!==false) return $this->states[$args[2]]??null;
		if (strpos($sql,'closed=0')!==false) return $this->open_step?(object)['id'=>99]:null;
		if (strpos($sql,'MAX(numgame)')!==false) {
			$periods=array_keys($this->history[$table]??[]);
			if ($table==='wp_mmogame_aa_states') $periods=array_merge($periods,array_keys($this->states));
			return (object)['n'=>$periods?max($periods):null];
		}
		if (strpos($sql,'SELECT id')!==false) {
			return ( !empty($this->history[$table]) || ($table==='wp_mmogame_aa_states' && $this->states) ) ? (object)['id'=>1] : null;
		}
		throw new RuntimeException('Unexpected row query');
	}
	protected function insert(string $name,array $values): int {
		check($this->db->locked && $name==='_aa_states' && $values['mmogameid']===10,'unlocked state insert');
		$p=$values['numgame'];
		check(!isset($this->states[$p]) && $values['hashcompute']==='' && $values['state']>=0,'state overwrite or incomplete row');
		$this->states[$p]=(object)array_merge(['id'=>100+$p],$values);
		$this->writes[]=['insert',$p];
		return 100+$p;
	}
	protected function update(string $name,int $id,array $values): void {
		check($this->db->locked,'unlocked update');
		if ($this->fail_update) throw new RuntimeException('Write failed');
		if ($name==='') {
			check($id===10,'wrong game');
			foreach($values as $k=>$v) $this->active->$k=$v;
		} elseif ($name==='_aa_states') {
			foreach($this->states as $s) if($s->id===$id) foreach($values as $k=>$v) $s->$k=$v;
		} else throw new RuntimeException('Unexpected update');
		$this->writes[]=['update',$name,$values];
	}
}

$h=new HistoryMock();
$h->history=['wp_mmogame_aa_grades'=>[5=>2], 'wp_mmogame_quiz_attempts'=>[9=>7], 'wp_mmogame_hangman_series'=>[7=>1]];
$h->states[2]=(object)['id'=>102,'state'=>1];
check($h->change(10,2,'new')['errorcode']==='stop_first','must stop before restart');
check($h->change(10,1,'0')['errorcode']==='stale_period','stale status cannot stop another period');
check($h->change(10,2,'0')['ok'] && $h->states[2]->state===0,'stop current');
$before=$h->history;
$next=$h->change(10,2,'new');
check($next['period']===10 && $h->active->numgame===10 && $h->states[10]->state===0,'append above all historical periods');
check($h->history===$before && isset($h->states[2]),'restart preserves existing records and states');
check($h->change(10,2,'new')['errorcode']==='stale_period','duplicate restart blocked');
check($h->change(10,10,'5')['errorcode']==='teacher_controls','cannot reactivate historical period');
$periods=$h->periods($h->active);
check(array_keys($periods)===[10,9,7,5,2] && $periods[9]['_quiz_attempts']===7 && $periods[5]['_aa_grades']===2,'inventory includes all sources and grade-less history');
check($h->change(10,10,'delete')['errorcode']==='history_locked','enabled game cannot be deleted');
check($h->change(10,10,'disable')['ok'] && $h->active->enabled===0 && $h->history===$before,'disable preserves data');
check($h->change(10,10,'delete')['errorcode']==='history_locked' && !$h->mockdb()->deleted,'history blocks delete');
check($h->change(10,10,'1')['errorcode']==='not_ready','disabled game cannot start');
check($h->save_config(10,10,(array)$h->active,['type'=>'quiz','mode'=>'split'])['errorcode']==='history_locked','protected history mode');
check($h->save_config(10,10,(array)$h->active,['type'=>'quiz','mode'=>'alone','numgame'=>2,'name'=>'Renamed'])['ok'] && $h->active->numgame===10,'edit cannot change period');
check($h->save_config(10,2,(array)$h->active,['type'=>'quiz','mode'=>'alone'])['errorcode']==='stale_period','stale edit blocked');
$h->mockdb()->busy=true;
check($h->change(10,10,'new')['errorcode']==='busy','busy lock rejects');
$h->mockdb()->busy=false;
$h->fail_update=true;
try { $h->change(10,10,'new'); throw new LogicException('Expected write error'); } catch (RuntimeException $e) { check($e->getMessage()==='Write failed','unexpected error'); }
check(!$h->mockdb()->locked && $h->active->numgame===10 && isset($h->states[11]),'release after failure, retain old period and reserve new number');
$h->fail_update=false;
check($h->change(10,10,'new')['period']===12,'never reuse reserved period');
$h->active->type='hangman';$h->active->mode='step';$h->open_step=true;
check($h->change(10,12,'new')['errorcode']==='reveal_first','open Step requires reveal');
$h->open_step=false;
check($h->change(10,12,'new')['period']===13,'closed Step can restart');
$h->active->type='quiz';$h->active->mode='arguegraph';
check($h->change(10,13,'new')['errorcode']==='teacher_controls','collaboration uses dedicated controls');
$empty=new HistoryMock();$empty->active->enabled=0;
$empty->fail_read=true;
try { $empty->change(10,2,'delete'); throw new LogicException('Expected read error'); } catch (RuntimeException $e) { check($e->getMessage()==='Unavailable table','unexpected error'); }
check(!$empty->mockdb()->locked && !$empty->mockdb()->deleted,'unknown history fails closed');
$empty->fail_read=false;$empty->history=['wp_mmogame_aa_users'=>[0=>1]];
check($empty->change(10,2,'delete')['errorcode']==='history_locked','existing player identity blocks delete');
$empty->history=[];
check($empty->change(10,2,'delete')['ok'] && $empty->mockdb()->deleted===[10],'unused disabled game can be deleted');
echo "PASS: locked lifecycle, stale forms, monotonic history, guarded deletion, failure recovery, Step and collaborative routing\n";

foreach (['-1','1e2','01','',true,1.0,[],null,'99999999999999999999999999'] as $bad) check(MmoGame_Admin_History::number($bad)===null,'invalid numeric parameter');
check(MmoGame_Admin_History::number('0')===0 && MmoGame_Admin_History::number('42')===42,'canonical period inputs');
foreach (['=1','+1','-1','@SUM(A1)','  =1',"\tvalue","\rvalue"] as $cell) check(MmoGame_Admin_History::csv_text($cell)==="'".$cell,'unsafe spreadsheet formula');
check(MmoGame_Admin_History::csv_text('Ελληνικά')==='Ελληνικά','Unicode unchanged');
$game=(object)['id'=>10,'name'=>'=Δοκιμή','type'=>'quiz','mode'=>'alone','numgame'=>2];
$grades=$h->grades(10,9);
$stream=fopen('php://temp','w+b');
MmoGame_Admin_History::grade_csv($stream,$game,9,$grades);
rewind($stream);check(fread($stream,3)==="\xEF\xBB\xBF",'UTF-8 BOM');
$header=fgetcsv($stream,0,',','"','');$row=fgetcsv($stream,0,',','"','');
check(count($header)===12 && $header[7]==='nickname' && $row[1]==="'=Δοκιμή" && $row[4]==='9','CSV game and historical period');
check($row[7]==="' \t=1+1" && $row[8]==='-1.25' && $row[11]==='1970-01-01T00:00:01Z','formula guard, negative numeric grade and UTC date');
check(fgetcsv($stream,0,',','"','')===false,'only requested grade rows');
fclose($stream);
echo "PASS: grade CSV UTF-8, numeric grades, scoped history, dates and spreadsheet text protection\n";
