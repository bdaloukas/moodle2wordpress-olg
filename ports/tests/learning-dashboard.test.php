<?php
/** Standalone dashboard/CSV parity and read-only route tests. */
define('ABSPATH',__DIR__.'/');
$root=rtrim($argv[1],'/\\');
require_once $root.'/admin/mmogame-admin-learning-dashboard.php';

function ensure($ok,string $message): void { if (!$ok) throw new RuntimeException($message); }

// Minimal WordPress view stubs; no real user data, no actual database.
function __($value,$domain='') { return $value; }
function esc_html($value) { return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function esc_attr($value) { return esc_html($value); }
function esc_url($value) { return esc_html($value); }
function esc_html__($value,$domain='') { return esc_html($value); }
function esc_attr__($value,$domain='') { return esc_attr(__($value,$domain)); }
function number_format_i18n($value,$decimals=0) { return number_format($value,$decimals,'.',','); }
function admin_url($path) { return 'https://example.invalid/wp-admin/'.$path; }
function add_query_arg($args,$url) { return $url.'?'.http_build_query($args); }
function selected($value,$choice,$echo=true) { return $value===$choice?' selected="selected"':''; }
function wp_unslash($value) { return $value; }
function wp_nonce_field($action,$name) {
    // Capture the nonce scope without a real WordPress installation.
    echo '<input type="hidden" name="'.esc_attr($name).'" value="'.esc_attr($action).'">';
}
$permission=true;
function current_user_can($cap) { global $permission;return $permission && $cap==='manage_options'; }

class DashboardMock extends MmoGame_Admin_Learning_Dashboard {
    public array $records=[],$queries=[];
    public bool $held=false,$busy=false,$drift=false;
    public int $locks=0;
    public function __construct() { $this->prefix='wp_'; }
    public function locked(int $id,callable $work): array {
        ensure($id===10 && !$this->held,'one scoped lock');
        ++$this->locks;
        if ($this->busy) return ['errorcode'=>'busy'];
        $this->held=true;
        try { return $work(); } finally { $this->held=false; }
    }
    public function game(int $id): ?stdClass {
        ensure($this->held && $id===10,'game lookup under lock');
        return (object)['id'=>10,'type'=>'quiz','mode'=>'alone','numgame'=>10];
    }
    public function periods(stdClass $game): array {
        ensure($this->held && $game->id===10,'period validation under lock');
        return [9=>['_quiz_attempts'=>count($this->records['wp_mmogame_quiz_attempts'])+(int)$this->drift,
            '_learning_events'=>count($this->records['wp_mmogame_learning_events'])],10=>[]];
    }
    protected function rows(string $sql,array $args): array {
        ensure($this->held && $args[1]===10 && in_array($args[2],[9,10],true),'paged reads under same lock');
        ensure(strpos($sql,'WHERE mmogameid=%d AND numgame=%d')!==false,'exact scope');
        $this->queries[]=$args;
        $event=$args[0]==='wp_mmogame_learning_events';
        $key=static fn($r)=>$event?[(int)$r->auserid,(int)$r->id]:
            [(int)$r->auserid,(int)$r->queryid,(int)$r->timeanswer,(int)$r->id];
        $records=$args[2]===9?($this->records[$args[0]]??[]):[];
        usort($records,static fn($a,$b)=>$key($a)<=>$key($b));
        if (count($args)>3) {
            $cursor=array_slice($args,3);
            $records=array_values(array_filter($records,static fn($r)=>$key($r)>$cursor));
        }
        return array_slice($records,0,500);
    }
}
function csv_rows(DashboardMock $mock,string $view,int $period=9): array {
    $stream=fopen('php://temp','w+b');
    try {
        $mock->locked(10,static function()use($stream,$mock,$view,$period) {
            $mock->research_csv($stream,$mock->game(10),$period,$view);
            return ['ok'=>true];
        });
        rewind($stream);
        ensure(fread($stream,3)==="\xEF\xBB\xBF",'CSV BOM preserved');
        $header=fgetcsv($stream,0,',','"','');
        $rows=[];
        while (($r=fgetcsv($stream,0,',','"',''))!==false) {
            ensure(count($header)===count($r),'CSV row width');
            $rows[]=array_combine($header,$r);
        }
        return $rows;
    } finally { fclose($stream); }
}

ensure(esc_attr__('A "quoted" & <tag>','octopus-learning-games')==='A &quot;quoted&quot; &amp; &lt;tag&gt;','translated attribute escaping');

$mock=new DashboardMock();
$mock->records=['wp_mmogame_quiz_attempts'=>[],'wp_mmogame_learning_events'=>[]];
$eventid=0;$attemptid=0;
for ($user=1;$user<=55;$user++) {
    // All players begin wrong and finish correct; multiple output pages.
    foreach ([0,1] as $i) {
        $mock->records['wp_mmogame_quiz_attempts'][]=(object)[
            'id'=>++$attemptid,'auserid'=>$user,'queryid'=>1,
            'timeanswer'=>101+$i,'started'=>90,'timeclose'=>0,'useranswerid'=>42,
            'useranswer'=>null,'iscorrect'=>$i,'tools'=>0,
        ];
        $mock->records['wp_mmogame_learning_events'][]=(object)[
            'id'=>++$eventid,'source_type'=>'crossword','mode'=>'alone','scopekind'=>'individual',
            'auserid'=>$user,'queryid'=>1,'event_type'=>'submit','outcome'=>$i?'correct':'wrong',
            'iscorrect'=>$i,'recordedms'=>1798460000000+$eventid,
        ];
    }
}
$mock->records['wp_mmogame_learning_events'][]=(object)[
    'id'=>++$eventid,'source_type'=>'wordsearch','mode'=>'alone','scopekind'=>'individual',
    'auserid'=>1,'queryid'=>2,'event_type'=>'select','outcome'=>'correct','iscorrect'=>1,'recordedms'=>1798460000111,
];
$mock->records['wp_mmogame_learning_events'][]=(object)[
    'id'=>++$eventid,'source_type'=>'wordsearch','mode'=>'alone','scopekind'=>'individual',
    'auserid'=>1,'queryid'=>null,'event_type'=>'select','outcome'=>'miss','iscorrect'=>null,'recordedms'=>1798460000112,
];
$mock->records['wp_mmogame_learning_events'][]=(object)[
    'id'=>++$eventid,'source_type'=>'pwn','mode'=>'cooperative','scopekind'=>'shared',
    'auserid'=>1,'queryid'=>null,'event_type'=>'drop','outcome'=>'waiting','iscorrect'=>null,'recordedms'=>1798460000113,
];

// Every dashboard view returns the same rows the CSV producer emits, including null semantics.
foreach (DashboardMock::VIEWS as $view) {
    $csv=csv_rows($mock,$view);
    $first=$mock->dashboard(10,9,$view,1);
    $second=$mock->dashboard(10,9,$view,2);
    ensure($first['ok'] && !$first['is_current'] && $first['total']===count($csv),'historic full count');
    ensure($first['page_size']===50 && count($first['rows'])<=50 && count($second['rows'])<=50,'bounded output');
    $all=array_merge($first['rows'],$second['rows']);
    $normalized=array_map(static fn($row)=>array_map(static fn($v)=>$v===null?'':(string)$v,$row),$all);
    ensure($normalized===$csv,'exact dashboard vs CSV data for '.$view);
}
$player=$mock->dashboard(10,9,'learning_players',2);
ensure($player['total']===55 && count($player['rows'])===5 && $player['rows'][0]['auserid']===51,'second page');
$outside=$mock->dashboard(10,9,'learning_players',100);
ensure($outside['total']===55 && !$outside['rows'],'empty out-of-range page');
$empty=$mock->dashboard(10,10,'learning_players',1);
ensure($empty['ok'] && $empty['is_current'] && $empty['total']===0 && !$empty['rows'],'empty current session');
$old=$mock->dashboard(10,9,'learning_audit',1);
ensure($old['source_records']===110 && $old['rows'][0]['transition_01']===55 && $old['rows'][0]['final_maintenance_pct']===null,'real denominator');

ob_start();
MmoGame_Learning_Dashboard_View::render($old,10,9);
$html=ob_get_clean();
ensure(str_contains($html,'50.00% (55/110)') && str_contains($html,'100.00% (55/55)') &&
    str_contains($html,'0.00% (0/55)') && str_contains($html,'—'),'separate rates and missing values');
ensure(str_contains($html,'<caption>Recorded activity</caption>') && str_contains($html,'scope="col"'),'accessible table headers');
ensure(!str_contains($html,'Current session:'),'historic state not current');
ensure(str_contains($html,'action="https://example.invalid/wp-admin/admin-post.php"') &&
    str_contains($html,'method="post"') &&
    str_contains($html,'name="action" value="mmogame_export_research"') &&
    str_contains($html,'name="mmogameid" value="10"') &&
    str_contains($html,'name="numgame" value="9"') &&
    str_contains($html,'name="dataset" value="learning_audit"') &&
    str_contains($html,'name="mmogame_nonce" value="mmogame_export_research_10_9"'),'existing scoped CSV endpoint and nonce');


ob_start();
MmoGame_Learning_Dashboard_View::render($mock->dashboard(10,9,'event_audit',1),10,9);
$html=ob_get_clean();
ensure(str_contains($html,'Shared') && str_contains($html,'Waiting proposals: 1') && str_contains($html,'Unlinked misses: 1'),'shared and unknown outcomes visible');
ensure(!str_contains($html,'100.00% (1/1)'),'WordSearch does not create perfect accuracy');
ob_start();
MmoGame_Learning_Dashboard_View::render($player,10,9);
$html=ob_get_clean();
ensure(str_contains($html,'<nav class="olg-dashboard-pages" aria-label="Analytics pages">'),'escaped translated pagination label');
ensure(str_contains($html,'Showing 51–55.') && str_contains($html,'Page 2 of 2') &&
    str_contains($html,'olg_analytics=learning_players') && str_contains($html,'olg_analytics_page=1'),'pagination and preserved scope');
ensure(str_contains($html,'name="dataset" value="learning_players"') &&
    !str_contains($html,'name="olg_analytics_page"') &&
    str_contains($html,'Export this view (full CSV)'),'full dataset, not the current page');


ob_start();
MmoGame_Learning_Dashboard_View::render($mock->dashboard(10,9,'event_player_items',1),10,9);
$html=ob_get_clean();
ensure(str_contains($html,'Found targets only') && str_contains($html,'Recorded intervening reveal'),'pair grain');

$q=count($mock->queries);
ensure($mock->dashboard(10,8,'learning_audit',1)['errorcode']==='invalid_period','invalid period rejected');
ensure($mock->dashboard(10,10,'event_audit',1)['errorcode']==='invalid_view','unavailable event view rejected');
ensure(count($mock->queries)===$q,'invalid period/view never scan records');
$locks=$mock->locks;
foreach ([['quiz_attempts',1],['learning_players',0],['learning_players',1000001]] as [$view,$page]) {
    try {$mock->dashboard(10,9,$view,$page);throw new LogicException('invalid view/page accepted');}
    catch(InvalidArgumentException $expected) {}
}
ensure($mock->locks===$locks,'invalid request rejected before lock');
$mock->busy=true;
ensure($mock->dashboard(10,9,'learning_audit',1)['errorcode']==='busy' && count($mock->queries)===$q,'busy game fails closed');
$mock->busy=false;$mock->drift=true;
try {$mock->dashboard(10,9,'learning_players',1);throw new LogicException('count drift accepted');}
catch(RuntimeException $expected) {ensure($expected->getMessage()==='Learning source changed during capture','no partial window on drift');}
ensure(!$mock->held,'lock released after failure');

// Test the explicit-load and capability guards without constructing a real store.
$game=(object)['id'=>10,'type'=>'quiz','mode'=>'alone','numgame'=>9];
$counts=['_quiz_attempts'=>110];
$_GET=[];
ob_start();mmogame_render_learning_dashboard($game,9,$counts);$html=ob_get_clean();
ensure(str_contains($html,'Show analytics') && !str_contains($html,'Could not') && !str_contains($html,'Recorded activity</caption>'),'ordinary history has no scan');
ensure(str_contains($html,'name="mmogameid" value="10"') &&
    str_contains($html,'name="numgame" value="9"'),'escaped numeric dashboard scope retains original values');

ensure(!str_contains($html,'mmogame_export_research'),'no direct export until successful view load');
$_GET=['olg_analytics'=>['learning_audit']];
ob_start();mmogame_render_learning_dashboard($game,9,$counts);$html=ob_get_clean();
ensure(str_contains($html,'Invalid analytics view or page'),'array input rejected');
$permission=false;
$_GET=['olg_analytics'=>'learning_audit'];
ob_start();mmogame_render_learning_dashboard($game,9,$counts);$html=ob_get_clean();
ensure($html==='','capability guard before computation');

echo "PASS: dashboard/CSV parity for eight views, bounded pagination, explicit-load and capability guards, scope, shared/missing semantics and failure guards\n";
