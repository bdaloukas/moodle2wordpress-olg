<?php
/** Descriptive within-session learning metrics from individual attempt records.
 * @package OctopusLearningGames
 */
defined('ABSPATH') || exit;
require_once __DIR__ . '/class-mmogame-admin-history.php';

/** Pure computations shared by every report grain. No student names or gameplay keys. */
final class MmoGame_Learning_Metrics {
    public const COUNTS = [
        'records','valid_attempts','correct_attempts','incorrect_attempts','open_attempts',
        'skipped_attempts','timeout_attempts','no_answer_attempts','unscored_attempts',
        'incomplete_attempts','aided_attempts','unknown_tool_attempts','elapsed_n','elapsed_sum_seconds'
    ];

    /** Strict DB integer conversion. Negative IDs/times are not analytical values. */
    public static function integer($value): ?int {
        if (is_int($value)) {
            return $value;
        }
        if (!is_string($value) || !preg_match('/^-?(0|[1-9][0-9]*)$/D',$value) || (string)(int)$value !== $value) {
            return null;
        }
        return (int)$value;
    }

    /** Normalize exactly one stored record; excluded categories are disjoint. */
    public static function classify(string $source, stdClass $row): array {
        $end = self::integer($row->timeanswer);
        $start = self::integer($row->started);
        $tools = $source === 'quiz' ? self::integer($row->tools) : null;
        if ($tools !== null && $tools < 0) {
            $tools = null;
        }
        $record = ['category'=>'unscored','correct'=>null,'end'=>$end,'elapsed'=>null,'tools'=>$tools];
        if ($end === 0) {
            $record['category']='open';
            return $record;
        }
        if ($end === null || $end < 0) {
            return $record;
        }
        if ($source === 'quiz') {
            // Quiz Solo/ADuel and Split have different help bits; skip is 2 in both.
            // Legacy skip records may have no saved answer and no tool bit.
            if ($tools !== null && $tools >= 0 && ($tools & 2)) {
                $record['category']='skipped';
                return $record;
            }
            $close=self::integer($row->timeclose);
            if ($close !== null && $close > 0 && $end > $close && $end-$close > 1) {
                $record['category']='timeout';
                return $record;
            }
            $answerid=self::integer($row->useranswerid);
            if (($answerid === null || $answerid <= 0) && trim((string)$row->useranswer) === '') {
                $record['category']='no_answer';
                return $record;
            }
            $correct=self::integer($row->iscorrect);
        } elseif ($source === 'anagram') {
            if ($row->result === 'skipped') {
                $record['category']='skipped';
                return $record;
            }
            $correct=match ($row->result) { 'correct'=>1, 'wrong'=>0, default=>null };
        } elseif ($source === 'hangman') {
            $correct=self::integer($row->iscorrect);
            $errors=self::integer($row->errors);
            // Teacher reveal closes unfinished Step attempts with iscorrect=0.
            // Natural losses reach the reviewed Hangman error limit (six).
            if ($correct === 0 && $errors !== null && $errors >= 0 && $errors < 6) {
                $record['category']='incomplete';
                return $record;
            }
            if ($errors === null || $errors < 0 || $errors > 6) {
                return $record;
            }
        } else {
            throw new InvalidArgumentException('Unsupported learning source');
        }
        if ($correct !== 0 && $correct !== 1) {
            return $record;
        }
        $record['category']='valid';
        $record['correct']=$correct;
        if ($start !== null && $start > 0 && $end >= $start) {
            $record['elapsed']=$end-$start;
        }
        return $record;
    }

    public static function totals(): array {
        return array_fill_keys(self::COUNTS,0);
    }

    public static function pair(): array {
        return self::totals() + ['first'=>null,'last'=>null,'last_second'=>null,
            'second_mask'=>0,'conflicting_timestamp_groups'=>0];
    }

    /** Accumulate a chronologically sorted pair (timeanswer, id). */
    public static function collect(array &$pair, string $source, stdClass $row): void {
        ++$pair['records'];
        $r=self::classify($source,$row);
        if ($r['category'] !== 'valid') {
            ++$pair[$r['category'] . '_attempts'];
            return;
        }
        ++$pair['valid_attempts'];
        ++$pair[$r['correct'] ? 'correct_attempts' : 'incorrect_attempts'];
        if ($source === 'quiz') {
            if ($r['tools'] === null || $r['tools'] < 0) {
                ++$pair['unknown_tool_attempts'];
            } elseif ($r['tools'] > 0) {
                ++$pair['aided_attempts'];
            }
        }
        if ($r['elapsed'] !== null) {
            ++$pair['elapsed_n'];
            $pair['elapsed_sum_seconds'] += $r['elapsed'];
        }
        $observed=['id'=>(int)$row->id,'time'=>$r['end'],'correct'=>$r['correct'],'tools'=>$r['tools']];
        if ($pair['first'] === null) {
            $pair['first']=$observed;
        }
        if ($pair['last_second'] !== $r['end']) {
            if ($pair['last_second'] !== null && $r['end'] < $pair['last_second']) {
                throw new RuntimeException('Learning attempts out of order');
            }
            $pair['last_second']=$r['end'];
            $pair['second_mask']=0;
        }
        $old=$pair['second_mask'];
        $pair['second_mask'] |= 1 << $r['correct'];
        if ($old !== 3 && $pair['second_mask'] === 3) {
            ++$pair['conflicting_timestamp_groups'];
        }
        $pair['last']=$observed;
    }

    public static function percent(int $numerator, int $denominator): ?float {
        return $denominator > 0 ? round(100.0*$numerator/$denominator,4) : null;
    }

    /** Null never means zero; single trials are not transitions. */
    public static function pair_result(array $p,string $source): array {
        $valid=$p['valid_attempts'];
        $ambiguous=$p['conflicting_timestamp_groups'] > 0;
        $first=$ambiguous ? null : $p['first'];
        $last=$ambiguous ? null : $p['last'];
        $repeat=$valid>=2 && !$ambiguous;
        $transition=$valid===0 ? 'no_valid' : ($ambiguous ? 'ambiguous' : ($valid===1 ? 'single' : $first['correct'].'_'.$last['correct']));
        $recovered=$repeat && $first['correct']===0 ? (int)($p['correct_attempts']>0) : null;
        $lost=$repeat && $first['correct']===1 ? (int)($p['incorrect_attempts']>0) : null;
        $result=[];
        foreach (self::COUNTS as $key) {
            $result[$key]=$source !== 'quiz' && in_array($key,['aided_attempts','unknown_tool_attempts'],true) ? null : $p[$key];
        }
        return $result + [
            'attempt_accuracy_pct'=>self::percent($p['correct_attempts'],$valid),
            'mean_elapsed_seconds'=>$p['elapsed_n'] ? round($p['elapsed_sum_seconds']/$p['elapsed_n'],4) : null,
            'repeated'=>(int)($valid>=2),'comparable_repeated'=>(int)$repeat,
            'conflicting_timestamp_groups'=>$p['conflicting_timestamp_groups'],
            'first_attempt_id'=>$first['id']??null,'last_attempt_id'=>$last['id']??null,
            'first_answer_time'=>$first['time']??null,'last_answer_time'=>$last['time']??null,
            'first_correct'=>$first['correct']??null,'last_correct'=>$last['correct']??null,
            'first_tools'=>$first['tools']??null,'last_tools'=>$last['tools']??null,
            'transition'=>$transition,'ever_recovered'=>$recovered,'ever_lost'=>$lost,
        ];
    }

    public static function summary(): array {
        return self::totals()+array_fill_keys([
            'pairs','pairs_with_valid','single_pairs','repeated_pairs','ambiguous_pairs',
            'ordered_pairs','first_correct_pairs','last_correct_pairs','comparable_repeated_pairs',
            'transition_00','transition_01','transition_10','transition_11','ever_recovered_pairs','ever_lost_pairs'
        ],0);
    }

    public static function add_pair(array &$summary,array $p): void {
        foreach (self::COUNTS as $key) {
            $summary[$key] += $p[$key]??0;
        }
        ++$summary['pairs'];
        if ($p['valid_attempts']>0) {
            ++$summary['pairs_with_valid'];
        }
        $summary['repeated_pairs'] += $p['repeated'];
        if ($p['transition']==='single') {
            ++$summary['single_pairs'];
        }
        if ($p['transition']==='ambiguous') {
            ++$summary['ambiguous_pairs'];
        }
        if ($p['first_correct']!==null) {
            ++$summary['ordered_pairs'];
            $summary['first_correct_pairs'] += $p['first_correct'];
            $summary['last_correct_pairs'] += $p['last_correct'];
        }
        if ($p['comparable_repeated']) {
            ++$summary['comparable_repeated_pairs'];
            ++$summary['transition_'.str_replace('_','',$p['transition'])];
            $summary['ever_recovered_pairs'] += $p['ever_recovered']??0;
            $summary['ever_lost_pairs'] += $p['ever_lost']??0;
        }
    }

    public static function summary_result(array $s,string $source): array {
        $n=$s['comparable_repeated_pairs'];
        $wrong=$s['transition_00']+$s['transition_01'];
        $right=$s['transition_10']+$s['transition_11'];
        if ($source !== 'quiz') {
            $s['aided_attempts']=$s['unknown_tool_attempts']=null;
        }
        return $s+[
            'attempt_accuracy_pct'=>self::percent($s['correct_attempts'],$s['valid_attempts']),
            'mean_elapsed_seconds'=>$s['elapsed_n'] ? round($s['elapsed_sum_seconds']/$s['elapsed_n'],4) : null,
            'initial_accuracy_all_pct'=>self::percent($s['first_correct_pairs'],$s['ordered_pairs']),
            'final_accuracy_all_pct'=>self::percent($s['last_correct_pairs'],$s['ordered_pairs']),
            'initial_accuracy_repeated_pct'=>self::percent($right,$n),
            'final_accuracy_repeated_pct'=>self::percent($s['transition_01']+$s['transition_11'],$n),
            'change_repeated_pp'=>self::percent($s['transition_01']-$s['transition_10'],$n),
            'initially_wrong_repeated'=>$wrong,
            'initially_correct_repeated'=>$right,
            'final_recovery_pct'=>self::percent($s['transition_01'],$wrong),
            'ever_recovery_pct'=>self::percent($s['ever_recovered_pairs'],$wrong),
            'final_maintenance_pct'=>self::percent($s['transition_11'],$right),
        ];
    }
}

/** Pages actual individual attempts by game, period and stable tuple.
 * Memory is bounded by a page, one pair, and at most one aggregation per item.
 */
class MmoGame_Admin_Learning_Analytics extends MmoGame_Admin_History {
    // All SELECT fields are from the reviewed attempt schemas, not user input.
    private const SOURCES = [
        'quiz'=>['_quiz_attempts','id,auserid,queryid,timestart AS started,timeanswer,timeclose,useranswerid,useranswer,iscorrect,tools'],
        'hangman'=>['_hangman_attempts','id,auserid,queryid,timecreated AS started,timeanswer,iscorrect,errors'],
        'anagram'=>['_anagram_attempts','id,auserid,queryid,timecreated AS started,timeanswer,result'],
    ];
    public const DATASETS = ['learning_player_items','learning_players','learning_items','learning_audit'];

    public static function sources(stdClass $game,array $counts): array {
        $result=[];
        $individual=[
            'quiz'=>['alone','aduel','split'],
            'hangman'=>['alone','aduel','split','step'],
            'anagram'=>['alone','aduel','split'],
        ];
        foreach (self::SOURCES as $source=>$spec) {
            $current=$game->type===$source && (!isset($game->mode) || in_array($game->mode,$individual[$source],true));
            if ($current || !empty($counts[$spec[0]])) {
                $result[$source]=(int)($counts[$spec[0]]??0);
            }
        }
        return $result;
    }

    private function attempts(string $source,int $game,int $period): iterable {
        [$suffix,$columns]=self::SOURCES[$source];
        $cursor=null;
        do {
            $sql='SELECT '.$columns.' FROM %i WHERE mmogameid=%d AND numgame=%d';
            $args=[$this->table($suffix),$game,$period];
            if ($cursor!==null) {
                $sql.=' AND (auserid,queryid,timeanswer,id)>(%d,%d,%d,%d)';
                $args=array_merge($args,$cursor);
            }
            $rows=$this->rows($sql.' ORDER BY auserid,queryid,timeanswer,id LIMIT 500',$args);
            foreach ($rows as $row) {
                $next=array_map(static fn($v)=>MmoGame_Learning_Metrics::integer($v),[$row->auserid,$row->queryid,$row->timeanswer,$row->id]);
                if (in_array(null,$next,true) || $next[3]<=0 || ($cursor!==null && $next<=$cursor)) {
                    throw new RuntimeException('Invalid learning attempt cursor');
                }
                $cursor=$next;
                yield $row;
            }
        } while (count($rows)===500);
    }

    private static function fields(string $dataset): array {
        if ($dataset==='learning_player_items') {
            return ['auserid','queryid'];
        }
        return match ($dataset) {
            'learning_players'=>['auserid'],
            'learning_items'=>['queryid'],
            'learning_audit'=>['source_records','unlinked_records'],
            default=>throw new InvalidArgumentException('Unknown learning dataset'),
        };
    }

    /** One streaming writer for both attempt and event CSVs. The table producer
     * emits its header first, then completed rows; the dashboard uses the same producer.
     */
    protected static function analytics_csv_sink($stream): callable {
        $started=false;
        return static function(array $row) use ($stream,&$started): void {
            if (!$started) {
                // The first row is the ASCII header; retain the UTF-8 BOM.
                $row[0]="\xEF\xBB\xBF".$row[0];
                $started=true;
            }
            if (false===fputcsv($stream,$row,',','"','')) {
                throw new RuntimeException('Analytics CSV write failed');
            }
        };
    }

    /** Called under the same game lock used for raw reports. */
    public function learning_csv($stream,stdClass $game,int $period,string $dataset,array $counts): void {
        $this->learning_table($game,$period,$dataset,$counts,self::analytics_csv_sink($stream));
    }

    /** Single source for the CSV and dashboard; first emitted row is the header. */
    protected function learning_table(stdClass $game,int $period,string $dataset,array $counts,callable $write): void {
        if (!in_array($dataset,self::DATASETS,true) || !self::sources($game,$counts)) {
            throw new InvalidArgumentException('Learning dataset unavailable');
        }
        $pairgrain=$dataset==='learning_player_items';
        $metrics=$pairgrain ? MmoGame_Learning_Metrics::pair_result(MmoGame_Learning_Metrics::pair(),'quiz') :
            MmoGame_Learning_Metrics::summary_result(MmoGame_Learning_Metrics::summary(),'quiz');
        $write(array_merge(['game_id','period','source_type'],self::fields($dataset),array_keys($metrics)));
        foreach (self::sources($game,$counts) as $source=>$expected) {
            $base=[(int)$game->id,$period,$source];
            $source_rows=0;
            $unlinked=0;
            $current=null;
            $pair=MmoGame_Learning_Metrics::pair();
            $summary=MmoGame_Learning_Metrics::summary();
            $items=[];
            $player=null;
            // Each pair arrives in complete order, even when it straddles a page.
            $flush=static function() use (&$current,&$pair,&$summary,&$player,&$items,$dataset,$source,$base,$write): void {
                if ($current===null) {
                    return;
                }
                [$user,$query]=$current;
                $p=MmoGame_Learning_Metrics::pair_result($pair,$source);
                if ($dataset==='learning_player_items') {
                    $write(array_merge($base,[$user,$query],array_values($p)));
                } elseif ($dataset==='learning_players') {
                    if ($player!==null && $player!==$user) {
                        $write(array_merge($base,[$player],array_values(MmoGame_Learning_Metrics::summary_result($summary,$source))));
                        $summary=MmoGame_Learning_Metrics::summary();
                    }
                    $player=$user;
                    MmoGame_Learning_Metrics::add_pair($summary,$p);
                } elseif ($dataset==='learning_items') {
                    $items[$query] ??= MmoGame_Learning_Metrics::summary();
                    MmoGame_Learning_Metrics::add_pair($items[$query],$p);
                } else {
                    MmoGame_Learning_Metrics::add_pair($summary,$p);
                }
                $pair=MmoGame_Learning_Metrics::pair();
            };
            foreach ($this->attempts($source,(int)$game->id,$period) as $row) {
                ++$source_rows;
                $key=[(int)$row->auserid,(int)$row->queryid];
                if ($key[0]<=0 || $key[1]<=0) {
                    ++$unlinked;
                    continue;
                }
                if ($current!==$key) {
                    $flush();
                    $current=$key;
                }
                MmoGame_Learning_Metrics::collect($pair,$source,$row);
            }
            $flush();
            // The input count was captured under the lock; detect unexpected drift.
            if ($source_rows!==$expected) {
                throw new RuntimeException('Learning source changed during capture');
            }
            if ($dataset==='learning_players' && $player!==null) {
                $write(array_merge($base,[$player],array_values(MmoGame_Learning_Metrics::summary_result($summary,$source))));
            } elseif ($dataset==='learning_items') {
                ksort($items,SORT_NUMERIC);
                foreach ($items as $query=>$item) {
                    $write(array_merge($base,[$query],array_values(MmoGame_Learning_Metrics::summary_result($item,$source))));
                }
            } elseif ($dataset==='learning_audit') {
                $write(array_merge($base,[$source_rows,$unlinked],array_values(MmoGame_Learning_Metrics::summary_result($summary,$source))));
            }
        }
    }
}
