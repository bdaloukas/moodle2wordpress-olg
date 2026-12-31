<?php
/** Standalone manual editor contract: recording wpdb double, no WordPress server. */
define( 'ABSPATH', __DIR__ . '/' );
$root = rtrim( $argv[1], '/\\' );
require_once $root . '/admin/includes/class-mmogame-admin-question-editor.php';
require_once $root . '/admin/includes/class-mmogame-admin-question-editor-store.php';

function check( $ok, string $message ): void { if ( ! $ok ) throw new LogicException( $message ); }
function wp_unslash( $s ) { return stripslashes( $s ); }
function sanitize_text_field( $s ) { return trim( strip_tags( $s ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( $s ) ); }
function wp_kses_post( $s ) { return $s; }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function __( $s, $domain = '' ) { return $s; }
function wp_cache_delete( $key, $group ) { $GLOBALS['cache_calls'][] = $key; }

final class EditorDb {
    public string $prefix = 'wp_';
    public string $last_error = '';
    public int $insert_id = 0;
    public array $questions = array(), $answers = array(), $refs = array(), $log = array();
    public bool $bad_engine = false, $fail_update = false, $fail_insert = false, $fail_delete = false, $fail_read = false, $fail_rollback = false;
    private array $saved = array();
    private array $params = array();
    private string $sql = '';

    public function __construct() {
        $this->questions[7] = array( 'id'=>7, 'name'=>'Greek', 'questiontext'=>'<p>Ερώτηση</p>', 'generalfeedback'=>'Γενική',
            'qtype'=>'multichoice', 'questioncategoryid'=>2, 'timecreated'=>1, 'timemodified'=>100 );
        $this->answers[21] = array( 'id'=>21, 'questionid'=>7, 'answertext'=>'Α', 'fraction'=>'1', 'feedback'=>'Σωστό' );
        $this->answers[22] = array( 'id'=>22, 'questionid'=>7, 'answertext'=>'Β', 'fraction'=>'0.123456789', 'feedback'=>'Λάθος' );
    }
    public function prepare( string $sql, array $params ): string {
        check( preg_match_all( '/%[ids]/', $sql ) === count( $params ), 'placeholder count' );
        $this->params = $params; $this->sql = $sql;
        return $sql;
    }
    public function get_results( string $sql ): array {
        check( $sql === $this->sql, 'must prepare read' );
        $a = $this->params;
        $this->log[] = array( 'read', $sql, $a );
        $this->last_error = '';
        if ( str_contains( $sql, 'information_schema.TABLES' ) ) {
            return array_map( fn( $table ) => (object) array( 'table_name'=>$table, 'engine'=>$this->bad_engine ? 'MyISAM' : 'InnoDB' ), $a );
        }
        check( str_starts_with( $a[0], $this->prefix . 'mmogame_' ), 'plugin-owned table' );
        if ( str_contains( $sql, 'queryid=%d' ) ) {
            if ( $this->fail_read ) { $this->last_error='Read failure'; return array(); }
            return isset( $this->refs[$a[0]][$a[1]] ) ? array( (object) array( 'id'=>1 ) ) : array();
        }
        if ( $a[0] === 'wp_mmogame_qb_questions' ) return isset( $this->questions[$a[1]] ) ? array( (object) $this->questions[$a[1]] ) : array();
        if ( $a[0] === 'wp_mmogame_qb_questions_answers' ) {
            $r = array_filter( $this->answers, fn( $row ) => $row['questionid'] === $a[1] );
            ksort( $r );
            return array_values( array_map( fn( $row ) => (object) $row, $r ) );
        }
        if ( $a[0] === 'wp_mmogame_qb_questioncategories' ) return in_array( $a[1], array( 2, 3 ), true ) ? array( (object) array( 'id'=>$a[1] ) ) : array();
        throw new LogicException( 'unknown read' );
    }
    public function query( string $sql ) {
        $this->log[] = array( $sql );
        if ( 'START TRANSACTION' === $sql ) { check( ! $this->saved, 'no nested transaction' ); $this->saved = array( $this->questions,$this->answers ); }
        elseif ( 'ROLLBACK' === $sql ) {
            if ( $this->fail_rollback ) return false;
            [$this->questions,$this->answers] = $this->saved; $this->saved = array();
        }
        elseif ( 'COMMIT' === $sql ) $this->saved = array();
        else throw new LogicException( 'unexpected command' );
        return 0;
    }
    private function &table( string $table ): array {
        check( (bool) $this->saved, 'all writes inside transaction' );
        if ( $table === 'wp_mmogame_qb_questions' ) return $this->questions;
        if ( $table === 'wp_mmogame_qb_questions_answers' ) return $this->answers;
        throw new LogicException( 'unexpected write table' );
    }
    public function update( $table, $data, $where, $formats, $where_formats ) {
        $this->log[] = array( 'update', $table, $data, $where );
        $rows =& $this->table( $table );
        if ( $this->fail_update && $table === 'wp_mmogame_qb_questions_answers' ) return false;
        foreach ( $where as $k=>$v ) check( $rows[$where['id']][$k] === $v, 'scoped update' );
        $rows[$where['id']] = $data + $rows[$where['id']];
        return 1;
    }
    public function insert( $table, $data, $formats ) {
        $this->log[] = array( 'insert', $table, $data );
        $rows =& $this->table( $table );
        if ( $this->fail_insert && $table === 'wp_mmogame_qb_questions_answers' ) return false;
        $this->insert_id = ( $rows ? max( array_keys( $rows ) ) : 0 ) + 1;
        $rows[$this->insert_id] = array( 'id'=>$this->insert_id ) + $data;
        return 1;
    }
    public function delete( $table, $where, $formats ) {
        $this->log[] = array( 'delete', $table, $where );
        $rows =& $this->table( $table );
        if ( $this->fail_delete && $table === 'wp_mmogame_qb_questions' ) return false;
        $count = 0;
        foreach ( $rows as $id=>$row ) {
            foreach ( $where as $k=>$v ) if ( $row[$k] !== $v ) continue 2;
            unset( $rows[$id] ); ++$count;
        }
        return $count;
    }
}

function raw_form( EditorDb $db, int $id=7 ): array {
    $q = (object) $db->questions[$id]; $a = array_values( array_filter( $db->answers, fn( $r ) => $r['questionid'] === $id ) );
    $rows = array_map( fn( $r ) => array_map( 'strval', array_intersect_key( $r, array_flip( array( 'id','answertext','fraction','feedback' ) ) ) ), $a );
    $rows[] = array( 'id'=>'0','answertext'=>'','fraction'=>'0','feedback'=>'' );
    return array(
        'question_id'=>(string) $id, 'question_operation'=>'save', 'question_complete'=>'1',
        'question_revision'=>MmoGame_Admin_Question_Editor::revision( $q, array_map( fn( $r ) => (object) $r, $a ) ),
        'question_rows'=>(string) count( $rows ), 'name'=>$q->name, 'qtype'=>$q->qtype, 'questioncategoryid'=>(string) $q->questioncategoryid,
        'questiontext'=>$q->questiontext, 'generalfeedback'=>$q->generalfeedback, 'answers'=>$rows,
    );
}
function save_form( EditorDb $db, array $raw ): array {
    return (new MmoGame_Admin_Question_Editor_Store( $db ))->save( MmoGame_Admin_Question_Editor::parse( $raw ) );
}
function rejected( callable $f, ?string $code=null ): void {
    try { $f(); throw new LogicException( 'accepted invalid operation' ); }
    catch ( RuntimeException $e ) {
        if ( $code !== null ) check( $e instanceof MmoGame_Question_Edit_Error && $e->getMessage() === $code, 'expected '.$code );
    }
}

$db = new EditorDb(); $cache_calls = array();
$initial = $db->answers;
$form = raw_form( $db );
check( save_form( $db, $form )['result'] === 'unchanged' && $db->answers === $initial && ! $cache_calls, 'no-op avoids writes and cache churn' );
$form['answers'][1]['feedback'] = 'Νέα ανατροφοδότηση';
check( save_form( $db, $form )['result'] === 'updated', 'feedback edit' );
check( array_keys( $db->answers ) === array( 21,22 ) && $db->answers[22]['fraction'] === '0.123456789' &&
    $db->answers[22]['feedback'] === 'Νέα ανατροφοδότηση', 'stable IDs and fraction precision' );
check( in_array( 'category_has_questions_2', $cache_calls, true ), 'category cache invalidated after commit' );
rejected( fn() => save_form( $db, $form ), 'stale' );

// A same-second stored-answer change also invalidates the revision.
$stale=raw_form( $db );
$db->answers[21]['feedback']='Other tab';
rejected( fn() => save_form( $db,$stale ), 'stale' );
$db->answers[21]['feedback']='Σωστό';

// Forged, incomplete and malformed forms fail before any mutation.
$base = raw_form( $db );
foreach ( array( 'question_complete', 'question_operation', 'question_rows' ) as $key ) {
    $bad=$base; unset( $bad[$key] ); rejected( fn() => MmoGame_Admin_Question_Editor::parse( $bad ), 'invalid' );
}
$bad=$base; $bad['answers'][1]['id']='21'; rejected( fn() => MmoGame_Admin_Question_Editor::parse( $bad ), 'invalid' );
$bad=$base; unset( $bad['answers'][1] ); rejected( fn() => MmoGame_Admin_Question_Editor::parse( $bad ), 'invalid' );
$bad=$base; $bad['answers'][1]['feedback']=array(); rejected( fn() => MmoGame_Admin_Question_Editor::parse( $bad ), 'invalid' );
$bad=$base; $bad['question_id']='-7'; rejected( fn() => MmoGame_Admin_Question_Editor::parse( $bad ), 'invalid' );
$bad=$base; $bad['answers'][1]['id']='999'; rejected( fn() => save_form( $db,$bad ), 'stale' );
$bad=$base; $bad['answers'][1]['fraction']='1e999'; rejected( fn() => save_form( $db,$bad ), 'fraction' );
$bad=$base; $bad['questioncategoryid']='999'; rejected( fn() => save_form( $db,$bad ), 'category' );

// Referenced original is immutable for manual edits/deletion, but can be copied.
$db->refs['wp_mmogame_quiz_attempts'][7]=true;
$edit=raw_form( $db ); $edit['name']='Changed';
rejected( fn() => save_form( $db,$edit ), 'history' );
$before=array( $db->questions,$db->answers );
$store=new MmoGame_Admin_Question_Editor_Store( $db );
rejected( fn() => $store->remove(7,$db->questions[7]['timemodified']), 'history' );
$edit['question_operation']='copy'; $edit['questioncategoryid']='3';
$copy=save_form( $db,$edit );
check( $copy['id'] !== 7 && $copy['result'] === 'copied' && $db->questions[7] === $before[0][7] &&
    $db->answers[21] === $before[1][21] && $db->answers[22] === $before[1][22], 'copy leaves original alone' );

// Unused answer changes plus new answer, then simulate storage failures.
unset( $db->refs['wp_mmogame_quiz_attempts'][7] );
$edit=raw_form( $db ); $edit['answers'][1]['answertext']=''; $edit['answers'][2]['answertext']='Γ';
$edit['answers'][2]['fraction']='0';
save_form( $db,$edit );
check( isset( $db->answers[21] ) && ! isset( $db->answers[22] ), 'remove only cleared answer' );
$edit=raw_form( $db ); $edit['name']='Changed again'; $edit['answers'][0]['feedback']='Changed';
$before=array( $db->questions,$db->answers ); $cache_calls=array(); $db->fail_update=true;
rejected( fn() => save_form( $db,$edit ) );
check( $before === array($db->questions,$db->answers) && ! $cache_calls, 'answer failure rolls back question and answers' );
$db->fail_update=false;

// A failed rollback is distinct from a successfully rolled-back write failure.
// Use an isolated DB double because its failed transaction remains uncertain.
$broken = new EditorDb();
$broken_form = raw_form( $broken );
$broken_form['name'] = 'Changed';
$broken_form['answers'][0]['feedback'] = 'Changed';
$broken->fail_update = true;
$broken->fail_rollback = true;
$cache_calls = array();
try {
    save_form( $broken, $broken_form );
    throw new LogicException( 'failed rollback was accepted' );
} catch ( RuntimeException $rollback ) {
    check( $rollback->getMessage() === 'Rollback failed', 'safe literal rollback error' );
    check( $rollback->getPrevious() instanceof RuntimeException &&
        $rollback->getPrevious()->getMessage() === 'Update failed', 'original failure retained as cause' );
    check( ! $cache_calls, 'failed rollback never invalidates cache as if committed' );
    check( in_array( array( 'ROLLBACK' ), $broken->log, true ), 'rollback was attempted' );
}
$edit=raw_form( $db ); $edit['question_operation']='copy'; $db->fail_insert=true;
rejected( fn() => save_form( $db,$edit ) );
check( $before === array($db->questions,$db->answers), 'copy failure rolls back inserted question' );
$db->fail_insert=false;
$db->fail_delete=true;
rejected( fn() => $store->remove( 7,$db->questions[7]['timemodified'] ) );
check( $before === array($db->questions,$db->answers), 'delete failure rolls back deleted answers' );
$db->fail_delete=false;
$db->bad_engine=true; rejected( fn() => save_form( $db,raw_form($db) ), 'engine' ); $db->bad_engine=false;
$db->fail_read=true; rejected( fn() => $store->remove(7,$db->questions[7]['timemodified']) ); $db->fail_read=false;
check( $before === array($db->questions,$db->answers), 'failed history read blocks deletion' );
rejected( fn() => $store->remove(7,0), 'stale' );
check( $store->remove(7,$db->questions[7]['timemodified'])['result'] === 'deleted' && ! isset($db->questions[7]), 'unused question deletion' );
// Creating a question from the fresh form uses new IDs and a blank revision.
$new = array(
    'question_id'=>'0', 'question_operation'=>'save', 'question_complete'=>'1', 'question_revision'=>'',
    'question_rows'=>'2','name'=>'New','questiontext'=>'New question','generalfeedback'=>'','qtype'=>'multichoice',
    'questioncategoryid'=>'2','answers'=>array(
        array('id'=>'0','answertext'=>'Yes','fraction'=>'1','feedback'=>''),
        array('id'=>'0','answertext'=>'No','fraction'=>'0','feedback'=>''),
    ),
);
$newresult=save_form( $db,$new );
check( $newresult['result']==='added' && $db->questions[$newresult['id']]['name']==='New', 'new question insertion' );
$newid=$newresult['id'];
$db->refs['wp_mmogame_learning_events'][$newid]=true;
rejected( fn() => $store->remove($newid,$db->questions[$newid]['timemodified']), 'history' );
echo "PASS: manual editor, stable IDs, stale/truncated/forged forms, copy, references, transactional failure guards and cache context\n";
