<?php
/** Accessible WordPress administration rendering for the analytics table window. */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mmogame-admin-learning-dashboard.php';

final class MmoGame_Learning_Dashboard_View {

    public static function labels(): array {
        return [
            'learning_audit'=>__('Attempt overview','octopus-learning-games'),
            'event_audit'=>__('Event overview','octopus-learning-games'),
            'learning_players'=>__('Attempts by player','octopus-learning-games'),
            'event_players'=>__('Events by player','octopus-learning-games'),
            'learning_items'=>__('Attempts by question','octopus-learning-games'),
            'event_items'=>__('Events by question','octopus-learning-games'),
            'learning_player_items'=>__('Attempts by player and question','octopus-learning-games'),
            'event_player_items'=>__('Events by player and question','octopus-learning-games'),
        ];
    }

    /** Missing and zero are different. Values are from the shared CSV producer. */
    private static function count_cell($value): string {
        return $value===null?'—':number_format_i18n((int)$value,0);
    }

    private static function rate($value,$numerator,$denominator): string {
        if ($value===null || $denominator===null || $denominator<=0 || $numerator===null) {
            return '—';
        }
        return number_format_i18n((float)$value,2).'% ('.
            self::count_cell($numerator).'/'.self::count_cell($denominator).')';
    }

    private static function flag($value): string {
        return $value===null?'—':($value?__('Yes','octopus-learning-games'):__('No','octopus-learning-games'));
    }

    private static function correctness($value): string {
        return $value===null?'—':($value?__('Correct','octopus-learning-games'):__('Wrong','octopus-learning-games'));
    }

    private static function transition(string $value): string {
        return match($value) {
            '0_0'=>__('Wrong → wrong','octopus-learning-games'),
            '0_1'=>__('Wrong → correct','octopus-learning-games'),
            '1_0'=>__('Correct → wrong','octopus-learning-games'),
            '1_1'=>__('Correct → correct','octopus-learning-games'),
            'single'=>__('One scored response','octopus-learning-games'),
            'ambiguous'=>__('Ambiguous order','octopus-learning-games'),
            'shared_context'=>__('Shared context','octopus-learning-games'),
            'found_only'=>__('Found targets only','octopus-learning-games'),
            'no_valid','no_scored'=>__('No scored response','octopus-learning-games'),
            default=>'—',
        };
    }

    /** Column specification: keys determine the data; headings are localized. */
    private static function identity_columns(string $view): array {
        $columns=['source_type'=>__('Source','octopus-learning-games')];
        if (str_starts_with($view,'event_')) {
            $columns+=['mode'=>__('Mode','octopus-learning-games'),'scopekind'=>__('Context','octopus-learning-games')];
        }
        if (str_ends_with($view,'_players') || str_ends_with($view,'_player_items')) {
            $columns['auserid']=__('Player ID','octopus-learning-games');
        }
        if (str_ends_with($view,'_items')) {
            $columns['queryid']=__('Question ID','octopus-learning-games');
        }
        return $columns;
    }

    private static function identity(array $row,array $columns): array {
        $cells=[];
        foreach ($columns as $key=>$_) {
            $cells[]=match($key) {
                'auserid','queryid'=>isset($row[$key])?(string)$row[$key]:'—',
                'scopekind'=>match($row[$key]??'') {
                    'individual'=>__('Individual','octopus-learning-games'),
                    'shared'=>__('Shared','octopus-learning-games'),
                    default=>'—',
                },
                default=>(string)($row[$key]??'—'),
            };
        }
        return $cells;
    }

    /** Render fixed, escaped table cells using ordinary accessible HTML. */
    private static function table(string $caption,array $columns,array $rows): void {
        echo '<div class="olg-dashboard-table" tabindex="0" role="region" aria-label="'.esc_attr($caption).'">';
        echo '<table class="widefat striped olg-analytics-table"><caption>'.esc_html($caption).'</caption><thead><tr>';
        foreach ($columns as $label) {
            echo '<th scope="col">'.esc_html($label).'</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($rows as $row) {
            echo '<tr>';
            foreach ($row as $i=>$cell) {
                if ($i===0) {
                    echo '<th scope="row">'.esc_html((string)$cell).'</th>';
                } else {
                    echo '<td>'.esc_html((string)$cell).'</td>';
                }
            }
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }

    /** Present the count categories that matter without creating new score categories. */
    private static function outcome_details(array $row,bool $event): string {
        $labels=$event?[
            'revealed_events'=>__('Reveals','octopus-learning-games'),'miss_events'=>__('Unlinked misses','octopus-learning-games'),
            'accepted_events'=>__('Accepted inputs','octopus-learning-games'),'submitted_events'=>__('Unscored submissions','octopus-learning-games'),
            'skipped_events'=>__('Skips','octopus-learning-games'),'waiting_events'=>__('Waiting proposals','octopus-learning-games'),
            'revote_events'=>__('Revotes','octopus-learning-games'),'resolved_events'=>__('Resolved proposals','octopus-learning-games'),
        ]:[
            'open_attempts'=>__('Open','octopus-learning-games'),'skipped_attempts'=>__('Skips','octopus-learning-games'),
            'timeout_attempts'=>__('Timeouts','octopus-learning-games'),'no_answer_attempts'=>__('No answer','octopus-learning-games'),
            'unscored_attempts'=>__('Unscored','octopus-learning-games'),'incomplete_attempts'=>__('Incomplete','octopus-learning-games'),
        ];
        $parts=[];
        foreach ($labels as $key=>$label) {
            if (!empty($row[$key])) {
                $parts[]=$label.': '.self::count_cell($row[$key]);
            }
        }
        return $parts?implode(' · ',$parts):'—';
    }

    private static function activity_columns(string $view,array $ids): array {
        $event=str_starts_with($view,'event_');
        $columns=$ids;
        if ($event || $view==='learning_audit') {
            $columns+=['source_records'=>__('Stored rows','octopus-learning-games'),
                'unlinked_records'=>__('Unlinked rows','octopus-learning-games')];
        } else {
            $columns['records']=__('Linked rows','octopus-learning-games');
        }
        return $columns+[
            'scored'=>__('Scored','octopus-learning-games'),'correct'=>__('Correct','octopus-learning-games'),
            'wrong'=>__('Wrong','octopus-learning-games'),'accuracy'=>__('Scored accuracy (n/N)','octopus-learning-games'),
            'other'=>__('Other recorded outcomes','octopus-learning-games'),
        ];
    }

    private static function activity_row(array $row,string $view,array $ids): array {
        $event=str_starts_with($view,'event_');
        $cells=self::identity($row,$ids);
        if ($event) {
            $cells[]=self::count_cell($row['events']);
            $cells[]=self::count_cell($row['unlinked_events']);
        } elseif ($view==='learning_audit') {
            $cells[]=self::count_cell($row['source_records']);
            $cells[]=self::count_cell($row['unlinked_records']);
        } else {
            $cells[]=self::count_cell($row['records']);
        }
        $scored=$row[$event?'scored_events':'valid_attempts'];
        $correct=$row[$event?'correct_events':'correct_attempts'];
        $wrong=$row[$event?'wrong_events':'incorrect_attempts'];
        return array_merge($cells,[
            self::count_cell($scored),self::count_cell($correct),self::count_cell($wrong),
            self::rate($row[$event?'scored_action_accuracy_pct':'attempt_accuracy_pct'],$correct,$scored),
            self::outcome_details($row,$event),
        ]);
    }

    private static function pair_columns(string $view,array $ids): array {
        $columns=$ids+[
            'first_correct'=>__('First scored','octopus-learning-games'),'last_correct'=>__('Last scored','octopus-learning-games'),
            'transition'=>__('Observed pattern','octopus-learning-games'),'comparable_repeated'=>__('Comparable repetition','octopus-learning-games'),
            'ever_recovered'=>__('Ever recovered','octopus-learning-games'),'ever_lost'=>__('Ever lost','octopus-learning-games'),
        ];
        if (str_starts_with($view,'event_')) {
            $columns['reveal']=__('Recorded intervening reveal','octopus-learning-games');
        } else {
            $columns['ambiguity']=__('Conflicting timestamp groups','octopus-learning-games');
        }
        return $columns;
    }

    private static function pair_row(array $row,string $view,array $ids): array {
        return array_merge(self::identity($row,$ids),[
            self::correctness($row['first_correct']),self::correctness($row['last_correct']),
            self::transition($row['transition']),self::flag($row['comparable_repeated']),
            self::flag($row['ever_recovered']),self::flag($row['ever_lost']),
            str_starts_with($view,'event_')?self::flag($row['reveal_between_first_and_later_correct']):
                self::count_cell($row['conflicting_timestamp_groups']),
        ]);
    }

    private static function summary_columns(array $ids): array {
        return $ids+[
            'pairs'=>__('Linked pairs','octopus-learning-games'),'comparable'=>__('Comparable repeated pairs','octopus-learning-games'),
            'initial_all'=>__('First accuracy (n/N)','octopus-learning-games'),'final_all'=>__('Last accuracy (n/N)','octopus-learning-games'),
            'initial'=>__('First accuracy, repeated (n/N)','octopus-learning-games'),'final'=>__('Last accuracy, repeated (n/N)','octopus-learning-games'),
            'change'=>__('Change (pp)','octopus-learning-games'),
        ];
    }

    private static function summary_row(array $row,string $view,array $ids): array {
        $n=$row['comparable_repeated_pairs'];
        $ordered=$row[str_starts_with($view,'event_')?'individual_ordered_pairs':'ordered_pairs'];
        $right=$row['initially_correct_repeated'];
        $delta=$row['change_repeated_pp'];
        return array_merge(self::identity($row,$ids),[
            self::count_cell($row['pairs']),self::count_cell($n),
            self::rate($row['initial_accuracy_all_pct'],$row['first_correct_pairs'],$ordered),
            self::rate($row['final_accuracy_all_pct'],$row['last_correct_pairs'],$ordered),
            self::rate($row['initial_accuracy_repeated_pct'],$right,$n),
            self::rate($row['final_accuracy_repeated_pct'],$row['transition_01']+$row['transition_11'],$n),
            $delta===null?'—':(($delta>0?'+':'').number_format_i18n((float)$delta,2)),
        ]);
    }

    private static function recovery_columns(string $view,array $ids): array {
        $columns=$ids+[
            't00'=>__('Wrong → wrong','octopus-learning-games'),'t01'=>__('Wrong → correct','octopus-learning-games'),
            't10'=>__('Correct → wrong','octopus-learning-games'),'t11'=>__('Correct → correct','octopus-learning-games'),
            'recovery'=>__('Final recovery (n/N)','octopus-learning-games'),'ever'=>__('Ever recovered (n/N)','octopus-learning-games'),
            'maintenance'=>__('Final maintenance (n/N)','octopus-learning-games'),
            'ever_lost'=>__('Ever lost (count)','octopus-learning-games'),
        ];
        if (str_starts_with($view,'event_')) {
            $columns['intervening_reveal']=__('Recoveries with recorded intervening reveal (count)','octopus-learning-games');
        }
        return $columns;
    }

    private static function recovery_row(array $row,string $view,array $ids): array {
        $wrong=$row['initially_wrong_repeated'];
        $right=$row['initially_correct_repeated'];
        $cells=array_merge(self::identity($row,$ids),[
            self::count_cell($row['transition_00']),self::count_cell($row['transition_01']),
            self::count_cell($row['transition_10']),self::count_cell($row['transition_11']),
            self::rate($row['final_recovery_pct'],$row['transition_01'],$wrong),
            self::rate($row['ever_recovery_pct'],$row['ever_recovered_pairs'],$wrong),
            self::rate($row['final_maintenance_pct'],$row['transition_11'],$right),
            $right>0?self::count_cell($row['ever_lost_pairs']):'—',
        ]);
        if (str_starts_with($view,'event_')) {
            $cells[]=$wrong>0?self::count_cell($row['recovered_with_intervening_reveal_pairs']):'—';
        }
        return $cells;
    }

    /** Export the complete selected dataset via the existing protected POST endpoint. */
    private static function export_form(string $view,int $gameid,int $period): void {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="olg-dashboard-export">';
        wp_nonce_field('mmogame_export_research_'.$gameid.'_'.$period,'mmogame_nonce');
        echo '<input type="hidden" name="action" value="mmogame_export_research">';
        echo '<input type="hidden" name="mmogameid" value="'.esc_attr((string)$gameid).'">';
        echo '<input type="hidden" name="numgame" value="'.esc_attr((string)$period).'">';
        echo '<input type="hidden" name="dataset" value="'.esc_attr($view).'">';
        echo '<p><button type="submit" class="button">'.esc_html__('Export this view (full CSV)','octopus-learning-games').'</button> ';
        echo esc_html__('The export includes all result rows, not just this page.','octopus-learning-games').'</p></form>';
    }

    /** Render activity and progression tables for the exact same captured page. */
    public static function render(array $report,int $gameid,int $period): void {
        $view=$report['view'];
        $rows=$report['rows'];
        $total=$report['total'];
        $page=$report['page'];
        $size=$report['page_size'];
        $pages=max(1,(int)ceil($total/$size));
        echo '<h4>'.esc_html(self::labels()[$view]).'</h4>';
        self::export_form($view,$gameid,$period);
        echo '<p>'.esc_html(sprintf(
            /* translators: %1$s: number of recorded input rows; %2$s: number of result rows. */
            __('%1$s recorded input rows; %2$s result rows.','octopus-learning-games'),
            self::count_cell($report['source_records']),self::count_cell($total))).' ';
        if ($rows) {
            echo esc_html(sprintf(
                /* translators: %1$s: first displayed row number; %2$s: last displayed row number. */
                __('Showing %1$s–%2$s.','octopus-learning-games'),
                self::count_cell(($page-1)*$size+1),self::count_cell(($page-1)*$size+count($rows))));
        }
        echo '</p>';
        if ($report['is_current']) {
            echo '<p>'.esc_html__('Current session: counts may change as play continues.','octopus-learning-games').'</p>';
        }
        if (!$rows) {
            echo '<p>'.esc_html($total===0?__('No observed rows for this view. A zero count does not establish that no game activity occurred.','octopus-learning-games'):
                __('No rows on this page. Return to the first page.','octopus-learning-games')).'</p>';
        } else {
            $ids=self::identity_columns($view);
            $activity=[];$progress=[];$recovery=[];
            $pair=str_ends_with($view,'_player_items');
            foreach ($rows as $row) {
                $activity[]=self::activity_row($row,$view,$ids);
                $progress[]=$pair?self::pair_row($row,$view,$ids):self::summary_row($row,$view,$ids);
                if (!$pair) {
                    $recovery[]=self::recovery_row($row,$view,$ids);
                }
            }
            self::table(__('Recorded activity','octopus-learning-games'),self::activity_columns($view,$ids),$activity);
            self::table(__('Observed practice outcomes','octopus-learning-games'),$pair?self::pair_columns($view,$ids):self::summary_columns($ids),$progress);
            if (!$pair) {
                self::table(__('Recovery and maintenance','octopus-learning-games'),self::recovery_columns($view,$ids),$recovery);
            }
            echo '<p>'.esc_html__('Percentages show the numerator/denominator where defined. A dash means not applicable or not known, never zero. First and last refer to observed practice, not retention assessments.','octopus-learning-games').'</p>';
        }
        if ($pages>1 || $page>1) {
            $last=min($pages,MmoGame_Admin_Learning_Dashboard::MAX_PAGE);
            echo '<nav class="olg-dashboard-pages" aria-label="'.esc_attr__('Analytics pages','octopus-learning-games').'">';
            $links=[];
            if ($page>1) {
                $links[__('First','octopus-learning-games')]=1;
                $links[__('Previous','octopus-learning-games')]=max(1,min($page-1,$last));
            }
            if ($page<$last) {
                $links[__('Next','octopus-learning-games')]=$page+1;
                $links[__('Last','octopus-learning-games')]=$last;
            }
            foreach ($links as $label=>$target) {
                $url=add_query_arg(['page'=>'mmogame-grades','mmogameid'=>$gameid,'numgame'=>$period,
                    'olg_analytics'=>$view,'olg_analytics_page'=>$target],admin_url('admin.php'));
                echo '<a class="button" href="'.esc_url($url).'">'.esc_html($label).'</a> ';
            }
            echo '<span>'.esc_html(sprintf(
                /* translators: %1$s: current page number; %2$s: total pages. */
                __('Page %1$s of %2$s','octopus-learning-games'),self::count_cell($page),self::count_cell($pages))).'</span></nav>';
        }
    }
}
