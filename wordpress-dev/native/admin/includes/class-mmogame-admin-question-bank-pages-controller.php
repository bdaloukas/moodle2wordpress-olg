<?php
/**
 * Renders the Octopus Learning Games question bank admin pages.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Displays the main Octopus Learning Games, category and question management pages.
 */
abstract class MmoGame_Admin_Question_Bank_Pages_Controller extends MmoGame_Admin_Question_Bank_Actions_Controller {
		/**
		 * Renders the main Octopus Learning Games admin page with the list and edit form.
		 *
		 * @return void
		 */
	public function render_mmogame_page(): void {
		$this->assert_access();
		$editing_id           = absint( filter_input( INPUT_GET, 'edit', FILTER_SANITIZE_NUMBER_INT ) );
		$editing              = $editing_id > 0 ? $this->get_mmogame_row( $editing_id ) : null;
		$rows                 = $this->get_mmogame_rows();
		$categories_for_qbank = $this->get_all_categories();
		?>
			<div class="wrap">
				<h1><?php echo esc_html__( 'Octopus Learning Games', 'octopus-learning-games' ); ?></h1>
			<?php $this->render_admin_notices(); ?>
				<div class="mmogame-admin-layout mmogame-admin-layout-stacked">
					<div class="mmogame-admin-panel mmogame-admin-panel-list">
						<h2><?php echo esc_html__( 'Existing Octopus Learning Games entries', 'octopus-learning-games' ); ?></h2>
					<?php $this->render_mmogame_table( $rows ); ?>
					</div>
					<div class="mmogame-admin-panel mmogame-admin-panel-form">
						<h2><?php echo $editing ? esc_html__( 'Edit Octopus Learning Games entry', 'octopus-learning-games' ) : esc_html__( 'Add Octopus Learning Games entry', 'octopus-learning-games' ); ?></h2>
						<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'mmogame_save_main', 'mmogame_nonce' ); ?>
							<input type="hidden" name="action" value="mmogame_save_main">
							<input type="hidden" name="id" value="<?php echo esc_attr( (string) ( $editing ? (int) $editing->id : 0 ) ); ?>">
							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><label for="mmogame_name"><?php echo esc_html__( 'Name', 'octopus-learning-games' ); ?></label></th>
									<td>
										<input
											type="text"
											id="mmogame_name"
											name="name"
											class="regular-text"
											value="<?php echo $editing ? esc_attr( (string) $editing->name ) : ''; ?>"
										>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="mmogame_qbank"><?php echo esc_html__( 'QBank', 'octopus-learning-games' ); ?></label></th>
									<td>
									<?php $qbank_value = $editing ? (string) $editing->qbank : 'WordPress'; ?>
										<select id="mmogame_qbank" name="qbank">
											<option value="WordPress" <?php selected( $qbank_value, 'WordPress' ); ?>>WordPress</option>
                                            <option value="" <?php selected( $qbank_value, '' ); ?>><?php echo esc_html__( 'None (PWN)', 'octopus-learning-games' ); ?></option>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="mmogame_qbankparams"><?php echo esc_html__( 'QBank params', 'octopus-learning-games' ); ?></label></th>
									<td>
									<?php $qbankparams_value = $editing ? (string) $editing->qbankparams : ''; ?>
										<select id="mmogame_qbankparams" name="qbankparams">
											<option value=""><?php echo esc_html__( '— Select category —', 'octopus-learning-games' ); ?></option>
										<?php echo wp_kses( $this->render_category_options( $categories_for_qbank, absint( $qbankparams_value ) ), $this->get_allowed_option_html() ); ?>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="mmogame_subcategories"><?php echo esc_html__( 'Subcategories', 'octopus-learning-games' ); ?></label></th>
									<td>
									<?php $subcategories_value = $editing ? (int) $editing->subcategories : 0; ?>
										<select id="mmogame_subcategories" name="subcategories">
											<option value="1" <?php selected( $subcategories_value, 1 ); ?>><?php echo esc_html__( 'Yes', 'octopus-learning-games' ); ?></option>
											<option value="0" <?php selected( $subcategories_value, 0 ); ?>><?php echo esc_html__( 'No', 'octopus-learning-games' ); ?></option>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="mmogame_numgame"><?php echo esc_html__( 'Session', 'octopus-learning-games' ); ?></label></th>
									<td>
										<input
											type="number"
											id="mmogame_numgame"
											name="numgame" readonly
											class="small-text"
											value="<?php echo esc_attr( (string) ( $editing ? (int) $editing->numgame : 1 ) ); ?>"
										>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="mmogame_type"><?php echo esc_html__( 'Type', 'octopus-learning-games' ); ?></label></th>
									<td>
									<?php $type_value = $editing ? (string) $editing->type : 'quiz'; ?>
										<select id="mmogame_type" name="type">
											<option value="quiz" <?php selected( $type_value, 'quiz' ); ?>>quiz</option>
										<?php if ( mmogame_hangman_schema_ready() || 'hangman' === $type_value ) : ?>
										<option value="hangman" <?php selected( $type_value, 'hangman' ); ?>>Hangman</option>
										<?php endif; ?>
										<?php if ( mmogame_anagram_schema_ready() || 'anagram' === $type_value ) : ?>
										<option value="anagram" <?php selected( $type_value, 'anagram' ); ?>>Anagram</option>
										<?php endif; ?>
										<?php if ( mmogame_crossword_schema_ready() || 'crossword' === $type_value ) : ?>
										<option value="crossword" <?php selected( $type_value, 'crossword' ); ?>>Crossword</option>
                                        <?php endif; ?>
                                        <?php if ( mmogame_wordsearch_schema_ready() || 'wordsearch' === $type_value ) : ?>
                                        <option value="wordsearch" <?php selected($type_value,'wordsearch'); ?>>WordSearch</option>
                                        <?php endif; ?>
                                        <?php if ( mmogame_syllable_schema_ready() || 'syllable' === $type_value ) : ?>
                                        <option value="syllable" <?php selected($type_value,'syllable'); ?>>Syllable</option>
                                        <?php endif; ?>
                                        <?php if ( mmogame_snakes_schema_ready() || 'snakes' === $type_value ) : ?>
                                        <option value="snakes" <?php selected($type_value,'snakes'); ?>>Snakes</option>
                                        <?php endif; ?>
                                        <?php if ( mmogame_pwn_schema_ready() || 'pwn' === $type_value ) : ?>
                                        <option value="pwn" <?php selected( $type_value, 'pwn' ); ?>>PWN</option>
                                        <?php endif; ?>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="mmogame_mode"><?php echo esc_html__( 'Mode', 'octopus-learning-games' ); ?></label></th>
									<td>
									<?php $mode_value = $editing ? (string) $editing->mode : 'alone'; ?>
										<select id="mmogame_mode" name="mode" data-quiz-collab-modes="<?php echo esc_attr(wp_json_encode(mmogame_quiz_collaboration_enabled()?\OLG\Collaboration\Engine::MODES:(($editing && $type_value==='quiz' && in_array($mode_value,\OLG\Collaboration\Engine::MODES,true))?array($mode_value):array()))); ?>" data-anagram-modes="<?php echo esc_attr(wp_json_encode(mmogame_anagram_shared_schema_ready()?array_keys(MmoGame_Anagram_Shared_Rules::MODES):array())); ?>" data-hangman-modes="<?php echo mmogame_hangman_modes_ready() ? '1' : '0'; ?>" data-wordsearch-modes="<?php echo esc_attr(wp_json_encode(MmoGame_WordSearch_Options::MODES)); ?>" data-syllable-modes="<?php echo esc_attr(wp_json_encode(MmoGame_Syllable_Options::MODES)); ?>" data-snakes-modes="<?php echo esc_attr(wp_json_encode(MmoGame_Snakes_Options::MODES)); ?>" data-pwn-modes="<?php echo esc_attr(wp_json_encode(MmoGame_Pwn_Options::MODES)); ?>">
											<option value="alone" <?php selected( $mode_value, 'alone' ); ?>>alone</option>
											<option value="aduel" <?php selected( $mode_value, 'aduel' ); ?>>aduel</option>
											<option value="split" <?php selected( $mode_value, 'split' ); ?>>split</option>
										<option value="splitrace" <?php selected( $mode_value, 'splitrace' ); ?>>splitrace</option>
										<option value="cooperative" <?php selected( $mode_value, 'cooperative' ); ?>>cooperative</option>
									<?php if ( mmogame_hangman_modes_ready() || mmogame_pwn_schema_ready() || 'step' === $mode_value ) : ?>
									<option value="step" <?php selected( $mode_value, 'step' ); ?>>step</option>
									<?php endif; ?>
                                        <?php foreach (array_diff(array_keys(MmoGame_Pwn_Options::MODES),array('alone','aduel','split','splitrace','cooperative','step')) as $pwn_mode) : ?>
                                            <option value="<?php echo esc_attr($pwn_mode); ?>" <?php selected($mode_value,$pwn_mode); ?>><?php echo esc_html($pwn_mode); ?></option>
                                        <?php endforeach; ?>
                                        <option value="arguegraph" <?php selected($mode_value,"arguegraph"); ?>>arguegraph</option>
                                        </select>
                                        <p id="mmogame_quiz_collaboration_note" class="description" hidden>Shared-screen classroom modes. Use Quiz collaboration to configure enrollment, start, match and stop stations. Public participation requires HTTPS.</p>
                                        <div id="mmogame_wordsearch_note" hidden>
                                        <?php
                                        $wordsearch_cfg=MmoGame_WordSearch_Options::get('split');
                                        if ($editing && $type_value==='wordsearch') {
                                            try { $wordsearch_cfg=MmoGame_WordSearch_Options::get($mode_value,(string)$editing->modeparams); }
                                            catch (Throwable $e) {}
                                        }
                                        $wordsearch_labels=['words'=>'Words per round','directions'=>'Placement directions','seats'=>'Seats'];
                                        ?>
                                        <p class="description"><?php echo esc_html__('Use full-credit literal short answers or single-correct multiple choice. Use 3–16 Greek or Latin letters per answer; accents, spaces and hyphens are removed. A word and its reverse count once. Settings and mode are locked after play starts.','octopus-learning-games'); ?></p>
                                        <?php foreach (MmoGame_WordSearch_Options::VALUES+['seats'=>range(1,9)] as $key=>$values) : ?>
                                            <p>
                                                <label for="mmogame_wordsearch_<?php echo esc_attr($key); ?>"><?php echo esc_html($wordsearch_labels[$key]); ?></label>
                                                <select name="wordsearch_<?php echo esc_attr($key); ?>" id="mmogame_wordsearch_<?php echo esc_attr($key); ?>">
                                                    <?php foreach ($values as $v) : ?>
                                                    <option value="<?php echo esc_attr((string)$v); ?>" <?php selected($wordsearch_cfg[$key],$v); ?>><?php echo esc_html($key==='directions'?([2=>'Right and down',3=>'Right, down and diagonal',8=>'All eight'][$v]):(string)$v); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </p>
                                        <?php endforeach; ?>
                                        <?php if ($editing && $type_value==='wordsearch' && mmogame_wordsearch_schema_ready()) : ?>
                                            <details><summary><?php echo esc_html__('Preview saved eligible words','octopus-learning-games'); ?></summary>
                                            <?php try {
                                                $preview=(new MmoGame_WordSearch_Store())->pool($editing);
                                                echo '<p>'.esc_html(sprintf('%d eligible distinct words (first 50 shown). Save settings and reopen to refresh.',count($preview))).'</p>';
                                                $required=MmoGame_WordSearch_Options::minimum($mode_value,$wordsearch_cfg['seats']);
                                                if (count($preview)<$required) { echo '<p class="notice notice-warning">'.esc_html(sprintf('This mode requires at least %d eligible words.',$required)).'</p>'; }
                                                echo '<table class="widefat striped"><thead><tr><th>Clue</th><th>Grid word</th><th>Letters</th></tr></thead><tbody>';
                                                foreach (array_slice($preview,0,50,true) as $entry) {
                                                    echo '<tr><td>'.esc_html($entry['clue']).'</td><td>'.esc_html($entry['word']).'</td><td>'.
                                                        esc_html((string)count(MmoGame_WordSearch_Unicode::letters($entry['word']))).'</td></tr>';
                                                }
                                                echo '</tbody></table>';
                                            } catch (Throwable $e) { echo '<p>'.esc_html__('Unable to preview saved bank.','octopus-learning-games').'</p>'; } ?>
                                            </details>
                                        <?php endif; ?>
                                        </div>
                                        <div id="mmogame_syllable_note" hidden>
                                        <?php
                                        $syllable_cfg=MmoGame_Syllable_Options::get('split');
                                        if ($editing && $type_value==='syllable') {
                                            try { $syllable_cfg=MmoGame_Syllable_Options::get($mode_value,(string)$editing->modeparams); }
                                            catch (Throwable $e) {}
                                        }
                                        $syllable_labels=['words'=>'Words per round','division'=>'Syllable division','seats'=>'Seats'];
                                        ?>
                                        <p class="description"><?php echo esc_html__('Use full-credit literal short answers or single-correct multiple choice. Manual division: ΚΑ-ΡΑ-ΒΙ. Automatic syllabification is approximate. Settings and mode are locked after play starts.','octopus-learning-games'); ?></p>
                                        <?php foreach (MmoGame_Syllable_Options::VALUES+['seats'=>range(1,9)] as $key=>$values) : ?>
                                            <p>
                                                <label for="mmogame_syllable_<?php echo esc_attr($key); ?>"><?php echo esc_html($syllable_labels[$key]); ?></label>
                                                <select name="syllable_<?php echo esc_attr($key); ?>" id="mmogame_syllable_<?php echo esc_attr($key); ?>">
                                                    <?php foreach ($values as $v) : ?>
                                                    <option value="<?php echo esc_attr((string)$v); ?>" <?php selected($syllable_cfg[$key],$v); ?>><?php echo esc_html($key==='division'?($v===1?'Automatic (prefer marked)':'Marked only'):(string)$v); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </p>
                                        <?php endforeach; ?>
                                        <?php if ($editing && $type_value==='syllable' && mmogame_syllable_schema_ready()) : ?>
                                            <details><summary><?php echo esc_html__('Preview saved question bank and syllables','octopus-learning-games'); ?></summary>
                                            <?php try {
                                                $preview=(new MmoGame_Syllable_Store())->pool($editing);
                                                echo '<p>'.esc_html(sprintf('%d eligible distinct words (first 50 shown). Save settings and reopen to refresh.',count($preview))).'</p>';
                                                echo '<table class="widefat striped"><thead><tr><th>Clue</th><th>Syllables</th><th>Division</th></tr></thead><tbody>';
                                                foreach (array_slice($preview,0,50,true) as $entry) {
                                                    echo '<tr><td>'.esc_html($entry['clue']).'</td><td>'.esc_html(implode(' · ',$entry['parts'])).'</td><td>'.
                                                        esc_html($entry['manual']?'Marked':'Automatic').'</td></tr>';
                                                }
                                                echo '</tbody></table>';
                                            } catch (Throwable $e) { echo '<p>'.esc_html__('Unable to preview saved bank.','octopus-learning-games').'</p>'; } ?>
                                            </details>
                                        <?php endif; ?>
                                        </div>
                                        <div id="mmogame_snakes_note" hidden>
                                        <?php
                                        $snakes_cfg=MmoGame_Snakes_Options::get('split');
                                        if ($editing && $type_value==='snakes') {
                                            try { $snakes_cfg=MmoGame_Snakes_Options::get($mode_value,(string)$editing->modeparams); }
                                            catch (Throwable $e) {}
                                        }
                                        $snakes_labels=['board'=>'Board (0: custom, 1–4: presets)','rules'=>'Snake movement rule (1: wrong answer; 2: landing)',
                                            'goalrule'=>'Finish rule (1: reach; 2: pass)','placement'=>'Question placement (0: auto, 1: above, 2: below)',
                                            'limit'=>'Turn limit (0: unlimited)','cols'=>'Columns','rows'=>'Rows','seats'=>'Seats'];
                                        ?>
                                        <p class="description"><?php echo esc_html__('Snakes uses single-correct multiple choice and literal short answers. Rules and mode are locked after play starts.','octopus-learning-games'); ?></p>
                                        <?php foreach (MmoGame_Snakes_Options::VALUES+['seats'=>range(1,9)] as $key=>$values) : ?>
                                            <p data-snakes-field="<?php echo esc_attr($key); ?>">
                                                <label for="mmogame_snakes_<?php echo esc_attr($key); ?>"><?php echo esc_html($snakes_labels[$key]); ?></label>
                                                <select name="snakes_<?php echo esc_attr($key); ?>" id="mmogame_snakes_<?php echo esc_attr($key); ?>">
                                                    <?php foreach ($values as $v) : ?>
                                                    <option value="<?php echo esc_attr((string)$v); ?>" <?php selected($snakes_cfg[$key],$v); ?>><?php echo esc_html((string)$v); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </p>
                                        <?php endforeach; ?>
                                        <p data-snakes-field="links"><label>Links (L2-13,S6-18)
                                            <input name="snakes_links" maxlength="800" value="<?php echo esc_attr($snakes_cfg['links']); ?>"></label></p>
                                        <p data-snakes-field="insets"><label>Margins (left, top, right, bottom %)
                                            <input name="snakes_insets" maxlength="16" value="<?php echo esc_attr($snakes_cfg['insets']); ?>"></label></p>
                                        <p data-snakes-field="picture"><label>Optional custom image (JPEG or PNG, up to 2 MB; PHP GD required)
                                            <input type="file" name="snakes_picture" accept="image/jpeg,image/png"></label>
                                            <?php if ($snakes_cfg['picture']!=='') : ?><label><input type="checkbox" name="snakes_remove_picture" value="1"> Remove saved image</label><?php endif; ?>
                                        </p>
                                        </div>
                                        <div id="mmogame_pwn_note" hidden>
                                        <?php
                                        $pwn_cfg = MmoGame_Pwn_Options::get('split');
                                        if ($editing && $type_value==='pwn') {
                                            try { $pwn_cfg = MmoGame_Pwn_Options::get($mode_value,(string)$editing->modeparams); }
                                            catch (Throwable $e) { /* Invalid old settings are replaced only on a deliberate save. */ }
                                        }
                                        $pwn_labels = array(
                                            'sum' => __( 'Target sum', 'octopus-learning-games' ),
                                            'height' => __( 'Tiles per column', 'octopus-learning-games' ),
                                            'speed' => __( 'Fall time (milliseconds)', 'octopus-learning-games' ),
                                            'limit' => __( 'Turn limit (0 = automatic)', 'octopus-learning-games' ),
                                            'goal' => __( 'Target points', 'octopus-learning-games' ),
                                            'sequence' => __( 'Number sequence', 'octopus-learning-games' ),
                                            'preview' => __( 'Preview next tile', 'octopus-learning-games' ),
                                            'dual' => __( 'Two players per gamepad', 'octopus-learning-games' ),
                                            'seats' => __( 'Players per screen', 'octopus-learning-games' ),
                                            'layout' => __( 'Board columns (0 = automatic)', 'octopus-learning-games' ),
                                        );
                                        ?>
                                        <p class="description"><?php echo esc_html__('PWN uses numbers, not a question bank. Settings and mode are locked after the first round.','octopus-learning-games'); ?></p>
                                        <?php foreach (MmoGame_Pwn_Options::VALUES + array('seats'=>range(1,9)) as $pwn_key=>$values) : ?>
                                            <p data-pwn-field="<?php echo esc_attr($pwn_key); ?>">
                                            <label for="mmogame_pwn_<?php echo esc_attr($pwn_key); ?>"><?php echo esc_html( $pwn_labels[$pwn_key] ); ?></label>
                                            <select id="mmogame_pwn_<?php echo esc_attr($pwn_key); ?>" name="pwn_<?php echo esc_attr($pwn_key); ?>">
                                                <?php foreach ($values as $value) :
                                                    $label = (string)$value;
                                                    if ($pwn_key==='sequence') { $label = $value ? __( 'Fixed sequence', 'octopus-learning-games' ) : __( 'Random sequence', 'octopus-learning-games' ); }
                                                    if (in_array($pwn_key,array('preview','dual'),true)) { $label = $value ? __( 'Yes', 'octopus-learning-games' ) : __( 'No', 'octopus-learning-games' ); }
                                                ?>
                                                    <option value="<?php echo esc_attr((string)$value); ?>" <?php selected($pwn_cfg[$pwn_key],$value); ?>><?php echo esc_html( $label ); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            </p>
                                        <?php endforeach; ?>
                                        </div>
                                        <div id="mmogame_crossword_note" hidden>
                    <?php $crossword_cfg = $editing ? json_decode((string) $editing->modeparams,true) : array(); ?>
                    <p class="description"><?php echo esc_html__( 'Crossword uses short-answer questions with full-credit literal answers. Only heuristic selection is available.', 'octopus-learning-games' ); ?></p>
                    <label for="mmogame_crosswordwords"><?php echo esc_html__( 'Words per grid', 'octopus-learning-games' ); ?></label>
                    <input type="number" id="mmogame_crosswordwords" name="crosswordwords" min="2" max="8" value="<?php echo esc_attr((string) ($crossword_cfg['words'] ?? 4)); ?>">
                    <span id="mmogame_crossword_race_seats"><label for="mmogame_crosswordseats"><?php echo esc_html__( 'Race seats', 'octopus-learning-games' ); ?></label>
                    <input type="number" id="mmogame_crosswordseats" name="crosswordseats" min="2" max="8" value="<?php echo esc_attr((string) ($crossword_cfg['seats'] ?? 2)); ?>"></span>
                </div>
                <p id="mmogame_anagram_note" class="description" hidden><?php echo esc_html__( 'Anagram uses full-credit short-answer questions. Alone and Split allow retries. ADuel uses rounds of up to four words. Shared races, relay, cooperation and voting use 2–8 local seats (team race: 4–8), selected in the lobby. Only heuristic selection is available.', 'octopus-learning-games' ); ?></p>
										<p id="mmogame_hangman_note" class="description" hidden><?php echo esc_html__( 'Hangman uses short-answer questions. ADuel requires at least four distinct words. Step is controlled by the teacher. IRT and quiz feedback do not apply.', 'octopus-learning-games' ); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="mmogame_selection"><?php echo esc_html__( 'Selection', 'octopus-learning-games' ); ?></label></th>
									<td>
									<?php $selection_value = $editing ? (string) $editing->selection : 'heuristic'; ?>
										<select id="mmogame_selection" name="selection">
											<option value="heuristic" <?php selected( $selection_value, 'heuristic' ); ?>>heuristic</option>
											<option value="irt" <?php selected( $selection_value, 'irt' ); ?>>irt</option>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="mmogame_kinduser"><?php echo esc_html__( 'Kind user', 'octopus-learning-games' ); ?></label></th>
									<td>
									<?php $kinduser_value = $editing ? (string) $editing->kinduser : 'guid'; ?>
										<select id="mmogame_kinduser" name="kinduser">
											<option value="guid" <?php selected( $kinduser_value, 'guid' ); ?>>guid</option>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="mmogame_enabled"><?php echo esc_html__( 'Enabled', 'octopus-learning-games' ); ?></label></th>
									<td>
									<?php $enabled_value = $editing ? (int) $editing->enabled : 1; ?>
										<select id="mmogame_enabled" name="enabled">
											<option value="1" <?php selected( $enabled_value, 1 ); ?>><?php echo esc_html__( 'Yes', 'octopus-learning-games' ); ?></option>
											<option value="0" <?php selected( $enabled_value, 0 ); ?>><?php echo esc_html__( 'No', 'octopus-learning-games' ); ?></option>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="mmogame_striptags"><?php echo esc_html__( 'Strip tags', 'octopus-learning-games' ); ?></label></th>
									<td>
									<?php $striptags_value = $editing ? (int) $editing->striptags : 0; ?>
										<select id="mmogame_striptags" name="striptags">
											<option value="1" <?php selected( $striptags_value, 1 ); ?>><?php echo esc_html__( 'Yes', 'octopus-learning-games' ); ?></option>
											<option value="0" <?php selected( $striptags_value, 0 ); ?>><?php echo esc_html__( 'No', 'octopus-learning-games' ); ?></option>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="mmogame_specificfeedback"><?php echo esc_html__( 'Answer-specific feedback', 'octopus-learning-games' ); ?></label></th>
									<td>
										<?php $specific = $editing ? (int) ( $editing->specificfeedback ?? 1 ) : 1; ?>
										<select id="mmogame_specificfeedback" name="specificfeedback">
											<option value="1" <?php selected( $specific, 1 ); ?>><?php echo esc_html__( 'Yes', 'octopus-learning-games' ); ?></option>
											<option value="0" <?php selected( $specific, 0 ); ?>><?php echo esc_html__( 'No', 'octopus-learning-games' ); ?></option>
										</select>
									</td>
								</tr>
							</table>
						<?php submit_button( $editing ? esc_html__( 'Update Octopus Learning Games entry', 'octopus-learning-games' ) : esc_html__( 'Add Octopus Learning Games entry', 'octopus-learning-games' ) ); ?>
						<?php if ( $editing ) : ?>
								<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG_MAIN ) ); ?>"><?php echo esc_html__( 'Cancel', 'octopus-learning-games' ); ?></a>
							<?php endif; ?>
						</form>
					</div>
				</div>
			</div>
			<?php
	}

		/**
		 * Renders the question category admin page.
		 *
		 * @return void
		 */
	public function render_categories_page(): void {
		$this->assert_access();
		$editing_id          = absint( filter_input( INPUT_GET, 'edit', FILTER_SANITIZE_NUMBER_INT ) );
		$filter_parent_id    = absint( filter_input( INPUT_GET, 'filter_parent', FILTER_SANITIZE_NUMBER_INT ) );
		$editing             = $editing_id > 0 ? $this->get_category( $editing_id ) : null;
		$categories          = $this->get_all_categories();
		$question_counts     = $this->get_category_question_counts();
		$filtered_categories = $categories;

		if ( $filter_parent_id > 0 ) {
			$filtered_categories = array_values(
				array_filter(
					$categories,
					static function ( $category ) use ( $filter_parent_id ): bool {
						return isset( $category->parent ) && (int) $category->parent === $filter_parent_id;
					}
				)
			);
		}
		?>
			<div class="wrap">
				<h1><?php echo esc_html__( 'Octopus Learning Games Categories', 'octopus-learning-games' ); ?></h1>
			<?php $this->render_admin_notices(); ?>
				<div class="mmogame-admin-layout">
					<div class="mmogame-admin-panel mmogame-admin-panel-categories-form">
						<h2><?php echo $editing ? esc_html__( 'Edit category', 'octopus-learning-games' ) : esc_html__( 'Add category', 'octopus-learning-games' ); ?></h2>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'mmogame_save_category', 'mmogame_nonce' ); ?>
							<input type="hidden" name="action" value="mmogame_save_category">
							<input type="hidden" name="category_id" value="<?php echo esc_attr( (string) ( $editing ? (int) $editing->id : 0 ) ); ?>">
							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><label for="mmogame_category_name"><?php echo esc_html__( 'Name', 'octopus-learning-games' ); ?></label></th>
									<td>
										<input
											type="text"
											id="mmogame_category_name"
											name="name"
											class="regular-text"
											maxlength="255"
											required
											value="<?php echo $editing ? esc_attr( (string) $editing->name ) : ''; ?>"
										>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="mmogame_category_parent"><?php echo esc_html__( 'Parent', 'octopus-learning-games' ); ?></label></th>
									<td>
										<select id="mmogame_category_parent" name="parent">
											<option value="0"><?php echo esc_html__( '— No parent —', 'octopus-learning-games' ); ?></option>
										<?php echo wp_kses( $this->render_category_options( $categories, $editing ? (int) $editing->parent : 0, $editing ? (int) $editing->id : 0 ), $this->get_allowed_option_html() ); ?>
										</select>
									</td>
								</tr>
							</table>
						<?php submit_button( $editing ? esc_html__( 'Update Category', 'octopus-learning-games' ) : esc_html__( 'Add Category', 'octopus-learning-games' ) ); ?>
						<?php if ( $editing ) : ?>
								<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_CATEGORIES ) ); ?>"><?php echo esc_html__( 'Cancel', 'octopus-learning-games' ); ?></a>
							<?php endif; ?>
						</form>
					</div>
					<div class="mmogame-admin-panel mmogame-admin-panel-categories-list">
						<h2><?php echo esc_html__( 'Existing categories', 'octopus-learning-games' ); ?></h2>
						<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="mmogame-category-filter-form">
							<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_CATEGORIES ); ?>">
							<label for="mmogame_filter_parent"><strong><?php echo esc_html__( 'Root category', 'octopus-learning-games' ); ?></strong></label>
							<select id="mmogame_filter_parent" name="filter_parent">
								<option value="0"><?php echo esc_html__( '— Show all categories —', 'octopus-learning-games' ); ?></option>
							<?php echo wp_kses( $this->render_category_options( $categories, $filter_parent_id, 0 ), $this->get_allowed_option_html() ); ?>
							</select>
						<?php submit_button( __( 'Filter', 'octopus-learning-games' ), 'secondary', '', false ); ?>
						<?php if ( $filter_parent_id > 0 ) : ?>
								<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_CATEGORIES ) ); ?>"><?php echo esc_html__( 'Reset', 'octopus-learning-games' ); ?></a>
							<?php endif; ?>
						</form>
					<?php $this->render_categories_table( $filtered_categories, $categories, $filter_parent_id, $question_counts ); ?>
					</div>
				</div>
			</div>
			<?php
	}

		/**
		 * Renders the question management admin page.
		 *
		 * @return void
		 */
	public function render_questions_page(): void {
		$this->assert_access();
        $editing_question = null;
        $editing_answers = array();
        $revision = '';
        $editor_error = '';
        try {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only capability-protected navigation; no mutation or export.
            if ( isset( $_GET['edit'] ) ) {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only capability-protected navigation; no mutation or export.
                $raw = filter_var( wp_unslash( $_GET['edit'] ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]*)$/D' ) ) );
                if ( ! is_string( $raw ) ) throw new MmoGame_Question_Edit_Error( 'invalid' );
                $editing_id = MmoGame_Admin_Question_Editor::id( $raw );
                if ( $editing_id <= 0 ) throw new MmoGame_Question_Edit_Error( 'invalid' );
                global $wpdb;
                $snapshot = (new MmoGame_Admin_Question_Editor_Store( $wpdb ))->snapshot( $editing_id );
                if ( ! $snapshot ) throw new MmoGame_Question_Edit_Error( 'stale' );
                $editing_question = $snapshot['question'];
                $editing_answers = $snapshot['answers'];
                $revision = MmoGame_Admin_Question_Editor::revision( $editing_question, $editing_answers );
                if ( count( $editing_answers ) > MmoGame_Admin_Question_Editor::MAX_ROWS ) {
                    $editor_error = __( 'This question has too many answers for the manual editor.', 'octopus-learning-games' );
                }
            }
        } catch ( MmoGame_Question_Edit_Error $e ) {
            $editor_error = MmoGame_Admin_Question_Editor::error_message( $e->getMessage() );
        } catch ( Throwable $e ) {
            $editor_error = MmoGame_Admin_Question_Editor::error_message( 'storage' );
        }
        $answer_rows = max( 4, min( MmoGame_Admin_Question_Editor::MAX_ROWS, count( $editing_answers ) + 1 ) );
		$categories         = $this->get_all_categories();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only capability-protected navigation; no mutation or export.
        $filters = MmoGame_Admin_Question_List::from_request( $_GET );
        $question_page = null;
        $list_error = '';
        if ( null === $filters || ( $filters['category_id'] > 0 &&
            ! in_array( $filters['category_id'], array_map( static fn( $category ) => (int) $category->id, $categories ), true ) ) ) {
            $filters = MmoGame_Admin_Question_List::defaults();
            $list_error = __( 'Invalid question filters. Choose filters again.', 'octopus-learning-games' );
        } else {
            try {
                $question_page = $this->get_questions_page( $filters );
                $filters = $question_page['filters'];
            } catch ( Throwable $e ) {
                $list_error = __( 'Unable to load this question list. Refresh and retry.', 'octopus-learning-games' );
            }
        }
        $type_labels = MmoGame_Admin_Question_List::type_labels();
		?>
			<div class="wrap">
				<h1><?php echo esc_html__( 'Octopus Learning Games Questions', 'octopus-learning-games' ); ?></h1>
			<?php $this->render_admin_notices(); ?>
				<div class="mmogame-admin-layout">
					<div class="mmogame-admin-panel mmogame-admin-panel-questions-form">
						<h2><?php echo $editing_question ? esc_html__( 'Edit question', 'octopus-learning-games' ) : esc_html__( 'Add question', 'octopus-learning-games' ); ?></h2>
                        <?php if ( '' !== $editor_error ) : ?>
                            <p class="notice notice-error"><?php echo esc_html( $editor_error ); ?></p>
                            <a class="button" href="<?php echo esc_url( $this->question_list_url( $filters ) ); ?>"><?php echo esc_html__( 'Cancel', 'octopus-learning-games' ); ?></a>
                        <?php else : ?>
                            <?php if ( $editing_question ) : ?>
                                <p class="description"><?php echo esc_html__( 'Stop games before editing questions. To change a question with saved attempts or statistics, save it as a new question.', 'octopus-learning-games' ); ?></p>
                            <?php endif; ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'mmogame_save_question', 'mmogame_nonce' ); ?>
                        <?php $this->render_question_list_context( $filters ); ?>
							<input type="hidden" name="action" value="mmogame_save_question">
							<input type="hidden" name="question_id" value="<?php echo esc_attr( (string) ( $editing_question ? (int) $editing_question->id : 0 ) ); ?>">
                            <input type="hidden" name="question_revision" value="<?php echo esc_attr( $revision ); ?>">
                            <input type="hidden" name="question_rows" value="<?php echo esc_attr( (string) $answer_rows ); ?>">
							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><label for="mmogame_question_name"><?php echo esc_html__( 'Name', 'octopus-learning-games' ); ?></label></th>
									<td>
										<input
											type="text"
											id="mmogame_question_name"
											name="name"
											class="regular-text"
											maxlength="255"
											required
											value="<?php echo $editing_question ? esc_attr( (string) $editing_question->name ) : ''; ?>"
										>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="mmogame_question_categoryid"><?php echo esc_html__( 'Category', 'octopus-learning-games' ); ?></label></th>
									<td>
										<select id="mmogame_question_categoryid" name="questioncategoryid" required>
											<option value=""><?php echo esc_html__( '— Select category —', 'octopus-learning-games' ); ?></option>
										<?php echo wp_kses( $this->render_category_options( $categories, $editing_question ? (int) $editing_question->questioncategoryid : $filters['category_id'] ), $this->get_allowed_option_html() ); ?>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="mmogame_question_qtype"><?php echo esc_html__( 'Question type', 'octopus-learning-games' ); ?></label></th>
									<td>
									<?php $qtype = $editing_question ? (string) $editing_question->qtype : ( $filters['question_type'] ?: 'multichoice' ); ?>
										<select id="mmogame_question_qtype" name="qtype">
											<?php foreach ( $type_labels as $value => $label ) : ?>
                                            <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $qtype, $value ); ?>><?php echo esc_html( $label ); ?></option>
                                            <?php endforeach; ?>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="mmogame_question_text"><?php echo esc_html__( 'Question text', 'octopus-learning-games' ); ?></label></th>
									<td>
										<textarea
											id="mmogame_question_text"
											name="questiontext"
											class="large-text"
											rows="6"
											required
										><?php echo esc_textarea( $editing_question ? (string) $editing_question->questiontext : '' ); ?></textarea>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="mmogame_question_feedback"><?php echo esc_html__( 'General feedback', 'octopus-learning-games' ); ?></label></th>
									<td>
										<textarea
											id="mmogame_question_feedback"
											name="generalfeedback"
											class="large-text"
											rows="4"
										><?php echo esc_textarea( $editing_question ? (string) $editing_question->generalfeedback : '' ); ?></textarea>
									</td>
								</tr>
							</table>
							<h3><?php echo esc_html__( 'Answers', 'octopus-learning-games' ); ?></h3>
							<p><?php echo esc_html__( 'For multichoice, enter one or more correct answers with fraction 1. For incorrect answers, enter 0.', 'octopus-learning-games' ); ?></p>
							<p><?php echo esc_html__( 'For shortanswer, enter the accepted correct answers with fraction 1.', 'octopus-learning-games' ); ?></p>
							<table class="widefat striped mmogame-answers-table">
								<thead>
									<tr>
										<th class="mmogame-answer-text-column"><?php echo esc_html__( 'Answer text', 'octopus-learning-games' ); ?></th>
										<th class="mmogame-answer-fraction-column"><?php echo esc_html__( 'Fraction', 'octopus-learning-games' ); ?></th>
										<th><?php echo esc_html__( 'Answer-specific feedback', 'octopus-learning-games' ); ?></th>
									</tr>
								</thead>
								<tbody>
								<?php
								$rows = $answer_rows;
								for ( $i = 0; $i < $rows; $i++ ) {
									$answertext = isset( $editing_answers[ $i ] ) ? (string) $editing_answers[ $i ]->answertext : '';
									$fraction   = isset( $editing_answers[ $i ] ) ? (string) $editing_answers[ $i ]->fraction : '0';
									?>
										<tr>
                                            <td>
                                                <input type="hidden" name="answers[<?php echo esc_attr( (string) $i ); ?>][id]" value="<?php echo esc_attr( (string) (int) ( $editing_answers[$i]->id ?? 0 ) ); ?>">
                                                <input
                                                    type="text"
                                                    name="answers[<?php echo esc_attr( (string) (int) $i ); ?>][answertext]"
													class="widefat"
													value="<?php echo esc_attr( $answertext ); ?>"
												>
											</td>
											<td>
												<input
													type="number"
													step="any" min="-1" max="1"
													name="answers[<?php echo esc_attr( (string) (int) $i ); ?>][fraction]"
													class="small-text"
													value="<?php echo esc_attr( $fraction ); ?>"
											>
										</td>
										<td>
											<textarea class="widefat" rows="2" aria-label="<?php echo esc_attr__( 'Answer-specific feedback', 'octopus-learning-games' ); ?>" name="answers[<?php echo esc_attr( (string) $i ); ?>][feedback]"><?php echo esc_textarea( (string) ( $editing_answers[ $i ]->feedback ?? '' ) ); ?></textarea>
										</td>
										</tr>
										<?php
								}
								?>
								</tbody>
							</table>
                            <input type="hidden" name="question_complete" value="1">
                            <p class="submit">
                                <button type="submit" class="button button-primary" name="question_operation" value="save"><?php echo $editing_question ? esc_html__( 'Update Question', 'octopus-learning-games' ) : esc_html__( 'Add Question', 'octopus-learning-games' ); ?></button>
                                <?php if ( $editing_question ) : ?>
                                    <button type="submit" class="button button-secondary" name="question_operation" value="copy"><?php echo esc_html__( 'Save as new question', 'octopus-learning-games' ); ?></button>
                                <?php endif; ?>
                            </p>
							<?php if ( $editing_question ) : ?>
								<a class="button button-secondary" href="<?php echo esc_url( $this->question_list_url( $filters ) ); ?>"><?php echo esc_html__( 'Cancel', 'octopus-learning-games' ); ?></a>
							<?php endif; ?>
						</form>
                        <?php endif; ?>
					</div>
					<div class="mmogame-admin-panel mmogame-admin-panel-questions-list">
						<h2><?php echo esc_html__( 'Existing questions', 'octopus-learning-games' ); ?></h2>
                        <form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="mmogame-filter-form">
                            <input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_QUESTIONS ); ?>">
                            <p>
                                <label for="olg_question_search"><?php echo esc_html__( 'Search questions by name, text or ID', 'octopus-learning-games' ); ?></label><br>
                                <input type="search" class="regular-text" id="olg_question_search" name="question_search" maxlength="<?php echo (int) MmoGame_Admin_Question_List::SEARCH_LENGTH; ?>" value="<?php echo esc_attr( $filters['question_search'] ); ?>">
                            </p>
                            <p>
                                <label for="olg_question_category"><?php echo esc_html__( 'Category', 'octopus-learning-games' ); ?></label>
                                <select id="olg_question_category" name="category_id">
                                    <option value="0"><?php echo esc_html__( '— All categories —', 'octopus-learning-games' ); ?></option>
                                    <?php echo wp_kses( $this->render_category_options( $categories, $filters['category_id'] ), $this->get_allowed_option_html() ); ?>
                                </select>
                            </p>
                            <p>
                                <label for="olg_question_type"><?php echo esc_html__( 'Question type', 'octopus-learning-games' ); ?></label>
                                <select id="olg_question_type" name="question_type">
                                    <option value=""><?php echo esc_html__( 'All question types', 'octopus-learning-games' ); ?></option>
                                    <?php foreach ( $type_labels as $value => $label ) : ?>
                                        <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['question_type'], $value ); ?>><?php echo esc_html( $label ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </p>
                            <p><label><input type="checkbox" name="question_audit" value="1" <?php checked( $filters['question_audit'], 1 ); ?>><?php echo esc_html__( 'Check question quality on this page', 'octopus-learning-games' ); ?></label></p>
                            <?php submit_button( esc_html__( 'Filter', 'octopus-learning-games' ), 'secondary', '', false ); ?>
                            <a class="button" href="<?php echo esc_url( $this->question_list_url( MmoGame_Admin_Question_List::defaults() ) ); ?>"><?php echo esc_html__( 'Clear question filters', 'octopus-learning-games' ); ?></a>
                        </form>
                        <?php if ( '' !== $list_error ) : ?>
                            <p class="notice notice-error"><?php echo esc_html( $list_error ); ?></p>
                        <?php else : ?>
                            <?php $this->render_question_list_navigation( $question_page ); ?>
                            <?php if ( $question_page['quality_error'] ) : ?>
                                <p class="notice notice-error"><?php echo esc_html__( 'Unable to check question quality. Refresh and retry.', 'octopus-learning-games' ); ?></p>
                            <?php elseif ( null !== $question_page['quality'] ) : ?>
                                <?php $this->render_question_quality_summary( $question_page['quality'] ); ?>
                            <?php endif; ?>
                            <?php $this->render_questions_table( $question_page['rows'], $filters, $question_page['quality'] ); ?>
                        <?php endif; ?>
					</div>
				</div>
			</div>
			<?php
	}
}
