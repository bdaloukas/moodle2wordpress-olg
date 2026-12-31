<?php
/** Crossword literal answers and clue selection. @package OctopusLearningGames */
defined( 'ABSPATH' ) || exit;
require_once dirname( __DIR__, 3 ) . '/classes/local/wordgame/class-mmogame-wordgame-bank.php';

final class MmoGame_Crossword_Bank extends MmoGame_Wordgame_Bank {
    public const SIZE = 15;

    public static function letters( string $word ): array {
        return preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: array();
    }
    /** Moodle's accent-insensitive Greek/Latin rules; fallback for monotonic Greek without intl. */
    public static function normalise( string $answer ): string {
        if (strlen($answer)>256 || !preg_match('//u',$answer)) { return ''; }
        if (class_exists('Normalizer')) {
            $plain=Normalizer::normalize($answer,Normalizer::FORM_D);
            if (false===$plain) { return ''; }
        } else {
            $plain=strtr($answer,array('ά'=>'α','έ'=>'ε','ή'=>'η','ί'=>'ι','ό'=>'ο','ύ'=>'υ','ώ'=>'ω','ϊ'=>'ι','ϋ'=>'υ','ΐ'=>'ι','ΰ'=>'υ',
                'Ά'=>'Α','Έ'=>'Ε','Ή'=>'Η','Ί'=>'Ι','Ό'=>'Ο','Ύ'=>'Υ','Ώ'=>'Ω','Ϊ'=>'Ι','Ϋ'=>'Υ'));
            if (function_exists('remove_accents')) { $plain=remove_accents($plain); }
        }
        $plain=preg_replace('/[\p{M}]+/u','',$plain);
        $plain=preg_replace("/[\s\p{Z}'’‐‑-]+/u",'',$plain);
        if (function_exists('mb_strtoupper')) { $word=mb_strtoupper($plain,'UTF-8'); }
        else {
            $word=strtoupper(strtr($plain,array_combine(self::letters('αβγδεζηθικλμνξοπρστυφχψως'),self::letters('ΑΒΓΔΕΖΗΘΙΚΛΜΝΞΟΠΡΣΤΥΦΧΨΩΣ'))));
        }
        $length=count(self::letters($word));
        return $length>=2 && $length<=self::SIZE && preg_match('/\A(?:[Α-ΡΣ-Ω]+|[A-Z]+)\z/uD',$word) ? $word:'';
    }
    public static function eligible( array $rows ): array {
        $bank=array(); $seen=array();
        foreach ($rows as $row) {
            $id=(int)$row->queryid;
            if ($id<=0 || isset($bank[$id])) { continue; }
            $word=self::normalise(html_entity_decode((string)$row->answertext,ENT_QUOTES|ENT_HTML5,'UTF-8'));
            $clue=self::plain((string)$row->questiontext);
            if (''===$word || isset($seen[$word]) || ''===$clue || count(self::letters($clue))>1000) { continue; }
            $seen[$word]=true;
            $bank[$id]=array('word'=>$word,'clue'=>$clue,'version'=>hash('sha256',$id."\0".$clue."\0".$word));
        }
        return $bank;
    }
    public static function create( array $pool, array $counts, int $target=4 ): array {
        $ids=array_keys($pool);
        shuffle($ids);
        usort($ids,static fn($a,$b)=>($counts[$a]??0)<=>($counts[$b]??0));
        $words=array();
        foreach ($ids as $id) { $words[$id]=$pool[$id]['word']; }
        $grid=MmoGame_Crossword_Grid::build($words,max(2,min(8,$target)));
        foreach ($grid as &$entry) { $entry+=$pool[$entry['id']]; }
        unset($entry);
        return $grid;
    }
}
