<?php
/** Transactional manual editor for the three question-bank tables. */
defined( 'ABSPATH' ) || exit;

final class MmoGame_Admin_Question_Editor_Store {
    private const QUESTIONS = 'mmogame_qb_questions';
    private const ANSWERS = 'mmogame_qb_questions_answers';
    private const CATEGORIES = 'mmogame_qb_questioncategories';
    /** Explicit relational references only; JSON snapshots in other modes are not inspected. */
    public const REFERENCE_TABLES = array(
        'mmogame_quiz_attempts', 'mmogame_aa_stats', 'mmogame_as_heuristic', 'mmogame_as_irt',
        'mmogame_hangman_attempts', 'mmogame_anagram_attempts', 'mmogame_anagram_shared_words',
        'mmogame_learning_events',
    );
    private object $db;
    private string $prefix;

    public function __construct( object $db ) {
        $this->db = $db;
        $this->prefix = $db->prefix;
    }

    private function table( string $name ): string {
        return $this->prefix . $name;
    }

    private function rows( string $sql, array $params ): array {
        $prepared = $this->db->prepare( $sql, $params );
        if ( ! is_string( $prepared ) || '' === $prepared ) throw new RuntimeException( 'Prepare failed' );
        $rows = $this->db->get_results( $prepared );
        if ( $this->db->last_error || ! is_array( $rows ) ) throw new RuntimeException( 'Read failed' );
        return $rows;
    }

    /** The view reads current, uncached data; the save repeats it with row locks. */
    public function snapshot( int $id, bool $lock = false ): ?array {
        if ( $id <= 0 ) return null;
        $suffix = $lock ? ' FOR UPDATE' : '';
        $questions = $this->rows( 'SELECT id,name,questiontext,generalfeedback,qtype,questioncategoryid,timecreated,timemodified FROM %i WHERE id=%d' . $suffix,
            array( $this->table( self::QUESTIONS ), $id ) );
        if ( ! $questions ) return null;
        if ( count( $questions ) !== 1 ) throw new RuntimeException( 'Unexpected question rows' );
        $answers = $this->rows( 'SELECT id,questionid,answertext,fraction,feedback FROM %i WHERE questionid=%d ORDER BY id ASC' . $suffix,
            array( $this->table( self::ANSWERS ), $id ) );
        return array( 'question'=>$questions[0], 'answers'=>array_values( $answers ) );
    }

    /** Fail closed rather than pretending rollback is supported on MyISAM. */
    private function check_engines(): void {
        $tables = array_map( fn( $name ) => $this->table( $name ), array( self::QUESTIONS, self::ANSWERS, self::CATEGORIES ) );
        $rows = $this->rows( 'SELECT TABLE_NAME AS table_name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (%s,%s,%s)', $tables );
        $engines = array();
        foreach ( $rows as $row ) $engines[$row->table_name] = strtolower( (string) $row->engine );
        foreach ( $tables as $table ) {
            if ( 'innodb' !== ( $engines[$table] ?? '' ) ) throw new MmoGame_Question_Edit_Error( 'engine' );
        }
    }

    private function transaction( callable $work ): array {
        $this->check_engines();
        if ( false === $this->db->query( 'START TRANSACTION' ) ) throw new RuntimeException( 'Start failed' );
        try {
            $result = $work();
            if ( false === $this->db->query( 'COMMIT' ) ) throw new RuntimeException( 'Commit failed' );
        } catch ( Throwable $e ) {
            if ( false === $this->db->query( 'ROLLBACK' ) ) {
                // Use a literal message; keep the original Throwable as the cause, not output.
                $rollback_error = new RuntimeException( 'Rollback failed', 0, $e );
                throw $rollback_error;
            }
            throw $e;
        }
        // Cache invalidation only after commit; a rolled-back operation changes no cache.
        if ( ! empty( $result['changed'] ) ) {
            foreach ( array_unique( array( $result['id'], $result['source_id'] ) ) as $id ) {
                if ( $id > 0 ) {
                    wp_cache_delete( 'get_question' . $id, 'mmogame' );
                    wp_cache_delete( 'get_answers_for_question' . $id, 'mmogame' );
                }
            }
            wp_cache_delete( 'get_questions0', 'mmogame' );
            foreach ( array_unique( $result['categories'] ) as $id ) {
                wp_cache_delete( 'get_questions' . $id, 'mmogame' );
                wp_cache_delete( 'category_has_questions_' . $id, 'mmogame' );
            }
        }
        return $result;
    }

    private function check_category( int $id ): void {
        if ( ! $this->rows( 'SELECT id FROM %i WHERE id=%d FOR UPDATE', array( $this->table( self::CATEGORIES ), $id ) ) ) {
            throw new MmoGame_Question_Edit_Error( 'category' );
        }
    }

    private function check_history( int $id ): void {
        foreach ( self::REFERENCE_TABLES as $table ) {
            if ( $this->rows( 'SELECT id FROM %i WHERE queryid=%d LIMIT 1', array( $this->table( $table ), $id ) ) ) {
                throw new MmoGame_Question_Edit_Error( 'history' );
            }
        }
    }

    /** Explicit formats keep fraction decimal input as text for conversion to DOUBLE,
     * rather than wpdb's %f default six-decimal rounding. */
    private static function formats( array $data ): array {
        return array_map( static fn( $v ) => is_int( $v ) ? '%d' : '%s', array_values( $data ) );
    }

    private function insert( string $table, array $data ): int {
        if ( 1 !== $this->db->insert( $this->table( $table ), $data, self::formats( $data ) ) ||
            (int) $this->db->insert_id <= 0 ) throw new RuntimeException( 'Insert failed' );
        return (int) $this->db->insert_id;
    }

    private function update( string $table, array $data, array $where ): void {
        if ( false === $this->db->update( $this->table( $table ), $data, $where,
            self::formats( $data ), self::formats( $where ) ) ) throw new RuntimeException( 'Update failed' );
    }

    private function delete( string $table, array $where, bool $exact = true ): void {
        $affected = $this->db->delete( $this->table( $table ), $where, self::formats( $where ) );
        if ( false === $affected || ( $exact && 1 !== $affected ) ) throw new RuntimeException( 'Delete failed' );
    }

    /** Save in-place with stable surviving IDs, or insert a distinct copy. */
    public function save( array $form ): array {
        return $this->transaction( function () use ( $form ): array {
            $id = $form['id'];
            $snapshot = $id ? $this->snapshot( $id, true ) : null;
            if ( $id && ! $snapshot ) throw new MmoGame_Question_Edit_Error( 'stale' );
            $old = $snapshot['question'] ?? null;
            $plan = MmoGame_Admin_Question_Editor::plan( $form, $old, $snapshot['answers'] ?? array() );
            $category = $plan['question']['questioncategoryid'];
            $this->check_category( $category );
            $categories = array( $category, (int) ( $old->questioncategoryid ?? $category ) );
            $source_id = $id;
            $now = time();

            if ( ! $id || 'copy' === $form['operation'] ) {
                $id = $this->insert( self::QUESTIONS, $plan['question'] + array( 'timecreated'=>$now, 'timemodified'=>$now ) );
                foreach ( $plan['inserts'] as $a ) $this->insert( self::ANSWERS, $a + array( 'questionid'=>$id ) );
                return array( 'id'=>$id, 'source_id'=>$source_id, 'categories'=>$categories, 'changed'=>true,
                    'result'=>$source_id ? 'copied' : 'added' );
            }
            if ( ! $plan['question_changed'] && ! $plan['updates'] && ! $plan['inserts'] && ! $plan['deletes'] ) {
                return array( 'id'=>$id, 'changed'=>false, 'result'=>'unchanged' );
            }
            $this->check_history( $id );
            // Advance even when two legitimate edits occur during one second.
            $prior = (int) $old->timemodified;
            if ( $prior === PHP_INT_MAX ) throw new RuntimeException( 'Modification counter overflow' );
            $now = max( $now, $prior + 1 );
            $this->update( self::QUESTIONS, $plan['question'] + array( 'timemodified'=>$now ), array( 'id'=>$id ) );
            foreach ( $plan['updates'] as $answerid=>$a ) {
                $this->update( self::ANSWERS, $a, array( 'id'=>$answerid, 'questionid'=>$id ) );
            }
            foreach ( $plan['inserts'] as $a ) $this->insert( self::ANSWERS, $a + array( 'questionid'=>$id ) );
            foreach ( $plan['deletes'] as $answerid ) $this->delete( self::ANSWERS, array( 'id'=>$answerid, 'questionid'=>$id ) );
            return array( 'id'=>$id, 'source_id'=>$source_id, 'categories'=>$categories, 'changed'=>true, 'result'=>'updated' );
        } );
    }

    /** The list carries the observed modification timestamp, not a full answer snapshot. */
    public function remove( int $id, int $modified ): array {
        return $this->transaction( function () use ( $id, $modified ): array {
            $snapshot = $this->snapshot( $id, true );
            if ( ! $snapshot || (int) $snapshot['question']->timemodified !== $modified ) {
                throw new MmoGame_Question_Edit_Error( 'stale' );
            }
            $this->check_history( $id );
            $this->delete( self::ANSWERS, array( 'questionid'=>$id ), false );
            $this->delete( self::QUESTIONS, array( 'id'=>$id ) );
            return array( 'id'=>$id, 'source_id'=>$id, 'categories'=>array( (int) $snapshot['question']->questioncategoryid ),
                'changed'=>true, 'result'=>'deleted' );
        } );
    }
}
