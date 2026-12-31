<?php
/** Prospective event analyses from recorded server-accepted actions.
 * @package OctopusLearningGames
 */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mmogame-admin-learning-analytics.php';

/** Pure reducer; event counts and individual practice transitions are different quantities. */
final class MmoGame_Event_Metrics {
    private const OUTCOMES = [
        'correct','wrong','revealed','miss','accepted','submitted','skipped','waiting','revote','resolved'
    ];
    // Match the server-side event writers, not client-reported scores.
    private const ACTIONS = [
        'crossword'=>['submit'=>['correct','wrong'],'reveal'=>['revealed']],
        'snakes'=>['answer'=>['correct','wrong']],
        'syllable'=>['select'=>['correct','wrong'],'reveal'=>['revealed']],
        'wordsearch'=>['select'=>['correct','miss'],'reveal'=>['revealed']],
        'pwn'=>['drop'=>['waiting','revote','resolved']],
        'anagram_shared'=>[
            'pick'=>['accepted'],'undo'=>['accepted'],'vote'=>['accepted'],'unvote'=>['accepted'],
            'submit'=>['submitted','correct','wrong'],'skip'=>['skipped']
        ],
    ];

    /** Validate the persisted semantics. Do not repair corrupt rows into scored attempts. */
    public static function record(stdClass $row): array {
        $id=MmoGame_Learning_Metrics::integer($row->id);
        $user=MmoGame_Learning_Metrics::integer($row->auserid);
        $query=MmoGame_Learning_Metrics::integer($row->queryid);
        $correct=MmoGame_Learning_Metrics::integer($row->iscorrect);
        $time=MmoGame_Learning_Metrics::integer($row->recordedms);
        $source=(string)$row->source_type;
        $mode=(string)$row->mode;
        $scope=(string)$row->scopekind;
        $action=(string)$row->event_type;
        $outcome=(string)$row->outcome;
        $unlinked=$source==='pwn' || ($source==='wordsearch' && $outcome==='miss');
        $graded=match($outcome) {'correct'=>1,'wrong'=>0,default=>null};
        if ($id===null || $id<=0 || $user===null || $user<=0 || $time===null || $time<=0 ||
            !preg_match('/^[a-z][a-z0-9_]{0,29}$/D',$mode) ||
            !in_array($scope,['individual','shared'],true) ||
            !in_array($outcome,self::ACTIONS[$source][$action]??[],true) ||
            ($unlinked ? $row->queryid!==null : ($query===null || $query<=0)) ||
            ($graded===null ? $row->iscorrect!==null : $correct!==$graded) ||
            ($source==='anagram_shared' && ($scope!=='shared' ||
                ($action==='submit' && (($mode==='splitrelay')!==($graded!==null)))))) {
            throw new RuntimeException('Invalid stored learning event');
        }
        // All text keys are now fixed enums or a safe, lowercase mode token.
        return compact('id','user','query','correct','time','source','mode','scope','outcome');
    }

    public static function totals(): array {
        $totals=['events'=>0,'linked_events'=>0,'unlinked_events'=>0];
        foreach (self::OUTCOMES as $outcome) {
            $totals[$outcome.'_events']=0;
        }
        return $totals;
    }

    public static function count_event(array &$totals,array $record): void {
        ++$totals['events'];
        ++$totals[$record['query']===null?'unlinked_events':'linked_events'];
        ++$totals[$record['outcome'].'_events'];
    }

    public static function counts_result(array $totals,string $source): array {
        $scored=$totals['correct_events']+$totals['wrong_events'];
        return $totals+[
            'scored_events'=>$scored,
            'unscored_events'=>$totals['events']-$scored,
            // WordSearch identifies found targets, but a miss has no target ID.
            'scored_action_accuracy_pct'=>$source==='wordsearch'?null:MmoGame_Learning_Metrics::percent($totals['correct_events'],$scored),
        ];
    }

    public static function pair(): array {
        return ['counts'=>self::totals(),'seen_id'=>0,'first'=>null,'last'=>null,
            'reveal_since_first'=>false,'correct_after_reveal'=>false];
    }

    /** Input is one linked player-item in accepted event ID order, never wall-clock order. */
    public static function collect(array &$pair,array $record): void {
        if ($record['query']===null || $record['id']<=$pair['seen_id']) {
            throw new RuntimeException('Unlinked or out-of-order event pair');
        }
        $pair['seen_id']=$record['id'];
        self::count_event($pair['counts'],$record);
        // Keep shared counts, but never assign shared-context transitions to individuals.
        if ($record['scope']!=='individual' || $record['source']==='wordsearch') {
            return;
        }
        if ($record['outcome']==='revealed' && $pair['first']!==null) {
            $pair['reveal_since_first']=true;
        }
        if ($record['correct']===null) {
            return;
        }
        if ($pair['first']===null) {
            $pair['first']=$record;
        }
        if ($record['correct']===1 && $pair['reveal_since_first']) {
            $pair['correct_after_reveal']=true;
        }
        $pair['last']=$record;
    }

    public static function pair_result(array $pair,string $scope,string $source): array {
        $counts=self::counts_result($pair['counts'],$source);
        $first=$pair['first'];
        $last=$pair['last'];
        $scored=$counts['scored_events'];
        $repeated=$scope==='individual' && $source!=='wordsearch' && $scored>=2;
        $transition=$scope==='shared'?'shared_context':($source==='wordsearch'?'found_only':
            ($scored===0?'no_scored':($scored===1?'single':$first['correct'].'_'.$last['correct'])));
        $initialwrong=$repeated && $first['correct']===0;
        $initialright=$repeated && $first['correct']===1;
        return $counts+[
            'repeated_scored_events'=>(int)($scored>=2),
            'comparable_repeated'=>(int)$repeated,
            'first_scored_event_id'=>$first['id']??null,
            'last_scored_event_id'=>$last['id']??null,
            'first_recorded_ms'=>$first['time']??null,
            'last_recorded_ms'=>$last['time']??null,
            'first_correct'=>$first['correct']??null,
            'last_correct'=>$last['correct']??null,
            'transition'=>$transition,
            'ever_recovered'=>$initialwrong?(int)($counts['correct_events']>0):null,
            'ever_lost'=>$initialright?(int)($counts['wrong_events']>0):null,
            'reveal_between_first_and_later_correct'=>$initialwrong?(int)$pair['correct_after_reveal']:null,
        ];
    }

    public static function summary(): array {
        return ['counts'=>self::totals(),'pairs'=>array_fill_keys([
            'pairs','pairs_with_scored_events','pairs_with_reveal','repeated_scored_pairs',
            'individual_ordered_pairs','first_correct_pairs','last_correct_pairs',
            'comparable_repeated_pairs','comparable_repeated_with_reveal',
            'transition_00','transition_01','transition_10','transition_11',
            'ever_recovered_pairs','ever_lost_pairs','recovered_with_intervening_reveal_pairs',
        ],0)];
    }

    /** Counters (including unlinked events) are accumulated separately from linked-pair denominators. */
    public static function add_pair(array &$summary,array $p): void {
        $s=&$summary['pairs'];
        ++$s['pairs'];
        $s['pairs_with_scored_events']+=(int)($p['scored_events']>0);
        $s['pairs_with_reveal']+=(int)($p['revealed_events']>0);
        $s['repeated_scored_pairs']+=$p['repeated_scored_events'];
        if ($p['first_correct']!==null) {
            ++$s['individual_ordered_pairs'];
            $s['first_correct_pairs']+=$p['first_correct'];
            $s['last_correct_pairs']+=$p['last_correct'];
        }
        if ($p['comparable_repeated']) {
            ++$s['comparable_repeated_pairs'];
            $s['comparable_repeated_with_reveal']+=(int)($p['revealed_events']>0);
            ++$s['transition_'.str_replace('_','',$p['transition'])];
            $s['ever_recovered_pairs']+=$p['ever_recovered']??0;
            $s['ever_lost_pairs']+=$p['ever_lost']??0;
            $s['recovered_with_intervening_reveal_pairs']+=$p['reveal_between_first_and_later_correct']??0;
        }
    }

    /** Merge a complete linked pair's event counts for an item summary. */
    public static function add_pair_counts(array &$summary,array $pair): void {
        foreach ($summary['counts'] as $name=>$_) {
            $summary['counts'][$name]+=$pair[$name];
        }
        self::add_pair($summary,$pair);
    }

    public static function summary_result(array $summary,string $source): array {
        $s=$summary['pairs'];
        $n=$s['comparable_repeated_pairs'];
        $wrong=$s['transition_00']+$s['transition_01'];
        $right=$s['transition_10']+$s['transition_11'];
        return self::counts_result($summary['counts'],$source)+$s+[
            'initially_wrong_repeated'=>$wrong,
            'initially_correct_repeated'=>$right,
            'initial_accuracy_all_pct'=>MmoGame_Learning_Metrics::percent($s['first_correct_pairs'],$s['individual_ordered_pairs']),
            'final_accuracy_all_pct'=>MmoGame_Learning_Metrics::percent($s['last_correct_pairs'],$s['individual_ordered_pairs']),
            'initial_accuracy_repeated_pct'=>MmoGame_Learning_Metrics::percent($right,$n),
            'final_accuracy_repeated_pct'=>MmoGame_Learning_Metrics::percent($s['transition_01']+$s['transition_11'],$n),
            'change_repeated_pp'=>MmoGame_Learning_Metrics::percent($s['transition_01']-$s['transition_10'],$n),
            'final_recovery_pct'=>MmoGame_Learning_Metrics::percent($s['transition_01'],$wrong),
            'ever_recovery_pct'=>MmoGame_Learning_Metrics::percent($s['ever_recovered_pairs'],$wrong),
            'final_maintenance_pct'=>MmoGame_Learning_Metrics::percent($s['transition_11'],$right),
        ];
    }
}

class MmoGame_Admin_Event_Analytics extends MmoGame_Admin_Learning_Analytics {
    public const EVENT_DATASETS=['event_player_items','event_players','event_items','event_audit'];

    /** Source types that record events; historic records override the current game type. */
    public static function event_reports_available(stdClass $game,array $counts): bool {
        return !empty($counts['_learning_events']) ||
            in_array($game->type,['crossword','snakes','syllable','wordsearch','pwn'],true) ||
            ($game->type==='anagram' && in_array($game->mode??'',['splitrace','splitcoop','splitrelay','unanimity','majority','splitteamrace'],true));
    }

    /** Page by player then primary ID using the existing player index.
     * Each player's pairs can be flushed before moving to the next player.
     */
    private function event_records(int $game,int $period): iterable {
        $cursor=null;
        do {
            $sql='SELECT id,source_type,mode,scopekind,auserid,queryid,event_type,outcome,iscorrect,recordedms'.
                ' FROM %i WHERE mmogameid=%d AND numgame=%d';
            $args=[$this->table('_learning_events'),$game,$period];
            if ($cursor!==null) {
                $sql.=' AND (auserid,id)>(%d,%d)';
                $args=array_merge($args,$cursor);
            }
            $rows=$this->rows($sql.' ORDER BY auserid,id LIMIT 500',$args);
            foreach ($rows as $row) {
                $r=MmoGame_Event_Metrics::record($row);
                $next=[$r['user'],$r['id']];
                if ($cursor!==null && $next<=$cursor) {
                    throw new RuntimeException('Invalid event analytics cursor');
                }
                $cursor=$next;
                yield $r;
            }
        } while (count($rows)===500);
    }

    /** Same authorization, session validation and advisory lock as the existing CSV boundary. */
    public function event_csv($stream,stdClass $game,int $period,string $dataset,array $counts): void {
        $this->event_table($game,$period,$dataset,$counts,self::analytics_csv_sink($stream));
    }

    /** Single source for the CSV and dashboard; first emitted row is the header. */
    protected function event_table(stdClass $game,int $period,string $dataset,array $counts,callable $write): void {
        if (!in_array($dataset,self::EVENT_DATASETS,true) || !self::event_reports_available($game,$counts)) {
            throw new InvalidArgumentException('Event analytics dataset unavailable');
        }
        $grain=match($dataset) {
            'event_player_items'=>['auserid','queryid'],
            'event_players'=>['auserid'],
            'event_items'=>['queryid'],
            'event_audit'=>[],
        };
        $pairgrain=$dataset==='event_player_items';
        $metrics=$pairgrain?MmoGame_Event_Metrics::pair_result(MmoGame_Event_Metrics::pair(),'individual','crossword'):
            MmoGame_Event_Metrics::summary_result(MmoGame_Event_Metrics::summary(),'crossword');
        $base=[(int)$game->id,$period];
        $write(array_merge(['game_id','period','source_type','mode','scopekind'],$grain,array_keys($metrics)));
        $user=null;
        $players=[];
        $items=[];
        $audit=[];
        $partitions=[];
        $source_rows=0;
        // A partition is one actual stored source/mode/scope, not the current configuration.
        $flush=static function() use (&$user,&$players,&$items,&$audit,&$partitions,$base,$dataset,$write): void {
            if ($user===null) {
                return;
            }
            ksort($players,SORT_STRING);
            foreach ($players as $key=>$player) {
                $meta=$partitions[$key];
                $prefix=array_merge($base,$meta);
                $summary=$player['summary'];
                ksort($player['pairs'],SORT_NUMERIC);
                foreach ($player['pairs'] as $query=>$pair) {
                    $p=MmoGame_Event_Metrics::pair_result($pair,$meta[2],$meta[0]);
                    if ($dataset==='event_player_items') {
                        $write(array_merge($prefix,[$user,$query],array_values($p)));
                    } elseif ($dataset==='event_players') {
                        MmoGame_Event_Metrics::add_pair($summary,$p);
                    } elseif ($dataset==='event_items') {
                        $items[$key][$query]??=MmoGame_Event_Metrics::summary();
                        MmoGame_Event_Metrics::add_pair_counts($items[$key][$query],$p);
                    } else {
                        MmoGame_Event_Metrics::add_pair($audit[$key],$p);
                    }
                }
                if ($dataset==='event_players') {
                    $write(array_merge($prefix,[$user],array_values(MmoGame_Event_Metrics::summary_result($summary,$meta[0]))));
                }
            }
            $players=[];
        };
        foreach ($this->event_records((int)$game->id,$period) as $record) {
            ++$source_rows;
            if ($user!==$record['user']) {
                $flush();
                $user=$record['user'];
            }
            $meta=[$record['source'],$record['mode'],$record['scope']];
            // Validated identifiers cannot contain a colon.
            $key=implode(':',$meta);
            $partitions[$key]=$meta;
            $players[$key]??=['summary'=>MmoGame_Event_Metrics::summary(),'pairs'=>[]];
            MmoGame_Event_Metrics::count_event($players[$key]['summary']['counts'],$record);
            if ($dataset==='event_audit') {
                $audit[$key]??=MmoGame_Event_Metrics::summary();
                MmoGame_Event_Metrics::count_event($audit[$key]['counts'],$record);
            }
            if ($record['query']!==null) {
                $query=$record['query'];
                $players[$key]['pairs'][$query]??=MmoGame_Event_Metrics::pair();
                MmoGame_Event_Metrics::collect($players[$key]['pairs'][$query],$record);
            }
        }
        $flush();
        if ($source_rows!==(int)($counts['_learning_events']??0)) {
            throw new RuntimeException('Learning event source changed during capture');
        }
        if ($dataset==='event_items') {
            ksort($items,SORT_STRING);
            foreach ($items as $key=>$group) {
                ksort($group,SORT_NUMERIC);
                foreach ($group as $query=>$summary) {
                    $write(array_merge($base,$partitions[$key],[$query],array_values(MmoGame_Event_Metrics::summary_result($summary,$partitions[$key][0]))));
                }
            }
        } elseif ($dataset==='event_audit') {
            ksort($audit,SORT_STRING);
            foreach ($audit as $key=>$summary) {
                $write(array_merge($base,$partitions[$key],array_values(MmoGame_Event_Metrics::summary_result($summary,$partitions[$key][0]))));
            }
        }
    }
}
