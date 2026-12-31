<?php
/** Extracted from Moodle mmoGame, GPL v3 or later (Vasilis Daloukas). */
namespace OLG\Collaboration;
defined('ABSPATH') || exit;
final class mmogame_selection_heuristic {
    public const RANK_ORDER = ['serialcorrects' => 1, 'countused' => 1, 'countcorrect' => 1, 'timeerror' => 1,
        'randkey' => 1];
    public static function repeat_delay(bool $correct): int {
        return $correct ? 10 : 5;
    }
}
