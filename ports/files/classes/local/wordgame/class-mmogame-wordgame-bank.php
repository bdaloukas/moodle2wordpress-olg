<?php
/**
 * Common category traversal and safe text conversion for word games.
 * @package OctopusLearningGames
 */
defined( 'ABSPATH' ) || exit;

class MmoGame_Wordgame_Bank {
	/** Collect descendants safely even if a corrupt category hierarchy contains a cycle. */
	public static function categories( int $root, array $rows, bool $descendants ): array {
		$children = array();
		$exists = false;
		foreach ( $rows as $row ) {
			$children[ (int) $row->parent ][] = (int) $row->id;
			$exists = $exists || (int) $row->id === $root;
		}
		if ( $root <= 0 || ! $exists ) {
			return array();
		}
		$seen = array( $root => true );
		$queue = array( $root );
		if ( $descendants ) {
			for ( $i = 0; $i < count( $queue ); ++$i ) {
				foreach ( $children[ $queue[$i] ] ?? array() as $id ) {
					if ( ! isset( $seen[$id] ) ) {
						$seen[$id] = true;
						$queue[] = $id;
					}
				}
			}
		}
		return $queue;
	}

	public static function plain( string $text ): string {
		$text = preg_replace( '~<(?:br\b[^>]*|/p|/div|/li)>~iu', ' ', $text );
		$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/[\s\p{Z}]+/u', ' ', $text ) );
	}

}
