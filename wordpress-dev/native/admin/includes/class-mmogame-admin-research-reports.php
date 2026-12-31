<?php
/** Explicit, read-only research datasets. No authentication tokens or raw state exports.
 * @package OctopusLearningGames
 */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-mmogame-admin-event-analytics.php';

class MmoGame_Admin_Research_Reports extends MmoGame_Admin_Event_Analytics {
    // All identifiers used in SQL are code-owned constants, never request parameters.
    // Format: type, table suffix, stored columns, text columns, optional time interval.
    private const TABLES = [
        'learning_events' => ['*','_learning_events','id source_type mode roundid memberid auserid seat revision event_index event_type outcome scopekind queryid positionnum choiceindex iscorrect recordedms','source_type mode event_type outcome scopekind'],
        'question_stats' => ['*','_aa_stats','id auserid queryid numteam counterror timeerror countcorrect countused percent serialcorrects isvalid',''],
        'quiz_attempts' => ['quiz','_quiz_attempts','id auserid numteam numattempt numqueryround queryid useranswerid useranswer iscorrect timestart timeclose timeanswer grade theta difficulty tools','useranswer',['timestart','timeanswer']],
        'hangman_attempts' => ['hangman','_hangman_attempts','id auserid queryid seriesid positionnum concept clue lang letters errors iscorrect score timecreated timeanswer','concept clue lang letters',['timecreated','timeanswer']],
        'hangman_series' => ['hangman','_hangman_series','id kind player1 player2 sequence1 sequence2 roundno rankvalue created closed','kind',['created','closed']],
        'anagram_attempts' => ['anagram','_anagram_attempts','id auserid roundid positionnum queryid revision submitted result timecreated timeanswer','submitted result',['timecreated','timeanswer']],
        'anagram_rounds' => ['anagram','_anagram_rounds','id kind player1 player2 sequence1 sequence2 wordcount rankvalue created retired','kind'],
        'anagram_shared_words' => ['anagram','_anagram_shared_words','id kind roundno seats queryid scorea scoreb created finished retired','kind',['created','finished']],
        'anagram_shared_seats' => ['anagram','_anagram_shared_seats','id roundid auserid seat points outcome','outcome'],
        'crossword_rounds' => ['crossword','_crossword_rounds','id kind created retired','kind'],
        'crossword_members' => ['crossword','_crossword_members','id roundid auserid seat revision points bonus finishorder',''],
        'pwn_rounds' => ['pwn','_pwn_rounds','id kind leader roundno duelid created finished retired','kind',['created','finished']],
        'pwn_members' => ['pwn','_pwn_members','id roundid auserid seat revision points steps lost',''],
        'snakes_rounds' => ['snakes','_snakes_rounds','id kind leader roundno duelid created finished retired','kind',['created','finished']],
        'snakes_members' => ['snakes','_snakes_members','id roundid auserid seat revision points mistakes',''],
        'syllable_rounds' => ['syllable','_syllable_rounds','id kind leader roundno duelid created finished retired','kind',['created','finished']],
        'syllable_members' => ['syllable','_syllable_members','id roundid auserid seat revision points mistakes bonus',''],
        'wordsearch_rounds' => ['wordsearch','_wordsearch_rounds','id kind leader roundno duelid created finished retired','kind',['created','finished']],
        'wordsearch_members' => ['wordsearch','_wordsearch_members','id roundid auserid seat revision points mistakes bonus',''],
    ];

    // Projections unpack only the listed fields from persisted JSON. The source
    // object is never serialized into the CSV (it may contain solutions/seeds).
    private const PROJECTIONS = [
        'crossword_words' => ['crossword','_crossword_members','id roundid auserid seat results','member_id roundid auserid seat queryid status errors first_correct','status'],
        'syllable_targets' => ['syllable','_syllable_rounds','id kind layout retired','roundid kind group_index target_index queryid resolution resolved_time by_seat','kind resolution'],
        'wordsearch_targets' => ['wordsearch','_wordsearch_rounds','id kind layout retired','roundid kind group_index target_index queryid resolution resolved_time by_seat','kind resolution'],
        'anagram_race_submissions' => ['anagram','_anagram_shared_words','id kind queryid layout finished retired','roundid queryid seat answer skipped batch points result','answer result'],
    ];

    /** Include current-type datasets even when empty, plus any legacy stored type.
     * Counts represent source records, not projected child rows.
     */
    public static function datasets( stdClass $game, array $counts ): array {
        $result = [];
        foreach ( self::TABLES + self::PROJECTIONS as $key => $spec ) {
            if ( '*' === $spec[0] || $game->type === $spec[0] || !empty( $counts[$spec[1]] ) ) {
                $result[$key] = [
                    'source_records'=>(int)($counts[$spec[1]] ?? 0),
                    'projected'=>isset(self::PROJECTIONS[$key]),
                ];
            }
        }
        $sources = self::sources($game,$counts);
        if ($sources) {
            foreach (self::DATASETS as $key) {
                $result[$key] = [
                    'source_records'=>array_sum($sources),
                    'projected'=>false,
                    'aggregate'=>true,
                ];
            }
        }
        if (self::event_reports_available($game,$counts)) {
            foreach (self::EVENT_DATASETS as $key) {
                $result[$key]=[
                    'source_records'=>(int)($counts['_learning_events']??0),
                    'projected'=>false,
                    'aggregate'=>true,
                    'event_aggregate'=>true,
                ];
            }
        }
        return $result;
    }

    /** Preserve numeric values including negative scores; reject corrupt cells. */
    private static function cell( $value, bool $is_text ): string {
        if ( null === $value ) {
            return '';
        }
        if ( is_bool( $value ) && !$is_text ) {
            return $value ? '1' : '0';
        }
        if ( !is_scalar( $value ) ) {
            throw new RuntimeException( 'Invalid research cell' );
        }
        if ( $is_text ) {
            return self::csv_text( $value );
        }
        $value = (string) $value;
        if ( !preg_match( '/^-?[0-9]+(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?$/D', $value ) ) {
            throw new RuntimeException( 'Invalid numeric research cell' );
        }
        return $value;
    }

    private static function elapsed( $start, $end ): string {
        $start = self::number( $start );
        $end = self::number( $end );
        return null !== $start && null !== $end && $start > 0 && $end >= $start ? (string)($end-$start) : '';
    }

    private static function decoded( string $json ): array {
        $data = json_decode( $json, true, 64, JSON_THROW_ON_ERROR );
        if ( !is_array( $data ) ) {
            throw new RuntimeException( 'Invalid research state' );
        }
        return $data;
    }

    /** Emit actual stored child results, never one fabricated response per guess. */
    private static function projection( string $dataset, stdClass $row ): iterable {
        if ( 'crossword_words' === $dataset ) {
            foreach ( self::decoded($row->results) as $query => $result ) {
                yield [$row->id,$row->roundid,$row->auserid,$row->seat,$query,$result['status'],$result['errors'],$result['first']];
            }
            return;
        }
        // Splitrace retains individual submissions. Other shared Anagram modes
        // use different state structures and have their round/seat datasets.
        if ( 'anagram_race_submissions' === $dataset ) {
            if ( 'splitrace' !== $row->kind ) {
                return;
            }
            $data = self::decoded($row->layout);
            if ( (int)$row->retired !== 0 && $data === [] ) {
                return; // Explicit erasure scrubbed an inseparable shared board.
            }
            if ( !isset($data['submissions']) || !is_array($data['submissions']) ) {
                throw new RuntimeException('Invalid research submissions');
            }
            foreach ( $data['submissions'] as $seat => $submission ) {
                if ( null === $submission ) {
                    continue;
                }
                // During an unfinished race, the stored zero points are provisional.
                $done = (int)$row->finished > 0;
                yield [$row->id,$row->queryid,$seat,$submission['answer'],$submission['skip'],$submission['batch'],
                    $done ? $submission['points'] : null,$done ? $submission['result'] : null];
            }
            return;
        }
        $data = self::decoded($row->layout);
        if ( (int)$row->retired !== 0 && $data === [] ) {
            return; // No recoverable target state after deliberate erasure.
        }
        if ( !isset($data['layouts']) || !is_array($data['layouts']) ) {
            throw new RuntimeException('Invalid research layouts');
        }
        foreach ( $data['layouts'] as $group => $layout ) {
            foreach ( $layout['targets'] as $index => $target ) {
                yield [$row->id,$row->kind,$group,$index,$target['id'],$target['resolved'],$target['time'],$target['by'] ?? null];
            }
        }
    }

    /** Caller holds the common per-game lock. Page on primary key to bound memory. */
    public function research_csv( $stream, stdClass $game, int $period, string $dataset ): void {
        $periods = $this->periods($game);
        if ( !array_key_exists($period,$periods) || !array_key_exists($dataset,self::datasets($game,$periods[$period])) ) {
            throw new InvalidArgumentException( 'Dataset or period unavailable' );
        }
        if (in_array($dataset,self::DATASETS,true)) {
            $this->learning_csv($stream,$game,$period,$dataset,$periods[$period]);
            return;
        }
        if (in_array($dataset,self::EVENT_DATASETS,true)) {
            $this->event_csv($stream,$game,$period,$dataset,$periods[$period]);
            return;
        }
        $projected = isset(self::PROJECTIONS[$dataset]);
        $spec = $projected ? self::PROJECTIONS[$dataset] : self::TABLES[$dataset];
        $select = explode(' ',$spec[2]);
        $headers = $projected ? explode(' ',$spec[3]) : $select;
        $texts = explode(' ',$projected ? $spec[4] : $spec[3]);
        $interval = $projected ? null : ($spec[4] ?? null);
        $write = static function(array $row) use ($stream): void {
            if ( false === fputcsv($stream,$row,',','"','') ) {
                throw new RuntimeException('CSV write failed');
            }
        };
        $write(array_merge(["\xEF\xBB\xBF".'game_id','period','dataset'],$headers,$interval ? ['elapsed_seconds'] : []));
        $cursor = 0;
        $id = (int)$game->id;
        do {
            $rows = $this->rows('SELECT '.implode(',',$select).' FROM %i WHERE mmogameid=%d AND numgame=%d AND id>%d ORDER BY id ASC LIMIT 500',
                [$this->table($spec[1]),$id,$period,$cursor]);
            foreach ( $rows as $row ) {
                $next = self::number($row->id);
                if ( null === $next || $next <= $cursor ) {
                    throw new RuntimeException('Invalid research cursor');
                }
                $cursor = $next;
                $records = $projected ? self::projection($dataset,$row) : [array_map(static fn($field)=>$row->$field,$headers)];
                foreach ( $records as $record ) {
                    $cells = [$id,$period,$dataset];
                    foreach ( $headers as $index => $field ) {
                        $cells[] = self::cell($record[$index],in_array($field,$texts,true));
                    }
                    if ( $interval ) {
                        $cells[] = self::elapsed($row->{$interval[0]},$row->{$interval[1]});
                    }
                    $write($cells);
                }
            }
        } while ( count($rows) === 500 );
    }
}
