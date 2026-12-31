<?php
/** Persistence adapter for the Moodle WordSearch engine. No client-supplied scores. */
defined( 'ABSPATH' ) || exit;
require_once dirname(__DIR__,3) . '/classes/local/wordgame/class-mmogame-wordgame-store.php';

class MmoGame_WordSearch_Store extends MmoGame_Wordgame_Store {
    public function transactional(int $id, callable $work): array {
        return $this->locked($id,function() use ($work): array {
            if ($this->db->query('START TRANSACTION') === false) { throw new RuntimeException('WordSearch transaction failed'); }
            try {
                $value = $work();
                if ($this->db->query('COMMIT') === false) { throw new RuntimeException('WordSearch commit failed'); }
                return $value;
            } catch (Throwable $e) {
                $this->db->query('ROLLBACK');
                throw $e;
            }
        });
    }

    public function avatars(): array {
        $rows = $this->rows('SELECT id,directory,filename FROM %i ORDER BY id LIMIT 40',[$this->table('_aa_avatars')]);
        $result = [];
        foreach ($rows as $row) {
            $path = $row->directory . '/' . $row->filename;
            if (preg_match('~^[a-zA-Z0-9_-]+/[a-zA-Z0-9_.-]+\.(svg|png)$~D',$path)) {
                $result[] = ['id'=>(int)$row->id,'path'=>$path];
            }
            if (count($result) >= 8) { break; }
        }
        return $result;
    }

    public function current(stdClass $game, int $user): ?stdClass {
        return $this->row(
            'SELECT r.* FROM %i r JOIN %i m ON m.roundid=r.id AND m.mmogameid=r.mmogameid AND m.numgame=r.numgame
              WHERE r.mmogameid=%d AND r.numgame=%d AND r.kind=%s AND m.auserid=%d ORDER BY m.id DESC LIMIT 1',
            [$this->table('_wordsearch_rounds'),$this->table('_wordsearch_members'),$game->id,$game->numgame,$game->mode,$user]);
    }

    public function members(stdClass $round): array {
        $rows = $this->rows('SELECT * FROM %i WHERE roundid=%d AND mmogameid=%d AND numgame=%d ORDER BY seat',
            [$this->table('_wordsearch_members'),$round->id,$round->mmogameid,$round->numgame]);
        $result = [];
        foreach ($rows as $row) { $result[(int)$row->seat] = $row; }
        return $result;
    }

    public function layout(stdClass $round): array {
        $state = json_decode($round->layout,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($state) || !isset($state['mode'],$state['seats'],$state['layouts'],$state['options'],$state['complete'])) {
            throw new RuntimeException('Invalid WordSearch stored state');
        }
        return $state;
    }

    public function prior_key(stdClass $game, int $user, string $key): bool {
        return $this->row(
            'SELECT m.id FROM %i m JOIN %i r ON r.id=m.roundid AND r.mmogameid=m.mmogameid AND r.numgame=m.numgame
             WHERE m.mmogameid=%d AND m.numgame=%d AND m.auserid=%d AND m.attemptkey=%s AND (r.finished>0 OR r.retired=1)',
            [$this->table('_wordsearch_members'),$this->table('_wordsearch_rounds'),$game->id,$game->numgame,$user,$key]) !== null;
    }

    private function opponent(stdClass $game, int $device, array $options, array $pool): ?stdClass {
        $rows = $this->rows(
            'SELECT a.* FROM %i a WHERE a.mmogameid=%d AND a.numgame=%d AND a.kind=%s
               AND a.device<>%d AND a.retired=0 AND a.finished>0 AND a.duelid IS NULL
               AND NOT EXISTS (SELECT 1 FROM %i b WHERE b.duelid=a.id)
             ORDER BY a.finished,a.id LIMIT 40',
            [$this->table('_wordsearch_rounds'),$game->id,$game->numgame,'aduel',$device,$this->table('_wordsearch_rounds')]);
        foreach ($rows as $round) {
            if ($this->layout($round)['options'] === $options && MmoGame_WordSearch_Puzzle::valid($this->layout($round)['layouts'][0],$pool)) { return $round; }
        }
        return null;
    }

    public function pool(stdClass $game): array {
        $categories=$this->rows('SELECT id,parent FROM %i',[$this->table('_qb_questioncategories')]);
        $ids=MmoGame_WordSearch_Bank::categories((int)$game->qbankparams,$categories,!empty($game->subcategories));
        $rows=[];
        foreach (array_chunk($ids,100) as $chunk) {
            $in=implode(',',array_fill(0,count($chunk),'%d'));
            $rows=array_merge($rows,$this->rows(
                "SELECT q.id AS queryid,q.questiontext,q.qtype,q.questioncategoryid,a.answertext,a.fraction FROM %i q JOIN %i a ON a.questionid=q.id
                WHERE q.qtype IN ('multichoice','shortanswer') AND q.questioncategoryid IN ($in) ORDER BY q.id,a.id",
                array_merge([$this->table('_qb_questions'),$this->table('_qb_questions_answers')],$chunk)));
        }
        return MmoGame_WordSearch_Bank::pool($rows);
    }

    public function create(stdClass $game, array $actors, array $seats, array $options, int $roundno, array $pool): stdClass {
        $leader = $seats[0];
        $device = (int)$actors[$leader]->instanceid;
        $duelid = null;
        $ids=array_keys($pool);
        shuffle($ids);
        $history=[];
        $selectionSeat=$seats[($roundno-1)%count($seats)];
        foreach ($this->rows('SELECT queryid,countused,counterror FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d AND numteam=0',
            [$this->table('_aa_stats'),$game->id,$game->numgame,$actors[$selectionSeat]->id]) as $stat) {
            $history[(int)$stat->queryid]=[(int)$stat->countused,-(int)$stat->counterror];
        }
        usort($ids,static fn($a,$b)=>($history[$a]??[0,0])<=>($history[$b]??[0,0]));
        $selected=[];
        foreach (array_slice($ids,0,$options['words']) as $id) { $selected[$id]=$pool[$id]; }
        $layout=MmoGame_WordSearch_Puzzle::build($selected,$options['directions']);
        if ($game->mode==='aduel') {
            $opponent=$this->opponent($game,$device,$options,$pool);
            if ($opponent) {
                $layout=$this->layout($opponent)['layouts'][0];
                foreach ($layout['targets'] as &$target) {
                    if (isset($target['placed'])) { [$target['start'],$target['end']]=$target['placed']; }
                    $target['resolved']='';$target['time']=0;unset($target['by'],$target['placed']);
                }
                unset($target);
                $duelid=(int)$opponent->id;
            }
        }
        $teams=MmoGame_WordSearch_Round_Rules::teams($game->mode,count($seats));
        $state=['mode'=>$game->mode,'seats'=>$seats,'options'=>$options,
            'layouts'=>array_fill(0,count($teams),$layout),'finish'=>array_fill(0,count($teams),0),'complete'=>false];
        $data = ['mmogameid'=>(int)$game->id,'numgame'=>(int)$game->numgame,'kind'=>$game->mode,
            'device'=>$device,'leader'=>$leader,'roundno'=>$roundno,'layout'=>json_encode($state,JSON_THROW_ON_ERROR),
            'duelid'=>$duelid,'created'=>time(),'finished'=>0,'retired'=>0];
        $data['id'] = $this->insert('_wordsearch_rounds',$data);
        foreach ($seats as $seat) {
            $user = (int)$actors[$seat]->id;
            $this->insert('_wordsearch_members',[
                'mmogameid'=>(int)$game->id,'numgame'=>(int)$game->numgame,'roundid'=>$data['id'],
                'auserid'=>$user,'seat'=>$seat,'attemptkey'=>bin2hex(random_bytes(32)),'revision'=>0,
                'points'=>0,'mistakes'=>0,'bonus'=>0,
            ]);
            $this->sync_grade($game,$user);
        }
        return (object)$data;
    }

    public function save_round(stdClass $round, array $state): void {
        $round->layout = json_encode($state,JSON_THROW_ON_ERROR);
        if ($state['complete'] && !(int)$round->finished) { $round->finished = time(); }
        $this->update('_wordsearch_rounds',(int)$round->id,['layout'=>$round->layout,'finished'=>$round->finished]);
    }

    public function save_member(stdClass $member): void {
        $this->update('_wordsearch_members',(int)$member->id,[
            'revision'=>$member->revision,'points'=>$member->points,'mistakes'=>$member->mistakes,'bonus'=>$member->bonus,
        ]);
    }

    public function record_answer(stdClass $game,int $user,int $question,bool $correct): void {
        $yes=(int)$correct;
        $no=1-$yes;
        $now=time();
        $row=$this->row('SELECT * FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d AND queryid=%d AND numteam=0',
            [$this->table('_aa_stats'),$game->id,$game->numgame,$user,$question]);
        if ($row) {
            $used=(int)$row->countused+1;
            $count=(int)$row->countcorrect+$yes;
            $this->update('_aa_stats',(int)$row->id,['countused'=>$used,'countcorrect'=>$count,
                'counterror'=>(int)$row->counterror+$no,'timeerror'=>$correct?$row->timeerror:$now,
                'serialcorrects'=>$correct?(int)$row->serialcorrects+1:0,'percent'=>$count/$used]);
        } else {
            $this->insert('_aa_stats',['mmogameid'=>(int)$game->id,'numgame'=>(int)$game->numgame,'auserid'=>$user,
                'queryid'=>$question,'numteam'=>0,'countused'=>1,'countcorrect'=>$yes,'counterror'=>$no,
                'timeerror'=>$correct?null:$now,'serialcorrects'=>$yes,'percent'=>$yes,'nextattempt'=>0,'isvalid'=>1,'randkey'=>random_int(1,1000000000)]);
        }
    }

    public function sync_grade(stdClass $game, int $user, int $avatarid=0): void {
        $row = $this->row('SELECT COALESCE(SUM(points+bonus),0) AS total FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d',
            [$this->table('_wordsearch_members'),$game->id,$game->numgame,$user]);
        $total = (int)$row->total;
        $mastered=(int)$this->row('SELECT COUNT(*) AS n FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d AND numteam=0 AND serialcorrects>0',
            [$this->table('_aa_stats'),$game->id,$game->numgame,$user])->n;
        $sql = $this->db->prepare(
            'INSERT INTO %i (mmogameid,numgame,auserid,timemodified,avatarid,nickname,grade,countmastered) VALUES (%d,%d,%d,%d,%d,%s,%d,%d)
             ON DUPLICATE KEY UPDATE grade=%d,countmastered=%d,timemodified=%d,avatarid=IF(%d>0,%d,avatarid)',
            $this->table('_aa_grades'),$game->id,$game->numgame,$user,time(),$avatarid,'Player '.$user,$total,$mastered,
            $total,$mastered,time(),$avatarid,$avatarid);
        if ($this->db->query($sql) === false) { throw new RuntimeException('WordSearch grade update failed'); }
    }

    public function score(stdClass $game, int $user): array {
        $grade = $this->row('SELECT grade FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d',
            [$this->table('_aa_grades'),$game->id,$game->numgame,$user]);
        if (!$grade) { return [0,0]; }
        $rank = $this->row('SELECT COUNT(*) AS higher FROM %i WHERE mmogameid=%d AND numgame=%d AND grade>%d',
            [$this->table('_aa_grades'),$game->id,$game->numgame,(int)$grade->grade]);
        return [(int)$grade->grade,1+(int)$rank->higher];
    }

    public function retire(stdClass $round): void {
        $this->update('_wordsearch_rounds',(int)$round->id,['retired'=>1]);
    }

    /** Settle only a challenger's first completion; preserve existing bonuses on replays. */
    public function settle(stdClass $game,stdClass $round,array $state,array $members): void {
        if (!$round->duelid || !$state['complete'] || !$round->finished) { return; }
        $first=$this->row('SELECT * FROM %i WHERE id=%d AND mmogameid=%d AND numgame=%d AND kind=%s AND finished>0 AND retired=0',
            [$this->table('_wordsearch_rounds'),$round->duelid,$game->id,$game->numgame,'aduel']);
        if (!$first) { return; }
        $source=$this->layout($first)['layouts'][0];
        $challenger=$state['layouts'][0];
        if ($source['cells']!==$challenger['cells'] || $source['size']!==$challenger['size'] || $source['directions']!==$challenger['directions'] || array_column($source['targets'],'id')!==array_column($challenger['targets'],'id') ||
            array_column($source['targets'],'version')!==array_column($challenger['targets'],'version')) { throw new RuntimeException('Mismatched duel'); }
        $a=$this->members($first)[0];$b=$members[0];
        if ((int)$a->auserid===(int)$b->auserid || (int)$a->bonus || (int)$b->bonus) { throw new RuntimeException('Already settled duel'); }
        foreach ($source['targets'] as $i=>$target) {
            $x=$target['resolved']==='found';$y=$challenger['targets'][$i]['resolved']==='found';
            $a->bonus+=(int)($x && !$y);$b->bonus+=(int)($y && !$x);
        }
        foreach ([$a,$b] as $m) { $this->save_member($m);$this->sync_grade($game,(int)$m->auserid); }
    }

    public function duel(stdClass $game, int $user): array {
        $current=$this->current($game,$user);
        $status='duelnew';
        if ($current && !(int)$current->retired) {
            $status=(int)$current->finished ? 'duelwait' : ($current->duelid?'duelplay':'duelnew');
            $other=$this->row('SELECT finished,retired FROM %i WHERE mmogameid=%d AND numgame=%d AND kind=%s AND (duelid=%d OR id=%d)',
                [$this->table('_wordsearch_rounds'),$game->id,$game->numgame,'aduel',$current->id,(int)$current->duelid]);
            if ($other && ((int)$other->retired || ((int)$current->finished && (int)$other->finished))) { $status=''; }
        }
        $last=$this->row(
            'SELECT a.id AS mineid,b.id AS rivalid FROM %i m JOIN %i a ON a.id=m.roundid AND a.mmogameid=m.mmogameid AND a.numgame=m.numgame
             JOIN %i b ON b.mmogameid=a.mmogameid AND b.numgame=a.numgame AND (b.duelid=a.id OR a.duelid=b.id)
             WHERE m.mmogameid=%d AND m.numgame=%d AND m.auserid=%d AND a.kind=%s AND b.kind=%s
               AND a.retired=0 AND b.retired=0 AND a.finished>0 AND b.finished>0
             ORDER BY GREATEST(a.finished,b.finished) DESC,a.id DESC LIMIT 1',
            [$this->table('_wordsearch_members'),$this->table('_wordsearch_rounds'),$this->table('_wordsearch_rounds'),
                $game->id,$game->numgame,$user,'aduel','aduel']);
        if (!$last) { return ['status'=>$status]; }
        $mine=$this->row('SELECT * FROM %i WHERE id=%d',[$this->table('_wordsearch_rounds'),$last->mineid]);
        $rival=$this->row('SELECT * FROM %i WHERE id=%d',[$this->table('_wordsearch_rounds'),$last->rivalid]);
        $a=$this->members($mine)[0];$b=$this->members($rival)[0];
        return ['status'=>$status,'number'=>(int)$mine->roundno,'score'=>(int)$a->points+(int)$a->bonus,
            'rival'=>(int)$b->points+(int)$b->bonus,'bonus'=>(int)$a->bonus];
    }

    public function erase(int $id, ?int $user): void {
        $result = $this->transactional($id,function() use ($id,$user): array {
            $this->erase_event_rows($id,$user,'wordsearch');
            if ($user === null) {
                foreach (['_wordsearch_members','_wordsearch_rounds'] as $table) {
                    if ($this->db->delete($this->table($table),['mmogameid'=>$id]) === false) { throw new RuntimeException('WordSearch erase failed'); }
                }
            } else {
                // Shared rounds become inactive; other seats retain their own score records.
                $sql = $this->db->prepare('UPDATE %i r JOIN %i m ON m.roundid=r.id SET r.retired=1 WHERE r.mmogameid=%d AND m.auserid=%d',
                    $this->table('_wordsearch_rounds'),$this->table('_wordsearch_members'),$id,$user);
                if ($this->db->query($sql) === false ||
                    $this->db->delete($this->table('_wordsearch_members'),['mmogameid'=>$id,'auserid'=>$user]) === false) {
                    throw new RuntimeException('WordSearch erase failed');
                }
                // Remove private board content/device link after erasing any member of a shared round.
                $sql = $this->db->prepare("UPDATE %i SET layout='{}',device=0 WHERE mmogameid=%d AND retired=1",
                    $this->table('_wordsearch_rounds'),$id);
                if ($this->db->query($sql) === false) { throw new RuntimeException('WordSearch erase failed'); }
                // Keep only anonymous retired anchors while their paired ADuel round exists.
                $sql = $this->db->prepare('DELETE r FROM %i r LEFT JOIN %i m ON m.roundid=r.id LEFT JOIN %i b ON b.duelid=r.id
                    WHERE r.mmogameid=%d AND m.id IS NULL AND b.id IS NULL AND r.duelid IS NULL',
                    $this->table('_wordsearch_rounds'),$this->table('_wordsearch_members'),$this->table('_wordsearch_rounds'),$id);
                if ($this->db->query($sql) === false) { throw new RuntimeException('WordSearch erase failed'); }
            }
            return [];
        });
        if (isset($result['errorcode'])) { throw new RuntimeException('WordSearch busy; retry deletion'); }
    }
}
