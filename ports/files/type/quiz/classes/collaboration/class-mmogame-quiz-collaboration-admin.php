<?php
/** Capability- and nonce-protected classroom teacher panel. */
defined('ABSPATH') || exit;
function mmogame_collab_admin_url(int $id=0,int $period=0): string {
    return add_query_arg(['page'=>'mmogame-quiz-collaboration','game'=>$id,'period'=>$period],admin_url('admin.php'));
}
function mmogame_collab_admin_form(int $id,int $period,int $revision,string $cmd,string $label,array $extra=[]): void {
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="display:inline-block;margin:4px 4px 4px 0">';
    wp_nonce_field('mmogame_collab_'.$id.'_'.$period,'nonce');
    foreach(['action'=>'mmogame_collaboration_command','game'=>$id,'period'=>$period,'revision'=>$revision,'command'=>$cmd]+$extra as $key=>$value) {
        echo '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr((string)$value).'">';
    }
    echo '<button class="button" type="submit">'.esc_html($label).'</button></form>';
}
function mmogame_collab_table(array $rows,array $columns): void {
    if(!$rows)return;
    echo '<table class="widefat striped" style="max-width:1200px;margin:12px 0"><thead><tr>';
    foreach($columns as $label)echo '<th>'.esc_html($label).'</th>';
    echo '</tr></thead><tbody>';
    foreach($rows as $row){
        echo '<tr>';foreach($columns as $key=>$label)echo '<td>'.esc_html((string)($row[$key]??'—')).'</td>';echo '</tr>';
    }
    echo '</tbody></table>';
}
/** Report rows contain pseudonymous labels, question IDs, choice ordinals and counts only. */
function mmogame_collab_voting_report(array $s): array {
    $out=[];$bank=$s['phase1']['bank'];
    foreach($s['stations'] as $station=>$p) {
        $scored=$correct=0;
        foreach($p['history'] as $i=>$r)if($r['phase']==='agreed') {
            $scored++;$correct+=(int)($r['result']===$bank[$i]['correctid']);
        }
        $out[]=['station'=>$station,'players'=>count($p['actors']),'resolved'=>$scored,'correct'=>$correct,'closed'=>count($p['history'])-$scored];
    }
    return $out;
}
function mmogame_collab_admin_page(): void {
    if(!current_user_can('manage_options'))wp_die('Access denied');
    echo '<div class="wrap"><h1>Quiz collaboration — development</h1>';
    if(!mmogame_quiz_collaboration_enabled()){echo '<p>Experimental modes disabled. Enable only on an isolated test installation using the documented wp-config.php constant.</p></div>';return;}
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh capability-protected list of plugin classrooms; current period and mode must not be stale.
    $games=$wpdb->get_results($wpdb->prepare("SELECT id,name,mode,numgame FROM %i WHERE type='quiz' AND mode IN ('arguegraph','majority','unanimity') ORDER BY id",
        $wpdb->prefix.'mmogame'));
    if(!$games){echo '<p>Create a Quiz game with ArgueGraph, Majority or Unanimity first.</p></div>';return;}
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only capability-protected navigation; no mutation or export.
    $raw_game=filter_var( wp_unslash($_GET['game']??'0'), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]{0,17})$/D' ) ) );
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only capability-protected navigation; no mutation or export.
    $raw_period=filter_var( wp_unslash($_GET['period']??'0'), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]{0,17})$/D' ) ) );
    if (!is_string($raw_game) || !is_string($raw_period) ||
        (string)(int)$raw_game!==$raw_game || (string)(int)$raw_period!==$raw_period) {
        echo '<p>Invalid classroom or period.</p></div>';return;
    }
    $id=(int)$raw_game ?: (int)$games[0]->id;
    $selected=(int)$raw_period;
    echo '<p>';foreach($games as $g)echo '<a class="button" href="'.esc_url(mmogame_collab_admin_url((int)$g->id)).'">'.esc_html($g->name.' · '.$g->mode).'</a> ';echo '</p>';
    try {
        $result=(new \OLG\Collaboration\Service(new \OLG\Collaboration\Store()))->inspect($id,$selected);
        if(isset($result['errorcode']))throw new RuntimeException('Busy');
        $game=$result['game'];$period=$result['period'];$state=$result['state'];$current=$period===(int)$game->numgame;
        echo '<h2>'.esc_html($game->name.' · '.$game->mode.' · Period '.$period).'</h2>';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only capability-protected navigation; no mutation or export.
        if(isset($_GET['updated']))echo '<div class="notice notice-success"><p>Classroom updated.</p></div>';
        echo '<p><a class="button" href="'.esc_url(mmogame_collab_admin_url($id,$period)).'">Refresh progress</a> <a class="button" href="'.esc_url(mmogame_collab_admin_url($id)).'">Current period</a></p>';
        echo '<p>History: ';foreach($result['history'] as $h)echo '<a class="button" href="'.esc_url(mmogame_collab_admin_url($id,(int)$h->numgame)).'">'.esc_html((string)$h->numgame).'</a> ';echo '</p>';
        if(!$state) {
            if(!$current){echo '<p>No saved classroom for that period.</p></div>';return;}
            echo '<h3>Configure classroom</h3><p>Only eligible text questions with a single full-credit option are frozen. The join code is generated when configured.</p>';
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
            wp_nonce_field('mmogame_collab_'.$id.'_'.$period,'nonce');
            foreach(['action'=>'mmogame_collaboration_command','game'=>$id,'period'=>$period,'revision'=>0,'command'=>'configure'] as $k=>$v)echo '<input type="hidden" name="'.esc_attr($k).'" value="'.esc_attr((string)$v).'">';
            echo '<p><label>Expected stations <input name="stations" type="number" min="'.($game->mode==='arguegraph'?'2':'1').'" max="100" value="2" required></label></p>';
            echo '<p><label>Questions (0 = '.($game->mode==='arguegraph'?'teacher-controlled initial phase':'all eligible, up to 100').') <input name="questions" type="number" min="0" max="100" value="0" required></label></p>';
            if($game->mode==='arguegraph')echo '<p><label>Matching <select name="strategy"><option value="max_disagreement_min_moves">Maximum disagreement, minimum moves</option><option value="max_disagreement">Maximum disagreement</option></select></label></p>';
            echo '<button class="button button-primary">Configure and open enrollment</button></form></div>';return;
        }
        $summary=\OLG\Collaboration\Engine::summary($state);$phase=$summary['phase'];$rev=$summary['teacherrevision'];
        echo '<p><strong>'.esc_html($phase).'</strong> · '.count($summary['stations']).' / '.(int)$summary['limit'].' stations · '.(int)$summary['questions'].' initial questions.</p>';
        if($summary['joincode'])echo '<p>Classroom join code: <strong style="font-size:1.6em;letter-spacing:.08em">'.esc_html($summary['joincode']).'</strong></p>';
        mmogame_collab_table($summary['stations'],['station'=>'Station','size'=>'Players','answered'=>'Answered / completed','status'=>'Status','destination'=>'Right player destination']);
        if($summary['solution']) {
            $m=$summary['solution'];echo '<p>Disagreements: '.(int)$m['total_disagreement'].' · Moves: '.(int)$m['moves'];
            if(isset($m['total_correct_gap']))echo ' · Correct-count gap: '.(int)$m['total_correct_gap'];
            echo '.</p>';
        }
        if($current) {
            echo '<h3>Teacher controls</h3>';
            $commands=match($phase) {
                'enrolling'=>['start'=>'Start after all stations enroll','abort'=>'Abort enrollment'],
                'initial'=>['match'=>'Close individual answers and match','abort'=>'Abort initial phase'],
                'matched'=>['release'=>'Release new seating plan','abort'=>'Abort session'],
                'relocated'=>['collaborate'=>'Start discussion and additional practice','abort'=>'Abort session'],
                'voting','collaborative'=>['stop'=>'End collaboration and preserve results'],
                'complete','collaborative_complete','aborted'=>['restart'=>'New period (keep the saved history)'],
                default=>[]};
            foreach($commands as $cmd=>$label)mmogame_collab_admin_form($id,$period,$rev,$cmd,$label);
            foreach($summary['stations'] as $r)if($r['entryid']&&in_array($r['status'],['initial','discussion'],true)&&in_array($phase,['voting','collaborative'],true)) {
                mmogame_collab_admin_form($id,$period,$rev,'close','Close unresolved at S'.$r['station'],['station'=>$r['station'],'entry'=>$r['entryid'],'stationrev'=>$state['stations'][$r['station']]['rev']]);
            }
        }
        if(in_array($phase,\OLG\Collaboration\Engine::TERMINAL,true)) {
            echo '<h3>Saved results</h3>';
            if($phase==='collaborative_complete') {
                $scores=\OLG\Collaboration\mmogame_arguegraph_scoring::calculate($state);
                mmogame_collab_table($scores['pairs'],['station'=>'Station','left'=>'Left','right'=>'Right','initialanswered'=>'Initial answered','initialcorrect'=>'Initial correct','finalanswered'=>'Final answered (group)','finalcorrect'=>'Final correct (group)','unresolved'=>'Unresolved','disagreements'=>'Disagreements']);
                mmogame_collab_table($scores['players'],['player'=>'Player','initialanswered'=>'Initial answered','initialcorrect'=>'Initial correct','finalanswered'=>'Final answered','finalcorrect'=>'Final correct','change'=>'Change','unresolved'=>'Unresolved']);
                mmogame_collab_table($scores['practice']??[],['station'=>'Station','required'=>'Additional questions','answered'=>'Answered','correct'=>'Correct','unresolved'=>'Unresolved']);
            } elseif($phase==='complete')mmogame_collab_table(mmogame_collab_voting_report($state),['station'=>'Station','players'=>'Players','resolved'=>'Agreed','correct'=>'Correct','closed'=>'Unresolved']);
            else echo '<p>Aborted: initial responses are retained; no final score is invented.</p>';
            mmogame_collab_admin_form($id,$period,$rev,'export','Export pseudonymous CSV');
        }
    } catch(Throwable $e){echo '<p>Unable to read the classroom. Check the game, schema and server log.</p>';}
    echo '</div>';
}
function mmogame_collab_csv(array $state,$stream): void {
    $write=static function(array $row) use ($stream): void {
        if (false===fputcsv($stream,$row,',','"','')) {
            throw new RuntimeException('Classroom CSV write failed');
        }
    };
    // All values are numbers, internal enumeration strings, or generated S#-L/R labels.
    $write(['kind','station','player','entryid','question','initial_choice','final_choice','initial_correct','final_correct','attempts','resolution','presentation']);
    if($state['phase']==='collaborative_complete') {
        $scores=\OLG\Collaboration\mmogame_arguegraph_scoring::calculate($state,true);
        foreach($scores['responses'] as $r)$write(['initial_final',$r['station'],$r['player'],$r['entryid'],$r['question'],$r['initial_choice'],$r['final_choice'],$r['initialcorrect'],$r['finalcorrect'],$r['attempts'],$r['resolution'],1]);
        foreach($scores['practice']??[] as $p) {
            $ids=$state['phase2']['pairs'][$p['station']]['practiceids'];
            foreach($p['items'] as $i=>$item) {
                foreach($item['previous']??[] as $j=>$earlier)$write(['practice_previous',$p['station'],'',$ids[$i],'','',$earlier['choice'],'',0,$earlier['attempts'],'agreed',$j+1]);
                $write(['practice',$p['station'],'',$ids[$i],'','',$item['choice'],'',$item['choice']===null?null:(int)($item['choice']===$item['correct_choice']),$item['attempts'],$item['resolution'],count($item['previous']??[])+1]);
            }
        }
    } elseif($state['phase']==='complete') {
        foreach($state['stations'] as $station=>$p)foreach($p['history'] as $i=>$r) {
            $q=$state['phase1']['bank'][$i];$key=array_column($q['options'],'id');$agreed=$r['phase']==='agreed';
            foreach($r['players'] as $seat=>$actor) {
                $a=$r['initial'][$actor];$b=$agreed?$r['current'][$actor]:null;
                $write(['voting',$station,'S'.$station.'-'.($seat+1),$q['entryid'],$i+1,
                    $a===null?null:array_search($a,$key,true)+1,$b===null?null:array_search($b,$key,true)+1,
                    !$agreed||$a===null?null:(int)($a===$q['correctid']),$b===null?null:(int)($b===$q['correctid']),
                    '',$agreed?'agreed':'unresolved',1]);
            }
        }
    } elseif($state['phase']==='aborted') {
        foreach($state['origin'] as $pair)foreach($pair['actors'] as $seat=>$actor)foreach($state['phase1']['bank'] as $i=>$q) {
            $a=$state['initial'][$actor][$q['entryid']]??null;
            $write(['aborted_initial',$pair['station'],'S'.$pair['station'].($seat?'-R':'-L'),$q['entryid'],$i+1,
                $a===null?null:array_search($a,array_column($q['options'],'id'),true)+1,'','','','','aborted',1]);
        }
    } else throw new LogicException('Only terminal data can be exported');
}
function mmogame_collab_admin_post(): void {
    if(!current_user_can('manage_options')||!mmogame_quiz_collaboration_enabled())wp_die('Access denied');
    $number=static function($raw):int {
        if (!is_string($raw) || (string)(int)$raw!==$raw) throw new InvalidArgumentException('Invalid integer');
        return (int)$raw;
    };
    try {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read validated scope only to construct the nonce action; permission and scoped nonce precede all service calls.
        $id=$number(filter_var( wp_unslash($_POST['game']??'0'), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]{0,17})$/D' ) ) ));
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read validated scope only to construct the nonce action; permission and scoped nonce precede all service calls.
        $period=$number(filter_var( wp_unslash($_POST['period']??'0'), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]{0,17})$/D' ) ) ));
        check_admin_referer('mmogame_collab_'.$id.'_'.$period,'nonce');
        // Explicitly pass the verified request to the strict numeric parser.
        $read=static function(array $post,string $name,int $default=0) use ($number):int {
            if (!isset($post[$name])) return $default;
            return $number(filter_var(wp_unslash($post[$name]), FILTER_VALIDATE_REGEXP, ['options'=>['regexp'=>'/^(0|[1-9][0-9]{0,17})$/D']]));
        };
        $revision=$read($_POST,'revision');
        $cmd=sanitize_key(wp_unslash($_POST['command']??''));
        $service=new \OLG\Collaboration\Service(new \OLG\Collaboration\Store());
        if($cmd==='export') {
            $result=$service->inspect($id,$period);$state=$result['state']??null;
            if(!$state||!in_array($state['phase'],\OLG\Collaboration\Engine::TERMINAL,true))throw new LogicException('Not terminal');
            // Prepare entire export before sending headers so a scoring failure cannot send a truncated download.
            $stream=fopen('php://temp/maxmemory:2097152','w+b');
            if (!$stream) { throw new RuntimeException('Cannot prepare classroom export'); }
            try {
                mmogame_collab_csv($state,$stream);
                if (!rewind($stream)) { throw new RuntimeException('Cannot rewind classroom export'); }
                nocache_headers();
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="olg-quiz-'.$id.'-period-'.$period.'.csv"');
                header('X-Content-Type-Options: nosniff');
                fpassthru($stream);
            } finally {
                // Release the private temporary stream, including on failure.
                unset($stream);
            }
            exit;
        }
        $args=['stations'=>$read($_POST,'stations',2),'questions'=>$read($_POST,'questions'),'station'=>$read($_POST,'station'),'entry'=>$read($_POST,'entry'),
            'stationrev'=>$read($_POST,'stationrev'),'strategy'=>sanitize_key(wp_unslash($_POST['strategy']??'max_disagreement_min_moves'))];
        $out=$service->teacher($id,$period,$revision,$cmd,$args);
        if(empty($out['ok']))throw new LogicException('Busy');
        foreach(['admin_mmogame_rows','admin_mmogame_row_'.$id,'admin_mmogame_state_map','admin_mmogame_numgame_options_map','mmogame_shortcode_'.$id] as $k)wp_cache_delete($k,'mmogame');
        wp_safe_redirect(add_query_arg('updated',1,mmogame_collab_admin_url($id,$out['period'])));exit;
    } catch(LogicException $e) {
        wp_die(esc_html($e->getMessage()),'Classroom change rejected',['back_link'=>true]);
    } catch(Throwable $e){wp_die('Could not complete the classroom action. Refresh and retry.','Classroom error',['back_link'=>true]);}
}
add_action('admin_menu',static function(){
    if(mmogame_quiz_collaboration_enabled())
        add_submenu_page('mmogame-question-bank','Quiz collaboration','Quiz collaboration','manage_options','mmogame-quiz-collaboration','mmogame_collab_admin_page');
},99);
add_action('admin_post_mmogame_collaboration_command','mmogame_collab_admin_post');
