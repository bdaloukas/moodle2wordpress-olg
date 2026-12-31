<?php
/** Pure crossword gameplay: server-owned cells, revision-safe scoring and team ownership. */
defined( 'ABSPATH' ) || exit;
final class MmoGame_Crossword_Rules {
    public const MODES = array('alone','aduel','split','splitrace','cooperative');
    public static function group( string $mode ): bool { return in_array($mode,array('splitrace','cooperative'),true); }
    public static function count_seats( stdClass $game ): int {
        $c=json_decode((string)($game->modeparams??''),true);
        return 'cooperative'===$game->mode?2:('splitrace'===$game->mode?max(2,min(8,(int)($c['seats']??2))):1);
    }
    public static function target( stdClass $game ): int {
        $c=json_decode((string)($game->modeparams??''),true);
        return max(2,min(8,(int)($c['words']??4)));
    }
    public static function owns( array $entry, string $mode, int $seat ): bool {
        return 'cooperative'!==$mode || (int)$entry['dir']===$seat+1;
    }
    public static function fresh( array $grid, string $mode, int $seat ): array {
        $result=array();
        foreach ($grid as $e) {
            if (self::owns($e,$mode,$seat)) { $result[$e['id']]=array('status'=>'open','errors'=>0,'first'=>null); }
        }
        return $result;
    }
    public static function complete( array $results ): bool {
        foreach ($results as $r) { if ('open'===$r['status']) { return false; } }
        return true;
    }
    public static function score( array $results ): int {
        return count(array_filter($results,static fn($r)=>'correct'===$r['status']));
    }
    public static function bonus( array $mine, array $other ): int {
        if (!self::complete($mine)||!self::complete($other)) { return 0; }
        $bonus=0;
        foreach ($mine as $id=>$r) { if ('correct'===$r['status'] && 'correct'!==($other[$id]['status']??'open')) { ++$bonus; } }
        return $bonus;
    }
    public static function coords( array $e ): array {
        $keys=array();
        for ($i=0;$i<(int)$e['length'];++$i) {
            $keys[]=($e['x']+($e['dir']==1?$i:0)).':'.($e['y']+($e['dir']==2?$i:0));
        }
        return $keys;
    }
    public static function locked( array $grid, array $results ): array {
        $locked=array();
        foreach ($grid as $e) {
            if ('open'===($results[$e['id']]['status']??'open')) { continue; }
            $letters=MmoGame_Crossword_Bank::letters($e['word']);
            foreach (self::coords($e) as $i=>$key) { $locked[$key]=$letters[$i]; }
        }
        return $locked;
    }
    /** Mutate only the owned open entry. Wrong answers may be retried; reveal never scores. */
    public static function answer( array $grid, array $own, array $visible, int $id, string $action, string $answer ): array {
        if (!isset($own[$id])) { return array('errorcode'=>'invalid_word'); }
        if ('open'!==$own[$id]['status']) { return array('results'=>$own,'result'=>'already'); }
        $entry=null;
        foreach ($grid as $e) { if ((int)$e['id']===$id) { $entry=$e;break; } }
        if (!$entry) { return array('errorcode'=>'invalid_word'); }
        if ('reveal'===$action) {
            $correct=false; $status='revealed';
        } else {
            $word=MmoGame_Crossword_Bank::normalise($answer);
            $letters=MmoGame_Crossword_Bank::letters($word);
            if (count($letters)!==(int)$entry['length']) { return array('errorcode'=>'invalid_letters'); }
            $locked=self::locked($grid,$visible);
            foreach (self::coords($entry) as $i=>$key) {
                if (isset($locked[$key]) && $locked[$key]!==$letters[$i]) { return array('errorcode'=>'locked_letters'); }
            }
            $correct=hash_equals($entry['word'],$word);
            $status=$correct?'correct':'open';
        }
        $own[$id]['status']=$status;
        if (null===$own[$id]['first']) { $own[$id]['first']=$correct?1:0; }
        if (!$correct && 'submit'===$action) { ++$own[$id]['errors']; }
        return array('results'=>$own,'result'=>$correct?'correct':('reveal'===$action?'revealed':'wrong'));
    }
    public static function public_grid( array $grid, array $results, string $mode, int $seat ): array {
        return array_map(static function($e) use ($results,$mode,$seat) {
            // Strict allowlist: never send the stored solution or version.
            return array('id'=>(int)$e['id'],'x'=>(int)$e['x'],'y'=>(int)$e['y'],'dir'=>(int)$e['dir'],
                'length'=>(int)$e['length'],'number'=>(int)$e['number'],'clue'=>$e['clue'],
                'status'=>$results[$e['id']]['status']??'open','owned'=>self::owns($e,$mode,$seat));
        },$grid);
    }
    public static function ranks( array $members ): array {
        usort($members,static fn($a,$b)=>array(-(int)$a->points,(int)$a->finishorder,(int)$a->seat)<=>array(-(int)$b->points,(int)$b->finishorder,(int)$b->seat));
        $ranks=array();
        foreach ($members as $i=>$m) { $ranks[]=array('seat'=>(int)$m->seat,'points'=>(int)$m->points,'rank'=>$i+1); }
        return $ranks;
    }
}
