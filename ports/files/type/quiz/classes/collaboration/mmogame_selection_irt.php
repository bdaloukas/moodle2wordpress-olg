<?php
/** Extracted from Moodle mmoGame, GPL v3 or later (Vasilis Daloukas). */
namespace OLG\Collaboration;
defined('ABSPATH') || exit;
final class mmogame_selection_irt {
    public const RANK_ORDER = ['serialcorrects' => 1, 'counterror' => -1, 'countused' => 1, 'distance' => 1,
        'randkey' => 1];
    protected static function rasch_probability(float $theta, float $difficulty): float {
        return 1 / (1 + exp(-($theta - $difficulty)));
    }
    public static function rasch_step(
        float &$theta,
        float &$difficulty,
        float $response,
        float $learningrate = 0.05
    ): void {
        $prob = self::rasch_probability($theta, $difficulty);
        $error = $response - $prob;

        // Gradient update.
        $theta += $learningrate * $error;
        $difficulty -= $learningrate * $error; // Note: difficulty decreases if answered correctly.
    }
    public static function repeat_delay(bool $correct, float $difficulty, float $theta): int {
        return $correct ? 10 : ($difficulty > $theta ? 5 : 7);
    }
}
