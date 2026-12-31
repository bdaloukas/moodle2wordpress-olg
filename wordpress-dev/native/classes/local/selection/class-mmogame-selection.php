<?php
/**
 * Base question selection logic for Octopus Learning Games.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Provides shared ranking, statistics and category balancing logic for question selection.
 */
abstract class MmoGame_Selection {
	/**
	 * The MmoGame to be used.
	 *
	 * @var MmoGame $mmogame
	 */
	protected MmoGame $mmogame;

	/**
	 * Constructors that saves $mmogame to variable
	 *
	 * @param MmoGame $mmogame      : Class mmogame.
	 */
	public function __construct( MmoGame $mmogame ) {
		$this->mmogame = $mmogame;
	}

	/**
	 * Returns the name of fields that used for comparing two students
	 *
	 * @return string
	 */
	public function get_field_rankvalue1(): string {
		return 'countmastered';
	}

	/**
	 * Computes the ranking of query $queryid
	 *
	 * @param int $queryid  : The queryid.
	 * @return ?int
	 */
	abstract public function get_rankquery( int $queryid ): ?int;

	/**
	 * Computes the ranking based on $field of table $table
	 *
	 * @param string $table     : The table.
	 * @param string $field     : The field.
	 * @param int    $queryid      : The queryid.
	 * @return int|null
	 */
	public function get_rankquery_table( string $table, string $field, int $queryid ): ?int {
		$mmogame = $this->mmogame;
		$rec     = $mmogame->get_db()->get_record_select(
			$table,
			'mmogameid=? AND numgame=? AND queryid=?',
			array( $mmogame->get_id(), $mmogame->get_numgame(), $queryid ),
			$field
		);
		if ( null === $rec ) {
			return null;
		}
		$rec = $mmogame->get_db()->get_record_select(
			$table,
			"mmogameid=? AND numgame=? AND $field > ?",
			array( $mmogame->get_id(), $mmogame->get_numgame(), $rec->$field ),
			'COUNT(*) AS c'
		);

		return 1 + $rec->c;
	}

	/**
	 * Return $mmogame (local variable)
	 *
	 * @return mmogame
	 */
	protected function get_mmogame(): MmoGame {
		return $this->mmogame;
	}

	/**
	 * Select $count queries using selection algorithm.
	 *
	 * @param array $ids        : The array of ids.
	 * @param int   $count        : The count.
	 * @param int   $numattempt   : The number of attempts.
	 * @return array
	 */
	abstract public function get_queries( array $ids, int $count, int $numattempt ): array;

	/**
	 * Ensure that the in-memory questions list and the mmogame_aa_stats table are in sync with the defined set of query IDs ($ids).
	 *
	 * - Removes questions whose queryid is not present in $ids.
	 * - Inserts missing rows into mmogame_aa_stats for queryids in $ids.
	 *
	 * @param array $ids    Map: queryid => categoryid.
	 * @return int
	 */
	protected function repair_stats( array $ids ): int {
		$mmogame = $this->mmogame;
		$numgame = $mmogame->get_numgame();
		$auserid = $mmogame->get_auserid();
		$db      = $mmogame->get_db();

		$mapids = array();
		foreach ( $ids as $queryid => $categoryid ) {
			$mapids[ $queryid ] = $queryid;
		}
		$countqueries = count( $mapids );

		$stats = $db->get_records_select(
			'mmogame_aa_stats',
			'mmogameid=? AND numgame=? AND auserid = ?',
			array( $mmogame->get_id(), $numgame, $mmogame->get_auserid() ),
			'',
			'id,queryid,isvalid'
		);
		// 1. Deletes records from mmogame_aa_stats belonging to the invalid queries.
		foreach ( $stats as $stat ) {
			$queryid = $stat->queryid;
			if ( ! array_key_exists( $queryid, $mapids ) ) {
				if ( 0 !== $stat->isvalid ) {
					$db->update_record(
						'mmogame_aa_stats',
						array(
							'id'      => $stat->id,
							'isvalid' => 0,
						)
					);
				}
				continue;
			}

			unset( $mapids[ $queryid ] );
			if ( 0 !== $stat->isvalid ) {
				$db->update_record(
					'mmogame_aa_stats',
					array(
						'id'      => $stat->id,
						'isvalid' => 1,
					)
				);
			}
		}

		// 2. Insert new records mmogame_aa_stats.
		foreach ( $mapids as $queryid ) {
			$db->insert_record(
				'mmogame_aa_stats',
				array(
					'mmogameid'      => $mmogame->get_id(),
					'numgame'        => $numgame,
					'queryid'        => $queryid,
					'auserid'        => $auserid,
					'isvalid'        => 1,
					'counterror'     => 0,
					'timeerror'      => 0,
					'countcorrect'   => 0,
					'countused'      => 0,
					'serialcorrects' => 0,
					'nextattempt'    => 0,
					'randkey'        => wp_rand( 0, PHP_INT_MAX ),
				)
			);
		}

		return $countqueries;
	}

	/**
	 * Checks if is needed to recompute stats (after changing selection algorithm)
	 *
	 * @param stdClass $auser       : The auser.
	 * @param array    $ids            : The array of ids.
	 * @return void
	 */
	protected function check_stats( stdClass $auser, array $ids ): void {
		$mmogame  = $this->mmogame;
		$db       = $this->mmogame->get_db();
		$hashname = $mmogame->get_rgame()->selection . mmogame_json_encode( $ids, JSON_PRETTY_PRINT );
		// User statistics belong to one game period, but the user row is
		// reused across periods. A question bank can remain unchanged.
		$userhash = md5( $mmogame->get_numgame() . ':' . $hashname );
		if ( $userhash !== $auser->hashcompute ) {
			$countqueries = $this->repair_stats( $ids );
			$db->update_record(
				'mmogame_aa_users',
				array(
					'id'          => $auser->id,
					'hashcompute' => $userhash,
				)
			);
			$rstate = $mmogame->get_rstate();
			if ( md5( $hashname ) !== $rstate->hashcompute ) {
				$rstate->countqueries = $countqueries;
				$rstate->hashcompute  = md5( $hashname );
				$this->before_repair_state( $ids );
				$db->update_record(
					'mmogame_aa_states',
					array(
						'id'           => $mmogame->get_rstate()->id,
						'countqueries' => $rstate->countqueries,
						'hashcompute'  => $rstate->hashcompute,
					)
				);
			}
		}
	}

	/**
	 * Balance selected query IDs across categories.
	 *
	 * @param array $found  : Array with queryid as key and categoryid as value.
	 * @param int   $count    : Number of query IDs to return.
	 * @return array        : Selected query IDs.
	 */
	protected static function balance_categories( array $found, int $count ): array {
		if ( $count <= 0 || empty( $found ) ) {
			return array();
		}

		$bycategory = array();

		foreach ( $found as $queryid => $categoryid ) {
			$bycategory[ $categoryid ][] = (int) $queryid;
		}

		foreach ( $bycategory as &$queryids ) {
			shuffle( $queryids );
		}
		unset( $queryids );

		$selected = array();

		$countsel = 0;
		while ( $countsel < $count && ! empty( $bycategory ) ) {
			foreach ( array_keys( $bycategory ) as $categoryid ) {
				if ( empty( $bycategory[ $categoryid ] ) ) {
					unset( $bycategory[ $categoryid ] );
					continue;
				}

				$selected[] = array_shift( $bycategory[ $categoryid ] );
				++$countsel;

				if ( $countsel >= $count ) {
					break;
				}
			}
		}

		return $selected;
	}

	/**
	 * Checks if you have to update mmogame_as_heuristic
	 *
	 * @return true     : By default.
	 */
	public function can_update_heuristic(): bool {
		return true;
	}

	/**
	 * Used for IRT updating
	 *
	 * @param int        $queryid              : The queryid.
	 * @param bool       $iscorrect           : True if it is correct.
	 * @param float|null $theta         : The theta of user.
	 * @param float|null $difficulty    : The difficulty of question.
	 * @return void
	 */
	public function update( int $queryid, bool $iscorrect, ?float &$theta, ?float &$difficulty ): void {
	}

	/**
	 * Computes grades, ranks and avatars for selected users
	 *
	 * @param array $auserids   : The array of auserids.
	 * @return array            : [$grades, $ranks, $avatars].
	 */
	public function compute_ranks( array $auserids ): array {
		$mmogame = $this->mmogame;
		$db      = $mmogame->get_db();

		[$insql, $inparams] = $db->get_in_or_equal( $auserids );
		$sql                = "SELECT g.auserid, g.grade, a.directory, a.filename,
            (SELECT COUNT(*)
                FROM {mmogame_aa_grades} g2
                WHERE g2.mmogameid=g.mmogameid AND g2.numgame=g.numgame AND g2.grade > g.grade
            ) as numrank
            FROM {mmogame_aa_grades} g
            LEFT JOIN {mmogame_aa_avatars} a ON a.id=g.avatarid
            WHERE g.mmogameid=? AND g.numgame=? AND g.auserid $insql";

		$recs         = $db->get_records_sql(
			$sql,
			array_merge( array( $mmogame->get_id(), $mmogame->get_numgame() ), $inparams )
		);
		$grades       = array();
		$avatars      = array();
		$ranks        = array();
		$recs_by_user = array();

		foreach ( $recs as $rec ) {
			$recs_by_user[ (int) $rec->auserid ] = $rec;
		}

		foreach ( $auserids as $auserid ) {
			$rec = $recs_by_user[ (int) $auserid ] ?? null;

			if ( ! $rec ) {
				continue;
			}

			$grades[]  = $rec->grade;
			$ranks[]   = $rec->numrank + 1;
			$avatars[] = $rec->directory . '/' . $rec->filename;
		}

		return array( $grades, $ranks, $avatars );
	}

	/**
	 * Called before updating field countqueries in table mmogame_aa_states
	 *
	 * @param array $ids            : The array of ids.
	 * @return void
	 */
	protected function before_repair_state( array $ids ) {
	}
}
