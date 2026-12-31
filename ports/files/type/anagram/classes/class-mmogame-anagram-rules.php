<?php
/** Unicode tile puzzles. All answers and accepted tile orders are verified on the server. @package OctopusLearningGames */
defined( 'ABSPATH' ) || exit;

final class MmoGame_Anagram_Rules {
	public const MAX_TILES = 100;

	/** NFC where available, with common decomposed Greek vowels supported without intl. */
	public static function normalize( string $word ): string {
		if ( class_exists( 'Normalizer' ) ) {
			$value = Normalizer::normalize( $word, Normalizer::FORM_C );
			if ( false !== $value ) { return $value; }
		}
		return strtr( $word, array(
			"α\u{0301}"=>'ά',"ε\u{0301}"=>'έ',"η\u{0301}"=>'ή',"ι\u{0301}"=>'ί',"ο\u{0301}"=>'ό',"υ\u{0301}"=>'ύ',"ω\u{0301}"=>'ώ',
			"Α\u{0301}"=>'Ά',"Ε\u{0301}"=>'Έ',"Η\u{0301}"=>'Ή',"Ι\u{0301}"=>'Ί',"Ο\u{0301}"=>'Ό',"Υ\u{0301}"=>'Ύ',"Ω\u{0301}"=>'Ώ',
			"ι\u{0308}\u{0301}"=>'ΐ',"υ\u{0308}\u{0301}"=>'ΰ',"ι\u{0308}"=>'ϊ',"υ\u{0308}"=>'ϋ',"Ι\u{0308}"=>'Ϊ',"Υ\u{0308}"=>'Ϋ',
		) );
	}
	public static function fold( string $word ): string {
		$word = self::normalize( $word );
		if ( function_exists( 'mb_convert_case' ) && defined( 'MB_CASE_FOLD' ) ) {
			return mb_convert_case( $word, MB_CASE_FOLD, 'UTF-8' );
		}
		$upper = preg_split( '//u', 'ΑΒΓΔΕΖΗΘΙΚΛΜΝΞΟΠΡΣΤΥΦΧΨΩΆΈΉΊΌΎΏΪΫ', -1, PREG_SPLIT_NO_EMPTY );
		$lower = preg_split( '//u', 'αβγδεζηθικλμνξοπρστυφχψωάέήίόύώϊϋ', -1, PREG_SPLIT_NO_EMPTY );
		return strtolower( strtr( strtr( $word, array_combine( $upper, $lower ) ), array( 'ς'=>'σ' ) ) );
	}

	public static function letters( string $answer ): array {
		$word = self::normalize( trim( $answer ) );
		if ( strlen( $word ) > 1600 || ! preg_match( '/\p{L}/u', $word ) ||
			preg_match( '~[*<>\\\\\p{C}]~u', $word ) || false === preg_match_all( '/\X/u', $word, $matches ) ) {
			return array();
		}
		$letters = $matches[0];
		if ( count( $letters ) > self::MAX_TILES || count( array_unique( array_map( array( self::class, 'fold' ), $letters ) ) ) < 2 ) {
			return array();
		}
		return $letters;
	}
	public static function matches( array $answers, string $word ): bool {
		foreach ( $answers as $target ) {
			if ( self::fold( $target ) === self::fold( $word ) ) { return true; }
		}
		return false;
	}
	/** Every submitted tile index must occur exactly once, including duplicate glyphs. */
	public static function assemble( array $letters, array $order ): ?string {
		if ( ! $letters || array_keys( $order ) !== range( 0, count( $letters ) - 1 ) || count( $order ) !== count( $letters ) ) {
			return null;
		}
		foreach ( $order as $index ) { if ( ! is_int( $index ) ) { return null; } }
		$sorted = $order;
		sort( $sorted, SORT_NUMERIC );
		if ( $sorted !== array_keys( $letters ) ) { return null; }
		return implode( '', array_map( static function ( $i ) use ( $letters ) { return $letters[$i]; }, $order ) );
	}
	/** Avoid starting with any accepted solution, even with multiple correct anagrams. */
	public static function shuffle( array $letters, array $answers ): array {
		for ( $i = 0; $i < 12; ++$i ) {
			shuffle( $letters );
			if ( ! self::matches( $answers, implode( '', $letters ) ) ) { return $letters; }
		}
		sort( $letters, SORT_STRING );
		// If necessary enumerate distinct permutations, bounded by the number of accepted answers.
		$limit = min( 1024, count( $answers ) + 1 );
		for ( $j = 0; $j < $limit; ++$j ) {
			if ( ! self::matches( $answers, implode( '', $letters ) ) ) { return $letters; }
			$i = count( $letters ) - 2;
			while ( $i >= 0 && strcmp( $letters[$i], $letters[$i+1] ) >= 0 ) { --$i; }
			if ( $i < 0 ) { break; }
			$k = count( $letters ) - 1;
			while ( strcmp( $letters[$i], $letters[$k] ) >= 0 ) { --$k; }
			list( $letters[$i], $letters[$k] ) = array( $letters[$k], $letters[$i] );
			$letters = array_merge( array_slice( $letters, 0, $i+1 ), array_reverse( array_slice( $letters, $i+1 ) ) );
		}
		return array(); // No non-solution board found; exclude this question.
	}
	public static function signature( array $letters ): array {
		$letters = array_map( array( self::class, 'fold' ), $letters );
		sort( $letters, SORT_STRING );
		return $letters;
	}
}
