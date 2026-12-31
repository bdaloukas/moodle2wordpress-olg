<?php
/** WordPress question bank adapter. No Moodle wildcard or partial-credit semantics. */
defined( 'ABSPATH' ) || exit;
require_once dirname(__DIR__,3).'/classes/local/wordgame/class-mmogame-wordgame-bank.php';

final class MmoGame_Snakes_Bank extends MmoGame_Wordgame_Bank {
    public static function fold(string $text): string {
        $text = trim($text);
        return function_exists('mb_strtolower') ? mb_strtolower($text,'UTF-8') :
            strtolower(strtr($text,array_combine(
                preg_split('//u','ΑΒΓΔΕΖΗΘΙΚΛΜΝΞΟΠΡΣΤΥΦΧΨΩΆΈΉΊΌΎΏΪΫ',-1,PREG_SPLIT_NO_EMPTY),
                preg_split('//u','αβγδεζηθικλμνξοπρστυφχψωάέήίόύώϊϋ',-1,PREG_SPLIT_NO_EMPTY))));
    }
    private static function supported(string $text,int $limit): ?string {
        if (preg_match('~<\s*(?:img|audio|video|iframe|object|svg|script|style)\b|@@PLUGINFILE@@~i',$text)) { return null; }
        $plain = self::plain($text);
        return $plain!=='' && preg_match('/^.{1,'.$limit.'}$/usD',$plain) ? $plain : null;
    }
    public static function pool(array $rows): array {
        $byid = [];
        foreach ($rows as $row) { $byid[(int)$row->queryid][] = $row; }
        $pool = [];
        foreach ($byid as $id=>$answers) {
            $prompt = self::supported($answers[0]->questiontext,800);
            $type = $answers[0]->qtype;
            if ($prompt===null || !in_array($type,['multichoice','truefalse','shortanswer'],true)) { continue; }
            $choices = $solutions = $feedback = $literal = [];
            $correct = -1;
            foreach ($answers as $a) {
                $answer = self::supported($a->answertext,$type==='shortanswer'?250:350);
                $fraction = (float)$a->fraction;
                $note = self::supported((string)$a->feedback,800) ?? '';
                if ($type==='shortanswer') {
                    if ($answer===null || str_contains($answer,'*') || ($fraction>0 && $fraction!==1.0)) { continue 2; }
                    if ($fraction===1.0) { $solutions[]= $answer; }
                    else { $literal[self::fold($answer)]=$note; }
                } else {
                    if ($answer===null || in_array(self::fold($answer),array_map([self::class,'fold'],$choices),true) ||
                        ($fraction>0 && $fraction!==1.0)) { continue 2; }
                    if ($fraction===1.0) {
                        if ($correct!==-1) { continue 2; }
                        $correct=count($choices);
                        $solutions[]=$answer;
                    }
                    $choices[]=$answer;
                    $feedback[]=$note;
                }
            }
            if (!$solutions || ($type!=='shortanswer' && (count($choices)<2 || count($choices)>8)) ||
                ($type==='truefalse' && count($choices)!==2)) { continue; }
            $item=compact('prompt','choices','solutions','correct','type','feedback','literal')+
                ['shuffle'=>$type==='multichoice'];
            $item['version']=hash('sha256',json_encode($item,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
            $pool[$id]=$item;
        }
        return $pool;
    }
    public static function answer(array $item,array $order,int $choice,string $response,bool $specific): array {
        if ($item['choices']) {
            if (!isset($order[$choice]) || $response!=='') { throw new InvalidArgumentException('Invalid answer'); }
            $original=$order[$choice];
            $correct=$original===$item['correct'];
            $note=$item['feedback'][$original] ?? '';
        } else {
            if ($choice!==-1 || trim($response)==='') { throw new InvalidArgumentException('Invalid answer'); }
            $fold=self::fold($response);
            $correct=in_array($fold,array_map([self::class,'fold'],$item['solutions']),true);
            $note=$item['literal'][$fold] ?? '';
        }
        return ['correct'=>$correct,'choice'=>$choice,'specificfeedback'=>$specific && !$correct ? $note : ''];
    }
}
