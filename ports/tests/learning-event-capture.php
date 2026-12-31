<?php
/** Capture the actual service's accepted events without using a live WordPress database. */
trait Learning_Event_Capture {
    public array $captured_events=[];
    public function learning_event(stdClass $game,stdClass $round,stdClass $member,string $source,
            int $revision,int $index,string $action,string $outcome,string $scope,
            ?int $queryid=null,?int $position=null,?int $choice=null,?int $correct=null): void {
        $key=implode(':',[$game->id,$game->numgame,$source,$member->id,$revision,$index]);
        if (isset($this->captured_events[$key])) {
            throw new RuntimeException('Duplicate accepted event '.$key);
        }
        $this->captured_events[$key]=compact('source','revision','index','action','outcome','scope','queryid','position','choice','correct');
    }
}
