<?php
/**
 * Handles admin question bank interactions.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-mmogame-admin-history.php';
require_once __DIR__ . '/includes/class-mmogame-admin-question-bank-base-controller.php';
require_once __DIR__ . '/includes/class-mmogame-admin-question-bank-repository-controller.php';
require_once __DIR__ . '/includes/class-mmogame-admin-question-bank-tables-controller.php';
require_once __DIR__ . '/includes/class-mmogame-admin-question-bank-actions-controller.php';
require_once __DIR__ . '/includes/class-mmogame-admin-question-bank-pages-controller.php';
require_once plugin_dir_path( __FILE__ ) . 'mmogame-admin-grades.php';

if ( ! class_exists( 'MmoGame_Admin_Question_Bank' ) ) {
	/**
	 * Coordinates the question bank admin controllers.
	 */
	final class MmoGame_Admin_Question_Bank extends MMOGAME_Admin_Question_Bank_Pages_Controller {
		/**
		 * Initializes database table names, the database adapter, and admin hooks.
		 */
		public function __construct() {
			$this->table_mmogame    = 'mmogame';
			$this->table_categories = 'mmogame_qb_questioncategories';
			$this->table_questions  = 'mmogame_qb_questions';
			$this->table_answers    = 'mmogame_qb_questions_answers';
			$this->table_state      = 'mmogame_aa_states';
			$this->db               = new mmogame_database_wordpress();

			add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
			add_action( 'admin_post_mmogame_save_main', array( $this, 'save_mmogame_from_request' ) );
			add_action( 'admin_post_mmogame_disable_main', array( $this, 'disable_mmogame_from_request' ) );
			add_action( 'admin_post_mmogame_export_grades', 'mmogame_export_grades_from_request' );
			add_action( 'admin_post_mmogame_export_research', 'mmogame_export_research_from_request' );
			add_action( 'admin_post_mmogame_set_learning_events', 'mmogame_set_learning_events_from_request' );
			add_action( 'admin_post_mmogame_delete_main', array( $this, 'delete_mmogame_from_request' ) );
			add_action( 'admin_post_mmogame_hangman_step', array( $this, 'hangman_step_from_request' ) );
			add_action( 'admin_post_mmogame_update_status', array( $this, 'update_mmogame_status_from_request' ) );
			add_action( 'admin_post_mmogame_update_numgame', array( $this, 'update_mmogame_numgame_from_request' ) );
			add_action( 'admin_post_mmogame_save_category', array( $this, 'save_category_from_request' ) );
			add_action( 'admin_post_mmogame_delete_category', array( $this, 'delete_category_from_request' ) );
			add_action( 'admin_post_mmogame_save_question', array( $this, 'save_question_from_request' ) );
			add_action( 'admin_post_mmogame_delete_question', array( $this, 'delete_question_from_request' ) );
		}

		/**
		 * Registers the Octopus Learning Games question bank admin menu and submenu pages.
		 *
		 * @return void
		 */
		public function register_admin_menu(): void {
			add_menu_page(
				__( 'Octopus Learning Games', 'octopus-learning-games' ),
				__( 'Octopus Learning Games', 'octopus-learning-games' ),
				'manage_options',
				self::SLUG_MAIN,
				array( $this, 'render_mmogame_page' ),
				'dashicons-welcome-learn-more',
				30
			);

			add_submenu_page(
				self::SLUG_MAIN,
				__( 'Octopus Learning Games', 'octopus-learning-games' ),
				__( 'Octopus Learning Games', 'octopus-learning-games' ),
				'manage_options',
				self::SLUG_MAIN,
				array( $this, 'render_mmogame_page' )
			);

			add_submenu_page(
				self::SLUG_MAIN,
				__( 'Questions', 'octopus-learning-games' ),
				__( 'Questions', 'octopus-learning-games' ),
				'manage_options',
				self::PAGE_QUESTIONS,
				array( $this, 'render_questions_page' )
			);

			add_submenu_page(
				self::SLUG_MAIN,
				__( 'Categories', 'octopus-learning-games' ),
				__( 'Categories', 'octopus-learning-games' ),
				'manage_options',
				self::PAGE_CATEGORIES,
				array( $this, 'render_categories_page' )
			);

			add_submenu_page(
				'mmogame-question-bank',
				__( 'Grades and history', 'octopus-learning-games' ), // Page title.
				__( 'Grades and history', 'octopus-learning-games' ), // Menu title.
				'manage_options',
				'mmogame-grades',
				'mmogame_render_grades_page'
			);
		}

		/**
		 * Enqueues admin assets for the Octopus Learning Games question bank pages.
		 *
		 * @param string $hook Current admin page hook suffix.
		 * @return void
		 */
		public function enqueue_admin_assets( string $hook ): void {
			if (
				false === strpos( $hook, 'mmogame-question-bank' )
				&& false === strpos( $hook, 'mmogame-grades' )
			) {
				return;
			}

			$admin_css_file = plugin_dir_path( MMOGAME_PLUGIN_FILE ) . 'css/admin-question-bank.css';
			$admin_js_file  = plugin_dir_path( MMOGAME_PLUGIN_FILE ) . 'js/admin-question-bank.js';

			if ( is_readable( $admin_css_file ) ) {
				wp_enqueue_style(
					'mmogame-admin-question-bank',
					plugins_url( 'css/admin-question-bank.css', MMOGAME_PLUGIN_FILE ),
					array(),
					filemtime( $admin_css_file )
				);
			}

            if ( false !== strpos( $hook, 'mmogame-grades' ) ) {
                $dashboard_css = plugin_dir_path( MMOGAME_PLUGIN_FILE ) . 'css/admin-learning-dashboard.css';
                if ( is_readable( $dashboard_css ) ) {
                    wp_enqueue_style(
                        'mmogame-admin-learning-dashboard',
                        plugins_url( 'css/admin-learning-dashboard.css', MMOGAME_PLUGIN_FILE ),
                        array(),
                        filemtime( $dashboard_css )
                    );
                }
            }

			wp_enqueue_script(
				'mmogame-admin-question-bank',
				plugins_url( 'js/admin-question-bank.js', MMOGAME_PLUGIN_FILE ),
				array( 'wp-i18n' ),
				is_readable( $admin_js_file ) ? filemtime( $admin_js_file ) : MMOGAME_VERSION,
				true
			);

			wp_set_script_translations(
				'mmogame-admin-question-bank',
				'octopus-learning-games',
				plugin_dir_path( MMOGAME_PLUGIN_FILE ) . 'languages'
			);
		}
	}

	new MmoGame_Admin_Question_Bank();
}
