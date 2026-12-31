<?php
/** Bounded, read-only view of the existing learning analytics tables.
 * @package OctopusLearningGames
 */
defined('ABSPATH') || exit;
require_once __DIR__.'/class-mmogame-admin-research-reports.php';

class MmoGame_Admin_Learning_Dashboard extends MmoGame_Admin_Research_Reports {
    public const PAGE_SIZE=50;
    public const MAX_PAGE=1000000;
    public const VIEWS=[
        'learning_audit','event_audit',
        'learning_players','event_players',
        'learning_items','event_items',
        'learning_player_items','event_player_items',
    ];

    /** Only the reviewed analytical tables, never raw answer or grade exports. */
    public static function views(stdClass $game,array $counts): array {
        $available=self::datasets($game,$counts);
        return array_values(array_filter(self::VIEWS,static fn($view)=>isset($available[$view])));
    }

    /** Dashboard capture shares the exact table producers with CSV.
     * All rows are counted so paging and the final integrity check are complete,
     * but only PAGE_SIZE output rows are retained by the window.
     * The caller must enforce the admin capability before creating the store.
     */
    public function dashboard(int $id,int $period,string $view,int $page): array {
        if ($id<=0 || $period<0 || !in_array($view,self::VIEWS,true) ||
            $page<1 || $page>self::MAX_PAGE) {
            throw new InvalidArgumentException('Invalid analytics view or period');
        }
        return $this->locked($id,function() use ($id,$period,$view,$page): array {
            $game=$this->game($id);
            if (!$game || (int)$game->id!==$id) {
                return ['errorcode'=>'invalid_game'];
            }
            $periods=$this->periods($game);
            if (!array_key_exists($period,$periods)) {
                return ['errorcode'=>'invalid_period'];
            }
            $counts=$periods[$period];
            if (!in_array($view,self::views($game,$counts),true)) {
                return ['errorcode'=>'invalid_view'];
            }
            $fields=null;
            $rows=[];
            $total=0;
            $offset=($page-1)*self::PAGE_SIZE;
            $capture=static function(array $row) use (&$fields,&$rows,&$total,$offset): void {
                if ($fields===null) {
                    if (!$row || count($row)!==count(array_unique($row))) {
                        throw new RuntimeException('Invalid analytics table fields');
                    }
                    $fields=$row;
                    return;
                }
                if (count($row)!==count($fields)) {
                    throw new RuntimeException('Invalid analytics table row');
                }
                if ($total>=$offset && count($rows)<self::PAGE_SIZE) {
                    $rows[]=array_combine($fields,$row);
                }
                ++$total;
            };
            if (in_array($view,self::DATASETS,true)) {
                $this->learning_table($game,$period,$view,$counts,$capture);
            } else {
                $this->event_table($game,$period,$view,$counts,$capture);
            }
            // Do not return partially captured results if a producer or count check failed.
            if ($fields===null) {
                throw new RuntimeException('Missing analytics table fields');
            }
            return [
                'ok'=>true,'view'=>$view,'page'=>$page,'page_size'=>self::PAGE_SIZE,
                'rows'=>$rows,'total'=>$total,
                'source_records'=>self::datasets($game,$counts)[$view]['source_records'],
                'is_current'=>(int)$game->numgame===$period,
            ];
        });
    }
}
