<?php
/** Platform-independent station engine. All indices and results are server validated. */
defined('ABSPATH') || exit;
require_once dirname(__DIR__, 3) . '/classes/local/mmogame-list.php';

final class MmoGame_Anagram_Shared_Engine {
    public static function permitted(string $mode,int $size): bool {
        $bounds=MmoGame_Anagram_Shared_Rules::MODES[$mode]??null;
        return $bounds && $size >= $bounds[0] && $size <= $bounds[1];
    }
    public static function eligible(string $mode,int $size,stdClass $word): bool {
        $minimum=match($mode) {'splitcoop'=>$size,'splitteamrace'=>(int)ceil($size/2),default=>1};
        return count(preg_grep('/\p{L}/u',$word->letters)) >= $minimum;
    }
    public static function create(string $mode,int $size,int $number,stdClass $word,?stdClass $previous=null): stdClass {
        if (!self::permitted($mode,$size) || !self::eligible($mode,$size,$word)) {
            throw new InvalidArgumentException('Invalid stations or word');
        }
        $b=(object)['mode'=>$mode,'size'=>$size,'number'=>$number,'queryid'=>$word->queryid,
            'version'=>$word->version,'clue'=>$word->clue,'hint'=>$word->hint,'answers'=>$word->answers,
            'letters'=>$word->letters,'revision'=>0,'closed'=>false,'scorea'=>0,'scoreb'=>0,'result'=>'','solution'=>''];
        if (in_array($mode,['splitcoop','splitteamrace'],true)) {
            $b->teams=[];
            for ($i=0;$i<($mode==='splitteamrace'?2:1);$i++) {
                $b->teams[]=(object)['order'=>[],'votes'=>[],'finish'=>0,'score'=>0,'answer'=>'','result'=>'','mistakes'=>0];
            }
        } elseif ($mode==='splitrelay') {
            $b->seat=$previous && $previous->size===$size && isset($previous->seat)?$previous->seat:0;
            $b->done=0;$b->last='';
        } elseif ($mode==='splitrace') {
            $b->submissions=array_fill(0,$size,null);
        } else {
            $b->round=1;$b->votes=array_fill(0,$size,null);$b->previous=[];$b->answer='';
        }
        return $b;
    }
    private static function matches(stdClass $b,string $answer): bool {
        // WordPress short-answer questions use case-insensitive comparison.
        return MmoGame_Anagram_Shared_Puzzle::matches($b->answers,false,$answer);
    }
    /** Strict integer permutation, or an explicit pass with no tile indices. */
    private static function submitted(stdClass $b,array $event): string {
        if (!isset($event['skip'],$event['order']) || !is_bool($event['skip']) || !is_array($event['order']) ||
            !\mmogame_has_list_keys($event['order']) || count($event['order'])>100) {
            throw new InvalidArgumentException('Invalid submission');
        }
        foreach ($event['order'] as $i) {
            if (!is_int($i) || $i<0 || $i>=count($b->letters)) { throw new InvalidArgumentException('Invalid tile'); }
        }
        if ($event['skip']) {
            if ($event['order']) { throw new InvalidArgumentException('A pass has no tiles'); }
            return '';
        }
        return MmoGame_Anagram_Shared_Puzzle::assemble($b->letters,$event['order']);
    }
    private static function close(stdClass $b,string $result,string $solution): void {
        $b->closed=true;$b->result=$result;$b->solution=$solution;
    }
    /** Apply a complete request to an isolated copy. A bad event invalidates the entire batch. */
    public static function apply(stdClass $original,string $action,array $events): stdClass {
        if ($original->closed || !$events || !\mmogame_has_list_keys($events) || count($events)>800) {
            throw new InvalidArgumentException('Invalid batch');
        }
        $b=json_decode(json_encode($original,JSON_THROW_ON_ERROR),false,32,JSON_THROW_ON_ERROR);
        foreach ($events as $e) {
            if (!is_array($e) || !isset($e['seat']) || !is_int($e['seat']) || $e['seat']<0 || $e['seat'] >= $b->size) {
                throw new InvalidArgumentException('Invalid seat');
            }
        }
        if (in_array($b->mode,['splitcoop','splitteamrace'],true)) {
            if ($action!=='move') { throw new InvalidArgumentException('Move required'); }
            self::dealt($b,$events);
        } else {
            if ($action!=='submit' || count($events)>$b->size) { throw new InvalidArgumentException('Submission required'); }
            self::proposals($b,$events);
        }
        // Every accepted request advances the server revision once. All its
        // submissions/finishes have equal priority, regardless of event order.
        $b->revision++;
        return $b;
    }
    private static function dealt(stdClass $b,array $events): void {
        $sides=$b->mode==='splitteamrace'?2:1;
        $batch=$b->revision+1;
        foreach ($events as $e) {
            $seat=$e['seat'];$side=$seat%$sides;$team=$b->teams[$side];
            if ($b->closed || $team->finish || !isset($e['op'],$e['tile']) || !is_string($e['op']) ||
                !in_array($e['op'],['pick','undo','vote','unvote'],true) || !is_int($e['tile'])) {
                throw new InvalidArgumentException('Invalid cooperative move');
            }
            $owners=MmoGame_Anagram_Shared_Rules::owners($b,$side,$sides);
            MmoGame_Anagram_Shared_Rules::apply_action($team,$owners,['slot'=>$seat,'tile'=>$e['tile'],'action'=>$e['op']]);
            $passed=count($team->votes)===count(MmoGame_Anagram_Shared_Rules::members($b->size,$side,$sides));
            $full=count($team->order)===count($b->letters);
            if (!$passed && !$full) { continue; }
            if ($sides===2) {
                $team->finish=$batch;
                if (!in_array(0,array_column($b->teams,'finish'),true)) {
                    $solved=MmoGame_Anagram_Shared_Rules::score_word($b,$b->answers);
                    [$b->scorea,$b->scoreb]=array_column($b->teams,'score');
                    self::close($b,$solved?'correct':'wrong',$b->answers[0]);
                }
            } elseif ($passed) {
                $team->finish=$batch;$team->result='skipped';
                self::close($b,'skipped',$b->answers[0]);
            } else {
                $answer=MmoGame_Anagram_Shared_Puzzle::assemble($b->letters,$team->order);
                if (self::matches($b,$answer)) {
                    $team->finish=$batch;$team->result='correct';$team->answer=$answer;$team->score=1;
                    $b->scorea=1;
                    self::close($b,'correct',$answer);
                } else {
                    $team->order=[];$team->votes=[];$team->mistakes++;
                }
            }
        }
    }
    private static function proposals(stdClass $b,array $events): void {
        if ($b->mode==='splitrelay') {
            if (count($events)!==1 || $events[0]['seat']!==$b->seat) { throw new InvalidArgumentException('Not your turn'); }
            $e=$events[0];$answer=self::submitted($b,$e);
            $correct=!$e['skip'] && self::matches($b,$answer);
            $b->last=$correct?'correct':($e['skip']?'passed':'missed');
            $b->done++;$b->seat=($b->seat+1)%$b->size;
            if ($correct || $b->done===$b->size) {
                $b->scorea=(int)$correct;
                self::close($b,$correct?'correct':'skipped',$correct?$answer:$b->answers[0]);
            }
            return;
        }
        if ($b->mode==='splitrace') {
            foreach ($events as $e) {
                $seat=$e['seat'];
                if ($b->submissions[$seat]!==null) { throw new InvalidArgumentException('Duplicate race submission'); }
                $answer=self::submitted($b,$e);
                $b->submissions[$seat]=(object)['answer'=>$answer,'skip'=>$e['skip'],'batch'=>$b->revision+1,'points'=>0,'result'=>''];
            }
            if (in_array(null,$b->submissions,true)) { return; }
            $earliest=PHP_INT_MAX;$correct=[];
            foreach ($b->submissions as $seat=>$row) {
                if (!$row->skip && self::matches($b,$row->answer)) { $correct[$seat]=$row->batch;$earliest=min($earliest,$row->batch); }
            }
            $tie=count(array_keys($correct,$earliest,true))>1;
            foreach ($b->submissions as $seat=>$row) {
                $row->points=isset($correct[$seat])?($row->batch===$earliest?2:1):0;
                $row->result=match ($row->points) {2=>$tie?'racetie':'racefirst',1=>'correct',default=>$row->skip?'raceskip':'racewrong'};
            }
            self::close($b,$correct?'correct':'wrong',$b->answers[0]);
            return;
        }
        foreach ($events as $e) {
            $seat=$e['seat'];
            if ($b->votes[$seat]!==null) { throw new InvalidArgumentException('Duplicate proposal'); }
            self::submitted($b,$e);
            $b->votes[$seat]=$e['order'];
        }
        if (!in_array(null,$b->votes,true)) {
            MmoGame_Anagram_Shared_Rules::resolve_votes($b,$b->answers,$b->mode);
            if ($b->result!=='') {
                $b->scorea=(int)($b->result==='correct');
                self::close($b,$b->result,$b->result==='correct'?$b->answer:$b->answers[0]);
            }
        }
    }
    /** Project only public board information. A completed ballot/side is masked until all required seats finish. */
    public static function project(stdClass $b): array {
        $view=['mode'=>$b->mode,'number'=>$b->number,'size'=>$b->size,'revision'=>$b->revision,'closed'=>$b->closed,
            'clue'=>$b->clue,'hint'=>$b->hint,'letters'=>$b->letters,'result'=>$b->result,'solution'=>$b->closed?$b->solution:'',
            'players'=>[]];
        for ($seat=0;$seat<$b->size;$seat++) {
            $player=['seat'=>$seat,'active'=>!$b->closed,'tileids'=>array_keys($b->letters),'result'=>'','points'=>0];
            if (isset($b->teams)) {
                $sides=count($b->teams);$side=$seat%$sides;$team=$b->teams[$side];
                $player['tileids']=array_keys(MmoGame_Anagram_Shared_Rules::owners($b,$side,$sides),$seat,true);
                $player['active']=!$b->closed && !$team->finish;
            } elseif ($b->mode==='splitrelay') {
                $player['active']=!$b->closed && $seat===$b->seat;
            } elseif ($b->mode==='splitrace') {
                $row=$b->submissions[$seat];
                $player['active']=!$row && !$b->closed;
                if ($b->closed) { $player['points']=$row->points;$player['result']=$row->result;$player['answer']=$row->answer; }
                elseif ($row) { $player['result']='racelocked'; }
            } else {
                $player['active']=!$b->closed && $b->votes[$seat]===null;
                if (!$player['active'] && !$b->closed) { $player['result']='voted'; }
            }
            $view['players'][]=$player;
        }
        if (isset($b->teams)) {
            $view['teams']=[];
            foreach ($b->teams as $side=>$team) {
                $view['teams'][]=['seats'=>MmoGame_Anagram_Shared_Rules::members($b->size,$side,count($b->teams)),
                    'finished'=>(bool)$team->finish,'order'=>$team->finish?[]:$team->order,'votes'=>$team->finish?[]:$team->votes,
                    'mistakes'=>$team->mistakes,'answer'=>$b->closed?$team->answer:'','result'=>$b->closed?$team->result:''];
            }
        } elseif ($b->mode==='splitrelay') {
            $view+=['turn'=>$b->seat,'done'=>$b->done,'last'=>$b->last];
        } elseif ($b->mode==='splitrace') {
            $view['done']=count(array_filter($b->submissions));
        } else {
            $view['ballot']=$b->round;$view['done']=$b->closed?$b->size:count(array_filter($b->votes,static fn($v)=>$v!==null));
            $view['threshold']=MmoGame_Anagram_Shared_Rules::threshold($b->mode,$b->size);
            $view['proposals']=array_map(static fn($v)=>['order'=>$v,'word'=>$v?MmoGame_Anagram_Shared_Puzzle::assemble($b->letters,$v):''],$b->previous);
            if ($b->closed) { $view['answer']=$b->answer;$view['support']=$b->support; }
        }
        return $view;
    }
}
