<?php
/**
 * History, lifecycle and grade reporting shared by the administrative pages.
 * @package OctopusLearningGames
 */
defined( 'ABSPATH' ) || exit;
require_once dirname( __DIR__, 2 ) . '/classes/local/wordgame/class-mmogame-wordgame-store.php';

class MmoGame_Admin_History extends MmoGame_Wordgame_Store {
	const IDENTITY_TABLES = array( '_aa_users', '_aa_users_code' );

	/** Accept canonical nonnegative IDs from forms; never turn malformed inputs into zero. */
	public static function number( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value >= 0 ? $value : null;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) ||
			(string) (int) $value !== $value ) {
			return null;
		}
		return (int) $value;
	}

	public static function collaborative( stdClass $game ): bool {
		return 'quiz' === $game->type && in_array( $game->mode, array( 'arguegraph', 'majority', 'unanimity' ), true );
	}

	public function games(): array {
		return $this->rows( 'SELECT id,name,type,mode,numgame,enabled FROM %i ORDER BY name,id', array( $this->table('') ) );
	}

	/** Counts of stored rows, not equivalent scores or numbers of completed games. */
	public function periods( stdClass $game ): array {
		$id = (int) $game->id;
		$periods = array( (int) $game->numgame => array() );
		foreach ( self::PERIOD_TABLES as $suffix ) {
			foreach ( $this->rows( 'SELECT numgame,COUNT(*) AS n FROM %i WHERE mmogameid=%d GROUP BY numgame',
				array( $this->table( $suffix ), $id ) ) as $row ) {
				$period = (int) $row->numgame;
				$periods[ $period ][ $suffix ] = (int) $row->n;
			}
		}
		krsort( $periods, SORT_NUMERIC );
		return $periods;
	}

	/** A missing or unreadable table raises an error rather than permitting deletion. */
	public function has_history( int $id, bool $include_states = true ): bool {
		foreach ( array_merge( self::IDENTITY_TABLES, self::PERIOD_TABLES ) as $suffix ) {
			if ( ! $include_states && '_aa_states' === $suffix ) {
				continue;
			}
			if ( $this->row( 'SELECT id FROM %i WHERE mmogameid=%d LIMIT 1', array( $this->table( $suffix ), $id ) ) ) {
				return true;
			}
		}
		return false;
	}

	public function grades( int $id, int $period ): array {
		// Explicit column list: no GUID, session key, answer key or identity token.
		return $this->rows(
			'SELECT g.id,g.auserid,g.nickname,g.grade,g.countmastered,g.numteam,g.timemodified,a.directory,a.filename
			FROM %i g LEFT JOIN %i a ON a.id=g.avatarid
			WHERE g.mmogameid=%d AND g.numgame=%d ORDER BY g.grade DESC,g.timemodified DESC,g.id ASC',
			array( $this->table('_aa_grades'), $this->table('_aa_avatars'), $id, $period )
		);
	}

	private function state_row( int $id, int $period ): ?stdClass {
		return $this->row( 'SELECT id,state FROM %i WHERE mmogameid=%d AND numgame=%d',
			array( $this->table('_aa_states'), $id, $period ) );
	}

	private function insert_state( int $id, int $period, int $state ): void {
		$this->insert( '_aa_states', array(
			'mmogameid'=>$id, 'numgame'=>$period, 'state'=>$state,
			'statetime'=>0, 'hashcompute'=>'', 'countqueries'=>0,
		) );
	}

	/** The same per-game lock used by the reviewed gameplay writers. */
	public function change( int $id, int $expected, string $command ): array {
		if ( $id <= 0 || $expected < 0 ) {
			return array( 'errorcode'=>'invalid_game' );
		}
		return $this->locked( $id, function () use ( $id, $expected, $command ): array {
			$game = $this->game( $id );
			if ( ! $game ) {
				return array( 'errorcode'=>'invalid_game' );
			}
			if ( (int) $game->numgame !== $expected ) {
				return array( 'errorcode'=>'stale_period' );
			}
			if ( 'disable' === $command ) {
				$this->update( '', $id, array( 'enabled'=>0 ) );
				return array( 'ok'=>true, 'period'=>$expected );
			}
			if ( 'delete' === $command ) {
				if ( ! empty( $game->enabled ) || $this->has_history( $id ) ) {
					return array( 'errorcode'=>'history_locked' );
				}
				if ( 1 !== $this->db->delete( $this->table(''), array( 'id'=>$id, 'enabled'=>0 ) ) ) {
					throw new RuntimeException( 'Game deletion failed' );
				}
				return array( 'ok'=>true, 'period'=>$expected );
			}
			if ( self::collaborative( $game ) ) {
				return array( 'errorcode'=>'teacher_controls' );
			}
			$step = 'hangman' === $game->type && 'step' === $game->mode;
			$state = $this->state_row( $id, $expected );
			if ( 'new' === $command ) {
				if ( $state && 0 !== (int) $state->state ) {
					return array( 'errorcode'=>'stop_first' );
				}
				if ( $step && $this->row(
					'SELECT id FROM %i WHERE mmogameid=%d AND numgame=%d AND kind=%s AND closed=0 LIMIT 1',
					array( $this->table('_hangman_series'), $id, $expected, 'step' )
				) ) {
					return array( 'errorcode'=>'reveal_first' );
				}
				$next = $this->next_period_number( $game );
				if ( null === $next ) {
					return array( 'errorcode'=>'period_limit' );
				}
				$this->append_period( $id, $next );
				return array( 'ok'=>true, 'period'=>$next );
			}
			if ( ! in_array( $command, array( '0', '1' ), true ) || $step ) {
				return array( 'errorcode'=>'teacher_controls' );
			}
			if ( '1' === $command && ( $expected <= 0 || empty( $game->enabled ) ) ) {
				return array( 'errorcode'=>'not_ready' );
			}
			if ( $state ) {
				$this->update( '_aa_states', (int) $state->id, array( 'state'=>(int) $command, 'statetime'=>0 ) );
			} else {
				$this->insert_state( $id, $expected, (int) $command );
			}
			return array( 'ok'=>true, 'period'=>$expected );
		} );
	}

	/** Update the current configuration without ever updating numgame via the edit form. */
	public function save_config( int $id, int $expected, array $original, array $data ): array {
		return $this->locked( $id, function () use ( $id, $expected, $original, $data ): array {
			$game = $this->game( $id );
			if ( ! $game || (int) $game->numgame !== $expected ) {
				return array( 'errorcode'=>'stale_period' );
			}
			// A stale edit must not undo changes made in another admin tab.
			foreach ( $data as $key=>$value ) {
				if ( array_key_exists( $key, $original ) && (string) $original[$key] !== (string) ( $game->$key ?? '' ) ) {
					return array( 'errorcode'=>'stale_period' );
				}
			}
			if ( ( $game->type !== $data['type'] || $game->mode !== $data['mode'] ) && $this->has_history( $id, false ) ) {
				return array( 'errorcode'=>'history_locked' );
			}
			unset( $data['numgame'], $data['id'] );
			$this->update( '', $id, $data );
			return array( 'ok'=>true );
		} );
	}

	/** Protect textual cells in spreadsheet applications; numeric grades remain numeric. */
	public static function csv_text( $value ): string {
		$value = (string) $value;
		return preg_match( '/^[\s\x00-\x1F]*[=+@-]|^[\t\r\n]/', $value ) ||
			preg_match( '/^[\p{Z}\p{Cc}\p{Cf}]*[=+@-]/u', $value ) ? "'" . $value : $value;
	}

	public static function grade_csv( $stream, stdClass $game, int $period, array $grades ): void {
		$write = static function ( array $row ) use ( $stream ): void {
			if ( false === fputcsv( $stream, $row, ',', '"', '' ) ) {
				throw new RuntimeException( 'CSV write failed' );
			}
		};
		$write( array( "\xEF\xBB\xBF" . 'game_id','game_name','type','mode','period','grade_id','player_id','nickname','grade','count_mastered','team','modified_utc' ) );
		foreach ( $grades as $g ) {
			$write( array(
				(int) $game->id, self::csv_text( $game->name ), self::csv_text( $game->type ), self::csv_text( $game->mode ),
				$period, (int) $g->id, $g->auserid, self::csv_text( $g->nickname ), $g->grade,
				$g->countmastered, (int) $g->numteam,
				(int) $g->timemodified > 0 ? gmdate( 'Y-m-d\TH:i:s\Z', (int) $g->timemodified ) : '',
			) );
		}
	}
}
