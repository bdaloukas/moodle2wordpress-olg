<?php
/** WordPress bank adapter, accepting one literal full-credit word per item. */
defined( 'ABSPATH' ) || exit;
require_once dirname(__DIR__,3).'/classes/local/wordgame/class-mmogame-wordgame-bank.php';

final class MmoGame_Syllable_Bank extends MmoGame_Wordgame_Bank {
    public static function pool(array $rows,bool $manual): array {
        $byid=[];
        foreach ($rows as $row) { $byid[(int)$row->queryid][]=$row; }
        $pool=$seen=[];
        foreach ($byid as $id=>$answers) {
            $first=$answers[0];
            if (!in_array($first->qtype,['shortanswer','multichoice'],true)) { continue; }
            // WordPress does not store Moodle's single-choice flag: require exactly one
            // positive, full-credit choice to avoid accepting ambiguous multichoice items.
            if ($first->qtype==='multichoice' &&
                count(array_filter($answers,static fn($a)=>(float)$a->fraction>0))!==1) { continue; }
            $raw=(string)$first->questiontext;
            if (preg_match('~<\s*(?:img|audio|video|iframe|object|svg)\b|@@PLUGINFILE@@~i',$raw)) { continue; }
            $clue=self::plain(preg_replace('~<(script|style)\b[^>]*>.*?</\1>~isu',' ',$raw));
            if ($clue==='' || !preg_match('/^.{1,500}$/usD',$clue)) { continue; }
            foreach ($answers as $a) {
                if ((float)$a->fraction!==1.0) { continue; }
                $rawanswer=(string)$a->answertext;
                if (preg_match('~<\s*(?:img|audio|video|iframe|object|svg|script|style)\b|@@PLUGINFILE@@~i',$rawanswer)) { continue; }
                $answer=self::plain($rawanswer);
                $parts=MmoGame_Syllable_Segmenter::split($answer,$manual);
                if (!$parts) { continue; }
                $word=implode('',$parts);
                if (isset($seen[$word])) { break; }
                $entry=['clue'=>$clue,'word'=>$word,'parts'=>$parts,'manual'=>MmoGame_Syllable_Segmenter::marked($answer),
                    'category'=>(int)$first->questioncategoryid];
                $entry['version']=hash('sha256',json_encode($entry,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
                $pool[$id]=$entry;$seen[$word]=true;
                break;
            }
        }
        return $pool;
    }
}
