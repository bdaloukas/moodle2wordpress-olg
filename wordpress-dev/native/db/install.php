<?php
/**
 * WordPress custom table installer.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Installs all custom Octopus Learning Games database tables.
 *
 * @return void
 */
function mmogame_install_all_custom_tables() {
	mmogame_install_tables();
	mmogame_install_tables_quiz();
	mmogame_install_tables_extra();
	mmogame_install_tables_hangman();
	mmogame_install_tables_anagram();
	mmogame_install_tables_crossword();
	mmogame_install_tables_pwn();
	mmogame_install_tables_snakes();
	mmogame_install_tables_syllable();
	mmogame_install_tables_wordsearch();
	mmogame_install_tables_anagram_shared();
	mmogame_install_tables_quiz_collaboration();
	mmogame_install_tables_learning_events();
	mmogame_install_tables_quiz_rate();

	if ( mmogame_verify_feedback_schema() && mmogame_verify_hangman_schema() && mmogame_verify_hangman_modes_schema() && mmogame_verify_anagram_schema() && mmogame_verify_crossword_schema() && mmogame_verify_pwn_schema() && mmogame_verify_snakes_schema() && mmogame_verify_syllable_schema() && mmogame_verify_wordsearch_schema() && mmogame_verify_anagram_shared_schema() && mmogame_verify_quiz_collaboration_schema() && mmogame_verify_learning_events_schema() && mmogame_verify_quiz_rate_schema() ) {
		update_option( 'mmogame_db_version', MMOGAME_DB_VERSION );
	}
}
