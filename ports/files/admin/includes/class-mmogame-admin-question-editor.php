<?php
/** Validated manual question-bank editor. GIFT and game writers are separate. */
defined( 'ABSPATH' ) || exit;

final class MmoGame_Question_Edit_Error extends RuntimeException {}

final class MmoGame_Admin_Question_Editor {
    private const QUESTION_FIELDS = array( 'name', 'questiontext', 'generalfeedback', 'qtype', 'questioncategoryid' );
    private const ANSWER_FIELDS = array( 'answertext', 'fraction', 'feedback' );
    public const MAX_ROWS = 200;

    /** Canonical non-negative integer, never absint coercion or nested input. */
    public static function id( $value ): int {
        if ( ! is_string( $value ) || ! preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) ||
            (string) (int) $value !== $value ) {
            throw new MmoGame_Question_Edit_Error( 'invalid' );
        }
        return (int) $value;
    }

    private static function string( array $input, string $key ): string {
        if ( ! isset( $input[$key] ) || ! is_string( $input[$key] ) ) {
            throw new MmoGame_Question_Edit_Error( 'invalid' );
        }
        return wp_unslash( $input[$key] );
    }

    /** Reject partially submitted or nested forms before any database mutation. */
    public static function parse( array $post ): array {
        if ( '1' !== self::string( $post, 'question_complete' ) ) {
            throw new MmoGame_Question_Edit_Error( 'invalid' );
        }
        $id = self::id( self::string( $post, 'question_id' ) );
        $operation = self::string( $post, 'question_operation' );
        $token = self::string( $post, 'question_revision' );
        if ( ! in_array( $operation, array( 'save', 'copy' ), true ) ||
            ( 0 === $id && ( 'save' !== $operation || '' !== $token ) ) ||
            ( $id > 0 && ! preg_match( '/^[a-f0-9]{64}$/D', $token ) ) ) {
            throw new MmoGame_Question_Edit_Error( 'invalid' );
        }
        $count = self::id( self::string( $post, 'question_rows' ) );
        if ( $count < 1 || $count > self::MAX_ROWS || ! isset( $post['answers'] ) ||
            ! is_array( $post['answers'] ) || array_keys( $post['answers'] ) !== range( 0, $count - 1 ) ) {
            throw new MmoGame_Question_Edit_Error( 'invalid' );
        }

        $question = array();
        foreach ( self::QUESTION_FIELDS as $key ) {
            $question[$key] = self::string( $post, $key );
        }
        $question['questioncategoryid'] = self::id( $question['questioncategoryid'] );
        if ( ! $question['questioncategoryid'] ) throw new MmoGame_Question_Edit_Error( 'category' );
        if ( ! in_array( $question['qtype'], array( 'multichoice', 'shortanswer' ), true ) ) {
            throw new MmoGame_Question_Edit_Error( 'type' );
        }
        $rows = array();
        $seen = array();
        foreach ( $post['answers'] as $row ) {
            if ( ! is_array( $row ) || count( $row ) !== 4 ) throw new MmoGame_Question_Edit_Error( 'invalid' );
            $answerid = self::id( self::string( $row, 'id' ) );
            if ( $answerid && ( ! $id || isset( $seen[$answerid] ) ) ) throw new MmoGame_Question_Edit_Error( 'invalid' );
            if ( $answerid ) $seen[$answerid] = true;
            $values = array();
            foreach ( self::ANSWER_FIELDS as $key ) $values[$key] = self::string( $row, $key );
            $rows[] = array( 'id' => $answerid, 'data' => $values );
        }
        return compact( 'id', 'operation', 'token', 'question', 'rows' );
    }

    private static function content( object $row, array $fields ): array {
        $data = array();
        foreach ( $fields as $key ) $data[$key] = $row->$key ?? null;
        return $data;
    }

    /** Full stored-content fingerprint (including answer identities, not just second-resolution time). */
    public static function revision( object $question, array $answers ): string {
        $rows = array();
        foreach ( $answers as $a ) {
            $rows[(int) $a->id] = self::content( $a, self::ANSWER_FIELDS );
        }
        ksort( $rows, SORT_NUMERIC );
        return hash( 'sha256', serialize( array( (int) $question->id, $question->timemodified,
            self::content( $question, self::QUESTION_FIELDS ), $rows ) ) );
    }

    private static function normalize_lines( string $value ): string {
        return str_replace( array( "\r\n", "\r" ), "\n", $value );
    }

    /** Preserve previously stored values when unchanged; sanitize changed text only. */
    private static function text( string $raw, $old, string $kind, bool $existing ): ?string {
        if ( $existing && self::normalize_lines( $raw ) === self::normalize_lines( (string) $old ) ) {
            return $old === null ? null : (string) $old;
        }
        if ( 'html' === $kind ) return wp_kses_post( $raw );
        if ( 'textarea' === $kind ) return sanitize_textarea_field( $raw );
        return sanitize_text_field( $raw );
    }

    /** Compare submitted rows with the locked snapshot. No SQL or writes here. */
    public static function plan( array $form, ?object $old, array $previous ): array {
        $existing = null !== $old;
        if ( $existing !== ( $form['id'] > 0 ) ||
            ( $existing && ! hash_equals( self::revision( $old, $previous ), $form['token'] ) ) ) {
            throw new MmoGame_Question_Edit_Error( 'stale' );
        }
        $old_rows = array();
        foreach ( $previous as $a ) $old_rows[(int) $a->id] = $a;
        $data = $form['question'];
        $question = array();
        foreach ( array( 'name'=>'text', 'questiontext'=>'html', 'generalfeedback'=>'html' ) as $key=>$kind ) {
            $question[$key] = self::text( $data[$key], $old->$key ?? null, $kind, $existing );
        }
        $question['qtype'] = $data['qtype'];
        $question['questioncategoryid'] = $data['questioncategoryid'];
        if ( '' === trim( (string) $question['name'] ) ) throw new MmoGame_Question_Edit_Error( 'name' );
        if ( '' === trim( wp_strip_all_tags( (string) $question['questiontext'] ) ) ) throw new MmoGame_Question_Edit_Error( 'text' );
        if ( ! preg_match( '/\A.{1,255}\z/us', $question['name'] ) ) throw new MmoGame_Question_Edit_Error( 'name' );

        $updates = $inserts = $deletes = array();
        $seen = array();
        $positive = $nonempty = 0;
        foreach ( $form['rows'] as $row ) {
            $id = $row['id'];
            $a = $id ? ( $old_rows[$id] ?? null ) : null;
            if ( $id && ( ! $a || isset( $seen[$id] ) ) ) throw new MmoGame_Question_Edit_Error( 'stale' );
            if ( $id ) $seen[$id] = true;
            $raw = $row['data'];
            $answer = self::text( $raw['answertext'], $a->answertext ?? null, 'text', null !== $a );
            // An empty new slot is ignored. Clearing an existing answer removes
            // that answer, except for an originally blank row left untouched.
            if ( '' === trim( (string) $answer ) ) {
                if ( $a && '' !== trim( (string) $a->answertext ) ) $deletes[] = $id;
                if ( ! $a || '' !== trim( (string) $a->answertext ) ) continue;
            }
            $fraction = $raw['fraction'];
            if ( strlen( $fraction ) > 100 || ! preg_match( '/^[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?$/D', $fraction ) ||
                ! is_finite( (float) $fraction ) || (float) $fraction < -1 || (float) $fraction > 1 ) {
                throw new MmoGame_Question_Edit_Error( 'fraction' );
            }
            $fraction = $a && (float) $a->fraction === (float) $fraction ? (string) $a->fraction : $fraction;
            $feedback = self::text( $raw['feedback'], $a->feedback ?? null, 'textarea', null !== $a );
            $values = array( 'answertext'=>$answer, 'fraction'=>$fraction, 'feedback'=>$feedback );
            if ( '' !== trim( (string) $answer ) ) {
                ++$nonempty;
                if ( (float) $fraction > 0 ) ++$positive;
            }
            if ( 'copy' === $form['operation'] || ! $id ) {
                $inserts[] = $values;
            } elseif ( $values !== array( 'answertext'=>$a->answertext, 'fraction'=>(string) $a->fraction, 'feedback'=>$a->feedback ) ) {
                $updates[$id] = $values;
            }
        }
        if ( count( $seen ) !== count( $old_rows ) ) throw new MmoGame_Question_Edit_Error( 'stale' );
        if ( ! $nonempty ) throw new MmoGame_Question_Edit_Error( 'answer' );
        if ( 'multichoice' === $question['qtype'] && ! $positive ) throw new MmoGame_Question_Edit_Error( 'positive' );

        $question_changed = ! $existing;
        if ( $existing ) {
            foreach ( self::QUESTION_FIELDS as $key ) {
                if ( 'questioncategoryid' === $key ? (int) $old->$key !== $question[$key] : $old->$key !== $question[$key] ) {
                    $question_changed = true;
                }
            }
        }
        return compact( 'question', 'question_changed', 'updates', 'inserts', 'deletes' );
    }

    /** Fixed localized notice messages, not exception content from the database. */
    public static function error_message( string $code ): string {
        $messages = array(
            'invalid'=>__( 'Incomplete or invalid question form. Reload and retry.', 'octopus-learning-games' ),
            'stale'=>__( 'The question changed since this form was opened. Reload before editing.', 'octopus-learning-games' ),
            'category'=>__( 'Select an existing question category.', 'octopus-learning-games' ),
            'type'=>__( 'Invalid question type.', 'octopus-learning-games' ),
            'name'=>__( 'The question name is required and must be at most 255 characters.', 'octopus-learning-games' ),
            'text'=>__( 'Question text is required.', 'octopus-learning-games' ),
            'fraction'=>__( 'Answer fractions must be numbers between -1 and 1.', 'octopus-learning-games' ),
            'answer'=>__( 'At least one answer is required.', 'octopus-learning-games' ),
            'positive'=>__( 'A multichoice question needs at least one correct answer with fraction > 0.', 'octopus-learning-games' ),
            'history'=>__( 'This question has stored attempt, statistics or event references. Save as a new question instead.', 'octopus-learning-games' ),
            'engine'=>__( 'Question editing requires InnoDB question-bank tables.', 'octopus-learning-games' ),
        );
        return $messages[$code] ?? __( 'Question operation failed. Check the database before retrying.', 'octopus-learning-games' );
    }
}
