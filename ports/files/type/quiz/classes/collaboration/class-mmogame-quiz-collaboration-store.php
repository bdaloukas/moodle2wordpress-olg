<?php
namespace OLG\Collaboration;
defined('ABSPATH') || exit;
/** Separate pseudonymous per-period state; no legacy player or grade records. */
class Store extends \MmoGame_Wordgame_Store {
    private const TABLE='_quiz_collaboration';
    public function transaction(int $id,callable $work): array {
        return $this->locked($id,function() use($work): array {
            if($this->db->query('START TRANSACTION')===false)throw new \RuntimeException('Transaction failed');
            try {
                $out=$work();
                if($this->db->query('COMMIT')===false)throw new \RuntimeException('Commit failed');
                return $out;
            } catch(\Throwable $e) {$this->db->query('ROLLBACK');throw $e;}
        });
    }
    public function record(int $game,int $period): ?\stdClass {
        return $this->row('SELECT * FROM %i WHERE mmogameid=%d AND numgame=%d',[$this->table(self::TABLE),$game,$period]);
    }
    public function state(\stdClass $row): array {
        if(strlen($row->state)>8000000)throw new \RuntimeException('State limit exceeded');
        $s=json_decode($row->state,true,64,JSON_THROW_ON_ERROR);
        if(!is_array($s)||($s['mode']??null)!==$row->mode||!in_array($row->mode,Engine::MODES,true)||!isset($s['revision'],$s['phase'],$s['stations'])) {
            throw new \RuntimeException('Invalid classroom state');
        }
        return $s;
    }
    private function encode(array $s): string {
        $json=json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        if(strlen($json)>8000000)throw new \RuntimeException('Classroom state limit exceeded');
        return $json;
    }
    public function create(\stdClass $g,array $s): void {
        $this->insert(self::TABLE,['mmogameid'=>(int)$g->id,'numgame'=>(int)$g->numgame,'mode'=>$g->mode,
            'state'=>$this->encode($s),'created'=>time(),'modified'=>time()]);
    }
    public function save(\stdClass $row,array $s): void {
        $this->update(self::TABLE,(int)$row->id,['state'=>$this->encode($s),'modified'=>time()]);
    }
    public function periods(int $id): array {
        return $this->rows('SELECT numgame,mode,created,modified FROM %i WHERE mmogameid=%d ORDER BY numgame DESC',[$this->table(self::TABLE),$id]);
    }
    public function new_period(\stdClass $g): int {
        $next=$this->next_period_number($g);
        if($next===null)throw new \LogicException('Cannot allocate another session number');
        $this->append_period((int)$g->id,$next);
        return $next;
    }
    /** Only full-game erasure; no safe per-person mapping or partial restore. */
    public function erase(int $id): void {
        $out=$this->transaction($id,function()use($id):array{
            if($this->db->delete($this->table(self::TABLE),['mmogameid'=>$id])===false)throw new \RuntimeException('Classroom history deletion failed');
            return ['ok'=>true];
        });
        if(empty($out['ok']))throw new \RuntimeException('Classroom busy');
    }
}
