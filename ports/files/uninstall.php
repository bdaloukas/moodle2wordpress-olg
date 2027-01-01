<?php
/**
 * Uninstall Octopus Learning Games.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'mmogame_learning_events_enabled' );
$mmogame_delete_data = (int) get_option( 'mmogame_delete_data_on_uninstall', 0 );
if ( 1 !== $mmogame_delete_data ) {
	delete_option( 'mmogame_delete_data_on_uninstall' );
	return;
}
global $wpdb;
$mmogame_tables = array(
	'mmogame',
	'mmogame_aa_avatars',
	'mmogame_aa_colorpalettes',
	'mmogame_aa_grades',
	'mmogame_aa_stats',
	'mmogame_aa_states',
	'mmogame_aa_users',
	'mmogame_aa_users_code',
	'mmogame_aa_users_guid',
	'mmogame_am_aduel_pairs',
	'mmogame_as_heuristic',
	'mmogame_as_irt',
	'mmogame_qb_questioncategories',
	'mmogame_qb_questions',
	'mmogame_qb_questions_answers',
	'mmogame_quiz_attempts',
	'mmogame_hangman_attempts',
	'mmogame_hangman_series',
	'mmogame_wordsearch_members',
	'mmogame_wordsearch_rounds',
	'mmogame_syllable_members',
	'mmogame_syllable_rounds',
	'mmogame_snakes_members',
	'mmogame_snakes_rounds',
	'mmogame_pwn_members',
	'mmogame_pwn_rounds',
	'mmogame_crossword_members',
	'mmogame_crossword_rounds',
	'mmogame_quiz_collaboration',
	'mmogame_quiz_rate',
	'mmogame_learning_events',
	'mmogame_anagram_shared_seats',
	'mmogame_anagram_shared_words',
	'mmogame_anagram_attempts',
	'mmogame_anagram_rounds',
);
foreach ( $mmogame_tables as $mmogame_table ) {
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Required during plugin uninstall to remove this plugin's own custom tables.
	$wpdb->query(
		$wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $mmogame_table )
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
}
delete_option( 'mmogame_delete_data_on_uninstall' );
wp_cache_flush_group( 'mmogame' );
