<?php
/** Moodle PWN mode and option constants, generated from the live provider.
 * WordPress validates every setting and keeps the question bank empty.
 */
defined( 'ABSPATH' ) || exit;
final class MmoGame_Pwn_Options {
    public const MODES = [
        'aduel' => [1, 1], 'alone' => [1, 1], 'classchallenge' => [1, 1], 'cooperative' => [2, 8],
        'majority' => [2, 8], 'marathon' => [1, 1], 'puzzle' => [1, 1], 'split' => [1, 9],
        'splitcoop' => [2, 4], 'splitrace' => [2, 8], 'splitrelay' => [2, 8], 'splitsurvival' => [2, 8],
        'splitteamrace' => [4, 8], 'sprint' => [1, 1], 'step' => [1, 1], 'unanimity' => [2, 8],
    ];
    public const DEFAULTS = [
        'sum' => 9, 'height' => 10, 'speed' => 3000, 'limit' => 0, 'goal' => 20, 'sequence' => 0,
        'preview' => 0, 'dual' => 0, 'seats' => 2, 'layout' => 0,
    ];
    public const VALUES = [
        'sum' => [5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20],
        'height' => [6, 8, 10, 12], 'speed' => [1500, 2000, 3000, 4500, 6000, 9000],
        'limit' => [0, 10, 20, 30, 50, 100], 'goal' => [5, 10, 15, 20, 30, 50, 100],
        'sequence' => [0, 1], 'preview' => [0, 1], 'dual' => [0, 1], 'layout' => [0, 2, 3, 4],
    ];
    public static function get(string $mode, string $raw = ''): array {
        if (!isset(self::MODES[$mode])) {
            throw new InvalidArgumentException('Unknown PWN mode');
        }
        $saved = $raw === '' ? new stdClass() : json_decode($raw, false, 8, JSON_THROW_ON_ERROR);
        if (!$saved instanceof stdClass || array_diff_key((array)$saved, self::DEFAULTS)) {
            throw new InvalidArgumentException('Unknown PWN option');
        }
        [$min, $max] = self::MODES[$mode];
        $values = self::DEFAULTS;
        $values['seats'] = min($max, max($min, 2));
        foreach (self::VALUES + ['seats' => range($min, $max)] as $key => $allowed) {
            $value = $saved->$key ?? $values[$key];
            if (!in_array($value, $allowed, true)) {
                throw new InvalidArgumentException('Invalid PWN option: ' . esc_html( $key ));
            }
            $values[$key] = $value;
        }
        return $values;
    }

    /** Only independent Split permits selecting a different seat count in the lobby. */
    public static function valid_count(string $mode, array $options, int $count): bool {
        return $mode === 'split' ? $count >= 1 && $count <= self::MODES[$mode][1] : $count === $options['seats'];
    }
}
