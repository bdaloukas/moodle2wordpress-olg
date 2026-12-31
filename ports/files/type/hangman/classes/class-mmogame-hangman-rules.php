<?php
/**
 * Hangman rules adapted from the author's Moodle mmoGame type/hangman.
 * Compatible with PHP 7.4; no Moodle APIs.
 * @package OctopusLearningGames
 */
defined( 'ABSPATH' ) || exit;

final class MmoGame_Hangman_Rules {
	public const LIMIT = 6;
	public const EN = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
	public const EL = 'ΑΒΓΔΕΖΗΘΙΚΛΜΝΞΟΠΡΣΤΥΦΧΨΩ';

	public static function fold( string $value ): string {
		$value = strtr( $value, array(
			'ά'=>'Α', 'έ'=>'Ε', 'ή'=>'Η', 'ί'=>'Ι', 'ό'=>'Ο', 'ύ'=>'Υ', 'ώ'=>'Ω',
			'ς'=>'Σ', 'ϊ'=>'Ι', 'ϋ'=>'Υ', 'ΐ'=>'Ι', 'ΰ'=>'Υ',
			'Ά'=>'Α', 'Έ'=>'Ε', 'Ή'=>'Η', 'Ί'=>'Ι', 'Ό'=>'Ο', 'Ύ'=>'Υ', 'Ώ'=>'Ω', 'Ϊ'=>'Ι', 'Ϋ'=>'Υ',
		) );
		$lower = preg_split( '//u', 'αβγδεζηθικλμνξοπρστυφχψω', -1, PREG_SPLIT_NO_EMPTY );
		$upper = preg_split( '//u', self::EL, -1, PREG_SPLIT_NO_EMPTY );
		$value = strtr( $value, array_combine( $lower, $upper ) );
		return strtoupper( (string) preg_replace( '/[\x{0300}-\x{036f}]/u', '', $value ) );
	}

	public static function language( string $answer ): ?string {
		if ( ! preg_match( "/\A[\p{L}\p{M} .,\x{2019}'\x{2013}\-!?]+\z/u", $answer )
			|| preg_match_all( '/./us', $answer ) > 80 ) {
			return null;
		}
		$letters = preg_replace( '/[^\p{L}]/u', '', self::fold( $answer ) );
		if ( preg_match( '/^[A-Z]+$/D', $letters ) && ! preg_match( '/[^\x00-\x7F\x{2019}\x{2013}]/u', $answer ) ) {
			return 'en';
		}
		return preg_match( '/^[Α-ΡΣ-Ω]+$/uD', $letters ) ? 'el' : null;
	}

	public static function mask( string $answer, string $used ): string {
		return (string) preg_replace_callback( '/\p{L}/u', static function ( $match ) use ( $used ) {
			return false !== strpos( $used, $match[0] ) ? $match[0] : '_';
		}, self::fold( $answer ) );
	}

	/** Replayed letters or finished attempts are no-ops; never award twice. */
	public static function guess( stdClass $row, string $input ): bool {
		$letter = self::fold( $input );
		$alphabet = 'el' === $row->lang ? self::EL : self::EN;
		if ( (int) $row->timeanswer || ! preg_match( '/^\p{L}$/uD', $letter )
			|| false === strpos( $alphabet, $letter ) || false !== strpos( $row->letters, $letter ) ) {
			return false;
		}
		$row->letters .= $letter;
		$row->errors = (int) $row->errors + ( false === strpos( self::fold( $row->concept ), $letter ) ? 1 : 0 );
		$won = false === strpos( self::mask( $row->concept, $row->letters ), '_' );
		if ( $won || $row->errors >= self::LIMIT ) {
			$row->timeanswer = time();
			$row->iscorrect = (int) $won;
			$row->score = $won ? self::LIMIT - $row->errors : 0;
		}
		return true;
	}

	/** Explicit allowlist: never send the word before the attempt ends. */
	public static function display( stdClass $row ): array {
		$done = (int) $row->timeanswer > 0;
		return array(
			'attemptkey' => $row->attemptkey, 'lang' => $row->lang, 'clue' => $row->clue,
			'word' => $done ? $row->concept : self::mask( $row->concept, $row->letters ),
			'used' => $row->letters, 'errors' => (int) $row->errors,
			'done' => $done, 'won' => $done && (bool) $row->iscorrect, 'points' => (int) $row->score,
		);
	}
}
