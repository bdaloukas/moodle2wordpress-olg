<?php
/**
 * Provides shared helpers for Octopus Learning Games question bank admin controllers.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base controller with shared rendering, request and database helpers.
 */
require_once __DIR__ . '/class-mmogame-admin-question-list.php';
require_once __DIR__ . '/class-mmogame-admin-question-editor.php';
require_once __DIR__ . '/class-mmogame-admin-question-editor-store.php';

abstract class MmoGame_Admin_Question_Bank_Base_Controller {
	protected const SLUG_MAIN       = 'mmogame-question-bank';
	protected const PAGE_CATEGORIES = 'mmogame-question-bank-categories';
	protected const PAGE_QUESTIONS  = 'mmogame-question-bank-questions';

	/**
	 * Table mmogame.
	 *
	 * @var string
	 */
	protected $table_mmogame;
	/**
	 * Table question_categories.
	 *
	 * @var string
	 */
	protected $table_categories;
	/**
	 * Table questions.
	 *
	 * @var string
	 */
	protected $table_questions;
	/**
	 * Table for question answers.
	 *
	 * @var string $table_answers
	 */
	protected $table_answers;
	/**
	 * Table for state,
	 *
	 * @var string $table_state
	 */
	protected $table_state;
	/**
	 * Table database_wordpress
	 *
	 * @var mmogame_database_wordpress $db
	 */
	protected $db;

	/**
	 * Returns the allowed HTML map for option elements.
	 *
	 * @return array<string, array<string, bool>> Allowed HTML map for wp_kses().
	 */
	protected function get_allowed_option_html(): array {
		return array(
			'option' => array(
				'value'    => true,
				'selected' => true,
			),
		);
	}

	/**
	 * Retrieves a sanitized scalar value from submitted POST data.
	 *
	 * @param array<string, mixed> $post_data Submitted POST data.
	 * @param string               $key       Field name.
	 * @param string               $default_value   Default value.
	 * @return string Sanitized value.
	 */
	protected function get_post_value( array $post_data, string $key, string $default_value = '' ): string {
		$value = isset( $post_data[ $key ] ) ? $post_data[ $key ] : $default_value;

		if ( is_scalar( $value ) ) {
			return (string) $value;
		}

		return $default_value;
	}

	/**
	 * Gets an array value from $_POST. The returned array is sanitized by the caller based on field schema.
	 *
	 * @param array  $post_data  : The post data.
	 * @param string $key       : The key.
	 *
	 * @return array<int|string,mixed>
	 */
	protected function get_post_array( array $post_data, string $key ): array {
		$value = isset( $post_data[ $key ] ) ? $post_data[ $key ] : array();

		return is_array( $value ) ? $value : array();
	}

	/**
	 * Renders category select options.
	 *
	 * @param array<int, object> $categories  Category rows.
	 * @param int                $selected_id Selected category ID.
	 * @param int                $exclude_id  Category ID to exclude.
	 * @return string Rendered option HTML.
	 */
	protected function render_category_options( array $categories, int $selected_id = 0, int $exclude_id = 0 ): string {
		$tree = $this->build_category_tree( $categories );
		ob_start();
		if ( isset( $tree[0] ) ) {
			$this->render_category_options_recursive( $tree, 0, $selected_id, $exclude_id );
		} else {
			foreach ( $categories as $category ) {
				$id = (int) $category->id;
				if ( $exclude_id > 0 && $id === $exclude_id ) {
					continue;
				}
				echo '<option value="' . esc_attr( (string) $id ) . '" ' . selected( $selected_id, $id, false ) . '>';
				echo esc_html( (string) $category->name );
				echo '</option>';
			}
		}
		return (string) ob_get_clean();
	}

	/**
	 * Recursively renders category select options.
	 *
	 * @param array<int, array<int, object>> $tree       Category tree grouped by parent ID.
	 * @param int                            $parent_category      Parent category ID.
	 * @param int                            $selected_id Selected category ID.
	 * @param int                            $exclude_id  Category ID to exclude.
	 * @param int                            $depth       Current nesting depth.
	 * @return void
	 */
	protected function render_category_options_recursive( array $tree, int $parent_category, int $selected_id, int $exclude_id, int $depth = 0 ): void {
		if ( ! isset( $tree[ $parent_category ] ) ) {
			return;
		}
		foreach ( $tree[ $parent_category ] as $category ) {
			$id = (int) $category->id;
			if ( $exclude_id > 0 && $id === $exclude_id ) {
				continue;
			}
			echo '<option value="' . esc_attr( (string) $id ) . '" ' . selected( $selected_id, $id, false ) . '>';
			echo esc_html( str_repeat( '— ', $depth ) . (string) $category->name );
			echo '</option>';
			$this->render_category_options_recursive( $tree, $id, $selected_id, $exclude_id, $depth + 1 );
		}
	}

	/**
	 * Builds a parent-indexed category tree.
	 *
	 * @param array<int, object> $categories Category rows.
	 * @return array<int, array<int, object>> Category rows grouped by parent ID.
	 */
	protected function build_category_tree( array $categories ): array {
		$tree = array();
		foreach ( $categories as $category ) {
			$parent_category = (int) $category->parent;
			if ( ! isset( $tree[ $parent_category ] ) ) {
				$tree[ $parent_category ] = array();
			}
			$tree[ $parent_category ][] = $category;
		}
		return $tree;
	}

	/**
	 * Recursively renders category rows for the admin category table.
	 *
	 * @param array<int, array<int, object>> $tree       Category tree grouped by parent ID.
	 * @param int                            $parent_category     Parent category ID.
	 * @param array<int, object>             $flat_categories Flat category list.
	 * @param int                            $depth      Current nesting depth.
	 * @return void
	 */
	protected function render_category_tree_rows( array $tree, int $parent_category, array $flat_categories, int $depth = 0 ): void {
		if ( ! isset( $tree[ $parent_category ] ) ) {
			return;
		}
		$indexed = array();
		foreach ( $flat_categories as $row ) {
			$indexed[ (int) $row->id ] = $row;
		}
		foreach ( $tree[ $parent_category ] as $category ) {
			$id                   = (int) $category->id;
			$edit_url             = admin_url( 'admin.php?page=' . self::PAGE_CATEGORIES . '&edit=' . $id );
			$parent_category_name = ( (int) $category->parent > 0 && isset( $indexed[ (int) $category->parent ] ) )
				? (string) $indexed[ (int) $category->parent ]->name
				: '—';
			echo '<tr>';
			echo '<td>' . esc_html( str_repeat( '— ', $depth ) . (string) $category->name ) . '</td>';
			echo '<td>' . esc_html( $parent_category_name ) . '</td>';
			echo '<td>';
			echo '<a class="button button-small" href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'octopus-learning-games' ) . '</a> ';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mmogame-inline-delete-form" data-confirm="' . esc_attr__( 'Delete this category?', 'octopus-learning-games' ) . '">';
			wp_nonce_field( 'mmogame_delete_category', 'mmogame_nonce' );
			echo '<input type="hidden" name="action" value="mmogame_delete_category">';
			echo '<input type="hidden" name="category_id" value="' . esc_attr( (string) $id ) . '">';
			echo '<button type="submit" class="button button-small button-link-delete">' . esc_html__( 'Delete', 'octopus-learning-games' ) . '</button>';
			echo '</form>';
			echo '</td>';
			echo '</tr>';
			$this->render_category_tree_rows( $tree, $id, $flat_categories, $depth + 1 );
		}
	}

	/**
	 * Inserts into a plugin-owned custom table.
	 *
	 * WordPress has no higher-level API for these plugin tables, so the
	 * DirectDatabaseQuery ignore is intentionally isolated here instead of
	 * repeated at every CRUD call site.
	 *
	 * @param string $table  Table name.
	 * @param array  $data   Column/value map.
	 * @return int|false
	 */
	protected function db_insert( string $table, array $data ) {
		try {
			$insert_id = $this->db->insert_record( $table, $data );
		} catch ( \Throwable $e ) {
			return false;
		}

		return null === $insert_id ? false : $insert_id;
	}


	/**
	 * Update a row in a plugin-owned custom table through the validated DB adapter.
	 *
	 * @param string $table        Table name.
	 * @param array  $data         Column/value map.
	 * @param array  $where        WHERE column/value map. Must contain id.
	 * @return bool
	 */
	protected function db_update( string $table, array $data, array $where ): bool {
		if ( ! isset( $where['id'] ) ) {
			return false;
		}

		try {
			$data['id'] = (int) $where['id'];
			$this->db->update_record( $table, $data );
		} catch ( \Throwable $e ) {
			return false;
		}

		return true;
	}

	/**
	 * Delete rows from a plugin-owned custom table through the validated DB adapter.
	 *
	 * @param string $table        Table name.
	 * @param array  $where        WHERE column/value map.
	 * @return bool
	 */
	protected function db_delete( string $table, array $where ): bool {
		if ( empty( $where ) ) {
			return false;
		}

		$clauses = array();
		$params  = array();
		foreach ( $where as $field => $value ) {
			if ( ! preg_match( '/^[A-Za-z0-9_]+$/', (string) $field ) ) {
				return false;
			}
			$clauses[] = (string) $field . ' = ?';
			$params[]  = $value;
		}

		try {
			return $this->db->delete_records_select( $table, implode( ' AND ', $clauses ), $params );
		} catch ( \Throwable $e ) {
			return false;
		}
	}


	/**
	 * Render admin notices.
	 */
	protected function render_admin_notices(): void {
		if ( ! filter_has_var( INPUT_GET, 'mmogame_notice' ) ) {
			return;
		}

		$notice_code = sanitize_key( (string) filter_input( INPUT_GET, 'mmogame_notice', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		$notice_type = filter_has_var( INPUT_GET, 'mmogame_notice_type' )
			? sanitize_key( (string) filter_input( INPUT_GET, 'mmogame_notice_type', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) )
			: 'success';

		$notice_type = ( 'error' === $notice_type ) ? 'error' : 'success';
		$messages    = $this->get_admin_notice_messages();

		if ( ! isset( $messages[ $notice_code ] ) ) {
			return;
		}

		$class = ( 'error' === $notice_type ) ? 'notice notice-error' : 'notice notice-success';
		echo '<div class="' . esc_attr( $class ) . '"><p>' . esc_html( $messages[ $notice_code ] ) . '</p></div>';
	}

    /** Build local admin URLs with exactly one RFC3986 encoding of search text. */
    protected function question_list_url( array $filters, array $extra = array() ): string {
        $args = array( 'page' => self::PAGE_QUESTIONS ) + $extra + MmoGame_Admin_Question_List::params( $filters );
        return admin_url( 'admin.php?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 ) );
    }

    /** Carry only validated list context across the existing capability/nonce-protected POSTs. */
    protected function render_question_list_context( array $filters ): void {
        foreach ( MmoGame_Admin_Question_List::params( $filters ) as $key => $value ) {
            echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '">';
        }
    }

    /** Build the redirect context from an already nonce-verified question form. */
    protected function question_notice_context( array $post ): array {
        $filters = MmoGame_Admin_Question_List::from_request( $post );
        $edit = 0;
        if ( is_string( $post['question_id'] ?? null ) ) {
            try {
                $edit = MmoGame_Admin_Question_Editor::id( wp_unslash( $post['question_id'] ) );
            } catch ( MmoGame_Question_Edit_Error $e ) { /* Invalid ID: return to list. */ }
        }
        return array( 'filters' => $filters, 'edit' => $edit );
    }

	/**
	 * Redirects with a fixed notice code instead of arbitrary user-visible text in the URL.
	 *
	 * @param string $page      : The page.
	 * @param string $type      : The type.
	 * @param string $message   : The message.
	 */
	protected function redirect_with_notice( string $page, string $type, string $message, ?array $question_context = null ): void {
		$type = ( 'error' === $type ) ? 'error' : 'success';
		$code = $this->get_admin_notice_code( $message, $type );

        $notice = array( 'mmogame_notice_type' => $type, 'mmogame_notice' => $code );
        if ( self::PAGE_QUESTIONS === $page ) {
            $filters = $question_context['filters'] ?? MmoGame_Admin_Question_List::defaults();
            if ( 'error' === $type && ( $question_context['edit'] ?? 0 ) > 0 ) {
                $notice['edit'] = $question_context['edit'];
            }
            $url = $this->question_list_url( $filters, $notice );
        } else {
            $url = add_query_arg( array( 'page' => $page ) + $notice, admin_url( 'admin.php' ) );
        }
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Returns fixed notice messages keyed by URL-safe notice codes.
	 *
	 * @return array<string,string>
	 */
	protected function get_admin_notice_messages(): array {
		return array(
			'game_change_invalid_game' => __( 'Invalid game or session. Refresh and retry.', 'octopus-learning-games' ),
			'game_change_stale_period' => __( 'The game changed since this request was prepared. Refresh and retry.', 'octopus-learning-games' ),
			'game_change_history_locked' => __( 'History is protected. Disable the game instead of deleting it, and create a separate game to change its mode.', 'octopus-learning-games' ),
			'game_change_busy' => __( 'The game is busy. Refresh and retry.', 'octopus-learning-games' ),
			'game_change_teacher_controls' => __( 'Use the game-specific teacher controls.', 'octopus-learning-games' ),
			'game_change_stop_first' => __( 'Stop the current session before starting a new one.', 'octopus-learning-games' ),
			'game_change_reveal_first' => __( 'Reveal the current Hangman Step round before starting a new session.', 'octopus-learning-games' ),
			'game_change_not_ready' => __( 'Enable the game and create a positive session number before starting.', 'octopus-learning-games' ),
			'game_change_period_limit' => __( 'Cannot allocate another session number.', 'octopus-learning-games' ),
			'game_change_storage_error' => __( 'Could not change the game. Check the database and refresh.', 'octopus-learning-games' ),
			'game_disabled' => __( 'Game disabled; history retained.', 'octopus-learning-games' ),
			'game_new_period' => __( 'New session created; previous history retained.', 'octopus-learning-games' ),
			'game_status_updated' => __( 'Octopus Learning Games status updated.', 'octopus-learning-games' ),
			'pwn_mode_unavailable'          => __( 'PWN mode is not available.', 'octopus-learning-games' ),
            'pwn_schema_pending'            => __( 'PWN database upgrade required.', 'octopus-learning-games' ),
            'pwn_invalid_settings'           => __( 'Invalid PWN settings.', 'octopus-learning-games' ),
            'pwn_rules_locked'               => __( 'Create a separate PWN game to change rules or mode after play begins.', 'octopus-learning-games' ),
            'pwn_delete_locked'              => __( 'Disable this PWN game instead of deleting its saved history.', 'octopus-learning-games' ),
            'game_type_locked'               => __( 'Create a separate game to change the game type.', 'octopus-learning-games' ),
            'invalid_qbank_params_category' => __( 'Invalid QBank params category.', 'octopus-learning-games' ),
			'mmogame_update_failed'         => __( 'Failed to update Octopus Learning Games entry.', 'octopus-learning-games' ),
			'mmogame_updated'               => __( 'Octopus Learning Games entry updated.', 'octopus-learning-games' ),
			'mmogame_insert_failed'         => __( 'Failed to insert Octopus Learning Games entry.', 'octopus-learning-games' ),
			'mmogame_added'                 => __( 'Octopus Learning Games entry added.', 'octopus-learning-games' ),
			'invalid_mmogame'               => __( 'Invalid Octopus Learning Games entry.', 'octopus-learning-games' ),
			'mmogame_delete_failed'         => __( 'Failed to delete Octopus Learning Games entry.', 'octopus-learning-games' ),
			'mmogame_deleted'               => __( 'Octopus Learning Games entry deleted.', 'octopus-learning-games' ),
			'category_name_required'        => __( 'The category name is required.', 'octopus-learning-games' ),
			'category_self_parent'          => __( 'A category cannot be its own parent.', 'octopus-learning-games' ),
			'invalid_parent_category'       => __( 'Invalid parent category.', 'octopus-learning-games' ),
			'category_update_failed'        => __( 'Failed to update category.', 'octopus-learning-games' ),
			'category_updated'              => __( 'Category updated.', 'octopus-learning-games' ),
			'category_insert_failed'        => __( 'Failed to insert category.', 'octopus-learning-games' ),
			'category_added'                => __( 'Category added.', 'octopus-learning-games' ),
			'invalid_category'              => __( 'Invalid category.', 'octopus-learning-games' ),
			'category_has_children'         => __( 'Category has child categories. Delete or move them first.', 'octopus-learning-games' ),
			'category_has_questions'        => __( 'Category contains questions. Delete or move them first.', 'octopus-learning-games' ),
			'category_delete_failed'        => __( 'Failed to delete category.', 'octopus-learning-games' ),
			'category_deleted'              => __( 'Category deleted.', 'octopus-learning-games' ),
            'question_form_invalid' => __( 'Incomplete or invalid question form. Reload and retry.', 'octopus-learning-games' ),
            'question_stale' => __( 'The question changed since this form was opened. Reload before editing.', 'octopus-learning-games' ),
            'question_existing_category' => __( 'Select an existing question category.', 'octopus-learning-games' ),
            'question_name_length' => __( 'The question name is required and must be at most 255 characters.', 'octopus-learning-games' ),
            'question_fraction_range' => __( 'Answer fractions must be numbers between -1 and 1.', 'octopus-learning-games' ),
            'question_history_protected' => __( 'This question has stored attempt, statistics or event references. Save as a new question instead.', 'octopus-learning-games' ),
            'question_engine_required' => __( 'Question editing requires InnoDB question-bank tables.', 'octopus-learning-games' ),
            'question_storage_failed' => __( 'Question operation failed. Check the database before retrying.', 'octopus-learning-games' ),
            'question_copied' => __( 'Question saved as a new question; the original was not changed.', 'octopus-learning-games' ),
            'question_unchanged' => __( 'No question changes to save.', 'octopus-learning-games' ),
			'question_name_required'        => __( 'The question name is required.', 'octopus-learning-games' ),
			'question_category_required'    => __( 'A category is required.', 'octopus-learning-games' ),
			'invalid_question_type'         => __( 'Invalid question type.', 'octopus-learning-games' ),
			'question_text_required'        => __( 'Question text is required.', 'octopus-learning-games' ),
			'answer_required'               => __( 'At least one answer is required.', 'octopus-learning-games' ),
			'multichoice_correct_required'  => __( 'A multichoice question needs at least one correct answer with fraction > 0.', 'octopus-learning-games' ),
			'question_update_failed'        => __( 'Failed to update question.', 'octopus-learning-games' ),
			'question_updated'              => __( 'Question updated.', 'octopus-learning-games' ),
			'question_insert_failed'        => __( 'Failed to insert question.', 'octopus-learning-games' ),
			'question_added'                => __( 'Question added.', 'octopus-learning-games' ),
			'invalid_question'              => __( 'Invalid question.', 'octopus-learning-games' ),
			'answers_delete_failed'         => __( 'Failed to delete answers.', 'octopus-learning-games' ),
			'question_delete_failed'        => __( 'Failed to delete question.', 'octopus-learning-games' ),
			'question_deleted'              => __( 'Question deleted.', 'octopus-learning-games' ),
			'old_answers_delete_failed'     => __( 'Failed to delete old answers.', 'octopus-learning-games' ),
			'answer_insert_failed'          => __( 'Failed to insert answer.', 'octopus-learning-games' ),
			'db_error'                      => __( 'A database error occurred. Please try again or check the WordPress debug log.', 'octopus-learning-games' ),
			'operation_failed'              => __( 'The requested operation failed.', 'octopus-learning-games' ),
		);
	}

	/**
	 * Maps an admin notice message and type to a fixed notice code.
	 *
	 * @param string $message Notice message.
	 * @param string $type    Notice type, such as success or error.
	 * @return string Fixed notice code.
	 */
	protected function get_admin_notice_code( string $message, string $type ): string {
		$normalized_message = trim( wp_strip_all_tags( $message ) );
		$messages           = $this->get_admin_notice_messages();

		foreach ( $messages as $code => $notice_message ) {
			if ( trim( wp_strip_all_tags( $notice_message ) ) === $normalized_message ) {
				return $code;
			}
		}

		if ( 'error' === $type && false !== strpos( strtolower( $normalized_message ), 'failed' ) ) {
			return 'db_error';
		}

		return ( 'error' === $type ) ? 'operation_failed' : 'operation_failed';
	}

	/**
	 * Ensures that the current user has permission to manage the plugin settings.
	 *
	 * @return void
	 */
	protected function assert_access(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'octopus-learning-games' ) );
		}
	}
}
