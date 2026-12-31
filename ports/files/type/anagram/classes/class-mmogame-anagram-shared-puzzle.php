<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

defined( 'ABSPATH' ) || exit;

/**
 * Build and check anagrams without splitting a Unicode grapheme or trusting client text.
 *
 * @package mmogametype_anagram
 * @copyright 2026 Vasilis Daloukas
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class MmoGame_Anagram_Shared_Puzzle {
    /** @var int Limit imposed by the shared attempt text field. */
    private const MAX_LENGTH = 100;

    /**
     * Get one tile per grapheme for a literal, playable Moodle answer.
     *
     * @param string $answer Full-credit short answer.
     * @return string[] Empty if the answer cannot form a puzzle.
     */
    public static function letters(string $answer): array {
        $word = trim((string)MmoGame_Anagram_Rules::normalize($answer));
        if (
            MmoGame_Syllable_Unicode::length($word) > self::MAX_LENGTH || !preg_match('/\p{L}/u', $word) ||
            preg_match('/[*<>\\\\\p{C}]/u', $word)
        ) {
            return [];
        }
        preg_match_all('/\X/u', $word, $matches);
        $letters = $matches[0];
        if (count(array_unique(array_map([self::class, 'fold'], $letters))) < 2) {
            return [];
        }
        return $letters;
    }

    /**
     * Unicode case folding also accepts the two lowercase forms of Greek sigma.
     *
     * @param string $word Unicode text.
     * @return string
     */
    public static function fold(string $word): string {
        return MmoGame_Anagram_Rules::fold($word);
    }

    /**
     * Shuffle a playable answer. Never leave a solved puzzle on the screen.
     *
     * @param array $letters Original graphemes.
     * @return array
     */
    public static function shuffle_letters(array $letters): array {
        $original = self::fold(implode('', $letters));
        shuffle($letters);
        if (self::fold(implode('', $letters)) === $original) {
            foreach ($letters as $i => $letter) {
                if (self::fold($letter) !== self::fold($letters[0])) {
                    [$letters[0], $letters[$i]] = [$letter, $letters[0]];
                    break;
                }
            }
        }
        return $letters;
    }

    /**
     * Each tile must occur exactly once, including duplicate letters.
     *
     * @param array $letters Stored board.
     * @param array $order Submitted zero-based tile positions.
     * @return string
     */
    public static function assemble(array $letters, array $order): string {
        $indices = $order;
        sort($indices, SORT_NUMERIC);
        if (!$letters || $indices !== array_keys($letters)) {
            throw new \InvalidArgumentException('Invalid anagram tile order');
        }
        $answer = '';
        foreach ($order as $index) {
            $answer .= $letters[$index];
        }
        return $answer;
    }

    /**
     * Check a word using the question's full-credit answers and case policy.
     *
     * @param string[] $answers Accepted answers.
     * @param bool $usecase Whether case matters.
     * @param string $answer Submitted word.
     * @return bool
     */
    public static function matches(array $answers, bool $usecase, string $answer): bool {
        foreach ($answers as $target) {
            if ($target === $answer || (!$usecase && self::fold($target) === self::fold($answer))) {
                return true;
            }
        }
        return false;
    }
}
