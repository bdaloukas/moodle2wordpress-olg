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
 * Creates a vocabulary from the current, ready versions in the configured bank.
 *
 * @package mmogametype_wordsearch
 * @copyright 2026 Vasilis Daloukas
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class MmoGame_WordSearch_Word_Bank {
    /**
     * Extract plain text for textContent rendering, without embedded files or markup.
     * @param string $html Moodle text.
     */
    public static function plain(string $html): string {
        if (!preg_match('//u',$html)) { return ''; }
        $html = preg_replace('~<(script|style)\b[^>]*>.*?</\1>~isu', ' ', $html);
        $html = preg_replace('~<(?:br\b[^>]*|/p|/div|/li)>~iu', ' ', $html);
        $text = html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/[\p{Z}\s]+/u', ' ', $text));
    }

    /**
     * Make one cell per letter, including final sigma and decomposed accented characters.
     * @param string $answer Candidate answer.
     */
    public static function normalise(string $answer): string {
        $text = MmoGame_WordSearch_Unicode::nfd(self::plain($answer));
        $text = preg_replace("/[\p{M}\p{Z}\p{Pd}\s'’]+/u", '', $text);
        $text = MmoGame_WordSearch_Unicode::upper($text);
        return preg_match('/\A(?:[Α-ΡΣ-Ω]{3,16}|[A-Z]{3,16})\z/uD', $text) ? $text : '';
    }

}
