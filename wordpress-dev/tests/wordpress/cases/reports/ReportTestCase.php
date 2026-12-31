<?php
/** Disposable native fixtures for reports, using real SQL and the game lock. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once dirname( __DIR__ ) . '/stations/StationTestCase.php';
require_once MMOGAME_DIR . 'admin/includes/class-mmogame-admin-learning-dashboard.php';

abstract class OLG_ReportTestCase extends OLG_StationTestCase {
    protected MmoGame_Admin_Learning_Dashboard $reports;
    private int $attempt_number = 0;

    public function set_up(): void {
        parent::set_up();
        $this->reports = new MmoGame_Admin_Learning_Dashboard();
        $this->attempt_number = 0;
    }

    protected function report_game( array $game ): stdClass {
        $row = $this->reports->game( $game['id'] );
        $this->assertInstanceOf( stdClass::class, $row );
        return $row;
    }

    /** Create a real isolated player identity; StationTestCase tracks its GUID. */
    protected function report_actor( array $game ): stdClass {
        $guid = $this->device_guid();
        $result = $this->ok( $this->reports->locked( $game['id'], fn() => array(
            'actor' => $this->reports->start_player( $game['id'], $guid ),
        ) ) );
        $this->assertGreaterThan( 0, (int) $result['actor']->id );
        return $result['actor'];
    }

    protected function report_quiz( array $words = array( 'Question A' => 'A', 'Question B' => 'B' ) ): array {
        $g = $this->fixture( 'quiz', 'alone', $words );
        global $wpdb;
        $g['options'] = array();
        foreach ( $g['questions'] as $q ) {
            $this->assertSame( 1, $wpdb->update( $wpdb->prefix . 'mmogame_qb_questions',
                array( 'qtype' => 'multichoice' ), array( 'id' => $q ) ) );
            $a = $this->record( 'mmogame_qb_questions_answers', 'questionid = ?', array( $q ) );
            $w = $this->insert_fixture( 'mmogame_qb_questions_answers', array(
                'questionid' => $q, 'answertext' => 'Incorrect option', 'fraction' => 0.0, 'feedback' => '',
            ) );
            $g['options'][$q] = array( $w, (int) $a->id );
        }
        return $g;
    }

    /** Deterministic stored-attempt fixture, not a reconstruction of actual learner data.
     * Times, missing fields and exclusions are deliberately controlled to test the report.
     */
    protected function report_attempt( array $game, int $user, int $query, int $end, ?int $correct, array $extra = array() ): int {
        $answer = $game['options'][$query][$correct ?? 0] ?? null;
        return $this->insert_fixture( 'mmogame_quiz_attempts', $extra + array(
            'mmogameid' => $game['id'], 'auserid' => $user, 'numgame' => 1,
            'numteam' => 0, 'numattempt' => ++$this->attempt_number, 'numqueryround' => 1,
            'queryid' => $query, 'useranswerid' => $answer, 'useranswer' => null,
            'iscorrect' => $correct, 'layout' => '1,2', 'timestart' => max( 0, $end - 10 ),
            'timeclose' => 0, 'timeanswer' => $end, 'grade' => $correct, 'tools' => 0,
            'attemptkey' => bin2hex( random_bytes( 32 ) ),
        ) );
    }

    /** Scope the capture with the same advisory lock as the admin CSV endpoint. */
    protected function report_csv( array $game, int $period, string $dataset ): array {
        return $this->read_csv( function ( $stream ) use ( $game, $period, $dataset ): void {
            $ret = $this->reports->locked( $game['id'], function () use ( $stream, $game, $period, $dataset ): array {
                $this->reports->research_csv( $stream, $this->report_game( $game ), $period, $dataset );
                return array( 'ok' => true );
            } );
            $this->assertSame( array( 'ok' => true ), $ret );
        } );
    }

    protected function read_csv( callable $writer ): array {
        $stream = fopen( 'php://temp', 'w+b' );
        $this->assertIsResource( $stream );
        try {
            $writer( $stream );
            rewind( $stream );
            $this->assertSame( "\xEF\xBB\xBF", fread( $stream, 3 ) );
            $fields = fgetcsv( $stream, 0, ',', '"', '' );
            $this->assertIsArray( $fields );
            $this->assertCount( count( $fields ), array_unique( $fields ) );
            foreach ( array( 'attemptkey', 'sessionkey', 'roundkey', 'guid', 'device', 'layout', 'hashcompute' ) as $secret ) {
                $this->assertNotContains( $secret, $fields );
            }
            $rows = array();
            while ( false !== ( $cells = fgetcsv( $stream, 0, ',', '"', '' ) ) ) {
                $this->assertCount( count( $fields ), $cells );
                $rows[] = array_combine( $fields, $cells );
            }
            return $rows;
        } finally {
            fclose( $stream );
        }
    }

    protected function one( array $rows, array $fields = array() ): array {
        $matches = array_values( array_filter( $rows, static function ( $row ) use ( $fields ): bool {
            foreach ( $fields as $key => $value ) {
                if ( ! array_key_exists( $key, $row ) || (string) $row[$key] !== (string) $value ) return false;
            }
            return true;
        } ) );
        $this->assertCount( 1, $matches, wp_json_encode( $fields ) );
        return $matches[0];
    }

    protected function fields_equal( array $row, array $expected ): void {
        foreach ( $expected as $key => $value ) {
            $this->assertArrayHasKey( $key, $row );
            $this->assertSame( (string) $value, (string) $row[$key], $key );
        }
    }

    protected function sum_field( array $rows, string $field ): int {
        return array_sum( array_map( static fn( $row ) => (int) $row[$field], $rows ) );
    }
}
