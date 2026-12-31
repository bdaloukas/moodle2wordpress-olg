<?php
/** Bounded, read-only question bank list. All SQL values use the existing database adapter. */
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-mmogame-admin-question-quality.php';

final class MmoGame_Admin_Question_List {
    public const PAGE_SIZE = 50;
    public const SEARCH_LENGTH = 120;
    private const TYPES = array( 'multichoice', 'shortanswer' );

    public static function defaults(): array {
        return array( 'category_id' => 0, 'question_type' => '', 'question_search' => '', 'question_page' => 1, 'question_audit' => 0 );
    }

    /** Reject negative, noncanonical and overflowing integers, including numeric arrays. */
    private static function integer( $value ): ?int {
        if ( is_int( $value ) ) {
            return $value >= 0 ? $value : null;
        }
        if ( ! is_string( $value ) || strlen( $value ) > strlen( (string) PHP_INT_MAX ) ||
            ! preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) ) {
            return null;
        }
        $number = (int) $value;
        return (string) $number === $value ? $number : null;
    }

    /** A nonempty return value is fully validated. Invalid requests never broaden the query. */
    public static function from_request( array $request ): ?array {
        $filters = self::defaults();
        foreach ( $filters as $key => $default ) {
            if ( ! array_key_exists( $key, $request ) ) {
                continue;
            }
            if ( ! is_string( $request[ $key ] ) ) {
                return null;
            }
            $value = wp_unslash( $request[ $key ] );
            if ( is_int( $default ) ) {
                $value = self::integer( $value );
                if ( null === $value || ( 'question_page' === $key && $value < 1 ) ||
                    ( 'question_audit' === $key && $value > 1 ) ) {
                    return null;
                }
            } elseif ( 'question_type' === $key ) {
                if ( '' !== $value && ! in_array( $value, self::TYPES, true ) ) {
                    return null;
                }
            } else {
                // Check bytes before Unicode validation. Preserve punctuation literally.
                if ( strlen( $value ) > 4 * self::SEARCH_LENGTH ||
                    ! preg_match( '/\A[^\p{Cc}]{0,120}\z/u', $value ) ) {
                    return null;
                }
                $value = trim( $value );
            }
            $filters[ $key ] = $value;
        }
        return $filters;
    }

    /** Raw values for query-string encoding AND escaped hidden form fields. */
    public static function params( array $filters ): array {
        return array_filter( $filters, static function ( $value, $key ): bool {
            return array_key_exists( $key, self::defaults() ) && $value !== self::defaults()[ $key ];
        }, ARRAY_FILTER_USE_BOTH );
    }

    public static function type_labels(): array {
        return array(
            'multichoice' => __( 'Multiple choice', 'octopus-learning-games' ),
            'shortanswer' => __( 'Short answer', 'octopus-learning-games' ),
        );
    }

    /**
     * Use LOCATE rather than LIKE so percent signs and underscores are literal.
     * The database's existing collation determines case/accent matching.
     * Count and page retrieval share exactly the same predicates and parameters.
     */
    public static function read_page( object $db, array $filters ): array {
        $conditions = array();
        $params = array();
        if ( $filters['category_id'] > 0 ) {
            $conditions[] = 'q.questioncategoryid = ?';
            $params[] = $filters['category_id'];
        }
        if ( '' !== $filters['question_type'] ) {
            $conditions[] = 'q.qtype = ?';
            $params[] = $filters['question_type'];
        }
        if ( '' !== $filters['question_search'] ) {
            $match = 'LOCATE(?, q.name) > 0 OR LOCATE(?, q.questiontext) > 0';
            $params[] = $filters['question_search'];
            $params[] = $filters['question_search'];
            $numeric_id = self::integer( $filters['question_search'] );
            if ( null !== $numeric_id && $numeric_id > 0 ) {
                $match .= ' OR q.id = ?';
                $params[] = $numeric_id;
            }
            $conditions[] = '(' . $match . ')';
        }
        $where = $conditions ? ' WHERE ' . implode( ' AND ', $conditions ) : '';
        $from = ' FROM {mmogame_qb_questions} q';
        $count = $db->get_record_sql( 'SELECT COUNT(*) AS total' . $from . $where, $params );
        $total = self::integer( $count->total ?? null );
        if ( null === $total ) {
            throw new RuntimeException( 'Cannot count questions' );
        }
        // Clamp after COUNT, before calculating the offset. This also handles deleting
        // the last item on the last page and very large but well-formed page numbers.
        $pages = max( 1, intdiv( $total, self::PAGE_SIZE ) + ( 0 !== $total % self::PAGE_SIZE ? 1 : 0 ) );
        $filters['question_page'] = min( $filters['question_page'], $pages );
        $offset = ( $filters['question_page'] - 1 ) * self::PAGE_SIZE;
        $rows = $total ? $db->get_records_sql(
            'SELECT q.id, q.name, q.qtype, q.questioncategoryid, c.name AS category_name, q.timemodified' .
            $from . ' LEFT JOIN {mmogame_qb_questioncategories} c ON c.id = q.questioncategoryid' .
            $where . ' ORDER BY q.id DESC',
            $params, $offset, self::PAGE_SIZE
        ) : array();
        // Fail visibly if the adapter returned an empty/partial result despite COUNT,
        // for example after a query error or a concurrent deletion.
        if ( count( $rows ) !== min( self::PAGE_SIZE, $total - $offset ) ) {
            throw new RuntimeException( 'Question list changed during retrieval' );
        }
        $quality = null;
        $quality_error = false;
        if ( 1 === $filters['question_audit'] ) {
            try {
                $quality = MmoGame_Admin_Question_Quality::read( $db, $rows );
            } catch ( Throwable $e ) {
                // A failed optional audit must never masquerade as a clean audit.
                $quality_error = true;
            }
        }
        return array(
            'quality' => $quality, 'quality_error' => $quality_error,
            'filters' => $filters, 'total' => $total, 'pages' => $pages,
            'rows' => $rows, 'first' => $total ? $offset + 1 : 0,
            'last' => $offset + count( $rows ),
        );
    }
}
