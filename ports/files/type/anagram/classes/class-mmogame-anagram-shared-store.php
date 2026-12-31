<?php
/** Shared-word persistence, isolated from the existing three Anagram modes. */
defined('ABSPATH') || exit;
require_once dirname(__DIR__,3).'/classes/local/wordgame/class-mmogame-wordgame-store.php';

class MmoGame_Anagram_Shared_Store extends MmoGame_Wordgame_Store {
    private const ROUNDS='_anagram_shared_words';
    private const MEMBERS='_anagram_shared_seats';
    public function transactional(int $id,callable $work): array {
        return $this->locked($id,function() use ($work): array {
            if ($this->db->query('START TRANSACTION')===false) { throw new RuntimeException('Anagram transaction failed'); }
            try {
                $out=$work();
                if ($this->db->query('COMMIT')===false) { throw new RuntimeException('Anagram commit failed'); }
                return $out;
            } catch (Throwable $e) { $this->db->query('ROLLBACK');throw $e; }
        });
    }
    public function pool(stdClass $game): array {
        $categories=$this->rows('SELECT id,parent FROM %i',[$this->table('_qb_questioncategories')]);
        $ids=MmoGame_Wordgame_Bank::categories((int)$game->qbankparams,$categories,!empty($game->subcategories));
        $pool=[];
        foreach (array_chunk($ids,100) as $chunk) {
            $in=implode(',',array_fill(0,count($chunk),'%d'));
            $rows=$this->rows("SELECT q.id AS queryid,q.questiontext,q.generalfeedback,a.answertext FROM %i q JOIN %i a ON a.questionid=q.id
                WHERE q.qtype=%s AND a.fraction=1 AND q.questioncategoryid IN ($in) ORDER BY q.id,a.id",
                array_merge([$this->table('_qb_questions'),$this->table('_qb_questions_answers'),'shortanswer'],$chunk));
            foreach ($rows as $r) {
                $id=(int)$r->queryid;
                $raw=(string)$r->questiontext;
                if (!preg_match('//u',$raw) || preg_match('~<\s*(?:img|audio|video|iframe|object|svg)\b|@@PLUGINFILE@@~i',$raw)) { continue; }
                $clue=MmoGame_Wordgame_Bank::plain(preg_replace('~<(script|style)\b[^>]*>.*?</\1>~isu',' ',$raw));
                if (!$clue || !preg_match('/^.{1,2000}$/usD',$clue)) { continue; }
                $answer=(string)$r->answertext;
                if (!preg_match('//u',$answer) || strlen($answer)>1600) { continue; }
                $letters=MmoGame_Anagram_Shared_Puzzle::letters($answer);
                if (!$letters) { continue; }
                $normalized=implode('',$letters);
                if (!isset($pool[$id])) {
                    $hint=!preg_match('//u',(string)$r->generalfeedback)?'':MmoGame_Wordgame_Bank::plain(preg_replace('~<(script|style)\b[^>]*>.*?</\1>~isu',' ',(string)$r->generalfeedback));
                    $pool[$id]=(object)['queryid'=>$id,'clue'=>$clue,'hint'=>$hint,'letters'=>$letters,'answers'=>[$normalized]];
                } elseif (MmoGame_Anagram_Rules::signature($pool[$id]->letters)===MmoGame_Anagram_Rules::signature($letters) &&
                    !MmoGame_Anagram_Shared_Puzzle::matches($pool[$id]->answers,false,$normalized)) {
                    $pool[$id]->answers[]=$normalized;
                }
            }
        }
        foreach ($pool as $id=>$p) {
            // Stable version independent of the random shuffle.
            $p->version=hash('sha256',json_encode([$p->clue,$p->hint,$p->answers,$p->letters],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
            // Avoid any accepted solution, even if several answers are valid.
            $p->letters=MmoGame_Anagram_Rules::shuffle($p->letters,$p->answers);
            if (!$p->letters) { unset($pool[$id]); }
        }
        return $pool;
    }
    public function avatars(): array {
        $rows=$this->rows('SELECT id,directory,filename FROM %i ORDER BY id LIMIT 40',[$this->table('_aa_avatars')]);
        $out=[];
        foreach ($rows as $row) {
            $path=$row->directory.'/'.$row->filename;
            if (preg_match('~^[a-zA-Z0-9_-]+/[a-zA-Z0-9_.-]+\.(svg|png)$~D',$path)) { $out[]=['id'=>(int)$row->id,'path'=>$path]; }
            if (count($out)>=8) { break; }
        }
        return $out;
    }
    public function current(stdClass $game,int $device): ?stdClass {
        return $this->row('SELECT * FROM %i WHERE mmogameid=%d AND numgame=%d AND kind=%s AND device=%d ORDER BY roundno DESC,id DESC LIMIT 1',
            [$this->table(self::ROUNDS),$game->id,$game->numgame,$game->mode,$device]);
    }
    public function members(stdClass $round): array {
        $rows=$this->rows('SELECT * FROM %i WHERE roundid=%d AND mmogameid=%d AND numgame=%d ORDER BY seat',
            [$this->table(self::MEMBERS),$round->id,$round->mmogameid,$round->numgame]);
        $out=[];foreach ($rows as $r) { $out[(int)$r->seat]=$r; } return $out;
    }
    public function layout(stdClass $round): stdClass {
        $b=json_decode($round->layout,false,32,JSON_THROW_ON_ERROR);
        if (!$b instanceof stdClass || !isset($b->mode,$b->size,$b->number,$b->letters,$b->answers,$b->version,$b->revision,$b->closed) ||
            $b->mode!==$round->kind || $b->number!==(int)$round->roundno || $b->size!==(int)$round->seats) {
            throw new RuntimeException('Invalid stored Anagram board');
        }
        return $b;
    }
    public function create(stdClass $game,array $actors,array $pool,?stdClass $previous): ?stdClass {
        $size=count($actors);$device=(int)$actors[0]->instanceid;
        $pool=array_filter($pool,static fn($p)=>MmoGame_Anagram_Shared_Engine::eligible($game->mode,$size,$p));
        if (!$pool) { return null; }
        $ids=array_keys($pool);
        if (count($ids)>1 && $previous) { $ids=array_values(array_diff($ids,[(int)$previous->queryid])); }
        $history=[];
        foreach ($this->rows('SELECT queryid,COUNT(*) AS n FROM %i WHERE mmogameid=%d AND numgame=%d AND device=%d AND kind=%s AND retired=0 GROUP BY queryid',
            [$this->table(self::ROUNDS),$game->id,$game->numgame,$device,$game->mode]) as $r) {
            $history[(int)$r->queryid]=(int)$r->n;
        }
        shuffle($ids);usort($ids,static fn($a,$b)=>($history[$a]??0)<=>($history[$b]??0));
        $number=$previous?(int)$previous->roundno+1:1;
        $prior=$previous && !(int)$previous->retired?$this->layout($previous):null;
        $state=MmoGame_Anagram_Shared_Engine::create($game->mode,$size,$number,$pool[$ids[0]],$prior);
        $data=['mmogameid'=>(int)$game->id,'numgame'=>(int)$game->numgame,'kind'=>$game->mode,'device'=>$device,
            'roundno'=>$number,'seats'=>$size,'queryid'=>$state->queryid,'roundkey'=>bin2hex(random_bytes(32)),
            'layout'=>json_encode($state,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'scorea'=>0,'scoreb'=>0,'created'=>time(),'finished'=>0,'retired'=>0];
        $data['id']=$this->insert(self::ROUNDS,$data);
        foreach ($actors as $seat=>$actor) {
            $this->insert(self::MEMBERS,['mmogameid'=>(int)$game->id,'numgame'=>(int)$game->numgame,'roundid'=>$data['id'],
                'auserid'=>(int)$actor->id,'seat'=>$seat,'attemptkey'=>bin2hex(random_bytes(32)),'points'=>0,'outcome'=>'']);
        }
        return (object)$data;
    }
    public function retire(stdClass $round): void {
        $this->update(self::ROUNDS,(int)$round->id,['retired'=>1]);
        $round->retired=1;
    }
    public function save(stdClass $game,stdClass $round,stdClass $b,array $members): void {
        $round->layout=json_encode($b,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        if ($b->closed && !(int)$round->finished) {
            $round->finished=time();$round->scorea=$b->scorea;$round->scoreb=$b->scoreb;
            if ($b->mode==='splitrace') {
                foreach ($members as $seat=>$member) {
                    $result=$b->submissions[$seat];
                    $this->update(self::MEMBERS,(int)$member->id,['points'=>$result->points,'outcome'=>$result->points>0?'correct':'wrong']);
                }
                foreach ($members as $member) { $this->sync_race_grade($game,(int)$member->auserid,0); }
            }
        }
        $this->update(self::ROUNDS,(int)$round->id,['layout'=>$round->layout,'finished'=>$round->finished,'scorea'=>$round->scorea,'scoreb'=>$round->scoreb]);
    }
    public function totals(stdClass $game,int $device): array {
        $row=$this->row('SELECT COALESCE(SUM(scorea),0) AS a,COALESCE(SUM(scoreb),0) AS b FROM %i WHERE mmogameid=%d AND numgame=%d AND kind=%s AND device=%d AND finished>0',
            [$this->table(self::ROUNDS),$game->id,$game->numgame,$game->mode,$device]);
        return [(int)$row->a,(int)$row->b];
    }
    public function race_score(stdClass $game,int $user): array {
        $r=$this->row('SELECT COALESCE(SUM(points),0) AS points FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d',
            [$this->table(self::MEMBERS),$game->id,$game->numgame,$user]);
        // Latest resolved outcome per question, not simply cumulative successes.
        $mastered=$this->row("SELECT COUNT(*) AS n FROM %i m JOIN %i r ON r.id=m.roundid AND r.mmogameid=m.mmogameid AND r.numgame=m.numgame
            WHERE m.mmogameid=%d AND m.numgame=%d AND m.auserid=%d AND m.outcome='correct' AND NOT EXISTS
              (SELECT 1 FROM %i n JOIN %i s ON s.id=n.roundid AND s.mmogameid=n.mmogameid AND s.numgame=n.numgame
               WHERE n.mmogameid=m.mmogameid AND n.numgame=m.numgame AND n.auserid=m.auserid AND s.queryid=r.queryid AND n.id>m.id AND n.outcome<>'')",
            [$this->table(self::MEMBERS),$this->table(self::ROUNDS),$game->id,$game->numgame,$user,$this->table(self::MEMBERS),$this->table(self::ROUNDS)]);
        return [(int)$r->points,(int)$mastered->n];
    }
    public function sync_race_grade(stdClass $game,int $user,int $avatar): void {
        [$points,$mastered]=$this->race_score($game,$user);
        $sql=$this->db->prepare('INSERT INTO %i (mmogameid,numgame,auserid,timemodified,avatarid,nickname,grade,countmastered) VALUES (%d,%d,%d,%d,%d,%s,%d,%d)
            ON DUPLICATE KEY UPDATE grade=%d,countmastered=%d,timemodified=%d,avatarid=IF(%d>0,%d,avatarid)',
            $this->table('_aa_grades'),$game->id,$game->numgame,$user,time(),$avatar,'Player '.$user,$points,$mastered,$points,$mastered,time(),$avatar,$avatar);
        if ($this->db->query($sql)===false) { throw new RuntimeException('Anagram rank update failed'); }
    }
    public function erase(int $id,?int $user): void {
        $out=$this->transactional($id,function() use ($id,$user): array {
            $this->erase_event_rows($id,$user,'anagram_shared');
            if ($user===null) {
                foreach ([self::MEMBERS,self::ROUNDS] as $table) {
                    if ($this->db->delete($this->table($table),['mmogameid'=>$id])===false) { throw new RuntimeException('Anagram erase failed'); }
                }
            } else {
                // Shared station content is inseparable: retire affected boards
                // and remove their device/content while preserving others' race marks.
                // Keep roundno scope unique by using a negative anonymous device ID.
                $sql=$this->db->prepare("UPDATE %i r JOIN %i m ON r.id=m.roundid AND r.mmogameid=m.mmogameid
                    SET r.retired=1,r.layout='{}',r.device=-CAST(r.id AS SIGNED) WHERE r.mmogameid=%d AND m.auserid=%d",
                    $this->table(self::ROUNDS),$this->table(self::MEMBERS),$id,$user);
                if ($this->db->query($sql)===false || $this->db->delete($this->table(self::MEMBERS),['mmogameid'=>$id,'auserid'=>$user])===false) {
                    throw new RuntimeException('Anagram erase failed');
                }
            }
            return [];
        });
        if (isset($out['errorcode'])) { throw new RuntimeException('Anagram busy; retry deletion'); }
    }
}
