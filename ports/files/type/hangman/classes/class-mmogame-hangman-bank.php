<?php
/**
 * Eligible short-answer questions from the configured WordPress category.
 * @package OctopusLearningGames
 */
defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__, 3 ) . '/classes/local/wordgame/class-mmogame-wordgame-bank.php';

final class MmoGame_Hangman_Bank extends MmoGame_Wordgame_Bank {
	/** At most one eligible literal answer per question, no duplicate folded words. */
	public static function eligible( array $rows ): array {
		$words = array();
		$seen = array();
		foreach ( $rows as $row ) {
			$id = (int) $row->queryid;
			if ( isset( $words[$id] ) ) {
				continue;
			}
			$concept = self::plain( (string) $row->answertext );
			$clue = self::plain( (string) $row->questiontext );
			$lang = MmoGame_Hangman_Rules::language( $concept );
			if ( ! $lang || '' === $clue ) {
				continue;
			}
			$normal = MmoGame_Hangman_Rules::fold( $concept );
			if ( isset( $seen[$normal] ) ) {
				continue;
			}
			$seen[$normal] = true;
			$words[$id] = (object) array( 'queryid'=>$id, 'concept'=>$concept, 'clue'=>$clue, 'lang'=>$lang );
		}
		return $words;
	}

	/** Return a less-practised word, avoiding immediate repetition when possible. */
	public static function choose( array $words, array $counts, int $previous ): ?stdClass {
		if ( count( $words ) > 1 ) {
			unset( $words[$previous] );
		}
		if ( ! $words ) {
			return null;
		}
		$least = min( array_map( static function ( $word ) use ( $counts ) {
			return $counts[$word->queryid] ?? 0;
		}, $words ) );
		$choices = array_values( array_filter( $words, static function ( $word ) use ( $counts, $least ) {
			return ( $counts[$word->queryid] ?? 0 ) === $least;
		} ) );
		return $choices[random_int( 0, count( $choices ) - 1 )];
	}
}
