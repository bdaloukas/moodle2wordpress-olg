<?php
/**
 * Renders admin list tables for Octopus Learning Games question bank data.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders Octopus Learning Games, category and question overview tables.
 */
abstract class MmoGame_Admin_Question_Bank_Tables_Controller extends MmoGame_Admin_Question_Bank_Repository_Controller {
		/**
		 * Render the Octopus Learning Games admin table.
		 *
		 * @param array $rows Octopus Learning Games rows.
		 * @return void
		 */
	protected function render_mmogame_table( array $rows ): void {
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No Octopus Learning Games entries found.', 'octopus-learning-games' ) . '</p>';
			return;
		}
		$state_map           = $this->get_mmogame_state_map( $rows );
		echo '<table class="widefat striped">';
		echo '<thead><tr>';
		echo '<th>' . esc_html__( 'ID', 'octopus-learning-games' ) . '</th>';
		echo '<th>' . esc_html__( 'Name', 'octopus-learning-games' ) . '</th>';
		echo '<th>' . esc_html__( 'Session', 'octopus-learning-games' ) . '</th>';
		echo '<th>' . esc_html__( 'QBank', 'octopus-learning-games' ) . '</th>';
		echo '<th>' . esc_html__( 'QBank Params', 'octopus-learning-games' ) . '</th>';
		echo '<th>' . esc_html__( 'Type', 'octopus-learning-games' ) . '</th>';
		echo '<th>' . esc_html__( 'Mode', 'octopus-learning-games' ) . '</th>';
		echo '<th>' . esc_html__( 'Kind User', 'octopus-learning-games' ) . '</th>';
		echo '<th>' . esc_html__( 'Selection', 'octopus-learning-games' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'octopus-learning-games' ) . '</th>';
		echo '<th>' . esc_html__( 'Enabled', 'octopus-learning-games' ) . '</th>';
		echo '<th>' . esc_html__( 'Strip Tags', 'octopus-learning-games' ) . '</th>';
		echo '<th>' . esc_html__( 'Actions', 'octopus-learning-games' ) . '</th>';
		echo '</tr></thead><tbody>';
		$category_names = array();
		foreach ( $this->get_all_categories() as $category ) {
			$category_names[ (string) $category->id ] = (string) $category->name;
		}
		foreach ( $rows as $row ) {
			$edit_url          = admin_url( 'admin.php?page=' . self::SLUG_MAIN . '&edit=' . (int) $row->id );
			$qbankparams_label = (string) $row->qbankparams;
			if ( '' !== $qbankparams_label && isset( $category_names[ $qbankparams_label ] ) ) {
				$qbankparams_label = $category_names[ $qbankparams_label ] . ' (' . $qbankparams_label . ')';
			}
			echo '<tr>';
			echo '<td>' . (int) $row->id . '</td>';
			echo '<td>' . esc_html( (string) $row->name ) . '</td>';
			$collab = MmoGame_Admin_History::collaborative( $row );
			$history_url = add_query_arg( array( 'page'=>'mmogame-grades', 'mmogameid'=>(int) $row->id, 'numgame'=>(int) $row->numgame ), admin_url('admin.php') );
			echo '<td><strong>' . esc_html( (string) $row->numgame ) . '</strong> ';
			echo '<a href="' . esc_url( $history_url ) . '">' . esc_html__( 'History', 'octopus-learning-games' ) . '</a>';
			if ( ! $collab ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mmogame-inline-delete-form" data-confirm="' . esc_attr__( 'Start a new session and keep the previous history?', 'octopus-learning-games' ) . '">';
				wp_nonce_field( 'mmogame_update_numgame', 'mmogame_nonce' );
				echo '<input type="hidden" name="action" value="mmogame_update_numgame"><input type="hidden" name="numgame" value="new">';
				$this->render_game_action_context( $row );
				echo '<button type="submit" class="button button-small">' . esc_html__( 'New session', 'octopus-learning-games' ) . '</button></form>';
			}
			echo '</td>';
			echo '<td>' . esc_html( (string) $row->qbank ) . '</td>';
			echo '<td>' . esc_html( $qbankparams_label ) . '</td>';
			echo '<td>' . esc_html( (string) $row->type ) . '</td>';
			echo '<td>' . esc_html( (string) $row->mode ) . '</td>';
			echo '<td>' . esc_html( (string) $row->kinduser ) . '</td>';
			echo '<td>' . esc_html( (string) $row->selection ) . '</td>';
			$state_key   = (int) $row->id . ':' . (int) $row->numgame;
			$state_value = isset( $state_map[ $state_key ] ) ? (int) $state_map[ $state_key ] : 0;
			echo '<td>';
			if ( $collab ) {
				echo '<a class="button button-small" href="' . esc_url( mmogame_collab_admin_url( (int) $row->id ) ) . '">' . esc_html__( 'Teacher controls', 'octopus-learning-games' ) . '</a>';
			} elseif ( 'hangman' === $row->type && 'step' === $row->mode ) {
				$this->render_hangman_step_controls( $row );
			} else {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mmogame-inline-status-form">';
				wp_nonce_field( 'mmogame_update_status', 'mmogame_nonce' );
				echo '<input type="hidden" name="action" value="mmogame_update_status">';
				$this->render_game_action_context( $row );
				echo '<select name="state" class="mmogame-auto-submit-select">';
				echo '<option value="0"' . selected( $state_value, 0, false ) . '>' . esc_html__( 'Wait to Start', 'octopus-learning-games' ) . '</option>';
				echo '<option value="1"' . selected( $state_value, 1, false ) . '>' . esc_html__( 'Playing', 'octopus-learning-games' ) . '</option>';
				echo '</select>';
				echo '<noscript><button type="submit" class="button button-small">' . esc_html__( 'Update', 'octopus-learning-games' ) . '</button></noscript>';
				echo '</form>';
			}
			echo '</td>';
			echo '<td>' . ( ( (int) $row->enabled ) === 1 ? esc_html__( 'Yes', 'octopus-learning-games' ) : esc_html__( 'No', 'octopus-learning-games' ) ) . '</td>';
			echo '<td>' . ( ( (int) $row->striptags ) === 1 ? esc_html__( 'Yes', 'octopus-learning-games' ) : esc_html__( 'No', 'octopus-learning-games' ) ) . '</td>';
			echo '<td>';
			echo '<a class="button button-small" href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'octopus-learning-games' ) . '</a> ';
			if ( ! empty( $row->enabled ) ) {
				echo '<form method="post" action="' . esc_url( admin_url('admin-post.php') ) . '" class="mmogame-inline-delete-form" data-confirm="' . esc_attr__( 'Disable this game and keep its results?', 'octopus-learning-games' ) . '">';
				wp_nonce_field( 'mmogame_disable_main', 'mmogame_nonce' );
				echo '<input type="hidden" name="action" value="mmogame_disable_main">';
				$this->render_game_action_context( $row );
				echo '<button type="submit" class="button button-small">' . esc_html__( 'Disable', 'octopus-learning-games' ) . '</button></form>';
			} else {
				echo '<form method="post" action="' . esc_url( admin_url('admin-post.php') ) . '" class="mmogame-inline-delete-form" data-confirm="' . esc_attr__( 'Delete this unused game? Games with history cannot be deleted here.', 'octopus-learning-games' ) . '">';
				wp_nonce_field( 'mmogame_delete_main', 'mmogame_nonce' );
				echo '<input type="hidden" name="action" value="mmogame_delete_main">';
				$this->render_game_action_context( $row );
				echo '<button type="submit" class="button button-small button-link-delete">' . esc_html__( 'Delete unused game', 'octopus-learning-games' ) . '</button></form>';
			}
			echo '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/** Bind every mutation to the period visible in this administrator tab. */
	protected function render_game_action_context( stdClass $row ): void {
		echo '<input type="hidden" name="id" value="' . esc_attr( (string) $row->id ) . '">';
		echo '<input type="hidden" name="expected_period" value="' . esc_attr( (string) $row->numgame ) . '">';
	}

		/**
		 * Renders the category admin list table.
		 *
		 * @param array<int, object> $categories    : Category rows.
		 * @param array              $all_categories             : All categories.
		 * @param int                $filter_parent_id             : Filter parent_id.
		 * @param array              $question_counts            : Question counts.
		 * @return void
		 */
	protected function render_hangman_step_controls( stdClass $row ): void {
		if ( ! mmogame_hangman_modes_ready() || empty( $row->enabled ) ) {
			echo esc_html__( 'Unavailable', 'octopus-learning-games' );
			return;
		}
		try {
			$store = new MmoGame_Hangman_Store();
			$series = $store->latest_step( $row );
			$command = ! $series ? 'start' : ( (int) $series->closed ? 'next' : 'reveal' );
			$label = array( 'start' => __( 'Start round', 'octopus-learning-games' ), 'reveal' => __( 'Reveal word', 'octopus-learning-games' ), 'next' => __( 'Next round', 'octopus-learning-games' ) );
			if ( $series ) {
				echo '<p>' . esc_html__( 'Round', 'octopus-learning-games' ) . ' ' . (int) $series->roundno . ' — ' . esc_html( $command === 'next' ? __( 'Revealed', 'octopus-learning-games' ) : __( 'Guessing', 'octopus-learning-games' ) ) . '</p>';
				$word = $store->words( $series )[0];
				echo '<p>' . esc_html( $word->clue ) . '<br><strong>' . esc_html( $word->concept ) . '</strong></p>';
			}
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'mmogame_hangman_step_' . (int) $row->id, 'mmogame_nonce' );
			echo '<input type="hidden" name="action" value="mmogame_hangman_step">';
			echo '<input type="hidden" name="id" value="' . (int) $row->id . '">';
			echo '<input type="hidden" name="numgame" value="' . (int) $row->numgame . '">';
			echo '<input type="hidden" name="expected" value="' . ( $series ? (int) $series->id : 0 ) . '">';
			echo '<button class="button button-small" type="submit" name="command" value="' . esc_attr( $command ) . '">' . esc_html( $label[$command] ) . '</button></form>';
		} catch ( Throwable $exception ) {
			echo esc_html__( 'Unable to load Hangman round.', 'octopus-learning-games' );
		}
	}

	protected function render_categories_table( array $categories, array $all_categories = array(), int $filter_parent_id = 0, array $question_counts = array() ): void {
		if ( ! $categories ) {
			echo '<p>' . esc_html__( 'No categories found.', 'octopus-learning-games' ) . '</p>';
			return;
		}

		if ( array() === $all_categories ) {
			$all_categories = $categories;
		}

		$indexed = array();
		foreach ( $all_categories as $row ) {
			$indexed[ (int) $row->id ] = $row;
		}

		$tree = $this->build_category_tree( $categories );
		echo '<table class="widefat striped">';
		echo '<thead><tr><th>' . esc_html__( 'Name', 'octopus-learning-games' ) . '</th><th>' . esc_html__( 'Parent', 'octopus-learning-games' ) . '</th><th>' . esc_html__( 'Questions', 'octopus-learning-games' ) . '</th><th>' . esc_html__( 'Actions', 'octopus-learning-games' ) . '</th></tr></thead><tbody>';
		if ( $filter_parent_id > 0 ) {
			foreach ( $categories as $category ) {
				$parent_category_name = isset( $indexed[ (int) $category->parent ] ) ? (string) $indexed[ (int) $category->parent ]->name : '—';
				echo '<tr>';
				echo '<td>' . esc_html( (string) $category->name ) . '</td>';
				echo '<td>' . esc_html( $parent_category_name ) . '</td>';
				echo '<td>' . (int) ( $question_counts[ (int) $category->id ] ?? 0 ) . '</td>';
				echo '<td>';
				$edit_url = admin_url( 'admin.php?page=' . self::PAGE_CATEGORIES . '&edit=' . (int) $category->id . '&filter_parent=' . $filter_parent_id );
				echo '<a class="button button-small" href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'octopus-learning-games' ) . '</a> ';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mmogame-inline-delete-form" data-confirm="' . esc_attr__( 'Delete this category?', 'octopus-learning-games' ) . '">';
				wp_nonce_field( 'mmogame_delete_category', 'mmogame_nonce' );
				echo '<input type="hidden" name="action" value="mmogame_delete_category">';
				echo '<input type="hidden" name="category_id" value="' . esc_attr( (string) (int) $category->id ) . '">';
				echo '<button type="submit" class="button button-small button-link-delete">' . esc_html__( 'Delete', 'octopus-learning-games' ) . '</button>';
				echo '</form>';
				echo '</td>';
				echo '</tr>';
			}
		} elseif ( isset( $tree[0] ) ) {
			$this->render_category_tree_rows_with_counts( $tree, 0, $categories, $question_counts );
		} else {
			foreach ( $categories as $category ) {
				$parent_category_name = isset( $indexed[ (int) $category->parent ] ) ? (string) $indexed[ (int) $category->parent ]->name : (string) $category->parent;
				echo '<tr>';
				echo '<td>' . esc_html( (string) $category->name ) . '</td>';
				echo '<td>' . esc_html( $parent_category_name ) . '</td>';
				echo '<td>' . (int) ( $question_counts[ (int) $category->id ] ?? 0 ) . '</td>';
				echo '<td>';
				$edit_url = admin_url( 'admin.php?page=' . self::PAGE_CATEGORIES . '&edit=' . (int) $category->id );
				echo '<a class="button button-small" href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'octopus-learning-games' ) . '</a> ';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mmogame-inline-delete-form" data-confirm="' . esc_attr__( 'Delete this category?', 'octopus-learning-games' ) . '">';
				wp_nonce_field( 'mmogame_delete_category', 'mmogame_nonce' );
				echo '<input type="hidden" name="action" value="mmogame_delete_category">';
				echo '<input type="hidden" name="category_id" value="' . esc_attr( (string) (int) $category->id ) . '">';
				echo '<button type="submit" class="button button-small button-link-delete">' . esc_html__( 'Delete', 'octopus-learning-games' ) . '</button>';
				echo '</form>';
				echo '</td>';
				echo '</tr>';
			}
		}
		echo '</tbody></table>';
	}


		/**
		 * Recursively renders category rows with direct question counts.
		 *
		 * @param array<int, array<int, object>> $tree            Category tree grouped by parent ID.
		 * @param int                            $parent_category          Parent category ID.
		 * @param array<int, object>             $flat_categories Flat category list.
		 * @param array<int, int>                $question_counts Direct question count by category ID.
		 * @param int                            $depth           Current nesting depth.
		 * @return void
		 */
	protected function render_category_tree_rows_with_counts( array $tree, int $parent_category, array $flat_categories, array $question_counts, int $depth = 0 ): void {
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
			echo '<td>' . (int) ( $question_counts[ $id ] ?? 0 ) . '</td>';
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

			$this->render_category_tree_rows_with_counts( $tree, $id, $flat_categories, $question_counts, $depth + 1 );
		}
	}

    /** The optional diagnostic describes this page only, not the entire bank. */
    protected function render_question_quality_summary( array $quality ): void {
        $warnings = count( array_filter( $quality, static fn( $entry ) => ! empty( $entry['warnings'] ) ) );
        $feedback = count( array_filter( $quality, static fn( $entry ) => ! empty( $entry['missing_feedback'] ) ) );
        echo '<p>' . esc_html( sprintf(
            /* translators: %1$s: number of questions checked; %2$s: questions with warnings; %3$s: questions with missing feedback. */
            __( 'Checked %1$s questions on this page; %2$s have warnings; %3$s have missing feedback.', 'octopus-learning-games' ),
            number_format_i18n( count( $quality ) ), number_format_i18n( $warnings ), number_format_i18n( $feedback )
        ) ) . '</p>';
        echo '<p class="description">' . esc_html__( 'These checks are advisory. Review flagged questions before changing them; no data is modified.', 'octopus-learning-games' ) . '</p>';
    }

    protected function render_question_quality( array $entry ): void {
        echo '<p>' . esc_html( sprintf(
            /* translators: %1$s: number of non-empty answers; %2$s: total answers; %3$s: answers awarding full credit. */
            __( 'Non-empty answers: %1$s/%2$s; full credit: %3$s.', 'octopus-learning-games' ),
            number_format_i18n( $entry['nonempty'] ), number_format_i18n( $entry['answers'] ), number_format_i18n( $entry['fullcredit'] )
        ) ) . '</p>';
        $labels = MmoGame_Admin_Question_Quality::labels();
        if ( ! $entry['warnings'] && ! $entry['missing_feedback'] ) {
            echo '<p>' . esc_html__( 'No issues detected by this check.', 'octopus-learning-games' ) . '</p>';
            return;
        }
        echo '<ul>';
        foreach ( array_merge( $entry['warnings'], $entry['missing_feedback'] ) as $code ) {
            echo '<li>' . esc_html( $labels[$code] ) . '</li>';
        }
        echo '</ul>';
    }

    /** Count and navigation use the clamped page returned by the repository. */
    protected function render_question_list_navigation( array $result ): void {
        $filters = $result['filters'];
        $page = $filters['question_page'];
        $pages = $result['pages'];
        echo '<p>' . esc_html( sprintf(
            /* translators: %1$s: first displayed question number; %2$s: last displayed question number; %3$s: total matching questions. */
            __( 'Showing %1$s–%2$s of %3$s matching questions.', 'octopus-learning-games' ),
            number_format_i18n( $result['first'] ), number_format_i18n( $result['last'] ), number_format_i18n( $result['total'] )
        ) ) . '</p>';
        if ( $pages <= 1 ) {
            return;
        }
        echo '<nav aria-label="' . esc_attr__( 'Question list pages', 'octopus-learning-games' ) . '"><p>';
        $links = array();
        if ( $page > 1 ) {
            $links[] = array( 1, __( 'First', 'octopus-learning-games' ) );
            $links[] = array( $page - 1, __( 'Previous', 'octopus-learning-games' ) );
        }
        if ( $page < $pages ) {
            $links[] = array( $page + 1, __( 'Next', 'octopus-learning-games' ) );
            $links[] = array( $pages, __( 'Last', 'octopus-learning-games' ) );
        }
        foreach ( $links as [ $target, $label ] ) {
            $destination = $filters;
            $destination['question_page'] = $target;
            echo '<a class="button" href="' . esc_url( $this->question_list_url( $destination ) ) . '">' .
                esc_html( $label ) . '</a> ';
        }
        echo '<span>' . esc_html( sprintf(
            /* translators: %1$s: current page number; %2$s: total pages. */
            __( 'Page %1$s of %2$s', 'octopus-learning-games' ),
            number_format_i18n( $page ), number_format_i18n( $pages ) ) ) . '</span></p></nav>';
    }

		/**
		 * Renders the question admin list table.
		 *
		 * @param array<int, object> $questions Question rows.
		 * @return void
		 */
	protected function render_questions_table( array $questions, array $filters, ?array $quality = null ): void {
		if ( ! $questions ) {
			echo '<p>' . esc_html__( 'No questions found.', 'octopus-learning-games' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped">';
		echo '<thead><tr><th>' . esc_html__( 'ID', 'octopus-learning-games' ) . '</th><th>' . esc_html__( 'Name', 'octopus-learning-games' ) . '</th><th>' . esc_html__( 'Type', 'octopus-learning-games' ) . '</th><th>' . esc_html__( 'Category', 'octopus-learning-games' ) . '</th><th>' . esc_html__( 'Modified', 'octopus-learning-games' ) . '</th>' . ( null !== $quality ? '<th>' . esc_html__( 'Quality check', 'octopus-learning-games' ) . '</th>' : '' ) . '<th>' . esc_html__( 'Actions', 'octopus-learning-games' ) . '</th></tr></thead><tbody>';
        $type_labels = MmoGame_Admin_Question_List::type_labels();
		foreach ( $questions as $question ) {
			$edit_url = $this->question_list_url( $filters, array( 'edit' => (int) $question->id ) );
			$modified = ! empty( $question->timemodified ) ? gmdate( 'Y-m-d H:i:s', (int) $question->timemodified ) : '';
			echo '<tr>';
			echo '<td>' . (int) $question->id . '</td>';
			echo '<td>' . esc_html( (string) $question->name ) . '</td>';
			echo '<td>' . esc_html( $type_labels[ (string) $question->qtype ] ?? (string) $question->qtype ) . '</td>';
			echo '<td>' . esc_html( (string) ( $question->category_name ?? '' ) ) . '</td>';
			echo '<td>' . esc_html( $modified ) . '</td>';
            if ( null !== $quality ) {
                echo '<td>';
                $this->render_question_quality( $quality[(int) $question->id] );
                echo '</td>';
            }
			echo '<td>';
			echo '<a class="button button-small" href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'octopus-learning-games' ) . '</a> ';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mmogame-inline-delete-form" data-confirm="' . esc_attr__( 'Delete this question?', 'octopus-learning-games' ) . '">';
			wp_nonce_field( 'mmogame_delete_question', 'mmogame_nonce' );
            $this->render_question_list_context( $filters );
			echo '<input type="hidden" name="action" value="mmogame_delete_question">';
			echo '<input type="hidden" name="question_id" value="' . esc_attr( (string) (int) $question->id ) . '">';
            echo '<input type="hidden" name="question_modified" value="' . esc_attr( (string) (int) $question->timemodified ) . '">';
			echo '<button type="submit" class="button button-small button-link-delete">' . esc_html__( 'Delete', 'octopus-learning-games' ) . '</button>';
			echo '</form>';
			echo '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}
		/**
		 * Returns a safely escaped allow-list for category <option> HTML.
		 *
		 * @return array<string,array<string,bool>>
		 */
}
