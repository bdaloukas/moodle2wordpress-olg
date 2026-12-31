<?php
/**
 * Reads question bank data for the Octopus Learning Games admin pages.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides query helpers for Octopus Learning Games, category, question and state records.
 */
abstract class MmoGame_Admin_Question_Bank_Repository_Controller extends MmoGame_Admin_Question_Bank_Base_Controller {
		/**
		 * Retrieves all Octopus Learning Games records for the admin list table.
		 *
		 * @return array<int, object> Octopus Learning Games rows.
		 */
	protected function get_mmogame_rows(): array {
		return $this->db->get_records_select(
			$this->table_mmogame, '', array(), 'id DESC',
			'id, name, qbank, qbankparams, subcategories, modeparams, numgame, type, mode, kinduser, selection, enabled, striptags' .
			( mmogame_feedback_schema_ready() ? ', specificfeedback' : '' )
		);
	}

		/**
		 * Retrieves one Octopus Learning Games record by ID.
		 *
		 * @param int $id Octopus Learning Games record ID.
		 * @return object|null Octopus Learning Games row, or null when not found.
		 */
	protected function get_mmogame_row( int $id ): ?object {
		return $this->db->get_record_select(
			$this->table_mmogame, 'id = ?', array( $id ),
			'id, name, qbank, qbankparams, subcategories, modeparams, numgame, type, mode, kinduser, selection, enabled, striptags' .
			( mmogame_feedback_schema_ready() ? ', specificfeedback' : '' )
		);
	}


		/**
		 * Retrieves all question categories.
		 *
		 * @return array<int, object> Category rows.
		 */
	protected function get_all_categories(): array {
		$cache_key = 'get_all_categories';
		$rows      = wp_cache_get( $cache_key, 'mmogame', false, $found );

		if ( ! $found ) {
			$rows = $this->db->get_records_select(
				$this->table_categories,
				'',
				array(),
				'parent ASC, name ASC, id ASC',
				'id, name, parent'
			);
			wp_cache_set( $cache_key, $rows, 'mmogame' );
		}

		return is_array( $rows ) ? $rows : array();
	}


		/**
		 * Retrieves the number of questions assigned directly to each category.
		 *
		 * @return array<int,int> Map of category ID to direct question count.
		 */
	protected function get_category_question_counts(): array {
		$rows = $this->db->get_records_sql(
			'SELECT questioncategoryid AS categoryid, COUNT(*) AS questioncount FROM {mmogame_qb_questions} GROUP BY questioncategoryid',
			array()
		);

		$counts = array();
		foreach ( $rows as $row ) {
			$counts[ (int) $row->categoryid ] = (int) $row->questioncount;
		}

		return $counts;
	}

		/**
		 * Retrieves one question category by ID.
		 *
		 * @param int $id Category ID.
		 * @return object|null Category row, or null when not found.
		 */
	protected function get_category( int $id ): ?object {
		$cache_key = 'get_category' . $id;
		$row       = wp_cache_get( $cache_key, 'mmogame', false, $found );

		if ( ! $found ) {
			$row = $this->db->get_record_select(
				$this->table_categories,
				'id = ?',
				array( $id ),
				'id, name, parent'
			);
			wp_cache_set( $cache_key, $row, 'mmogame' );
		}

		return is_object( $row ) ? $row : null;
	}

    /** Retrieve only the requested, counted page; never cache the whole question list. */
    protected function get_questions_page( array $filters ): array {
        return MmoGame_Admin_Question_List::read_page( $this->db, $filters );
    }

		/**
		 * Retrieves one question by ID.
		 *
		 * @param int $id Question ID.
		 * @return object|null Question row, or null when not found.
		 */
	protected function get_question( int $id ): ?object {
		$cache_key = 'get_question' . $id;
		$row       = wp_cache_get( $cache_key, 'mmogame', false, $found );

		if ( ! $found ) {
			$row = $this->db->get_record_select(
				$this->table_questions,
				'id = ?',
				array( $id ),
				'id, name, questiontext, generalfeedback, qtype, questioncategoryid, timecreated, timemodified'
			);
			wp_cache_set( $cache_key, $row, 'mmogame' );
		}

		return is_object( $row ) ? $row : null;
	}

		/**
		 * Retrieves the answers for a question.
		 *
		 * @param int $question_id Question ID.
		 * @return array<int, object> List of answer rows.
		 */
	protected function get_answers_for_question( int $question_id ): array {
		$cache_key = 'get_answers_for_question' . $question_id;
		$rows      = wp_cache_get( $cache_key, 'mmogame', false, $found );
		$first = is_array( $rows ) && $rows ? reset( $rows ) : null;

		if ( ! $found || ( $first && mmogame_feedback_schema_ready() && ! property_exists( $first, 'feedback' ) ) ) {
			$rows = $this->db->get_records_select(
				$this->table_answers,
				'questionid = ?',
				array( $question_id ),
				'id ASC',
				'id, questionid, answertext, fraction' . ( mmogame_feedback_schema_ready() ? ', feedback' : '' )
			);
			wp_cache_set( $cache_key, $rows, 'mmogame' );
		}

		return is_array( $rows ) ? $rows : array();
	}

		/**
		 * Checks whether a question category contains questions.
		 *
		 * @param int $category_id Category ID.
		 * @return bool True when questions exist in the category.
		 */
	protected function category_has_children( int $category_id ): bool {
		$cache_key = 'category_has_children' . $category_id;
		$value     = wp_cache_get( $cache_key, 'mmogame', false, $found );

		if ( ! $found ) {
			$value = $this->db->count_records_select(
				$this->table_categories,
				'parent = ?',
				array( $category_id )
			) > 0;
			wp_cache_set( $cache_key, $value, 'mmogame' );
		}

		return (bool) $value;
	}

		/**
		 * Checks whether a question category contains questions.
		 *
		 * @param int $category_id Category ID.
		 * @return bool True when questions exist in the category.
		 */
	protected function category_has_questions( int $category_id ): bool {
		$cache_key = 'category_has_questions_' . $category_id;
		$value     = wp_cache_get( $cache_key, 'mmogame', false, $found );

		if ( ! $found ) {
			$row   = $this->db->get_record_sql(
				'SELECT COUNT(*) AS cnt FROM {mmogame_qb_questions} WHERE CAST(questioncategoryid AS UNSIGNED) = ?',
				array( $category_id )
			);
			$value = $row && (int) $row->cnt > 0;
			wp_cache_set( $cache_key, $value, 'mmogame' );
		}

		return (bool) $value;
	}

		/**
		 * Checks whether a question category exists.
		 *
		 * @param int $category_id Category ID.
		 * @return bool True when the category exists.
		 */
	protected function category_exists( int $category_id ): bool {
		if ( $category_id <= 0 ) {
			return false;
		}

		$cache_key = 'category_exists' . $category_id;
		$value     = wp_cache_get( $cache_key, 'mmogame', false, $found );
		if ( ! $found ) {
			$value = $this->db->count_records_select(
				$this->table_categories,
				'id = ?',
				array( $category_id )
			) > 0;
			wp_cache_set( $cache_key, $value, 'mmogame' );
		}

		return (bool) $value;
	}

		/**
		 * Checks whether a category is a descendant of another category.
		 *
		 * @param int $candidate_parent_id Candidate parent category ID.
		 * @param int $category_id         Category ID being checked.
		 * @return bool True when the candidate parent is a descendant of the category.
		 */
	protected function is_descendant_category( int $candidate_parent_id, int $category_id ): bool {
		if ( $candidate_parent_id <= 0 || $category_id <= 0 ) {
			return false;
		}
		$current = $candidate_parent_id;
		while ( $current > 0 ) {
			if ( $current === $category_id ) {
				return true;
			}
			$row = $this->get_category( $current );
			if ( ! $row ) {
				break;
			}
			$current = (int) $row->parent;
		}
		return false;
	}

		/**
		 * Builds the current state map for Octopus Learning Games rows.
		 *
		 * @param array<int, object> $rows Octopus Learning Games rows.
		 * @return array<string, int> State values keyed by "mmogameid:numgame".
		 */
	protected function get_mmogame_state_map( array $rows ): array {
		if ( empty( $rows ) ) {
			return array();
		}

		$conditions = array();
		$params     = array();

		foreach ( $rows as $row ) {
			$conditions[] = '(mmogameid = ? AND numgame = ?)';
			$params[]     = (int) $row->id;
			$params[]     = (int) $row->numgame;
		}

		$state_rows = $this->db->get_records_select( $this->table_state, implode( ' OR ', $conditions ), $params );

		$state_map = array();
		if ( is_array( $state_rows ) ) {
			foreach ( $state_rows as $state_row ) {
				$key               = (int) $state_row->mmogameid . ':' . (int) $state_row->numgame;
				$state_map[ $key ] = (int) $state_row->state;
			}
		}

		return $state_map;
	}
}
