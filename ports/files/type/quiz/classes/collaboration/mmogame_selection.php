<?php
/** Extracted from Moodle mmoGame, GPL v3 or later (Vasilis Daloukas). */
namespace OLG\Collaboration;
defined('ABSPATH') || exit;
final class mmogame_selection {
    public static function rank_rows(array $rows, array $order): array {
        uasort($rows, static function (array $a, array $b) use ($order): int {
            foreach ($order as $field => $direction) {
                $comparison = ($a[$field] <=> $b[$field]) * $direction;
                if ($comparison !== 0) {
                    return $comparison;
                }
            }
            return 0;
        });
        return $rows;
    }
}
