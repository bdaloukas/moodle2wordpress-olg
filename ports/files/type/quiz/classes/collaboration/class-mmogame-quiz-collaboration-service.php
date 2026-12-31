<?php
namespace OLG\Collaboration;
defined('ABSPATH') || exit;
final class Service {
    public function __construct(private Store $store) {}
    private function game(int $id): \stdClass {
        $g=$this->store->game($id);
        if(!$g||$g->type!=='quiz'||!in_array($g->mode,Engine::MODES,true)||$g->qbank!=='WordPress'||$g->kinduser!=='guid'||(int)$g->numgame<1)throw new \LogicException('Invalid collaborative game');
        return $g;
    }
    public function player(int $id,array $in): array {
        return $this->store->transaction($id,function()use($id,$in):array{
            $g=$this->game($id);$period=(int)$g->numgame;
            if(!$g->enabled)return ['errorcode'=>'disabled'];
            if($in['period']!==0&&$in['period']!==$period)return ['errorcode'=>'period_changed','period'=>$period];
            $row=$this->store->record($id,$period);
            if(!$row)return ['errorcode'=>'not_configured','period'=>$period];
            $s=$this->store->state($row);$secret=$in['secret'];$station=Engine::station($s,$secret);
            if($in['action']==='join'&&$station===null) {
                try {$s=Engine::enroll($s,$secret,$in['code'],$in['size']);}
                catch(\LogicException $e){return ['errorcode'=>'enrollment','period'=>$period];}
                $this->store->save($row,$s);$station=Engine::station($s,$secret);
            }
            if($station===null)return ['errorcode'=>'join_required','period'=>$period];
            if(in_array($in['action'],['vote','next'],true)) {
                if($in['period']!==$period)return ['errorcode'=>'period_changed','period'=>$period];
                try {$s=Engine::play($s,$station,$in['action'],$in['phase'],$in['rev'],$in['seat'],$in['entry'],$in['attempt'],$in['answer']);}
                catch(\LogicException $e) {
                    return ['errorcode'=>'stale','period'=>$period,'view'=>Engine::projection($s,$station)];
                }
                $this->store->save($row,$s);
            }
            return ['period'=>$period,'view'=>Engine::projection($s,$station)];
        });
    }
    public function teacher(int $id,int $period,int $revision,string $cmd,array $args=[]): array {
        return $this->store->transaction($id,function()use($id,$period,$revision,$cmd,$args):array{
            $g=$this->game($id);if((int)$g->numgame!==$period)throw new \LogicException('Stale period');
            $row=$this->store->record($id,$period);
            if($cmd==='configure') {
                if($row||$revision!==0||!$g->enabled)throw new \LogicException('Classroom already configured or disabled');
                $n=$args['questions'];
                if($n<0||$n>100)throw new \InvalidArgumentException('Question limit');
                $bank=mmogame_collaborative_bank::freeze($g,$n?:100);
                $s=Engine::setup($g->mode,$args['stations'],$n,$args['strategy'],$bank,(bool)$g->specificfeedback,(string)$g->selection);
                $this->store->create($g,$s);
                return ['ok'=>true,'period'=>$period];
            }
            if(!$row)throw new \LogicException('Classroom not configured');
            $s=$this->store->state($row);
            if($s['teacherrevision']!==$revision)throw new \LogicException('Teacher page changed; refresh');
            if($cmd==='close'&&($s['stations'][$args['station']??0]['rev']??-1)!==($args['stationrev']??-2))throw new \LogicException('Station changed; refresh before closing');
            if($cmd==='restart') {
                if(!in_array($s['phase'],Engine::TERMINAL,true))throw new \LogicException('Finish or abort before restarting');
                return ['ok'=>true,'period'=>$this->store->new_period($g)];
            }
            $additional=$cmd==='collaborate'&&$g->mode==='arguegraph'&&$s['phase']==='relocated'?
                mmogame_arguegraph_practice::pool($g,$s):[];
            // Teacher revision excludes unrelated learner votes. Closing uses the latest accepted state under lock.
            $s=Engine::teacher($s,$cmd,$args['station']??0,$args['entry']??0,$additional);
            $this->store->save($row,$s);
            return ['ok'=>true,'period'=>$period];
        });
    }
    /** Authorised caller only: report history includes terminal snapshots, never access secrets. */
    public function inspect(int $id,int $selected=0): array {
        return $this->store->transaction($id,function()use($id,$selected):array{
            $g=$this->game($id);$period=$selected?: (int)$g->numgame;
            $row=$this->store->record($id,$period);$s=$row?$this->store->state($row):null;
            return ['game'=>$g,'period'=>$period,'history'=>$this->store->periods($id),'state'=>$s];
        });
    }
}
