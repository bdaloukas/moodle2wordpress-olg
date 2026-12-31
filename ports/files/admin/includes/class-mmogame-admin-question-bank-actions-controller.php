<?php
/**
 * Handles submitted actions for the Octopus Learning Games question bank admin pages.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Processes create, update and delete actions for Octopus Learning Games admin records.
 */
abstract class MmoGame_Admin_Question_Bank_Actions_Controller extends MmoGame_Admin_Question_Bank_Tables_Controller {
		/**
		 * Save an Octopus Learning Games record from the submitted admin form.
		 *
		 * @return void
		 */
	public function save_mmogame_from_request(): void {
		$this->assert_access();

		check_admin_referer( 'mmogame_save_main', 'mmogame_nonce' );
		if ( ! mmogame_feedback_schema_ready() ) {
			wp_die( esc_html__( 'Octopus Learning Games database upgrade failed. Check the database permissions.', 'octopus-learning-games' ) );
		}

		$id = MmoGame_Admin_History::number( filter_var( wp_unslash( $_POST['id'] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]*)$/D' ) ) ) );
		$expected_period = MmoGame_Admin_History::number( filter_var( wp_unslash( $_POST['numgame'] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]*)$/D' ) ) ) );
		if ( null === $id || ( $id > 0 && null === $expected_period ) ) {
			$this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Invalid Octopus Learning Games entry.', 'octopus-learning-games' ) );
		}
		$name          = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$qbank         = isset( $_POST['qbank'] ) ? sanitize_text_field( wp_unslash( $_POST['qbank'] ) ) : '';
		$qbankparams   = isset( $_POST['qbankparams'] ) ? sanitize_text_field( wp_unslash( $_POST['qbankparams'] ) ) : '';
		$subcategories = isset( $_POST['subcategories'] ) ? absint( wp_unslash( $_POST['subcategories'] ) ) : 0;
		$numgame       = $id > 0 ? $expected_period : 1;
		$type          = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : '';
		$mode          = isset( $_POST['mode'] ) ? sanitize_text_field( wp_unslash( $_POST['mode'] ) ) : '';
		$kinduser      = isset( $_POST['kinduser'] ) ? sanitize_text_field( wp_unslash( $_POST['kinduser'] ) ) : '';
		$selection     = isset( $_POST['selection'] ) ? sanitize_key( wp_unslash( $_POST['selection'] ) ) : 'heuristic';
		$enabled       = isset( $_POST['enabled'] ) ? absint( wp_unslash( $_POST['enabled'] ) ) : 0;
		$striptags     = isset( $_POST['striptags'] ) ? absint( wp_unslash( $_POST['striptags'] ) ) : 0;

		$data          = array(
			'name'          => $name,
			'qbank'         => $qbank,
			'qbankparams'   => $qbankparams,
			'subcategories' => $subcategories,
			'modeparams'    => '',
			'numgame'       => $numgame,
			'type'          => $type,
			'mode'          => $mode,
			'kinduser'      => $kinduser,
			'selection'     => $selection,
			'enabled'       => $enabled,
			'striptags'     => $striptags,
			'specificfeedback' => isset( $_POST['specificfeedback'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['specificfeedback'] ) ) ? 1 : 0,
		);
		$allowed_qbank     = array( 'WordPress' );
		$allowed_type      = array( 'quiz', 'hangman', 'anagram', 'crossword', 'pwn', 'snakes', 'syllable', 'wordsearch' );
		$allowed_mode      = 'hangman' === $data['type'] && mmogame_hangman_modes_ready() ? array( 'alone', 'aduel', 'split', 'step' ) : array( 'alone', 'aduel', 'split' );
		if ( 'crossword' === $data['type'] ) { $allowed_mode = MmoGame_Crossword_Rules::MODES; }
        if ( 'pwn' === $data['type'] ) { $allowed_mode = array_keys(MmoGame_Pwn_Options::MODES); }
        if ( 'snakes' === $data['type'] ) { $allowed_mode = array_keys(MmoGame_Snakes_Options::MODES); }
        if ( 'syllable' === $data['type'] ) { $allowed_mode = array_keys(MmoGame_Syllable_Options::MODES); }
        if ( 'anagram' === $data['type'] && mmogame_anagram_shared_schema_ready() ) { $allowed_mode = array_merge($allowed_mode,array_keys(MmoGame_Anagram_Shared_Rules::MODES)); }
        if ('quiz' === $data['type'] && mmogame_quiz_collaboration_enabled()) { $allowed_mode=array_merge($allowed_mode,\OLG\Collaboration\Engine::MODES); }
        $existing_collab_edit=$id>0 ? $this->get_mmogame_row($id) : null;
        $can_disable_collab=$existing_collab_edit && $existing_collab_edit->type==='quiz' &&
            in_array($existing_collab_edit->mode,\OLG\Collaboration\Engine::MODES,true) &&
            $data['type']==='quiz' && $data['mode']===$existing_collab_edit->mode && !$data['enabled'];
        if ($can_disable_collab) { $allowed_mode[]=$data['mode']; }

        if ( 'wordsearch' === $data['type'] ) { $allowed_mode = array_keys(MmoGame_WordSearch_Options::MODES); }
		$allowed_kinduser  = array( 'guid' );
		$allowed_selection = array( 'heuristic', 'irt' );
		if ( ! in_array( $data['qbank'], $allowed_qbank, true ) ) {
			$data['qbank'] = 'WordPress';
		}
		if ( ! in_array( $data['type'], $allowed_type, true ) ) {
			$data['type'] = 'quiz';
		}
		if ( ! in_array( $data['mode'], $allowed_mode, true ) ) {
            if ('quiz' === $data['type'] && in_array($data['mode'],\OLG\Collaboration\Engine::MODES,true)) {
                $this->redirect_with_notice(self::SLUG_MAIN,'error',__('Quiz collaboration is disabled or requires its schema upgrade.','octopus-learning-games'));
            }
            if ('wordsearch' === $data['type']) {
                $this->redirect_with_notice(self::SLUG_MAIN,'error',__('WordSearch mode is not available.','octopus-learning-games'));
            }
            if ('syllable' === $data['type']) {
                $this->redirect_with_notice(self::SLUG_MAIN,'error',__('Syllable mode is not available.','octopus-learning-games'));
            }
            if ('snakes' === $data['type']) {
                $this->redirect_with_notice(self::SLUG_MAIN,'error',__('Snakes mode is not available.','octopus-learning-games'));
            }
			if ( 'pwn' === $data['type'] ) {
                $this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'PWN mode is not available.', 'octopus-learning-games' ) );
            }
			if ( 'crossword' === $data['type'] ) {
				$this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Crossword mode is not available.', 'octopus-learning-games' ) );
			}
			if ( 'anagram' === $data['type'] ) {
				$this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Anagram mode is not available in this version.', 'octopus-learning-games' ) );
			}
			$data['mode'] = 'alone';
		}
		if ( ! in_array( $data['kinduser'], $allowed_kinduser, true ) ) {
			$data['kinduser'] = 'guid';
		}
		if ( ! in_array( $data['selection'], $allowed_selection, true ) ) {
			$data['selection'] = 'heuristic';
		}
        if ('quiz' === $data['type'] && in_array($data['mode'],\OLG\Collaboration\Engine::MODES,true)) {
            if ((!mmogame_quiz_collaboration_enabled() && !$can_disable_collab) || (int)$data['qbankparams']<=0) {
                $this->redirect_with_notice(self::SLUG_MAIN,'error',__('Quiz collaboration requires development mode and a question category.','octopus-learning-games'));
            }
            $data['numgame']=max(1,(int)$data['numgame']);$data['striptags']=1;$data['subcategories']=1;
            if($data['mode']!=='arguegraph')$data['selection']='heuristic';
        }
		if ( 'hangman' === $data['type'] ) {
			if ( ! mmogame_hangman_schema_ready() ) {
				$this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Hangman database upgrade failed. Check database permissions.', 'octopus-learning-games' ) );
			}
			if ( (int) $data['qbankparams'] <= 0 ) {
				$this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Please select a question category.', 'octopus-learning-games' ) );
			}
			if ( 'alone' !== $data['mode'] && ! mmogame_hangman_modes_ready() ) {
				$this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Hangman modes database upgrade required.', 'octopus-learning-games' ) );
			}
			$data['selection'] = 'heuristic';
			$data['numgame'] = max( 1, (int) $data['numgame'] );
			$data['striptags'] = 1;
			$data['specificfeedback'] = 0;
		}
		if ( 'crossword' === $data['type'] ) {
            if ( ! mmogame_crossword_schema_ready() || (int) $data['qbankparams'] <= 0 ) {
                $this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Crossword needs its database upgrade and a question category.', 'octopus-learning-games' ) );
            }
            $data['selection']='heuristic';
            $data['numgame']=max(1,(int)$data['numgame']);
            $data['striptags']=1;
            $data['specificfeedback']=0;
            $words=isset($_POST['crosswordwords'])?absint(wp_unslash($_POST['crosswordwords'])):4;
            $seats=isset($_POST['crosswordseats'])?absint(wp_unslash($_POST['crosswordseats'])):2;
            $data['modeparams']=wp_json_encode(array('words'=>max(2,min(8,$words)), 'seats'=>max(2,min(8,$seats))));
        }
        if ('wordsearch' === $data['type']) {
            if (!mmogame_wordsearch_schema_ready() || (int)$data['qbankparams']<=0) {
                $this->redirect_with_notice(self::SLUG_MAIN,'error',__('WordSearch requires its database upgrade and a question category.','octopus-learning-games'));
            }
            $data['selection']='heuristic';
            $data['striptags']=1;
            $data['specificfeedback']=0;
            $data['numgame']=max(1,(int)$data['numgame']);
            try {
                $cfg=MmoGame_WordSearch_Options::get($data['mode']);
                foreach (MmoGame_WordSearch_Options::VALUES+['seats'=>[]] as $key=>$unused) {
                    if (!isset($_POST['wordsearch_'.$key])) { continue; }
                    $value=filter_var(wp_unslash($_POST['wordsearch_'.$key]), FILTER_VALIDATE_REGEXP, ['options'=>['regexp'=>'/^[1-9]$/D']]);
                    if (!is_string($value)) {
                        throw new InvalidArgumentException('Invalid WordSearch setting');
                    }
                    $cfg[$key]=(int)$value;
                }
                $data['modeparams']=wp_json_encode(MmoGame_WordSearch_Options::get($data['mode'],wp_json_encode($cfg)));
            } catch (Throwable $e) {
                $this->redirect_with_notice(self::SLUG_MAIN,'error',__('Invalid WordSearch settings.','octopus-learning-games'));
            }
        }
        if ('syllable' === $data['type']) {
            if (!mmogame_syllable_schema_ready() || (int)$data['qbankparams']<=0) {
                $this->redirect_with_notice(self::SLUG_MAIN,'error',__('Syllable requires its database upgrade and a question category.','octopus-learning-games'));
            }
            $data['selection']='heuristic';
            $data['striptags']=1;
            $data['specificfeedback']=0;
            $data['numgame']=max(1,(int)$data['numgame']);
            try {
                $cfg=MmoGame_Syllable_Options::get($data['mode']);
                foreach (MmoGame_Syllable_Options::VALUES+['seats'=>[]] as $key=>$unused) {
                    if (!isset($_POST['syllable_'.$key])) { continue; }
                    $value=filter_var(wp_unslash($_POST['syllable_'.$key]), FILTER_VALIDATE_REGEXP, ['options'=>['regexp'=>'/^[1-9]$/D']]);
                    if (!is_string($value)) {
                        throw new InvalidArgumentException('Invalid Syllable setting');
                    }
                    $cfg[$key]=(int)$value;
                }
                $data['modeparams']=wp_json_encode(MmoGame_Syllable_Options::get($data['mode'],wp_json_encode($cfg)));
            } catch (Throwable $e) {
                $this->redirect_with_notice(self::SLUG_MAIN,'error',__('Invalid Syllable settings.','octopus-learning-games'));
            }
        }
        if ('snakes' === $data['type']) {
            if (!mmogame_snakes_schema_ready() || (int)$data['qbankparams']<=0) {
                $this->redirect_with_notice(self::SLUG_MAIN,'error',__('Snakes requires its database upgrade and a question category.','octopus-learning-games'));
            }
            $data['selection']='heuristic';
            $data['striptags']=1;
            $data['numgame']=max(1,(int)$data['numgame']);
            try {
                $cfg=MmoGame_Snakes_Options::get($data['mode']);
                foreach (MmoGame_Snakes_Options::VALUES+['seats'=>[]] as $key=>$unused) {
                    if (!isset($_POST['snakes_'.$key])) { continue; }
                    $value=filter_var(wp_unslash($_POST['snakes_'.$key]), FILTER_VALIDATE_REGEXP, ['options'=>['regexp'=>'/^(0|[1-9][0-9]{0,2})$/D']]);
                    if (!is_string($value)) {
                        throw new InvalidArgumentException('Invalid Snakes setting');
                    }
                    $cfg[$key]=(int)$value;
                }
                foreach (['links','insets'] as $key) {
                    if (isset($_POST['snakes_'.$key])) {
                        $value=filter_var( wp_unslash($_POST['snakes_'.$key]), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^[0-9LS,\-\s]{0,4096}$/iD' ) ) );
                        if (!is_string($value)) { throw new InvalidArgumentException('Invalid custom board'); }
                        $cfg[$key]=strtoupper(preg_replace('/\s+/','',$value));
                    }
                }
                if ($id>0) {
                    $old=$this->get_mmogame_row($id);
                    if ($old && $old->type==='snakes') {
                        $cfg['picture']=MmoGame_Snakes_Options::get($old->mode,(string)$old->modeparams)['picture'];
                    }
                }
                if (isset($_POST['snakes_remove_picture'])) { $cfg['picture']=''; }
                // PHP supplies the temporary path; never accept a user-selected filesystem path.
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate PHP upload structure, error, actual uploaded path and bounded bytes below; do not rewrite the temporary filename.
                $file=$_FILES['snakes_picture']??null;
                if ($cfg['board']===0 && $file!==null) {
                    if (!is_array($file) || !isset($file['error']) || !is_int($file['error'])) {
                        throw new InvalidArgumentException('Invalid board image');
                    }
                    if ($file['error']!==UPLOAD_ERR_NO_FILE) {
                        $path=$file['tmp_name']??null;
                        if ($file['error']!==UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
                            throw new InvalidArgumentException('Invalid board image');
                        }
                        $size=filesize($path);
                        if ($size===false || $size<1 || $size>2097152) { throw new InvalidArgumentException('Invalid board image size'); }
                        $bytes=file_get_contents($path,false,null,0,2097153);
                        if ($bytes===false || strlen($bytes)>2097152) { throw new InvalidArgumentException('Unreadable board image'); }
                        $cfg['picture']=MmoGame_Snakes_Board::encode($bytes);
                    }
                }
                $data['modeparams']=wp_json_encode(MmoGame_Snakes_Options::get($data['mode'],wp_json_encode($cfg)));
            } catch (Throwable $e) {
                $this->redirect_with_notice(self::SLUG_MAIN,'error',__('Invalid Snakes settings or background.','octopus-learning-games'));
            }
        }
        if ( 'pwn' === $data['type'] ) {
            if ( ! mmogame_pwn_schema_ready() ) {
                $this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'PWN database upgrade required.', 'octopus-learning-games' ) );
            }
            $data['qbank'] = '';
            $data['qbankparams'] = '';
            $data['subcategories'] = 0;
            $data['selection'] = 'heuristic';
            $data['striptags'] = 1;
            $data['specificfeedback'] = 0;
            $data['numgame'] = max(1,(int)$data['numgame']);
            try {
                $options = MmoGame_Pwn_Options::get($data['mode']);
                foreach (array_keys($options) as $key) {
                    if (!isset($_POST['pwn_'.$key])) { continue; }
                    $value = filter_var(wp_unslash($_POST['pwn_'.$key]), FILTER_VALIDATE_REGEXP, ['options'=>['regexp'=>'/^(0|[1-9][0-9]{0,3})$/D']]);
                    if (!is_string($value)) {
                        throw new InvalidArgumentException('Invalid PWN option');
                    }
                    $options[$key] = (int)$value;
                }
                $data['modeparams'] = wp_json_encode(MmoGame_Pwn_Options::get($data['mode'],wp_json_encode($options)));
            } catch (Throwable $e) {
                $this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Invalid PWN settings.', 'octopus-learning-games' ) );
            }
        }
		if ( 'anagram' === $data['type'] ) {
			if ( ! mmogame_anagram_schema_ready() ) {
				$this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Anagram database upgrade incomplete. Existing games remain available.', 'octopus-learning-games' ) );
			}
			if ( (int) $data['qbankparams'] <= 0 ) {
				$this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Please select a question category.', 'octopus-learning-games' ) );
			}
			$data['selection'] = 'heuristic';
			$data['numgame'] = max( 1, (int) $data['numgame'] );
			$data['striptags'] = 1;
			$data['specificfeedback'] = 0;
		}
		$data['enabled']       = ( 1 === (int) $data['enabled'] ) ? 1 : 0;
		$data['striptags']     = ( 1 === (int) $data['striptags'] ) ? 1 : 0;
		$data['subcategories'] = ( 1 === (int) $data['subcategories'] ) ? 1 : 0;
		if ( '' !== $data['qbankparams'] && ! $this->category_exists( (int) $data['qbankparams'] ) ) {
			$this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Invalid QBank params category.', 'octopus-learning-games' ) );
		}
		if ( $id > 0 ) {
			$existing = $this->get_mmogame_row( $id );
            $was_collab=$existing && $existing->type==='quiz' && in_array($existing->mode,\OLG\Collaboration\Engine::MODES,true);
            $is_collab=$data['type']==='quiz' && in_array($data['mode'],\OLG\Collaboration\Engine::MODES,true);
            if (($was_collab || $is_collab) && (!$was_collab || !$is_collab || $existing->mode!==$data['mode'])) {
                $this->redirect_with_notice(self::SLUG_MAIN,'error',__('Create a separate Quiz game to change collaboration mode.','octopus-learning-games'));
            }
            if ($was_collab) {
                // Course setup is immutable for this experimental game; create a new game to change rules.
                foreach (['qbankparams','selection','specificfeedback','kinduser','qbank'] as $setting) {
                    if ((string)$existing->$setting !== (string)$data[$setting]) {
                        $this->redirect_with_notice(self::SLUG_MAIN,'error',__('Create a separate collaborative Quiz to change bank, selection or feedback.','octopus-learning-games'));
                    }
                }
                unset($data['numgame']);
            }

			if ( ! $existing || ( $existing->type !== $data['type'] && ( in_array( $existing->type, array( 'hangman', 'anagram', 'crossword', 'pwn', 'snakes', 'syllable', 'wordsearch' ), true ) || in_array( $data['type'], array( 'hangman', 'anagram', 'crossword', 'pwn', 'snakes', 'syllable', 'wordsearch' ), true ) ) ) ) {
				$this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Create a separate game to change the game type.', 'octopus-learning-games' ) );
			}
            if ( 'wordsearch' === $existing->type && $this->db->get_record_select( 'mmogame_wordsearch_rounds', 'mmogameid=?', array( $id ), 'id' ) ) {
                if ($existing->mode !== $data['mode'] ||
                    MmoGame_WordSearch_Options::get($existing->mode,(string)$existing->modeparams) !== MmoGame_WordSearch_Options::get($data['mode'],$data['modeparams'])) {
                    $this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Create a separate WordSearch game to change rules or mode after play begins.', 'octopus-learning-games' ) );
                }
            }
            if ( 'syllable' === $existing->type && $this->db->get_record_select( 'mmogame_syllable_rounds', 'mmogameid=?', array( $id ), 'id' ) ) {
                if ($existing->mode !== $data['mode'] ||
                    MmoGame_Syllable_Options::get($existing->mode,(string)$existing->modeparams) !== MmoGame_Syllable_Options::get($data['mode'],$data['modeparams'])) {
                    $this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Create a separate Syllable game to change rules or mode after play begins.', 'octopus-learning-games' ) );
                }
            }
            if ( 'snakes' === $existing->type && $this->db->get_record_select( 'mmogame_snakes_rounds', 'mmogameid=?', array( $id ), 'id' ) ) {
                if ($existing->mode !== $data['mode'] ||
                    MmoGame_Snakes_Options::get($existing->mode,(string)$existing->modeparams) !== MmoGame_Snakes_Options::get($data['mode'],$data['modeparams'])) {
                    $this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Create a separate Snakes game to change rules or mode after play begins.', 'octopus-learning-games' ) );
                }
            }
            if ( 'pwn' === $existing->type && $this->db->get_record_select( 'mmogame_pwn_rounds', 'mmogameid=?', array( $id ), 'id' ) ) {
                if ($existing->mode !== $data['mode'] ||
                    MmoGame_Pwn_Options::get($existing->mode,(string)$existing->modeparams) !== MmoGame_Pwn_Options::get($data['mode'],$data['modeparams'])) {
                    $this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Create a separate PWN game to change rules or mode after play begins.', 'octopus-learning-games' ) );
                }
            }
            if ( 'crossword' === $existing->type && ($existing->mode !== $data['mode'] ||
                ( 'splitrace' === $existing->mode && MmoGame_Crossword_Rules::count_seats($existing) !== MmoGame_Crossword_Rules::count_seats((object)$data) ))) {
                $this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Create a separate Crossword game to change its mode or race seat count.', 'octopus-learning-games' ) );
            }
			if ( 'anagram' === $existing->type && $existing->mode !== $data['mode'] ) {
				$this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Create a separate Anagram game to change its mode.', 'octopus-learning-games' ) );
			}
			if ( 'hangman' === $existing->type && $existing->mode !== $data['mode'] ) {
				$this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Create a separate Hangman game to change its mode.', 'octopus-learning-games' ) );
			}
			// Compare with the live row under the shared game lock. Editing the
			// configuration cannot change the active or historical period.
			try {
				$result = ( new MmoGame_Admin_History() )->save_config( $id, $expected_period, (array) $existing, $data );
			} catch ( Throwable $exception ) {
				$result = array( 'errorcode'=>'storage_error' );
			}
			$this->invalidate_game_admin_cache( $id );
			if ( empty( $result['ok'] ) ) {
				$this->redirect_game_change_error( $result );
			}

			$this->redirect_with_notice( self::SLUG_MAIN, 'success', __( 'Octopus Learning Games entry updated.', 'octopus-learning-games' ) );
		}

		wp_cache_delete( 'admin_mmogame_rows', 'mmogame' );

		$inserted = $this->db_insert( $this->table_mmogame, $data );
		if ( false === $inserted ) {
			$this->redirect_with_notice( self::SLUG_MAIN, 'error', __( 'Failed to insert Octopus Learning Games entry: ', 'octopus-learning-games' ) );
		}
		$this->redirect_with_notice( self::SLUG_MAIN, 'success', __( 'Octopus Learning Games entry added.', 'octopus-learning-games' ) );
	}

		/**
		 * Delete an Octopus Learning Games record from the submitted admin form.
		 *
		 * @return void
		 */
	public function delete_mmogame_from_request(): void {
		$this->run_game_change( 'mmogame_delete_main', 'delete', __( 'Octopus Learning Games entry deleted.', 'octopus-learning-games' ) );
	}

	public function disable_mmogame_from_request(): void {
		$this->run_game_change( 'mmogame_disable_main', 'disable', __( 'Game disabled; history retained.', 'octopus-learning-games' ) );
	}

	protected function invalidate_game_admin_cache( int $id ): void {
		foreach ( array( 'admin_mmogame_rows', 'admin_mmogame_row_' . $id,
			'admin_mmogame_state_map', 'admin_mmogame_numgame_options_map', 'mmogame_shortcode_' . $id ) as $key ) {
			wp_cache_delete( $key, 'mmogame' );
		}
	}

	protected function redirect_game_change_error( array $result ): void {
		$messages = $this->get_admin_notice_messages();
		$key = 'game_change_' . ( $result['errorcode'] ?? 'storage_error' );
		$this->redirect_with_notice( self::SLUG_MAIN, 'error', $messages[$key] ?? $messages['game_change_storage_error'] );
	}

	protected function run_game_change( string $nonce, string $command, string $success ): void {
		$this->assert_access();
		check_admin_referer( $nonce, 'mmogame_nonce' );
		$id = MmoGame_Admin_History::number( filter_var( wp_unslash( $_POST['id'] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]*)$/D' ) ) ) );
		$expected = MmoGame_Admin_History::number( filter_var( wp_unslash( $_POST['expected_period'] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]*)$/D' ) ) ) );
		if ( ! $id || null === $expected ) {
			$this->redirect_game_change_error( array( 'errorcode'=>'invalid_game' ) );
		}
		try {
			$result = ( new MmoGame_Admin_History() )->change( $id, $expected, $command );
		} catch ( Throwable $exception ) {
			$result = array( 'errorcode'=>'storage_error' );
		}
		$this->invalidate_game_admin_cache( $id );
		if ( empty( $result['ok'] ) ) {
			$this->redirect_game_change_error( $result );
		}
		$this->redirect_with_notice( self::SLUG_MAIN, 'success', $success );
	}

		/**
		 * Update the enabled status of an Octopus Learning Games entry from the admin request.
		 *
		 * @return void
		 */
	public function hangman_step_from_request(): void {
		$this->assert_access();
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		check_admin_referer( 'mmogame_hangman_step_' . $id, 'mmogame_nonce' );
		$numgame = isset( $_POST['numgame'] ) ? absint( wp_unslash( $_POST['numgame'] ) ) : 0;
		$expected = isset( $_POST['expected'] ) ? absint( wp_unslash( $_POST['expected'] ) ) : 0;
		$command = isset( $_POST['command'] ) ? sanitize_key( wp_unslash( $_POST['command'] ) ) : '';
		$result = array( 'errorcode' => 'schema_pending' );
		if ( mmogame_hangman_modes_ready() && in_array( $command, array( 'start', 'reveal', 'next' ), true ) ) {
			try {
				$service = new MmoGame_Hangman_Service( new MmoGame_Hangman_Store() );
				$result = $service->teacher( $id, $numgame, $expected, $command );
			} catch ( Throwable $exception ) {
				$result = array( 'errorcode' => 'storage_error' );
			}
		}
		foreach ( array( 'admin_mmogame_rows', 'admin_mmogame_row_' . $id, 'admin_mmogame_state_map', 'admin_mmogame_numgame_options_map' ) as $key ) {
			wp_cache_delete( $key, 'mmogame' );
		}
		if ( empty( $result['ok'] ) ) {
			$message = ( 'no_words' === $result['errorcode'] ) ? __( 'No eligible short-answer questions.', 'octopus-learning-games' ) : __( 'Unable to change the Hangman round. Refresh and retry.', 'octopus-learning-games' );
			$this->redirect_with_notice( self::SLUG_MAIN, 'error', $message );
		}
		$this->redirect_with_notice( self::SLUG_MAIN, 'success', __( 'Hangman round updated.', 'octopus-learning-games' ) );
	}

	public function update_mmogame_status_from_request(): void {
		$this->assert_access();
		check_admin_referer( 'mmogame_update_status', 'mmogame_nonce' );
		$value = MmoGame_Admin_History::number( filter_var( wp_unslash( $_POST['state'] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]*)$/D' ) ) ) );
		if ( ! in_array( $value, array( 0, 1 ), true ) ) {
			$this->redirect_game_change_error( array( 'errorcode'=>'invalid_game' ) );
		}
		$this->run_game_change( 'mmogame_update_status', (string) $value, __( 'Octopus Learning Games status updated.', 'octopus-learning-games' ) );
	}

	/** New periods are append-only; selecting history never changes the active period. */
	public function update_mmogame_numgame_from_request(): void {
		$this->assert_access();
		check_admin_referer( 'mmogame_update_numgame', 'mmogame_nonce' );
		if ( 'new' !== filter_var( wp_unslash( $_POST['numgame'] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^new$/D' ) ) ) ) {
			$this->redirect_game_change_error( array( 'errorcode'=>'history_locked' ) );
		}
		$this->run_game_change( 'mmogame_update_numgame', 'new', __( 'New session created; previous history retained.', 'octopus-learning-games' ) );
	}

		/**
		 * Save a question-bank category from the admin request.
		 *
		 * @return void
		 */
	public function save_category_from_request(): void {
		$this->assert_access();

		check_admin_referer( 'mmogame_save_category', 'mmogame_nonce' );

		$id     = isset( $_POST['category_id'] ) ? absint( wp_unslash( $_POST['category_id'] ) ) : 0;
		$name   = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$parent = isset( $_POST['parent'] ) ? absint( wp_unslash( $_POST['parent'] ) ) : 0;
		if ( '' === $name ) {
			$this->redirect_with_notice( self::PAGE_CATEGORIES, 'error', __( 'The category name is required.', 'octopus-learning-games' ) );
		}
		if ( $id > 0 && $id === $parent ) {
			$this->redirect_with_notice( self::PAGE_CATEGORIES, 'error', __( 'A category cannot be its own parent.', 'octopus-learning-games' ) );
		}
		if ( $parent > 0 && $this->is_descendant_category( $parent, $id ) ) {
			$this->redirect_with_notice( self::PAGE_CATEGORIES, 'error', __( 'Invalid parent category.', 'octopus-learning-games' ) );
		}
		if ( $id > 0 ) {
			wp_cache_delete( 'get_category' . $id, 'mmogame' );
			wp_cache_delete( 'category_exists' . $id, 'mmogame' );
			wp_cache_delete( 'get_all_categories', 'mmogame' );
			$updated = $this->db_update(
				$this->table_categories,
				array(
					'name'   => $name,
					'parent' => $parent,
				),
				array(
					'id' => $id,
				)
			);
			if ( false === $updated ) {
				$this->redirect_with_notice( self::PAGE_CATEGORIES, 'error', __( 'Failed to update category: ', 'octopus-learning-games' ) );
			}
			$this->redirect_with_notice( self::PAGE_CATEGORIES, 'success', __( 'Category updated.', 'octopus-learning-games' ) );
		}
		wp_cache_delete( 'get_all_categories', 'mmogame' );
		wp_cache_delete( 'category_has_children' . $parent, 'mmogame' );
		$inserted = $this->db_insert(
			$this->table_categories,
			array(
				'name'   => $name,
				'parent' => $parent,
			)
		);
		if ( false === $inserted ) {
			$this->redirect_with_notice( self::PAGE_CATEGORIES, 'error', __( 'Failed to insert category: ', 'octopus-learning-games' ) );
		}
		$this->redirect_with_notice( self::PAGE_CATEGORIES, 'success', __( 'Category added.', 'octopus-learning-games' ) );
	}

		/**
		 * Delete a question-bank category from the admin request.
		 *
		 * @return void
		 */
	public function delete_category_from_request(): void {
		$this->assert_access();

		check_admin_referer( 'mmogame_delete_category', 'mmogame_nonce' );

		$id = isset( $_POST['category_id'] ) ? absint( wp_unslash( $_POST['category_id'] ) ) : 0;
		if ( $id <= 0 ) {
			$this->redirect_with_notice( self::PAGE_CATEGORIES, 'error', __( 'Invalid category.', 'octopus-learning-games' ) );
		}
		if ( $this->category_has_children( $id ) ) {
			$this->redirect_with_notice( self::PAGE_CATEGORIES, 'error', __( 'Category has child categories. Delete or move them first.', 'octopus-learning-games' ) );
		}
		if ( $this->category_has_questions( $id ) ) {
			$this->redirect_with_notice( self::PAGE_CATEGORIES, 'error', __( 'Category contains questions. Delete or move them first.', 'octopus-learning-games' ) );
		}

		$category = $this->get_category( $id );
		$parent   = $category ? (int) $category->parent : 0;
		if ( $parent > 0 ) {
			wp_cache_delete( 'category_has_children' . $parent, 'mmogame' );
		}
		wp_cache_delete( 'get_category' . $id, 'mmogame' );
		wp_cache_delete( 'category_exists' . $id, 'mmogame' );
		wp_cache_delete( 'get_all_categories', 'mmogame' );
		wp_cache_delete( 'category_has_children' . $id, 'mmogame' );
		wp_cache_delete( 'category_has_questions_' . $id, 'mmogame' );

		$deleted = $this->db_delete( $this->table_categories, array( 'id' => $id ) );
		if ( false === $deleted ) {
			$this->redirect_with_notice( self::PAGE_CATEGORIES, 'error', __( 'Failed to delete category: ', 'octopus-learning-games' ) );
		}
		$this->redirect_with_notice( self::PAGE_CATEGORIES, 'success', __( 'Category deleted.', 'octopus-learning-games' ) );
	}

		/**
		 * Save a question and its answers from the admin request.
		 *
		 * @return void
		 */
    public function save_question_from_request(): void {
        $this->assert_access();
        check_admin_referer( 'mmogame_save_question', 'mmogame_nonce' );
        $question_context = $this->question_notice_context( $_POST );
        if ( ! mmogame_feedback_schema_ready() ) {
            wp_die( esc_html__( 'Octopus Learning Games database upgrade failed. Check the database permissions.', 'octopus-learning-games' ) );
        }
        try {
            $form = MmoGame_Admin_Question_Editor::parse( $_POST );
            global $wpdb;
            $result = (new MmoGame_Admin_Question_Editor_Store( $wpdb ))->save( $form );
        } catch ( MmoGame_Question_Edit_Error $e ) {
            $this->redirect_with_notice( self::PAGE_QUESTIONS, 'error', MmoGame_Admin_Question_Editor::error_message( $e->getMessage() ), $question_context );
        } catch ( Throwable $e ) {
            $this->redirect_with_notice( self::PAGE_QUESTIONS, 'error', MmoGame_Admin_Question_Editor::error_message( 'storage' ), $question_context );
        }
        $messages = array(
            'added'=>__( 'Question added.', 'octopus-learning-games' ),
            'updated'=>__( 'Question updated.', 'octopus-learning-games' ),
            'copied'=>__( 'Question saved as a new question; the original was not changed.', 'octopus-learning-games' ),
            'unchanged'=>__( 'No question changes to save.', 'octopus-learning-games' ),
        );
        $this->redirect_with_notice( self::PAGE_QUESTIONS, 'success', $messages[$result['result']], $question_context );
    }

    /** Delete only an observed, currently unreferenced question. */
    public function delete_question_from_request(): void {
        $this->assert_access();
        check_admin_referer( 'mmogame_delete_question', 'mmogame_nonce' );
        $question_context = $this->question_notice_context( $_POST );
        if ( ! mmogame_feedback_schema_ready() ) {
            wp_die( esc_html__( 'Octopus Learning Games database upgrade failed. Check the database permissions.', 'octopus-learning-games' ) );
        }
        try {
            $raw = filter_var( wp_unslash( $_POST['question_id'] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]*)$/D' ) ) );
            $modified = filter_var( wp_unslash( $_POST['question_modified'] ?? '' ), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]*)$/D' ) ) );
            if ( ! is_string( $raw ) || ! is_string( $modified ) ) throw new MmoGame_Question_Edit_Error( 'invalid' );
            $id = MmoGame_Admin_Question_Editor::id( $raw );
            $modified = MmoGame_Admin_Question_Editor::id( $modified );
            if ( $id <= 0 ) throw new MmoGame_Question_Edit_Error( 'invalid' );
            global $wpdb;
            (new MmoGame_Admin_Question_Editor_Store( $wpdb ))->remove( $id, $modified );
        } catch ( MmoGame_Question_Edit_Error $e ) {
            $this->redirect_with_notice( self::PAGE_QUESTIONS, 'error', MmoGame_Admin_Question_Editor::error_message( $e->getMessage() ), $question_context );
        } catch ( Throwable $e ) {
            $this->redirect_with_notice( self::PAGE_QUESTIONS, 'error', MmoGame_Admin_Question_Editor::error_message( 'storage' ), $question_context );
        }
        $this->redirect_with_notice( self::PAGE_QUESTIONS, 'success', __( 'Question deleted.', 'octopus-learning-games' ), $question_context );
    }
}
