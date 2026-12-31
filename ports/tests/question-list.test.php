<?php
/** Standalone test: actual reviewed database adapter with a recording wpdb double. */
define( 'ABSPATH', __DIR__ . '/' );
$root = rtrim( $argv[1], '/\\' );
require_once $root . '/classes/local/database/class-mmogame-database.php';
require_once $root . '/classes/local/database/class-mmogame-database-wordpress.php';
require_once $root . '/admin/includes/class-mmogame-admin-question-bank-base-controller.php';
require_once $root . '/admin/includes/class-mmogame-admin-question-bank-repository-controller.php';
require_once $root . '/admin/includes/class-mmogame-admin-question-bank-tables-controller.php';

function verify( $ok, string $message ): void { if ( ! $ok ) throw new RuntimeException( $message ); }
function wp_unslash( $value ) { return stripslashes( $value ); }
function absint( $value ) { return abs( (int) $value ); }
function __( $value, $domain = '' ) {
    return $value === 'Failed to update question.' ? 'Η ενημέρωση απέτυχε.' : $value;
}
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ); }
function esc_attr( $value ) { return esc_html( $value ); }
function esc_url( $value ) { return esc_html( $value ); }
function esc_html__( $value, $domain = '' ) { return esc_html( __( $value, $domain ) ); }
function esc_attr__( $value, $domain = '' ) { return esc_attr( __( $value, $domain ) ); }
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function admin_url( $value ) { return 'https://example.invalid/wp-admin/' . $value; }
function number_format_i18n( $value ) { return (string) $value; }
function wp_nonce_field( $action, $name ) {
    echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $action ) . '">';
}

final class QuestionWpdbMock {
    public string $prefix = 'wp_';
    public array $fixture = array(), $calls = array();
    public bool $fail_count = false, $fail_page = false, $fail_audit = false;
    private array $args = array();
    private ?string $prepared = null;

    public function prepare( string $sql, ...$args ): string {
        verify( preg_match_all( '/%[ds]/', $sql ) === count( $args ), 'placeholder count' );
        $this->prepared = $sql;
        $this->args = $args;
        return $sql;
    }

    private function captured( string $sql ): array {
        $args = $this->prepared === $sql ? $this->args : array();
        $this->prepared = null;
        $this->args = array();
        $this->calls[] = array( $sql, $args );
        verify( str_contains( $sql, 'FROM wp_mmogame_qb_questions q' ), 'guarded table identifier expansion' );
        return $args;
    }

    // Emulate just the fixed SQL predicates to verify parameter order and result grain.
    private function filtered( string $sql, array $args ): array {
        $rows = $this->fixture;
        if ( str_contains( $sql, 'q.questioncategoryid = %d' ) ) {
            $id = array_shift( $args );
            $rows = array_filter( $rows, static fn( $q ) => $q->questioncategoryid === $id );
        }
        if ( str_contains( $sql, 'q.qtype = %s' ) ) {
            $type = array_shift( $args );
            $rows = array_filter( $rows, static fn( $q ) => $q->qtype === $type );
        }
        if ( str_contains( $sql, 'LOCATE(%s, q.name)' ) ) {
            $needle = array_shift( $args );
            verify( array_shift( $args ) === $needle, 'same literal in both fields' );
            $id = str_contains( $sql, 'OR q.id = %d' ) ? array_shift( $args ) : null;
            $rows = array_filter( $rows, static fn( $q ) => str_contains( $q->name, $needle ) ||
                str_contains( $q->questiontext, $needle ) || $q->id === $id );
        }
        verify( count( $args ) === 0, 'all predicate parameters consumed' );
        usort( $rows, static fn( $a, $b ) => $b->id <=> $a->id );
        return $rows;
    }

    public function get_row( string $sql ): ?stdClass {
        $args = $this->captured( $sql );
        verify( str_starts_with( $sql, 'SELECT COUNT(*) AS total' ), 'bounded count query' );
        if ( $this->fail_count ) return null;
        return (object) array( 'total' => (string) count( $this->filtered( $sql, $args ) ) );
    }

    public function get_results( string $sql ): array {
        $args = $this->captured( $sql );
        if ( str_contains( $sql, 'GROUP BY q.id' ) ) {
            verify( str_contains( $sql, 'LEFT JOIN wp_mmogame_qb_questions_answers a ON a.questionid = q.id' ), 'audit uses selected questions and answers' );
            verify( count( $args ) <= 50 && count( $args ) === count( array_unique( $args ) ), 'audit page IDs only' );
            if ( $this->fail_audit ) return array();
            return array_map( static fn( $id ) => (object) array(
                'id' => $id, 'answers' => '3', 'nonempty' => '3', 'positive' => '1',
                'fullcredit' => '1', 'nonpositive' => '2', 'outofrange' => '0',
                'missing_specific' => '1', 'has_general' => '0', 'has_text' => '1',
            ), $args );
        }
        verify( str_ends_with( $sql, 'ORDER BY q.id DESC LIMIT %d OFFSET %d' ), 'deterministic limited query' );
        $offset = array_pop( $args );
        $limit = array_pop( $args );
        verify( $limit === 50 && is_int( $offset ) && $offset >= 0, 'limit and offset are bound integers' );
        if ( $this->fail_page ) return array();
        return array_slice( $this->filtered( $sql, $args ), $offset, $limit );
    }
}

final class QuestionListUiMock extends MmoGame_Admin_Question_Bank_Tables_Controller {
    public function render( array $page ): string {
        ob_start();
        $this->render_question_list_navigation( $page );
        if ( null !== $page['quality'] ) $this->render_question_quality_summary( $page['quality'] );
        $this->render_questions_table( $page['rows'], $page['filters'], $page['quality'] );
        return (string) ob_get_clean();
    }
    public function make_url( array $filters, array $extra = array() ): string {
        return $this->question_list_url( $filters, $extra );
    }
    public function notice( string $message ): string {
        return $this->get_admin_notice_code( $message, 'error' );
    }
}

function filters( array $raw = array() ): array {
    $out = MmoGame_Admin_Question_List::from_request( $raw );
    verify( $out !== null, 'valid filters' );
    return $out;
}
function read_questions( array $raw = array() ): array {
    return MmoGame_Admin_Question_List::read_page( new MmoGame_Database_WordPress(), filters( $raw ) );
}
$wpdb = new QuestionWpdbMock();
for ( $i = 1; $i <= 121; $i++ ) {
    $wpdb->fixture[] = (object) array(
        'id' => $i, 'name' => 'Question ' . $i, 'questiontext' => 'Body ' . $i,
        'qtype' => $i % 2 === 0 ? 'shortanswer' : 'multichoice',
        'questioncategoryid' => $i % 2 === 0 ? 2 : 1,
        'category_name' => 'Category', 'timemodified' => 100,
    );
}
$literal = 'Ελλάδα & 50%_ # "O\'Reilly"';
$wpdb->fixture[119]->name = $literal; // ID 120.
$wpdb->fixture[118]->name = 'Greek title'; // ID 119.
$wpdb->fixture[118]->questiontext = 'Ειδική λέξη';
$wpdb->fixture[120]->questiontext = 'Text contains 50XX'; // Should NOT match literal %_.

$page1 = read_questions();
verify( $page1['total'] === 121 && $page1['pages'] === 3 && $page1['first'] === 1 && $page1['last'] === 50, 'first page/count' );
verify( array_keys( $page1['rows'] ) === range( 121, 72 ), 'adapters preserve sorted record IDs' );
$page2 = read_questions( array( 'question_page' => '2' ) );
verify( $page2['first'] === 51 && $page2['last'] === 100 && array_keys( $page2['rows'] ) === range( 71, 22 ), 'second page' );
$page3 = read_questions( array( 'question_page' => (string) PHP_INT_MAX ) );
verify( $page3['filters']['question_page'] === 3 && $page3['first'] === 101 && $page3['last'] === 121 && count( $page3['rows'] ) === 21, 'out of range clamped safely' );

$wpdb->calls = array();
$raw = array( 'category_id' => '2', 'question_type' => 'shortanswer', 'question_search' => addslashes( $literal ) );
$match = read_questions( $raw );
verify( $match['total'] === 1 && array_keys( $match['rows'] ) === array( 120 ), 'combined filters and literal Greek punctuation' );
verify( count( $wpdb->calls ) === 2, 'one count and one page query' );
[$count_sql, $count_args] = $wpdb->calls[0];
[$page_sql, $page_args] = $wpdb->calls[1];
verify( $count_args === array( 2, 'shortanswer', $literal, $literal ), 'typed/bound count parameters' );
verify( $page_args === array_merge( $count_args, array( 50, 0 ) ), 'count and rows use the same predicates' );
verify( ! str_contains( $count_sql, $literal ) && ! str_contains( $page_sql, $literal ), 'literal never interpolated into SQL' );
verify( read_questions( array( 'question_search' => '%_' ) )['total'] === 1, 'percent and underscore are NOT wildcards' );
verify( read_questions( array( 'question_search' => 'Ειδική λέξη' ) )['total'] === 1, 'question text search' );
verify( array_keys( read_questions( array( 'question_search' => '119' ) )['rows'] ) === array( 119 ), 'exact numeric ID also searched' );
$wpdb->calls = array();
$empty = read_questions( array( 'question_search' => 'no such question', 'question_page' => '3' ) );
verify( $empty['total'] === 0 && $empty['filters']['question_page'] === 1 && $empty['first'] === 0 && $empty['last'] === 0 && ! $empty['rows'], 'zero/clamped empty result' );
verify( count( $wpdb->calls ) === 1, 'no page query for zero matches' );

foreach ( array(
    array( 'question_audit' => '2' ), array( 'question_audit' => array( '1' ) ), array( 'question_audit' => '-1' ),
    array( 'category_id' => array( '1' ) ), array( 'category_id' => '-1' ),
    array( 'question_page' => '0' ), array( 'question_page' => '01' ),
    array( 'question_page' => '9999999999999999999999999' ),
    array( 'question_type' => 'unknown' ), array( 'question_type' => array() ),
    array( 'question_search' => str_repeat( 'α', 121 ) ), array( 'question_search' => "\xFF" ),
    array( 'question_search' => "a\x00b" ), array( 'question_search' => array( 'test' ) ),
) as $bad ) {
    verify( MmoGame_Admin_Question_List::from_request( $bad ) === null, 'reject malformed request' );
}
verify( filters( array( 'question_search' => str_repeat( 'α', 120 ) ) )['question_search'] === str_repeat( 'α', 120 ), 'Unicode length bound' );
foreach ( array( 'fail_count', 'fail_page' ) as $failure ) {
    $wpdb->$failure = true;
    try { read_questions(); throw new LogicException( 'database failure accepted' ); }
    catch ( RuntimeException $e ) { /* expected */ }
    $wpdb->$failure = false;
}

// After deletion at a page boundary, stale navigation returns the last existing page.
$wpdb->fixture = array_slice( $wpdb->fixture, 0, 100 );
$after_delete = read_questions( array( 'question_page' => '3' ) );
verify( $after_delete['filters']['question_page'] === 2 && $after_delete['last'] === 100, 'last page after deletion' );

$ui = new QuestionListUiMock();
$url = $ui->make_url( $match['filters'], array( 'edit' => 120 ) );
parse_str( parse_url( $url, PHP_URL_QUERY ), $query );
verify( $query['page'] === 'mmogame-question-bank-questions' && $query['edit'] === '120' &&
    $query['category_id'] === '2' && $query['question_type'] === 'shortanswer' && $query['question_search'] === $literal, 'single encoding and exact context' );
$html = $ui->render( $match );
verify( str_contains( $html, 'question_search=' . rawurlencode( $literal ) ) &&
    str_contains( $html, 'name="question_search" value="' . esc_attr( $literal ) . '"' ) &&
    str_contains( $html, 'name="mmogame_nonce" value="mmogame_delete_question"' ), 'edit link, escaped delete return context and existing nonce' );
verify( ! str_contains( $html, $literal ), 'HTML-sensitive search text escaped' );
$html = $ui->render( $page2 );
verify( str_contains( $html, 'question_page=3' ) && str_contains( $html, 'Page 2 of 3' ) && str_contains( $html, 'Showing 51–100 of 121' ), 'pagination rendering' );
verify( $ui->notice( __( 'Failed to update question.' ) ) === 'question_update_failed', 'translated fixed error maps to stable code' );
// A quality check adds exactly one grouped read limited to visible IDs.
$wpdb->calls = array();
$audit = read_questions( array( 'question_audit' => '1', 'question_page' => '2' ) );
verify( count( $wpdb->calls ) === 3 && $wpdb->calls[2][1] === array_keys( $audit['rows'] ), 'one audit query bound to visible IDs' );
verify( ! $audit['quality_error'] && count( $audit['quality'] ) === 50 && $audit['quality'][array_key_first( $audit['rows'] )]['fullcredit'] === 1, 'quality aggregate' );
verify( $audit['quality'][array_key_first( $audit['rows'] )]['warnings'] === array() &&
    $audit['quality'][array_key_first( $audit['rows'] )]['missing_feedback'] === array( 'no_general_feedback', 'missing_specific_feedback' ), 'feedback distinct from scoring warnings' );
$html = $ui->render( $audit );
verify( str_contains( $html, 'Quality check' ) && str_contains( $html, 'No general feedback.' ) &&
    str_contains( $html, 'question_audit=1' ) && str_contains( $html, 'name="question_audit" value="1"' ), 'audit rendering and return context' );
verify( ! str_contains( $ui->render( $page2 ), 'Quality check' ), 'normal page no audit column' );
$wpdb->fail_audit = true;
$failed = read_questions( array( 'question_audit' => '1' ) );
verify( $failed['quality_error'] && $failed['quality'] === null && count( $failed['rows'] ) === 50, 'audit failure preserves list, not false clean result' );
$wpdb->fail_audit = false;
$wpdb->calls = array();
$empty = read_questions( array( 'question_audit' => '1', 'question_search' => 'missing' ) );
verify( $empty['quality'] === array() && count( $wpdb->calls ) === 1, 'no audit query for empty list' );

$question = (object) array( 'name' => 'Item', 'qtype' => 'multichoice', 'category_name' => 'Category' );
$metrics = (object) array( 'answers'=>3, 'nonempty'=>2, 'positive'=>2, 'fullcredit'=>0,
    'nonpositive'=>0, 'outofrange'=>1, 'missing_specific'=>0, 'has_general'=>1, 'has_text'=>1 );
$issues = MmoGame_Admin_Question_Quality::classify( $question, $metrics );
verify( $issues['warnings'] === array( 'blank_answers', 'fraction_range', 'no_full_credit', 'no_nonpositive_choice' ), 'distinct advisory warning codes' );
$metrics->nonpositive = 1;
try { MmoGame_Admin_Question_Quality::classify( $question, $metrics ); throw new LogicException( 'inconsistent metrics accepted' ); }
catch ( RuntimeException $e ) { /* expected */ }
echo "PASS: page-scoped advisory quality check, failure handling and context\n";
echo "PASS: bounded question bank pages, real adapter parameter conversion, literal search, filters, invalid input, failures, context and fixed notices\n";
