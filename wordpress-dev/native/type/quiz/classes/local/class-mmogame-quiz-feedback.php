<?php
/**
 * After-answer feedback and guards shared by the WordPress quiz endpoints.
 * @package OctopusLearningGames
 */
defined( 'ABSPATH' ) || exit;

final class MmoGame_Quiz_Feedback {
	public static function enabled( MmoGame $game ): bool {
		return mmogame_feedback_schema_ready() && ! empty( $game->get_rgame()->specificfeedback );
	}

	/** Serialize quiz writers, including nested Split answer -> next attempt calls. */
	public static function with_lock( MmoGame_Database_WordPress $db, int $gameid, callable $work ): array {
		global $wpdb;
		$name = 'olg_' . substr( hash( 'sha256', DB_NAME . ':' . $db->prefix . ':' . $gameid ), 0, 60 );
		static $held = array();
		if ( isset( $held[$name] ) ) {
			// A nested call in this request uses the same WordPress connection.
			return $work();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Connection-local advisory lock; caching would skip acquisition or release.
		$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) );
		if ( '1' !== (string) $locked ) {
			return array( 'errorcode' => 'answer_busy' );
		}
		$held[$name] = true;
		try {
			return $work();
		} finally {
			unset( $held[$name] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Connection-local advisory lock; caching would skip acquisition or release.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}

	/** Unique attempt within the current game, round and authenticated seat. */
	public static function attempt( MmoGame $game, int $userid, string $key ): ?stdClass {
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $key ) ) {
			return null;
		}
		return $game->get_db()->get_record_select(
			'mmogame_quiz_attempts',
			'mmogameid=? AND numgame=? AND auserid=? AND attemptkey=?',
			array( $game->get_id(), $game->get_numgame(), $userid, $key )
		);
	}

	/** Check whether a positive answer ID actually belongs to the question. */
	public static function option( MmoGame $game, int $questionid, int $answerid ): ?stdClass {
		if ( $answerid <= 0 ) {
			return null;
		}
		return $game->get_db()->get_record_select(
			'mmogame_qb_questions_answers', 'questionid=? AND id=?',
			array( $questionid, $answerid ), 'id, fraction'
		);
	}

	/** Only an already saved incorrect selection; never project other answers' feedback. */
	public static function for_attempt( MmoGame $game, stdClass $attempt, int $submitted, bool $skip = false ): string {
		if ( $skip || ! self::enabled( $game ) || $submitted <= 0 ||
			(int) $attempt->timeanswer <= 0 || null === $attempt->iscorrect ||
			0 !== (int) $attempt->iscorrect || (int) $attempt->useranswerid !== $submitted ||
			(int) $attempt->mmogameid !== $game->get_id() ||
			(int) $attempt->numgame !== $game->get_numgame() ||
			(int) $attempt->auserid !== $game->get_auserid() ) {
			return '';
		}
		$query = $game->get_db()->get_record_select( 'mmogame_qb_questions', 'id=?', array( $attempt->queryid ), 'qtype' );
		if ( null === $query || 'multichoice' !== $query->qtype ) {
			return '';
		}
		$answer = $game->get_db()->get_record_select(
			'mmogame_qb_questions_answers', 'questionid=? AND id=?',
			array( $attempt->queryid, $submitted ), 'fraction, feedback'
		);
		if ( null === $answer || abs( (float) $answer->fraction - 1.0 ) < 0.0000001 ) {
			return '';
		}
		return self::plain( (string) $answer->feedback );
	}

	/** Return text, not markup. Rendering must use textContent. */
	public static function plain( string $text ): string {
		$text = preg_replace( '~<(?:br\b[^>]*|/p|/div|/li)>~iu', ' ', $text );
		$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/[\p{Z}\s]+/u', ' ', $text ) );
	}
}
