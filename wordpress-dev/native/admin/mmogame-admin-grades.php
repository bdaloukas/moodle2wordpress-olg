<?php
/** Read-only history and common grade export for Octopus Learning Games. @package OctopusLearningGames */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/includes/class-mmogame-admin-history.php';
require_once __DIR__ . '/includes/class-mmogame-admin-research-reports.php';
require_once __DIR__ . '/mmogame-admin-learning-dashboard.php';

/** Read-only GET parameters need capability authorization, not a mutation nonce. */
function mmogame_render_grades_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'octopus-learning-games' ) );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only capability-protected navigation; no mutation or export.
	$id = MmoGame_Admin_History::number( filter_var( wp_unslash( $_GET['mmogameid'] ?? '0' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]*)$/D' ) ) ) );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only capability-protected navigation; no mutation or export.
	$period = isset($_GET['numgame']) ? MmoGame_Admin_History::number( filter_var( wp_unslash($_GET['numgame']), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]*)$/D' ) ) ) ) : null;
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only capability-protected navigation; no mutation or export.
	$invalid_period = isset($_GET['numgame']) && null === $period;
	$store = new MmoGame_Admin_History();
	echo '<div class="wrap"><h1>' . esc_html__( 'Grades and history', 'octopus-learning-games' ) . '</h1>';
	try {
		$games = $store->games();
		$game = $id ? $store->game( $id ) : null;
		echo '<form method="get" action="' . esc_url( admin_url('admin.php') ) . '">';
		echo '<input type="hidden" name="page" value="mmogame-grades">';
		echo '<label for="mmogameid">' . esc_html__( 'Game', 'octopus-learning-games' ) . '</label> ';
		echo '<select id="mmogameid" name="mmogameid"><option value="0">' . esc_html__( 'Select game', 'octopus-learning-games' ) . '</option>';
		foreach ( $games as $g ) {
			echo '<option value="' . (int) $g->id . '" ' . selected( $id, (int) $g->id, false ) . '>' .
				esc_html( $g->name . ' (#' . $g->id . ')' ) . '</option>';
		}
		echo '</select> <button type="submit" class="button">' . esc_html__( 'Show history', 'octopus-learning-games' ) . '</button></form>';
		if ( ! $game ) {
			if ( null === $id || $id > 0 ) {
				echo '<p>' . esc_html__( 'Game not found.', 'octopus-learning-games' ) . '</p>';
			}
			echo '</div>';
			return;
		}
		$periods = $store->periods( $game );
		$current = (int) $game->numgame;
		$period = $period ?? $current;
		if ( $invalid_period || ! array_key_exists( $period, $periods ) ) {
			echo '<p>' . esc_html__( 'That session does not belong to this game.', 'octopus-learning-games' ) . '</p>';
			echo '</div>';
			return;
		}
		echo '<h2>' . esc_html( $game->name ) . '</h2><p>' . esc_html__( 'Current session:', 'octopus-learning-games' ) . ' ' . esc_html( (string) $current ) . ' · ' .
			esc_html( ! empty( $game->enabled ) ? __( 'Enabled', 'octopus-learning-games' ) : __( 'Disabled', 'octopus-learning-games' ) ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Session', 'octopus-learning-games' ) . '</th><th>' .
			esc_html__( 'Status', 'octopus-learning-games' ) . '</th><th>' . esc_html__( 'Grade records', 'octopus-learning-games' ) . '</th></tr></thead><tbody>';
		foreach ( $periods as $n=>$counts ) {
			$url = add_query_arg( array( 'page'=>'mmogame-grades', 'mmogameid'=>$id, 'numgame'=>$n ), admin_url('admin.php') );
			echo '<tr><td><a href="' . esc_url( $url ) . '"' . ( $n === $period ? ' aria-current="page"' : '' ) . '>' .
				esc_html( (string) $n ) . '</a></td><td>' .
				esc_html( $n === $current ? __( 'Current', 'octopus-learning-games' ) : __( 'History', 'octopus-learning-games' ) ) .
				'</td><td>' . (int) ( $counts['_aa_grades'] ?? 0 ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<h2>' . esc_html( sprintf(
			/* translators: %d: session number. */
			__( 'Session %d', 'octopus-learning-games' ), $period
		) ) . '</h2>';
		$counts = $periods[$period];
		if ( $counts ) {
			echo '<details><summary>' . esc_html__( 'Stored record counts', 'octopus-learning-games' ) . '</summary><ul>';
			foreach ( $counts as $suffix=>$count ) {
				echo '<li>' . esc_html( ltrim( $suffix, '_' ) ) . ': ' . (int) $count . '</li>';
			}
			echo '</ul></details>';
		}
		if ( MmoGame_Admin_History::collaborative( $game ) ) {
			echo '<p><a class="button" href="' . esc_url( mmogame_collab_admin_url( $id, $period ) ) . '">' .
				esc_html__( 'Collaborative Quiz report and CSV', 'octopus-learning-games' ) . '</a></p>';
		}
		mmogame_render_learning_dashboard( $game, $period, $counts );
		mmogame_render_research_export( $game, $period, $counts );
		$grades = $store->grades( $id, $period );
		echo '<form method="post" action="' . esc_url( admin_url('admin-post.php') ) . '">';
		wp_nonce_field( 'mmogame_export_grades_' . $id . '_' . $period, 'mmogame_nonce' );
		echo '<input type="hidden" name="action" value="mmogame_export_grades"><input type="hidden" name="mmogameid" value="' . esc_attr( (string) $id ) .
			'"><input type="hidden" name="numgame" value="' . esc_attr( (string) $period ) . '">';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Export grades CSV', 'octopus-learning-games' ) . '</button></p></form>';
		if ( ! $grades ) {
			echo '<p>' . esc_html__( 'No common grade records for this session. Some collaborative modes have separate reports.', 'octopus-learning-games' ) . '</p>';
		} else {
			$columns = array( 'id'=>__('Grade ID','octopus-learning-games'), 'auserid'=>__('Player ID','octopus-learning-games'),
				'nickname'=>__('Nickname','octopus-learning-games'), 'avatar'=>__('Avatar','octopus-learning-games'),
				'grade'=>__('Grade','octopus-learning-games'), 'countmastered'=>__('Mastered','octopus-learning-games'),
				'timemodified'=>__('Modified','octopus-learning-games') );
			echo '<table class="widefat striped"><thead><tr>';
			foreach ( $columns as $label ) {
				echo '<th>' . esc_html( $label ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $grades as $g ) {
				echo '<tr>';
				foreach ( $columns as $key=>$label ) {
					echo '<td>';
					if ( 'avatar' === $key ) {
						if ( ! empty( $g->directory ) && ! empty( $g->filename ) ) {
							$avatar = plugins_url('shared/assets/avatars/' . sanitize_file_name($g->directory) . '/' . sanitize_file_name($g->filename), MMOGAME_PLUGIN_FILE);
							echo '<img src="' . esc_url($avatar) . '" alt="" class="mmogame-grade-avatar">';
						}
					} elseif ( 'timemodified' === $key ) {
						echo esc_html( (int) $g->timemodified > 0 ? wp_date( get_option('date_format') . ' ' . get_option('time_format'), (int) $g->timemodified ) : '–' );
					} else {
						echo esc_html( (string) ( $g->$key ?? '' ) );
					}
					echo '</td>';
				}
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
	} catch ( Throwable $exception ) {
		echo '<p class="notice notice-error">' . esc_html__( 'Unable to read game history. Check the database upgrade and retry.', 'octopus-learning-games' ) . '</p>';
	}
	echo '</div>';
}

/** Export only one authorized game/period, with authorization before database access. */
function mmogame_export_grades_from_request(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to export grades.', 'octopus-learning-games' ) );
	}
	$id = MmoGame_Admin_History::number( filter_var( wp_unslash( $_POST['mmogameid'] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]*)$/D' ) ) ) );
	$period = MmoGame_Admin_History::number( filter_var( wp_unslash( $_POST['numgame'] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]*)$/D' ) ) ) );
	if ( ! $id || null === $period ) {
		wp_die( esc_html__( 'Invalid game or session.', 'octopus-learning-games' ) );
	}
	check_admin_referer( 'mmogame_export_grades_' . $id . '_' . $period, 'mmogame_nonce' );
	$store = new MmoGame_Admin_History();
	$stream = null;
	try {
		// Prepare before sending headers. The game lock protects against
		// cooperating writers and lifecycle changes during report capture.
		$result = $store->locked( $id, function () use ( $store, $id, $period, &$stream ): array {
			$game = $store->game( $id );
			if ( ! $game || ! array_key_exists( $period, $store->periods( $game ) ) ) {
				return array( 'errorcode'=>'invalid_period' );
			}
			$stream = fopen( 'php://temp/maxmemory:2097152', 'w+b' );
			if ( ! $stream ) {
				throw new RuntimeException( 'Cannot prepare export' );
			}
			MmoGame_Admin_History::grade_csv( $stream, $game, $period, $store->grades( $id, $period ) );
			if ( ! rewind( $stream ) ) {
				throw new RuntimeException( 'Cannot rewind export' );
			}
			return array( 'ok'=>true );
		} );
		if ( empty( $result['ok'] ) ) {
			throw new RuntimeException( 'Export unavailable' );
		}
	} catch ( Throwable $exception ) {
		// Release our only reference to the private temporary stream.
		unset( $stream );
		wp_die( esc_html__( 'Could not export this session. Refresh and retry.', 'octopus-learning-games' ) );
	}
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="olg-grades-' . $id . '-session-' . $period . '.csv"' );
	header( 'X-Content-Type-Options: nosniff' );
	fpassthru( $stream );
	unset( $stream );
	exit;
}

/** Human-facing labels only. Dataset keys and CSV headers remain stable. */
function mmogame_research_dataset_labels(): array {
    return MmoGame_Learning_Dashboard_View::labels() + [
        'learning_events'=>__('Recorded learning events','octopus-learning-games'),
        'question_stats'=>__('Question statistics','octopus-learning-games'),
        'quiz_attempts'=>__('Quiz attempts','octopus-learning-games'),
        'hangman_attempts'=>__('Hangman attempts','octopus-learning-games'),
        'hangman_series'=>__('Hangman series','octopus-learning-games'),
        'anagram_attempts'=>__('Anagram attempts','octopus-learning-games'),
        'anagram_rounds'=>__('Anagram rounds','octopus-learning-games'),
        'anagram_shared_words'=>__('Anagram shared words','octopus-learning-games'),
        'anagram_shared_seats'=>__('Anagram shared seats','octopus-learning-games'),
        'crossword_rounds'=>__('Crossword rounds','octopus-learning-games'),
        'crossword_members'=>__('Crossword participants','octopus-learning-games'),
        'pwn_rounds'=>__('PWN rounds','octopus-learning-games'),
        'pwn_members'=>__('PWN participants','octopus-learning-games'),
        'snakes_rounds'=>__('Snakes rounds','octopus-learning-games'),
        'snakes_members'=>__('Snakes participants','octopus-learning-games'),
        'syllable_rounds'=>__('Syllable rounds','octopus-learning-games'),
        'syllable_members'=>__('Syllable participants','octopus-learning-games'),
        'wordsearch_rounds'=>__('WordSearch rounds','octopus-learning-games'),
        'wordsearch_members'=>__('WordSearch participants','octopus-learning-games'),
        'crossword_words'=>__('Crossword words','octopus-learning-games'),
        'syllable_targets'=>__('Syllable targets','octopus-learning-games'),
        'wordsearch_targets'=>__('WordSearch targets','octopus-learning-games'),
        'anagram_race_submissions'=>__('Anagram race submissions','octopus-learning-games'),
    ];
}

/** Display research exports alongside grades, including historic sessions. */
function mmogame_render_research_export( stdClass $game, int $period, array $counts ): void {
    $id = (int)$game->id;
    $datasets = MmoGame_Admin_Research_Reports::datasets($game,$counts);
    echo '<h3>' . esc_html__('Research data (CSV)','octopus-learning-games') . '</h3>';
    mmogame_render_learning_event_setting($id,$period);
    echo '<p>' . esc_html__('Exports use internal player IDs, not account names. Data from a current session may be incomplete. Each file describes stored records, not necessarily completed attempts.','octopus-learning-games') . '</p>';
    if (isset($datasets['learning_player_items'])) {
        echo '<p>' . esc_html__('Learning reports describe repeated individual answers within this session (Quiz, Hangman and individual Anagram). Skip, timeout, incomplete and ambiguous records are reported separately; they are not retention-test results.','octopus-learning-games') . '</p>';
    }
    if (isset($datasets['event_player_items'])) {
        echo '<p>' . esc_html__('Event reports use recorded accepted actions only. Shared contexts and unlinked moves are not individual item transitions. Recording may have been off for part of this session; the audit reports observed counts and denominators, not recording coverage.','octopus-learning-games') . '</p>';
    }
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('mmogame_export_research_' . $id . '_' . $period,'mmogame_nonce');
    echo '<input type="hidden" name="action" value="mmogame_export_research"><input type="hidden" name="mmogameid" value="' . esc_attr( (string) $id ) .
        '"><input type="hidden" name="numgame" value="' . esc_attr( (string) $period ) . '">';
    echo '<label for="mmogame-research-dataset">' . esc_html__('Dataset','octopus-learning-games') . '</label> ';
    echo '<select name="dataset" id="mmogame-research-dataset">';
    $dataset_labels = mmogame_research_dataset_labels();
    foreach ($datasets as $dataset=>$info) {
        $label = $dataset_labels[$dataset] ?? str_replace('_',' ',$dataset);
        if (!empty($info['event_aggregate'])) {
            /* translators: %d: number of recorded events before aggregation. */
            $format = __('%d recorded events (aggregated)','octopus-learning-games');
        } elseif (!empty($info['aggregate'])) {
            /* translators: %d: number of source attempts before aggregation. */
            $format = __('%d source attempts (aggregated)','octopus-learning-games');
        } elseif ($info['projected']) {
            /* translators: %d: number of source records before expansion. */
            $format = __('%d source records (expanded)','octopus-learning-games');
        } else {
            /* translators: %d: number of stored records. */
            $format = __('%d stored records','octopus-learning-games');
        }
        $label .= ' — ' . sprintf($format,$info['source_records']);
        echo '<option value="' . esc_attr($dataset) . '">' . esc_html($label) . '</option>';
    }
    echo '</select> <button type="submit" class="button button-primary">' . esc_html__('Export research CSV','octopus-learning-games') . '</button></form>';
}

/** No public route; prepare the full scoped export before emitting headers. */
function mmogame_export_research_from_request(): void {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission to export research data.','octopus-learning-games'));
    }
    $id = MmoGame_Admin_History::number( filter_var( wp_unslash($_POST['mmogameid'] ?? ''), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]*)$/D' ) ) ) );
    $period = MmoGame_Admin_History::number( filter_var( wp_unslash($_POST['numgame'] ?? ''), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]*)$/D' ) ) ) );
    $dataset = filter_var( wp_unslash($_POST['dataset'] ?? ''), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^[a-z_]{1,60}$/D' ) ) );
    if (!$id || null === $period || !is_string($dataset) || !preg_match('/^[a-z_]{1,60}$/D',$dataset)) {
        wp_die(esc_html__('Invalid game, session or dataset.','octopus-learning-games'));
    }
    check_admin_referer('mmogame_export_research_' . $id . '_' . $period,'mmogame_nonce');
    $store = new MmoGame_Admin_Research_Reports();
    $stream = null;
    try {
        $result = $store->locked($id,static function() use ($store,$id,$period,$dataset,&$stream): array {
            $game = $store->game($id);
            if (!$game) {
                return ['errorcode'=>'invalid_game'];
            }
            $stream = fopen('php://temp/maxmemory:2097152','w+b');
            if (!$stream) {
                throw new RuntimeException('Cannot prepare research export');
            }
            $store->research_csv($stream,$game,$period,$dataset);
            if (!rewind($stream)) {
                throw new RuntimeException('Cannot rewind research export');
            }
            return ['ok'=>true];
        });
        if (empty($result['ok'])) {
            throw new RuntimeException('Research export unavailable');
        }
    } catch (Throwable $exception) {
        // Release the private temporary stream on failure as well.
        unset($stream);
        wp_die(esc_html__('Could not export this dataset. Refresh and retry.','octopus-learning-games'));
    }
    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="olg-' . $dataset . '-' . $id . '-session-' . $period . '.csv"');
    header('X-Content-Type-Options: nosniff');
    fpassthru($stream);
    unset($stream);
    exit;
}

/** Additional event capture is an explicit site-wide administrator choice. */
function mmogame_render_learning_event_setting(int $id,int $period): void {
    if (!mmogame_learning_events_schema_ready()) {
        echo '<p>' . esc_html__('Learning event recording unavailable until the database upgrade succeeds.','octopus-learning-games') . '</p>';
        return;
    }
    $enabled=mmogame_learning_events_enabled();
    echo '<p><strong>' . esc_html__('Additional learning event recording (site-wide):','octopus-learning-games') . '</strong> ' .
        esc_html($enabled?__('Enabled','octopus-learning-games'):__('Disabled','octopus-learning-games')) . '</p>';
    echo '<p>' . esc_html__('Records future accepted actions in the supported games using internal player IDs. No historic backfill or raw answers. Enable only when appropriate for your classroom data collection. Disabling does not erase existing events.','octopus-learning-games') . '</p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('mmogame_set_learning_events','mmogame_nonce');
    echo '<input type="hidden" name="action" value="mmogame_set_learning_events"><input type="hidden" name="mmogameid" value="' . esc_attr( (string) $id ) .
        '"><input type="hidden" name="numgame" value="' . esc_attr( (string) $period ) . '">';
    echo '<button class="button" type="submit" name="recording" value="' . ($enabled?'0':'1') . '">' .
        esc_html($enabled?__('Disable additional recording','octopus-learning-games'):__('Enable additional recording','octopus-learning-games')) . '</button></form>';
}

function mmogame_set_learning_events_from_request(): void {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission to change event recording.','octopus-learning-games'));
    }
    check_admin_referer('mmogame_set_learning_events','mmogame_nonce');
    $value=filter_var( wp_unslash($_POST['recording']??''), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^[01]$/D' ) ) );
    if (!is_string($value) || !in_array($value,['0','1'],true) || ($value==='1' && !mmogame_learning_events_schema_ready())) {
        wp_die(esc_html__('Invalid recording setting or database schema.','octopus-learning-games'));
    }
    update_option('mmogame_learning_events_enabled',$value,false);
    if ((string)get_option('mmogame_learning_events_enabled','0')!==$value) {
        wp_die(esc_html__('Could not save event recording setting.','octopus-learning-games'));
    }
    $id=MmoGame_Admin_History::number( filter_var( wp_unslash($_POST['mmogameid']??'0'), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]*)$/D' ) ) ) );
    $period=MmoGame_Admin_History::number( filter_var( wp_unslash($_POST['numgame']??'0'), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]*)$/D' ) ) ) );
    wp_safe_redirect(add_query_arg(['page'=>'mmogame-grades','mmogameid'=>$id??0,'numgame'=>$period??0],admin_url('admin.php')));
    exit;
}
