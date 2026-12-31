<?php
/** Persistence adapter for the Moodle PWN engine. No client-supplied scores. */
defined( 'ABSPATH' ) || exit;
require_once dirname(__DIR__,3) . '/classes/local/wordgame/class-mmogame-wordgame-store.php';

class MmoGame_Pwn_Store extends MmoGame_Wordgame_Store {
    public function transactional(int $id, callable $work): array {
        return $this->locked($id,function() use ($work): array {
            if ($this->db->query('START TRANSACTION') === false) { throw new RuntimeException('PWN transaction failed'); }
            try {
                $value = $work();
                if ($this->db->query('COMMIT') === false) { throw new RuntimeException('PWN commit failed'); }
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
            [$this->table('_pwn_rounds'),$this->table('_pwn_members'),$game->id,$game->numgame,$game->mode,$user]);
    }

    public function members(stdClass $round): array {
        $rows = $this->rows('SELECT * FROM %i WHERE roundid=%d AND mmogameid=%d AND numgame=%d ORDER BY seat',
            [$this->table('_pwn_members'),$round->id,$round->mmogameid,$round->numgame]);
        $result = [];
        foreach ($rows as $row) { $result[(int)$row->seat] = $row; }
        return $result;
    }

    public function layout(stdClass $round): array {
        $state = json_decode($round->layout,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($state) || !isset($state['mode'],$state['seats'],$state['wells'],$state['options'],$state['end'])) {
            throw new RuntimeException('Invalid PWN stored state');
        }
        return $state;
    }

    public function prior_key(stdClass $game, int $user, string $key): bool {
        return $this->row(
            'SELECT m.id FROM %i m JOIN %i r ON r.id=m.roundid AND r.mmogameid=m.mmogameid AND r.numgame=m.numgame
             WHERE m.mmogameid=%d AND m.numgame=%d AND m.auserid=%d AND m.attemptkey=%s AND (r.finished>0 OR r.retired=1)',
            [$this->table('_pwn_members'),$this->table('_pwn_rounds'),$game->id,$game->numgame,$user,$key]) !== null;
    }

    private function opponent(stdClass $game, int $device, array $options): ?stdClass {
        $rows = $this->rows(
            'SELECT a.* FROM %i a WHERE a.mmogameid=%d AND a.numgame=%d AND a.kind=%s
               AND a.device<>%d AND a.retired=0 AND a.finished>0 AND a.duelid IS NULL
               AND NOT EXISTS (SELECT 1 FROM %i b WHERE b.duelid=a.id)
             ORDER BY a.finished,a.id LIMIT 40',
            [$this->table('_pwn_rounds'),$game->id,$game->numgame,'aduel',$device,$this->table('_pwn_rounds')]);
        foreach ($rows as $round) {
            if ($this->layout($round)['options'] === $options) { return $round; }
        }
        return null;
    }

    public function create(stdClass $game, array $actors, array $seats, array $options, int $roundno): stdClass {
        $leader = $seats[0];
        $device = (int)$actors[$leader]->instanceid;
        $seed = $options['sequence'] ? 1 : random_int(1,900000000);
        $duelid = null;
        if ($game->mode === 'classchallenge' && !$options['sequence']) {
            $seed = (int)hexdec(substr(hash('sha256',$game->id.'/'.$game->numgame),0,7))+1;
        } elseif ($game->mode === 'aduel') {
            $opponent = $this->opponent($game,$device,$options);
            if ($opponent) {
                $seed = (int)$this->layout($opponent)['seed'];
                $duelid = (int)$opponent->id;
            }
        }
        $state = MmoGame_Pwn_Engine::start($game->mode,$options,$seats,$seed,$roundno);
        $data = ['mmogameid'=>(int)$game->id,'numgame'=>(int)$game->numgame,'kind'=>$game->mode,
            'device'=>$device,'leader'=>$leader,'roundno'=>$roundno,'layout'=>json_encode($state,JSON_THROW_ON_ERROR),
            'duelid'=>$duelid,'created'=>time(),'finished'=>0,'retired'=>0];
        $data['id'] = $this->insert('_pwn_rounds',$data);
        foreach ($seats as $seat) {
            $user = (int)$actors[$seat]->id;
            $this->insert('_pwn_members',[
                'mmogameid'=>(int)$game->id,'numgame'=>(int)$game->numgame,'roundid'=>$data['id'],
                'auserid'=>$user,'seat'=>$seat,'attemptkey'=>bin2hex(random_bytes(32)),'revision'=>0,
                'points'=>0,'steps'=>0,'lost'=>0,
            ]);
            $this->sync_grade($game,$user);
        }
        return (object)$data;
    }

    public function save_round(stdClass $round, array $state): void {
        $round->layout = json_encode($state,JSON_THROW_ON_ERROR);
        if ($state['end'] !== '' && !(int)$round->finished) { $round->finished = time(); }
        $this->update('_pwn_rounds',(int)$round->id,['layout'=>$round->layout,'finished'=>$round->finished]);
    }

    public function save_member(stdClass $member): void {
        $this->update('_pwn_members',(int)$member->id,[
            'revision'=>$member->revision,'points'=>$member->points,'steps'=>$member->steps,'lost'=>$member->lost,
        ]);
    }

    public function sync_grade(stdClass $game, int $user, int $avatarid=0): void {
        $row = $this->row('SELECT COALESCE(SUM(points),0) AS total FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d',
            [$this->table('_pwn_members'),$game->id,$game->numgame,$user]);
        $total = (int)$row->total;
        $sql = $this->db->prepare(
            'INSERT INTO %i (mmogameid,numgame,auserid,timemodified,avatarid,nickname,grade,countmastered) VALUES (%d,%d,%d,%d,%d,%s,%d,0)
             ON DUPLICATE KEY UPDATE grade=%d,countmastered=0,timemodified=%d,avatarid=IF(%d>0,%d,avatarid)',
            $this->table('_aa_grades'),$game->id,$game->numgame,$user,time(),$avatarid,'Player '.$user,$total,
            $total,time(),$avatarid,$avatarid);
        if ($this->db->query($sql) === false) { throw new RuntimeException('PWN grade update failed'); }
    }

    public function score(stdClass $game, int $user): array {
        $grade = $this->row('SELECT grade FROM %i WHERE mmogameid=%d AND numgame=%d AND auserid=%d',
            [$this->table('_aa_grades'),$game->id,$game->numgame,$user]);
        if (!$grade) { return [0,0]; }
        $rank = $this->row('SELECT COUNT(*) AS higher FROM %i WHERE mmogameid=%d AND numgame=%d AND grade>%d',
            [$this->table('_aa_grades'),$game->id,$game->numgame,(int)$grade->grade]);
        return [(int)$grade->grade,1+(int)$rank->higher];
    }

    public function best(stdClass $game, int $user, int $goal): int {
        $row = $this->row(
            'SELECT MIN(m.steps) AS best FROM %i m JOIN %i r ON r.id=m.roundid AND r.mmogameid=m.mmogameid AND r.numgame=m.numgame
              WHERE m.mmogameid=%d AND m.numgame=%d AND m.auserid=%d AND r.kind=%s AND r.finished>0 AND m.lost=0 AND m.points>=%d',
            [$this->table('_pwn_members'),$this->table('_pwn_rounds'),$game->id,$game->numgame,$user,'sprint',$goal]);
        return (int)$row->best;
    }

    public function duel(stdClass $game, int $user): array {
        $current = $this->current($game,$user);
        $status = 'duelnew';
        if ($current && !(int)$current->retired) {
            $status = (int)$current->finished ? 'duelwait' : ($current->duelid ? 'duelplay' : 'duelnew');
            $other = $this->row('SELECT id,finished,retired FROM %i WHERE mmogameid=%d AND numgame=%d AND kind=%s AND (duelid=%d OR id=%d)',
                [$this->table('_pwn_rounds'),$game->id,$game->numgame,'aduel',$current->id,(int)$current->duelid]);
            if ($other && ((int)$other->retired || ((int)$current->finished && (int)$other->finished))) { $status = ''; }
        }
        $last = $this->row(
            'SELECT a.roundno,m.points,m.lost,n.points AS rival,n.lost AS rivallost
               FROM %i m JOIN %i a ON a.id=m.roundid AND a.mmogameid=m.mmogameid AND a.numgame=m.numgame
               JOIN %i b ON b.mmogameid=a.mmogameid AND b.numgame=a.numgame AND (b.duelid=a.id OR a.duelid=b.id)
               JOIN %i n ON n.roundid=b.id AND n.mmogameid=b.mmogameid AND n.numgame=b.numgame
              WHERE m.mmogameid=%d AND m.numgame=%d AND m.auserid=%d AND a.kind=%s AND b.kind=%s
                AND a.retired=0 AND b.retired=0 AND a.finished>0 AND b.finished>0
              ORDER BY GREATEST(a.finished,b.finished) DESC,a.id DESC LIMIT 1',
            [$this->table('_pwn_members'),$this->table('_pwn_rounds'),$this->table('_pwn_rounds'),$this->table('_pwn_members'),
                $game->id,$game->numgame,$user,'aduel','aduel']);
        if (!$last) { return ['status'=>$status]; }
        $mine = (int)$last->points;
        $rival = (int)$last->rival;
        $a = [$mine,-(int)$last->lost];
        $b = [$rival,-(int)$last->rivallost];
        return ['status'=>$status,'mine'=>$mine,'rival'=>$rival,'number'=>(int)$last->roundno,
            'outcome'=>$a===$b?'draw':($a>$b?'won':'lost')];
    }

    public function erase(int $id, ?int $user): void {
        $result = $this->transactional($id,function() use ($id,$user): array {
            $this->erase_event_rows($id,$user,'pwn');
            if ($user === null) {
                foreach (['_pwn_members','_pwn_rounds'] as $table) {
                    if ($this->db->delete($this->table($table),['mmogameid'=>$id]) === false) { throw new RuntimeException('PWN erase failed'); }
                }
            } else {
                // Shared rounds become inactive; other seats retain their own score records.
                $sql = $this->db->prepare('UPDATE %i r JOIN %i m ON m.roundid=r.id SET r.retired=1 WHERE r.mmogameid=%d AND m.auserid=%d',
                    $this->table('_pwn_rounds'),$this->table('_pwn_members'),$id,$user);
                if ($this->db->query($sql) === false ||
                    $this->db->delete($this->table('_pwn_members'),['mmogameid'=>$id,'auserid'=>$user]) === false) {
                    throw new RuntimeException('PWN erase failed');
                }
                // Remove private board content/device link after erasing any member of a shared round.
                $sql = $this->db->prepare("UPDATE %i SET layout='{}',device=0 WHERE mmogameid=%d AND retired=1",
                    $this->table('_pwn_rounds'),$id);
                if ($this->db->query($sql) === false) { throw new RuntimeException('PWN erase failed'); }
                // Keep only anonymous retired anchors while their paired ADuel round exists.
                $sql = $this->db->prepare('DELETE r FROM %i r LEFT JOIN %i m ON m.roundid=r.id LEFT JOIN %i b ON b.duelid=r.id
                    WHERE r.mmogameid=%d AND m.id IS NULL AND b.id IS NULL AND r.duelid IS NULL',
                    $this->table('_pwn_rounds'),$this->table('_pwn_members'),$this->table('_pwn_rounds'),$id);
                if ($this->db->query($sql) === false) { throw new RuntimeException('PWN erase failed'); }
            }
            return [];
        });
        if (isset($result['errorcode'])) { throw new RuntimeException('PWN busy; retry deletion'); }
    }
}
