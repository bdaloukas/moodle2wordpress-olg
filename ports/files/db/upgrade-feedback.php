<?php
/**
 * Additive schema upgrade for answer-specific quiz feedback.
 * @package OctopusLearningGames
 */
defined( 'ABSPATH' ) || exit;

/** Check the installed columns before marking the migration complete. */
function mmogame_verify_feedback_schema(): bool {
	global $wpdb;
	foreach ( array( 'mmogame' => 'specificfeedback', 'mmogame_qb_questions_answers' => 'feedback' ) as $table => $column ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i WHERE Field = %s', $wpdb->prefix . $table, $column ) );
		if ( $found !== $column ) {
			return false;
		}
	}
	return true;
}

/** Do not enable the new feature before successful schema installation. */
function mmogame_feedback_schema_ready(): bool {
	return version_compare( (string) get_option( 'mmogame_db_version', '0' ), '1.0.11', '>=' );
}

/** Existing active installations upgrade on the first administrator visit. */
function mmogame_upgrade_feedback_schema(): void {
	if ( ! current_user_can( 'manage_options' ) || mmogame_feedback_schema_ready() ) {
		return;
	}
	global $wpdb;
	// Target the 1.0.10 database shipped with plugin 1.0.3. Add only the two new columns.
	if ( '1.0.10' === (string) get_option( 'mmogame_db_version', '0' ) ) {
		$game = $wpdb->prefix . 'mmogame';
		$answers = $wpdb->prefix . 'mmogame_qb_questions_answers';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i WHERE Field = %s', $game, 'specificfeedback' ) ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- Additive migration of an existing plugin-owned table; verified before advancing the schema version.
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN specificfeedback bigint(1) NOT NULL DEFAULT 1', $game ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read actual plugin table metadata during migration verification; cached schema may be stale after DDL.
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i WHERE Field = %s', $answers, 'feedback' ) ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- Additive migration of an existing plugin-owned table; verified before advancing the schema version.
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN feedback longtext NULL', $answers ) );
		}
		if ( mmogame_verify_feedback_schema() ) {
			update_option( 'mmogame_db_version', '1.0.11' );
		}
	}
	if ( ! mmogame_feedback_schema_ready() ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Octopus Learning Games database upgrade failed. Check the database permissions.', 'octopus-learning-games' ) . '</p></div>';
		} );
	}
}
add_action( 'admin_init', 'mmogame_upgrade_feedback_schema', 1 );
