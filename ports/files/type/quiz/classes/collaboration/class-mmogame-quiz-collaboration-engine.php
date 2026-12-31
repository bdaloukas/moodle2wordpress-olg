<?php
/** Classroom transport-independent lifecycle. Moodle-derived rules remain separate. */
namespace OLG\Collaboration;
defined('ABSPATH') || exit;
final class Engine {
    public const MODES=['majority','unanimity','arguegraph'];
    public const TERMINAL=['complete','collaborative_complete','aborted'];
    public static function setup(string $mode,int $stations,int $questions,string $strategy,array $bank,bool $feedback,string $algorithm): array {
        if(!in_array($mode,self::MODES,true)||$stations<($mode==='arguegraph'?2:1)||$stations>100||
            $questions<0||$questions>100||!in_array($strategy,[mmogame_arguegraph_matching::MIN_MOVES,mmogame_arguegraph_matching::MAX_DISAGREEMENT],true)||
            !in_array($algorithm,['heuristic','irt'],true)||!$bank||count($bank)>100||($questions>0&&count($bank)!==$questions)) {
            throw new \InvalidArgumentException('Invalid classroom configuration or insufficient eligible questions');
        }
        return ['mode'=>$mode,'phase'=>'enrolling','revision'=>0,'teacherrevision'=>0,'limit'=>$stations,
            'joincode'=>bin2hex(random_bytes(6)),'stations'=>[],'origin'=>[],'current'=>[],'initial'=>[],
            'phase1'=>['stations'=>$stations,'strategy'=>$strategy,'bank'=>$bank,'flexible'=>$questions===0],
            'feedback'=>$feedback,'algorithm'=>$algorithm];
    }
    public static function station(array $s,string $secret): ?int {
        if(!preg_match('/^[a-f0-9]{64}$/D',$secret))return null;
        $hash=hash('sha256',$secret);
        foreach($s['stations'] as $i=>$p)if(hash_equals($p['tokenhash'],$hash))return (int)$i;
        return null;
    }
    public static function enroll(array $s,string $secret,string $code,int $size): array {
        if(!preg_match('/^[a-f0-9]{64}$/D',$secret))throw new \InvalidArgumentException('Invalid station credential');
        if(self::station($s,$secret)!==null)return $s;
        if($s['phase']!=='enrolling'||count($s['stations'])>=$s['limit']||!hash_equals($s['joincode'],$code)||
            ($s['mode']==='arguegraph'?$size!==2:($size<2||$size>4)))throw new \LogicException('Enrollment unavailable or invalid classroom code');
        $station=count($s['stations'])+1;
        $actors=[];for($i=0;$i<$size;$i++)$actors[]=$station*10+$i+1;
        $s['stations'][$station]=['tokenhash'=>hash('sha256',$secret),'actors'=>$actors,'rev'=>0,'roundno'=>0,'history'=>[]];
        if($s['mode']==='arguegraph') {
            $s['origin'][]=['station'=>$station,'actors'=>$actors];$s['current']=$s['origin'];
            foreach($actors as $actor)$s['initial'][$actor]=[];
        }
        $s['revision']++;return $s;
    }
    public static function public_question(array $q): array {
        return ['entryid'=>$q['entryid'],'text'=>$q['text'],'options'=>$q['options']];
    }
    private static function start_round(array &$s,int $station): void {
        $p=&$s['stations'][$station];$bank=$s['phase1']['bank'];
        $q=$bank[count($p['history'])]??null;
        $p['round']=null;
        if($q) {
            $p['roundno']=count($p['history'])+1;
            $p['round']=mmogame_collaborative_round::create($p['actors'],array_column($q['options'],'id'),$s['mode']);
            $p['round']['entryid']=$q['entryid'];
        }
    }
    private static function archive_round(array &$s,int $station): void {
        $p=&$s['stations'][$station];
        if(!$p['round'])return;
        if(!in_array($p['round']['phase'],['agreed','closed'],true))throw new \LogicException('Unfinished round');
        $p['history'][]=$p['round'];$p['round']=null;
    }
    private static function finish_voting(array &$s): void {
        foreach($s['stations'] as $p)if($p['round']!==null)return;
        $s['phase']='complete';
    }
    public static function teacher(array $s,string $cmd,int $station=0,int $entry=0,array $additional=[]): array {
        $arg=$s['mode']==='arguegraph';$phase=$s['phase'];
        switch($cmd) {
            case 'start':
                if($phase!=='enrolling'||count($s['stations'])!==$s['limit'])throw new \LogicException('All configured stations must enroll first');
                $s['phase']=$arg?'initial':'voting';
                if(!$arg)foreach(array_keys($s['stations']) as $n)self::start_round($s,$n);
                break;
            case 'match':
                if(!$arg||$phase!=='initial')throw new \LogicException('Initial phase unavailable');
                $flex=$s['phase1']['flexible'];$bank=$s['phase1']['bank'];$keys=array_column($bank,'entryid');
                $left=$right=0;
                foreach($s['origin'] as $pair)foreach($pair['actors'] as $seat=>$actor) {
                    $v=$s['initial'][$actor];$count=count($v);
                    if(array_keys($v)!==($flex?array_slice($keys,0,$count):$keys))throw new \LogicException('Initial vectors incomplete');
                    foreach($v as $id=>$a) {
                        $q=$bank[array_search($id,$keys,true)];
                        if(!in_array($a,array_column($q['options'],'id'),true))throw new \LogicException('Invalid stored answer');
                    }
                    if($count){if($seat===0)$left++;else $right++;}
                }
                if(!$left||!$right)throw new \LogicException('At least one left and one right player must answer');
                $matched=mmogame_arguegraph_roster::match($s['origin'],$s['initial'],$s['phase1']['strategy'],$flex,
                    array_column($bank,'correctid','entryid'));
                $s['current']=$matched['current'];$s['solution']=$matched['solution'];$s['phase']='matched';
                break;
            case 'release':
                if(!$arg||$phase!=='matched')throw new \LogicException('No matching to release');
                $s['phase']='relocated';break;
            case 'collaborate':
                if(!$arg||$phase!=='relocated')throw new \LogicException('Release seating first');
                $s=mmogame_arguegraph_phase2::start($s,$additional,$s['algorithm']);break;
            case 'close':
                if(!isset($s['stations'][$station]))throw new \LogicException('Unknown station');
                if($arg&&$phase==='collaborative')$s=mmogame_arguegraph_phase2::close_unresolved($s,$station,$entry);
                elseif(!$arg&&$phase==='voting') {
                    $r=$s['stations'][$station]['round'];
                    if(!$r||$r['entryid']!==$entry||!in_array($r['phase'],['initial','discussion'],true))throw new \LogicException('Stale question');
                    $s['stations'][$station]['round']=mmogame_collaborative_round::close_unresolved($r);
                } else throw new \LogicException('No active discussion');
                $s['stations'][$station]['rev']++;break;
            case 'stop':
                if($arg&&$phase==='collaborative')$s=mmogame_arguegraph_phase2::stop($s);
                elseif(!$arg&&$phase==='voting') {
                    foreach(array_keys($s['stations']) as $n) {
                        if($s['stations'][$n]['round']) {
                            $s['stations'][$n]['round']=mmogame_collaborative_round::close_unresolved($s['stations'][$n]['round']);
                            self::archive_round($s,$n);
                        }
                    }
                    $s['phase']='complete';
                } else throw new \LogicException('No active collaboration');
                break;
            case 'abort':
                if(!in_array($phase,['enrolling','initial','matched','relocated'],true))throw new \LogicException('Use stop for active collaboration');
                $s['phase']='aborted';break;
            default: throw new \InvalidArgumentException('Invalid teacher command');
        }
        $s['teacherrevision']++;$s['revision']++;
        return $s;
    }
    /** Each request identifies the active phase, local revision, question and seat. */
    public static function play(array $s,int $station,string $action,string $phase,int $rev,int $seat,int $entry,int $attempt,int $answer): array {
        $p=$s['stations'][$station]??null;
        if(!$p||$phase!==$s['phase']||$rev!==$p['rev'])throw new \LogicException('Stale station state');
        $arg=$s['mode']==='arguegraph';$bank=$s['phase1']['bank'];
        if($seat<0||$seat>=count($p['actors']))throw new \InvalidArgumentException('Invalid seat');
        if($arg&&$phase==='initial'&&$action==='vote') {
            $actor=$p['actors'][$seat];$v=$s['initial'][$actor];$q=$bank[count($v)]??null;
            if(!$q||$q['entryid']!==$entry||!in_array($answer,array_column($q['options'],'id'),true))throw new \InvalidArgumentException('Invalid next snapshot answer');
            $s['initial'][$actor][$entry]=$answer;
        } elseif($arg&&$phase==='collaborative'&&$action==='vote') {
            $s=mmogame_arguegraph_phase2::vote($s,$station,$seat,$entry,$attempt,$answer,$s['feedback']);
        } elseif(!$arg&&$phase==='voting'&&$p['round']) {
            if($p['round']['entryid']!==$entry||$p['roundno']!==$attempt)throw new \LogicException('Stale round');
            if($action==='vote') {
                $s['stations'][$station]['round']=mmogame_collaborative_round::submit($p['round'],$p['actors'][$seat],$answer);
            } elseif($action==='next') {
                self::archive_round($s,$station);self::start_round($s,$station);self::finish_voting($s);
            } else throw new \InvalidArgumentException('Invalid player command');
        } else throw new \LogicException('Voting unavailable');
        $s['stations'][$station]['rev']++;$s['revision']++;return $s;
    }
    public static function projection(array $s,int $station): array {
        $p=$s['stations'][$station];$bank=$s['phase1']['bank'];$arg=$s['mode']==='arguegraph';
        $out=['mode'=>$s['mode'],'phase'=>$s['phase'],'station'=>$station,'rev'=>$p['rev'],'size'=>count($p['actors']),
            'enrolled'=>count($s['stations']),'limit'=>$s['limit'],'questions'=>count($bank)];
        if($arg) {
            if($s['phase']==='initial') {
                $out['slots']=[];
                foreach($p['actors'] as $seat=>$actor) {
                    $n=count($s['initial'][$actor]);$out['slots'][]=['seat'=>$seat,'answered'=>$n,
                        'question'=>isset($bank[$n])?self::public_question($bank[$n]):null];
                }
            }
            if(in_array($s['phase'],['matched','relocated','collaborative','collaborative_complete'],true)) {
                $out['destination']=$s['solution']['destination_for_right'][$station-1]+1;
                $out['incoming']=$s['solution']['right_for_left'][$station-1]+1;
            }
            if(mmogame_arguegraph_phase2::started($s))$out['phase2']=mmogame_arguegraph_phase2::project($s,$station,$s['feedback']);
            if($s['phase']==='collaborative_complete')$out['final']=mmogame_arguegraph_scoring::station_feedback($s,$station,$s['feedback']);
        } elseif(in_array($s['phase'],['voting','complete'],true)) {
            $out['completed']=count($p['history']);$out['round']=null;
            $out['score']=0;$out['scored']=0;
            foreach($p['history'] as $i=>$r)if($r['phase']==='agreed') {
                $out['scored']++;$out['score']+=(int)($r['result']===$bank[$i]['correctid']);
            }
            if($p['round']) {
                $r=$p['round'];$q=$bank[$p['roundno']-1];$r['question']=$q;
                $view=mmogame_collaborative_round::display_state($r);
                $view['submitted']=array_values($view['submitted']);
                if($view['current']!==null)$view['current']=array_values($view['current']);
                $out['round']=$view+mmogame_collaborative_question::project($r,$s['feedback'])+
                    ['entryid'=>$q['entryid'],'attempt'=>$p['roundno'],'threshold'=>mmogame_collaborative_round::threshold(count($p['actors']),$s['mode'])];
            }
        }
        return $out;
    }
    /** Teacher can inspect progress without seeing live initial choices or credentials. */
    public static function summary(array $s): array {
        $progress=mmogame_arguegraph_phase2::started($s)?mmogame_arguegraph_phase2::summary($s):null;
        $rows=[];foreach($s['stations'] as $n=>$p) {
            $row=['station'=>$n,'size'=>count($p['actors']),'answered'=>0,'entryid'=>0,'status'=>$s['phase']];
            if($s['mode']==='arguegraph') {
                $row['answered']=array_sum(array_map(fn($a)=>count($s['initial'][$a]),$p['actors']));
                if(isset($s['solution']))$row['destination']=$s['solution']['destination_for_right'][$n-1]+1;
                if(mmogame_arguegraph_phase2::started($s)) {
                    $view=$progress['stations'][$n-1];
                    $row['answered']=$view['completed'];$row['entryid']=$view['entryid']??0;
                    $row['status']=$view['complete']?'done':'discussion';
                }
            } elseif(isset($p['round'])) {
                $row['answered']=count($p['history']);$row['entryid']=$p['round']['entryid'];$row['status']=$p['round']['phase'];
            } else $row['answered']=count($p['history']);
            $rows[]=$row;
        }
        return ['phase'=>$s['phase'],'teacherrevision'=>$s['teacherrevision'],'joincode'=>$s['phase']==='enrolling'?$s['joincode']:'',
            'limit'=>$s['limit'],'questions'=>count($s['phase1']['bank']),'stations'=>$rows,'solution'=>$s['solution']??null];
    }
}
