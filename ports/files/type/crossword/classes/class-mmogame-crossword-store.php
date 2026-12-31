<?php
/** WordPress persistence adapter for the Moodle Crossword grid. @package OctopusLearningGames */
defined( 'ABSPATH' ) || exit;
require_once dirname( __DIR__, 3 ) . '/classes/local/wordgame/class-mmogame-wordgame-store.php';

class MmoGame_Crossword_Store extends MmoGame_Wordgame_Store {
    public function transactional( int $id, callable $work ): array {
        return $this->locked($id,function() use ($work): array {
            if (false===$this->db->query('START TRANSACTION')) { throw new RuntimeException('Crossword transaction failed'); }
            try {
                $value=$work();
                if (false===$this->db->query('COMMIT')) { throw new RuntimeException('Crossword commit failed'); }
                return $value;
            } catch (Throwable $e) {
                $this->db->query('ROLLBACK'); throw $e;
            }
        });
    }
    public function pool( stdClass $game ): array {
        $categories=$this->rows('SELECT id,parent FROM %i',array($this->table('_qb_questioncategories')));
        $ids=MmoGame_Crossword_Bank::categories((int)$game->qbankparams,$categories,!empty($game->subcategories));
        $rows=array();
        foreach (array_chunk($ids,300) as $chunk) {
            $in=implode(',',array_fill(0,count($chunk),'%d'));
            $rows=array_merge($rows,$this->rows(
                "SELECT q.id AS queryid,q.questiontext,a.answertext FROM %i q JOIN %i a ON a.questionid=q.id WHERE q.qtype=%s AND a.fraction=1 AND q.questioncategoryid IN ($in) ORDER BY q.id,a.id",
                array_merge(array($this->table('_qb_questions'),$this->table('_qb_questions_answers'),'shortanswer'),$chunk)));
        }
        // Category chunks can change query order; keep the lowest answer ID within each question.
        return MmoGame_Crossword_Bank::eligible($rows);
    }
    public function grid( stdClass $round ): array {
        $grid=json_decode($round->grid,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($grid)||count($grid)<2||count($grid)>8) { throw new RuntimeException('Invalid Crossword grid'); }
        return $grid;
    }
    public function results( stdClass $member ): array {
        $results=json_decode($member->results,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($results)) { throw new RuntimeException('Invalid Crossword results'); }
        return $results;
    }
    public function current( stdClass $game, int $user ): ?stdClass {
        return $this->row('SELECT r.* FROM %i r JOIN %i m ON m.roundid=r.id AND m.mmogameid=r.mmogameid AND m.numgame=r.numgame WHERE r.mmogameid=%d AND r.numgame=%d AND r.kind=%s AND m.auserid=%d ORDER BY m.id DESC LIMIT 1',
            array($this->table('_crossword_rounds'),$this->table('_crossword_members'),$game->id,$game->numgame,$game->mode,$user));
    }
    public function members( stdClass $round ): array {
        return $this->rows('SELECT * FROM %i WHERE roundid=%d AND mmogameid=%d AND numgame=%d ORDER BY seat,id',
            array($this->table('_crossword_members'),$round->id,$round->mmogameid,$round->numgame));
    }
    public function prior_key( stdClass $game, int $user, string $key ): bool {
        return null!==$this->row('SELECT m.id FROM %i m JOIN %i r ON r.id=m.roundid WHERE m.mmogameid=%d AND m.numgame=%d AND m.auserid=%d AND m.attemptkey=%s AND (m.finishorder>0 OR r.retired=1)',
            array($this->table('_crossword_members'),$this->table('_crossword_rounds'),$game->id,$game->numgame,$user,$key));
    }
    public function roster( stdClass $game, int $device ): array {
        $rows=$this->rows('SELECT id,instanceid,splitnum FROM %i WHERE mmogameid=%d AND instanceid=%d AND kind=%s AND splitnum<%d ORDER BY splitnum',
            array($this->table('_aa_users'),$game->id,$device,'guid',MmoGame_Crossword_Rules::count_seats($game)));
        $out=array();
        foreach ($rows as $r) { $out[(int)$r->splitnum]=$r; }
        return $out;
    }
    public function compatible( array $grid, array $pool ): bool {
        foreach ($grid as $e) {
            if (!isset($pool[$e['id']]) || $pool[$e['id']]['version']!==$e['version']) { return false; }
        }
        return true;
    }
    public function retire( stdClass $round ): void {
        $this->update('_crossword_rounds',(int)$round->id,array('retired'=>1));
        $round->retired=1;
    }
    private function add_member( stdClass $game, stdClass $round, stdClass $player, int $seat ): void {
        $results=MmoGame_Crossword_Rules::fresh($this->grid($round),$game->mode,$seat);
        $this->insert('_crossword_members',array('mmogameid'=>(int)$game->id,'numgame'=>(int)$game->numgame,
            'roundid'=>(int)$round->id,'auserid'=>(int)$player->id,'device'=>(int)$player->instanceid,'seat'=>$seat,
            'attemptkey'=>bin2hex(random_bytes(32)),'revision'=>0,'results'=>json_encode($results,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
            'points'=>0,'bonus'=>0,'finishorder'=>0));
    }
    public function history( stdClass $game, int $user ): array {
        return $this->rows('SELECT m.* FROM %i m WHERE m.mmogameid=%d AND m.numgame=%d AND m.auserid=%d ORDER BY m.id',
            array($this->table('_crossword_members'),$game->id,$game->numgame,$user));
    }
    public function assign( stdClass $game, stdClass $player, int $seat, array $pool ): ?stdClass {
        $user=(int)$player->id;
        $mode=$game->mode;
        if ('aduel'===$mode) {
            // Oldest completed compatible challenge; never match the same identity/device.
            $matches=$this->rows('SELECT r.* FROM %i r JOIN %i m ON m.roundid=r.id WHERE r.mmogameid=%d AND r.numgame=%d AND r.kind=%s AND r.retired=0 AND m.finishorder>0 AND m.auserid<>%d AND m.device<>%d AND (SELECT COUNT(*) FROM %i a WHERE a.roundid=r.id)=1 ORDER BY r.id LIMIT 40',
                array($this->table('_crossword_rounds'),$this->table('_crossword_members'),$game->id,$game->numgame,'aduel',$user,$player->instanceid,$this->table('_crossword_members')));
            foreach ($matches as $round) {
                if (!$this->compatible($this->grid($round),$pool)) { $this->retire($round);continue; }
                $this->add_member($game,$round,$player,$seat);
                return $round;
            }
        }
        $roster=MmoGame_Crossword_Rules::group($mode)?$this->roster($game,(int)$player->instanceid):array($seat=>$player);
        if (MmoGame_Crossword_Rules::group($mode) && count($roster)!==MmoGame_Crossword_Rules::count_seats($game)) { return null; }
        $counts=array();
        foreach ($roster as $p) {
            foreach ($this->history($game,(int)$p->id) as $prior) {
                foreach ($this->results($prior) as $id=>$state) { $counts[$id]=1+($counts[$id]??0); }
            }
        }
        $grid=MmoGame_Crossword_Bank::create($pool,$counts,MmoGame_Crossword_Rules::target($game));
        if (!$grid) { return null; }
        $data=array('mmogameid'=>(int)$game->id,'numgame'=>(int)$game->numgame,'kind'=>$mode,
            'grid'=>json_encode($grid,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'created'=>time(),'retired'=>0);
        $data['id']=$this->insert('_crossword_rounds',$data); $round=(object)$data;
        foreach ($roster as $i=>$p) { $this->add_member($game,$round,$p,(int)$i); }
        return $round;
    }
    public function save( stdClass $member ): void {
        $this->update('_crossword_members',(int)$member->id,array('results'=>$member->results,'revision'=>$member->revision,
            'points'=>$member->points,'bonus'=>$member->bonus,'finishorder'=>$member->finishorder));
    }
    public function stats( stdClass $game, int $user ): stdClass {
        $total=0;$latest=array();
        foreach ($this->history($game,$user) as $row) {
            $total+=(int)$row->points+(int)$row->bonus;
            foreach ($this->results($row) as $id=>$r) {
                if (null!==$r['first']) { $latest[$id]='correct'===$r['status']; }
            }
        }
        return (object)array('total'=>$total,'mastered'=>count(array_filter($latest)));
    }
    public function sync_grade( stdClass $game, int $user, string $nickname='' ): stdClass {
        $stats=$this->stats($game,$user);
        $insertname=''!==$nickname?$nickname:'Player '.$user;
        $sql=$this->db->prepare('INSERT INTO %i (mmogameid,numgame,auserid,timemodified,avatarid,nickname,grade,countmastered) VALUES (%d,%d,%d,%d,0,%s,%d,%d) ON DUPLICATE KEY UPDATE grade=%d,countmastered=%d,timemodified=%d,nickname=IF(%s=%s,nickname,%s)',
            $this->table('_aa_grades'),$game->id,$game->numgame,$user,time(),$insertname,$stats->total,$stats->mastered,$stats->total,$stats->mastered,time(),$nickname,'',$nickname);
        if (false===$this->db->query($sql)) { throw new RuntimeException('Crossword grade update failed'); }
        return $stats;
    }
    public function last_duel( stdClass $game, int $user ): ?array {
        $row=$this->row('SELECT a.points,a.bonus,b.points AS opposing,b.bonus AS opposingbonus FROM %i a JOIN %i b ON b.roundid=a.roundid AND b.auserid<>a.auserid WHERE a.mmogameid=%d AND a.numgame=%d AND a.auserid=%d AND a.finishorder>0 AND b.finishorder>0 ORDER BY a.id DESC LIMIT 1',
            array($this->table('_crossword_members'),$this->table('_crossword_members'),$game->id,$game->numgame,$user));
        return $row?array('mine'=>(int)$row->points+(int)$row->bonus,'other'=>(int)$row->opposing+(int)$row->opposingbonus):null;
    }
    public function erase( int $gameid, ?int $user ): void {
        $result=$this->transactional($gameid,function() use ($gameid,$user): array {
            $this->erase_event_rows($gameid,$user,'crossword');
            if (null===$user) {
                foreach (array('_crossword_members','_crossword_rounds') as $table) {
                    if (false===$this->db->delete($this->table($table),array('mmogameid'=>$gameid))) { throw new RuntimeException('Crossword erase failed'); }
                }
            } else {
                $sql=$this->db->prepare('UPDATE %i r JOIN %i m ON m.roundid=r.id SET r.retired=1 WHERE r.mmogameid=%d AND m.auserid=%d',
                    $this->table('_crossword_rounds'),$this->table('_crossword_members'),$gameid,$user);
                if (false===$this->db->query($sql) || false===$this->db->delete($this->table('_crossword_members'),array('mmogameid'=>$gameid,'auserid'=>$user))) { throw new RuntimeException('Crossword erase failed'); }
                $sql=$this->db->prepare('DELETE r FROM %i r LEFT JOIN %i m ON m.roundid=r.id WHERE r.mmogameid=%d AND m.id IS NULL',
                    $this->table('_crossword_rounds'),$this->table('_crossword_members'),$gameid);
                if (false===$this->db->query($sql)) { throw new RuntimeException('Crossword erase failed'); }
            }
            return array();
        });
        if (isset($result['errorcode'])) { throw new RuntimeException('Crossword is busy; retry deletion'); }
    }
}
