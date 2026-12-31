<?php
/** Read-only, advisory answer/feedback checks for one visible question page. */
defined( 'ABSPATH' ) || exit;

final class MmoGame_Admin_Question_Quality {
    /**
     * Only the selected question IDs are queried. LEFT JOIN and GROUP BY ensure
     * that questions without answers still return a row. A missing aggregate
     * row means failure or concurrent deletion, not "no issues".
     */
    public static function read( object $db, array $questions ): array {
        if ( ! $questions ) {
            return array();
        }
        if ( count( $questions ) > MmoGame_Admin_Question_List::PAGE_SIZE ) {
            throw new InvalidArgumentException( 'Too many questions to audit' );
        }
        $ids = array();
        foreach ( $questions as $question ) {
            $id = (int) $question->id;
            if ( $id <= 0 || isset( $ids[$id] ) ) {
                throw new InvalidArgumentException( 'Invalid question ID' );
            }
            $ids[$id] = $question;
        }
        $placeholders = implode( ', ', array_fill( 0, count( $ids ), '?' ) );
        $sql = 'SELECT q.id AS id,
            COUNT(a.id) AS answers,
            SUM(CASE WHEN CHAR_LENGTH(TRIM(a.answertext)) > 0 THEN 1 ELSE 0 END) AS nonempty,
            SUM(CASE WHEN CHAR_LENGTH(TRIM(a.answertext)) > 0 AND a.fraction > 0 THEN 1 ELSE 0 END) AS positive,
            SUM(CASE WHEN CHAR_LENGTH(TRIM(a.answertext)) > 0 AND a.fraction = 1 THEN 1 ELSE 0 END) AS fullcredit,
            SUM(CASE WHEN CHAR_LENGTH(TRIM(a.answertext)) > 0 AND a.fraction <= 0 THEN 1 ELSE 0 END) AS nonpositive,
            SUM(CASE WHEN a.fraction < -1 OR a.fraction > 1 THEN 1 ELSE 0 END) AS outofrange,
            SUM(CASE WHEN CHAR_LENGTH(TRIM(a.answertext)) > 0 AND
                (a.feedback IS NULL OR CHAR_LENGTH(TRIM(a.feedback)) = 0) THEN 1 ELSE 0 END) AS missing_specific,
            MAX(CASE WHEN CHAR_LENGTH(TRIM(q.generalfeedback)) > 0 THEN 1 ELSE 0 END) AS has_general,
            MAX(CASE WHEN CHAR_LENGTH(TRIM(q.questiontext)) > 0 THEN 1 ELSE 0 END) AS has_text
            FROM {mmogame_qb_questions} q
            LEFT JOIN {mmogame_qb_questions_answers} a ON a.questionid = q.id
            WHERE q.id IN (' . $placeholders . ') GROUP BY q.id';
        $rows = $db->get_records_sql( $sql, array_keys( $ids ) );
        if ( count( $rows ) !== count( $ids ) ) {
            throw new RuntimeException( 'Incomplete question audit' );
        }
        $result = array();
        foreach ( $rows as $row ) {
            $id = (int) $row->id;
            if ( ! isset( $ids[$id] ) || isset( $result[$id] ) ) {
                throw new RuntimeException( 'Unexpected question audit row' );
            }
            $result[$id] = self::classify( $ids[$id], $row );
        }
        return $result;
    }

    /** Validate aggregate values before presenting advisory findings. */
    public static function classify( object $question, object $row ): array {
        $v = array();
        foreach ( array( 'answers', 'nonempty', 'positive', 'fullcredit', 'nonpositive', 'outofrange',
            'missing_specific', 'has_general', 'has_text' ) as $key ) {
            $raw = $row->$key ?? null;
            if ( ( ! is_int( $raw ) && ! is_string( $raw ) ) ||
                ! preg_match( '/^(0|[1-9][0-9]*)$/D', (string) $raw ) ||
                (string) (int) $raw !== (string) $raw ) {
                throw new RuntimeException( 'Invalid question audit count' );
            }
            $v[$key] = (int) $raw;
        }
        if ( $v['nonempty'] > $v['answers'] || $v['positive'] > $v['nonempty'] ||
            $v['nonpositive'] !== $v['nonempty'] - $v['positive'] ||
            $v['fullcredit'] > $v['positive'] || $v['outofrange'] > $v['answers'] ||
            $v['missing_specific'] > $v['nonempty'] || $v['has_general'] > 1 || $v['has_text'] > 1 ) {
            throw new RuntimeException( 'Inconsistent question audit' );
        }

        $warnings = array();
        $missing = array();
        if ( '' === trim( (string) ( $question->name ?? '' ) ) ) $warnings[] = 'no_name';
        if ( 0 === $v['has_text'] ) $warnings[] = 'no_text';
        if ( null === ( $question->category_name ?? null ) ) $warnings[] = 'no_category';
        if ( ! in_array( (string) $question->qtype, array( 'multichoice', 'shortanswer' ), true ) ) $warnings[] = 'unsupported_type';
        if ( 0 === $v['nonempty'] ) $warnings[] = 'no_answers';
        if ( $v['nonempty'] < $v['answers'] ) $warnings[] = 'blank_answers';
        if ( $v['outofrange'] > 0 ) $warnings[] = 'fraction_range';
        if ( $v['nonempty'] > 0 && 0 === $v['positive'] ) $warnings[] = 'no_positive';
        if ( $v['positive'] > 0 && 0 === $v['fullcredit'] ) $warnings[] = 'no_full_credit';
        if ( 'multichoice' === $question->qtype ) {
            if ( $v['nonempty'] < 2 ) $warnings[] = 'too_few_choices';
            if ( $v['nonempty'] >= 2 && 0 === $v['nonpositive'] ) $warnings[] = 'no_nonpositive_choice';
        }
        if ( 0 === $v['has_general'] ) $missing[] = 'no_general_feedback';
        if ( $v['missing_specific'] > 0 ) $missing[] = 'missing_specific_feedback';
        return $v + array( 'warnings' => $warnings, 'missing_feedback' => $missing );
    }

    /** No database text is included in diagnostic messages. */
    public static function labels(): array {
        return array(
            'no_name' => __( 'Missing question name.', 'octopus-learning-games' ),
            'no_text' => __( 'Missing stored question text.', 'octopus-learning-games' ),
            'no_category' => __( 'Question category is missing.', 'octopus-learning-games' ),
            'unsupported_type' => __( 'Unsupported question type.', 'octopus-learning-games' ),
            'no_answers' => __( 'No non-empty answers.', 'octopus-learning-games' ),
            'blank_answers' => __( 'One or more stored answers are empty.', 'octopus-learning-games' ),
            'fraction_range' => __( 'Answer fraction outside the range -1 to 1.', 'octopus-learning-games' ),
            'no_positive' => __( 'No answer with positive credit.', 'octopus-learning-games' ),
            'no_full_credit' => __( 'Positive credit exists, but no answer has fraction 1.', 'octopus-learning-games' ),
            'too_few_choices' => __( 'Fewer than two non-empty multiple-choice options.', 'octopus-learning-games' ),
            'no_nonpositive_choice' => __( 'All non-empty multiple-choice options have positive credit.', 'octopus-learning-games' ),
            'no_general_feedback' => __( 'No general feedback.', 'octopus-learning-games' ),
            'missing_specific_feedback' => __( 'Some non-empty answers lack specific feedback.', 'octopus-learning-games' ),
        );
    }
}
