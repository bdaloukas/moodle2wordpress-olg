<?php
/** WordPress question-bank boundary for Moodle's pure collaboration engine. */
namespace OLG\Collaboration;
defined('ABSPATH') || exit;
final class mmogame_collaborative_bank extends \MmoGame_Wordgame_Store {
    /** Read actual WordPress bank rows; no client-supplied keys or text. */
    public static function snapshots(\stdClass $game,array $used=[]): \Generator {
        $store=new self();
        $categories=\MmoGame_Wordgame_Bank::categories((int)$game->qbankparams,
            $store->rows('SELECT id,parent FROM %i',[$store->table('_qb_questioncategories')]),true);
        $seen=array_fill_keys($used,true);
        // Bound the development candidate's scan; distinct IDs and complete answer sets.
        $candidates=[];
        foreach(array_chunk($categories,100) as $chunk) {
            $in=implode(',',array_fill(0,count($chunk),'%d'));
            foreach($store->rows("SELECT id,questiontext FROM %i WHERE qtype='multichoice' AND questioncategoryid IN ($in) ORDER BY id LIMIT 3000",
                array_merge([$store->table('_qb_questions')],$chunk)) as $row) {
                if(!isset($seen[(int)$row->id])) {$candidates[(int)$row->id]=$row;}
                if(count($candidates)>=3000)break 2;
            }
        }
        shuffle($candidates);
        foreach($candidates as $q) {
            $id=(int)$q->id;
            $answers=$store->rows('SELECT id,answertext AS answer,fraction,feedback FROM %i WHERE questionid=%d ORDER BY id LIMIT 10',
                [$store->table('_qb_questions_answers'),$id]);
            try {
                $snapshot=mmogame_collaborative_question::snapshot($id,$id,(string)$q->questiontext,$answers);
                $snapshot['feedback']=[];
                foreach($answers as $a) {
                    if((int)$a->id===$snapshot['correctid'] || trim((string)$a->feedback)==='')continue;
                    try {$snapshot['feedback'][(int)$a->id]=mmogame_collaborative_question::plain((string)$a->feedback);}
                    catch(\InvalidArgumentException $e) { /* Unsupported feedback is omitted, not converted to markup. */ }
                }
                yield $snapshot;
            } catch(\InvalidArgumentException $e) {continue;}
        }
    }
    public static function freeze(\stdClass $game,int $maximum): array {
        $bank=[];$bytes=0;
        foreach(self::snapshots($game) as $q) {
            $size=strlen(json_encode($q,JSON_THROW_ON_ERROR));
            if($bytes+$size>1000000)continue;
            $bank[]=$q;$bytes+=$size;
            if(count($bank)>=$maximum)break;
        }
        return $bank;
    }
}
