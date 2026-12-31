<?php
/** CLI-only GIFT parser/escaper contracts; no WordPress or database connection. */
if ( PHP_SAPI !== 'cli' ) { exit( 1 ); }
define( 'ABSPATH', __DIR__ );
function esc_html__( $text, $domain = '' ) { return $text; }
function esc_html( $text ) { return $text; }
function wp_kses_post( $text ) { return $text; }
function wp_strip_all_tags( $text ) { return trim( strip_tags( $text ) ); }
function sanitize_text_field( $text ) { return trim( strip_tags( $text ) ); }
function add_action( ...$args ) {}
class MmoGame_Database_WordPress {}
function check( bool $ok, string $message ): void {
    if ( ! $ok ) {
        throw new RuntimeException( $message );
    }
}
function invoke( object $object, string $method, ...$args ) {
    return ( new ReflectionMethod( $object, $method ) )->invoke( $object, ...$args );
}
$root = rtrim( $argv[1] ?? dirname( __DIR__ ) . '/files', '/\\' );
require_once $root . '/admin/class-mmogame-gift-importer.php';
require_once $root . '/admin/class-mmogame-gift-exporter.php';
$importer = ( new ReflectionClass( 'MmoGame_Gift_Importer' ) )->newInstanceWithoutConstructor();
$exporter = ( new ReflectionClass( 'MmoGame_Gift_Exporter' ) )->newInstanceWithoutConstructor();
function parse( object $importer, string $gift ): array {
    return invoke( $importer, 'parse_gift', invoke( $importer, 'normalize_text', $gift ) );
}

$gift = <<<'GIFT'
$CATEGORY: $module$/top/Ιστορία\/Γεωγραφία/Path\\notes/top
::Ερώτηση::Question over
two lines
{
// This } and #### are part of a comment.
=A\#B#Correct \#1
~C#0
####General = and ~ with escaped \#\#\#\#.
}
$CATEGORY: top
::Root::Answer {=Yes ####0}
GIFT;
$questions = parse( $importer, "\xEF\xBB\xBF" . str_replace( "\n", "\r\n", $gift ) );
check( count( $questions ) === 2, 'Named multiline blocks and root reset' );
$q = $questions[0];
check( $q['category_path'] === array( 'Ιστορία/Γεωγραφία', 'Path\\notes', 'top' ), 'Escaped path and nested top' );
check( $q['name'] === 'Ερώτηση' && $q['question_text'] === "Question over\ntwo lines", 'BOM/CRLF and multiline question' );
check( $q['qtype'] === 'multichoice' && $q['generalfeedback'] === 'General = and ~ with escaped ####.', 'Separate question-wide feedback' );
check( $q['answers'] === array(
    array( 'answertext' => 'A#B', 'fraction' => 1.0, 'feedback' => 'Correct #1' ),
    array( 'answertext' => 'C', 'fraction' => 0.0, 'feedback' => '0' ),
), 'Per-answer feedback and markers' );
check( $questions[1]['category_path'] === array() && $questions[1]['generalfeedback'] === '0' &&
    $questions[1]['qtype'] === 'shortanswer', 'Root-level short answer and zero feedback' );

$name = 'Name: A:: B';
$question = "Text {x} and ~ with slash \\ and\nnext line";
$answer = 'A=B#C';
$feedback = "Try ~ again\nThen {ok}";
$general = 'General #123 and \\';
$escape = static function ( string $text ) use ( $exporter ): string {
    return invoke( $exporter, 'gift_escape_text', $text );
};
$gift = '::' . $escape( $name ) . '::' . $escape( $question ) .
    ' {=' . $escape( $answer ) . '#' . $escape( $feedback ) . ' ####' . $escape( $general ) . '}';
$q = parse( $importer, $gift )[0];
check( $q['name'] === $name && $q['question_text'] === $question &&
    $q['generalfeedback'] === $general, 'Reserved question symbols round-trip' );
check( $q['answers'] === array( array( 'answertext' => $answer, 'fraction' => 1.0, 'feedback' => $feedback ) ),
    'Reserved answer/feedback symbols round-trip' );
$segment = 'Path\\notes/Part';
$path = 'top/' . invoke( $exporter, 'gift_escape_category_segment', $segment );
check( invoke( $importer, 'parse_category_path', $path ) === array( $segment ), 'Literal category slash and backslash round-trip' );
check( invoke( $importer, 'parse_category_path', 'top/$module$/top' ) === array( '$module$', 'top' ), 'Literal reserved category names' );

$q = parse( $importer, '::Weighted::Select {=A ~%33.33333%B ~%-25%C ~D}' )[0];
check( $q['qtype'] === 'multichoice' && abs( $q['answers'][1]['fraction'] - 0.3333333 ) < 0.000001 &&
    $q['answers'][2]['fraction'] === -0.25, 'Positive and negative weighted choices' );
$q = parse( $importer, '::All correct::Select {~%100%A ~%100%B}' )[0];
check( $q['qtype'] === 'multichoice', 'All-correct multichoice remains multichoice' );
foreach ( array(
    array( '::Broken::Question {=Yes', 'incomplete question block' ),
    array( "::Broken::Question\n::Another::Question {=Yes}", 'incomplete question block' ),
    array( '::Broken::Question {=Yes ~%101%No}', 'fractions must be numbers' ),
    array( '::Broken::Question {=Yes ~%-101%No}', 'fractions must be numbers' ),
) as list( $gift, $expected ) ) {
    $error = null;
    try {
        parse( $importer, $gift );
    } catch ( RuntimeException $e ) {
        $error = $e;
    }
    check( $error instanceof RuntimeException && strpos( $error->getMessage(), $expected ) !== false,
        'Invalid GIFT input was accepted or rejected for the wrong reason' );
}
echo "PASS: GIFT parser, general/per-answer feedback, escaped category paths and weight contracts\n";
