<?php
/** Build puzzles from literal full-credit short-answer questions only. @package OctopusLearningGames */
defined( 'ABSPATH' ) || exit;
require_once dirname( __DIR__, 3 ) . '/classes/local/wordgame/class-mmogame-wordgame-bank.php';

final class MmoGame_Anagram_Bank extends MmoGame_Wordgame_Bank {
	/** Keep the initial answer's exact tiles; accept other full-credit permutations. */
	public static function eligible( array $rows ): array {
		$group = array();
		foreach ( $rows as $row ) {
			$id = (int) $row->queryid;
			$letters = MmoGame_Anagram_Rules::letters( (string) $row->answertext );
			if ( ! $letters ) { continue; }
			$answer = implode( '', $letters );
			$clue = self::plain( (string) $row->questiontext );
			if ( '' === $clue ) { continue; }
			if ( ! isset( $group[$id] ) ) {
				$group[$id] = (object) array( 'queryid'=>$id, 'clue'=>$clue,
					'hint'=>self::plain( (string) ($row->generalfeedback ?? '') ), 'answers'=>array($answer), 'letters'=>$letters );
			} elseif ( MmoGame_Anagram_Rules::signature( $group[$id]->letters ) === MmoGame_Anagram_Rules::signature( $letters ) &&
				! MmoGame_Anagram_Rules::matches( $group[$id]->answers, $answer ) ) {
				$group[$id]->answers[] = $answer;
			}
		}
		foreach ( $group as $id=>$puzzle ) {
			$puzzle->letters = MmoGame_Anagram_Rules::shuffle( $puzzle->letters, $puzzle->answers );
			if ( ! $puzzle->letters ) { unset( $group[$id] ); }
		}
		return $group;
	}
	/** Less-practised questions first, avoid immediate repeat when possible. */
	public static function choose( array $pool, array $counts, int $previous, int $limit ): array {
		$words = array();
		if ( count( $pool ) > 1 && $limit === 1 ) { unset( $pool[$previous] ); }
		$keys = array_keys( $pool );
		shuffle( $keys );
		usort( $keys, static function ( $a, $b ) use ( $counts, $previous ) {
			return array( $counts[$a] ?? 0, $a === $previous ? 1 : 0 ) <=> array( $counts[$b] ?? 0, $b === $previous ? 1 : 0 );
		} );
		foreach ( array_slice( $keys, 0, $limit ) as $id ) { $words[] = $pool[$id]; }
		return $words;
	}
}
