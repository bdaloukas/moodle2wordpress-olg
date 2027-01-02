<?php
/**
 * Plugin Name: Octopus Learning Games
 * Description: Educational games for individual, competitive and collaborative learning on WordPress.
 * Version: 1.12.2
 * Requires at least: 6.2
 * Requires PHP: 8.1
 * Author: Vasileios Daloukas
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: octopus-learning-games
 * Domain Path: /generated/languages
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MMOGAME_DIR', plugin_dir_path( __FILE__ ) );
define( 'MMOGAME_URL', plugin_dir_url( __FILE__ ) );

define( 'MMOGAME_PLUGIN_FILE', __FILE__ );
define( 'MMOGAME_VERSION', '1.12.2' );

define( 'MMOGAME_DB_VERSION', '1.0.23' );

/** Register the bundled PHP translation catalog in the active WordPress locale. */
function mmogame_load_plugin_textdomain(): void {
    // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Register bundled catalogs for local installs and older supported WordPress; retain WordPress.org language-pack priority.
    load_plugin_textdomain( 'octopus-learning-games', false, dirname( plugin_basename( __FILE__ ) ) . '/generated/languages' );
}
add_action( 'init', 'mmogame_load_plugin_textdomain', 0 );


require_once MMOGAME_DIR . 'db/upgrade-feedback.php';
require_once MMOGAME_DIR . 'db/install-learning-events.php';
require_once MMOGAME_DIR . 'type/hangman/db/install.php';
require_once MMOGAME_DIR . 'type/anagram/db/install.php';
require_once MMOGAME_DIR . 'type/anagram/db/install-shared.php';
require_once MMOGAME_DIR . 'type/quiz/db/install-collaboration.php';
require_once MMOGAME_DIR . 'type/quiz/db/install-rate.php';
require_once MMOGAME_DIR . 'type/crossword/db/install.php';
require_once MMOGAME_DIR . 'type/pwn/db/install.php';
require_once MMOGAME_DIR . 'type/snakes/db/install.php';
require_once MMOGAME_DIR . 'type/syllable/db/install.php';
require_once MMOGAME_DIR . 'type/wordsearch/db/install.php';


add_filter( 'load_script_translation_file', 'mmogame_load_en_us_script_translation_fallback', 10, 3 );

/**
 * Load en_US JavaScript translations when the current locale JSON file is missing.
 *
 * @param string|false $file   Translation file path.
 * @param string       $handle Script handle.
 * @param string       $domain Text domain.
 * @return string|false Translation file path.
 */
function mmogame_load_en_us_script_translation_fallback( $file, string $handle, string $domain ) {
	if ( 'octopus-learning-games' !== $domain ) {
		return $file;
	}

	if ( is_string( $file ) && is_readable( $file ) ) {
		return $file;
	}

	$fallback_handle = $handle;

	if ( 'mmogame-bootstrap' === $handle ) {
		$fallback_handle = 'mmogame-bootstrap';
	}

	$fallback = MMOGAME_DIR . 'generated/languages/octopus-learning-games-en_US-' . $fallback_handle . '.json';

	if ( is_readable( $fallback ) ) {
		return $fallback;
	}

	return $file;
}

require_once MMOGAME_DIR . 'classes/local/database/class-mmogame-database.php';
require_once MMOGAME_DIR . 'classes/local/database/class-mmogame-database-wordpress.php';
require_once MMOGAME_DIR . 'classes/local/qbank/class-mmogame-qbank.php';
require_once MMOGAME_DIR . 'classes/local/qbank/class-mmogame-qbank-wordpress.php';
require_once MMOGAME_DIR . 'classes/local/selection/class-mmogame-selection.php';
require_once MMOGAME_DIR . 'classes/local/selection/class-mmogame-selection-heuristic.php';
require_once MMOGAME_DIR . 'classes/local/selection/class-mmogame-selection-irt.php';
require_once MMOGAME_DIR . 'classes/local/class-mmogame.php';
require_once MMOGAME_DIR . 'classes/local/mode/class-mmogame-mode-aduel.php';

if ( is_admin() ) {
	require_once MMOGAME_DIR . 'admin/class-mmogame-admin-question-bank.php';
	require_once MMOGAME_DIR . 'admin/class-mmogame-gift-importer.php';
	require_once MMOGAME_DIR . 'admin/class-mmogame-gift-exporter.php';
	require_once MMOGAME_DIR . 'admin/mmogame-admin-settings.php';
}

if ( ! defined( 'MMOGAME_TYPE_INT' ) ) {
	define( 'MMOGAME_TYPE_INT', 'int' );
}
if ( ! defined( 'MMOGAME_TYPE_TEXT' ) ) {
	define( 'MMOGAME_TYPE_TEXT', 'text' );
}
if ( ! defined( 'MMOGAME_TYPE_RAW' ) ) {
	define( 'MMOGAME_TYPE_RAW', 'raw' );
}
if ( ! defined( 'MMOGAME_TYPE_ALPHANUM' ) ) {
	define( 'MMOGAME_TYPE_ALPHANUM', 'alphanum' );
}
if ( ! defined( 'MMOGAME_TYPE_ALPHANUMEXT' ) ) {
	define( 'MMOGAME_TYPE_ALPHANUMEXT', 'alphanumext' );
}
if ( ! defined( 'MMOGAME_TYPE_FLOAT' ) ) {
	define( 'MMOGAME_TYPE_FLOAT', 'float' );
}
if ( ! defined( 'MMOGAME_TYPE_ALPHA' ) ) {
	define( 'MMOGAME_TYPE_ALPHA', 'alpha' );
}
if ( ! defined( 'MMOGAME_VALUE_IS_REQUIRED' ) ) {
	define( 'MMOGAME_VALUE_IS_REQUIRED', 1 );
}
if ( ! defined( 'MMOGAME_VALUE_IS_OPTIONAL' ) ) {
	define( 'MMOGAME_VALUE_IS_OPTIONAL', 2 );
}
if ( ! defined( 'MMOGAME_VALUE_IS_DEFAULT' ) ) {
	define( 'MMOGAME_VALUE_IS_DEFAULT', 3 );
}

require_once MMOGAME_DIR . 'classes/local/rest/class-mmogame-external-api.php';
require_once MMOGAME_DIR . 'classes/local/rest/class-mmogame-external-multiple-structure.php';
require_once MMOGAME_DIR . 'classes/local/rest/class-mmogame-external-single-structure.php';
require_once MMOGAME_DIR . 'classes/local/rest/class-mmogame-external-function-parameters.php';
require_once MMOGAME_DIR . 'classes/local/rest/class-mmogame-external-value.php';
require_once MMOGAME_DIR . 'classes/local/rest/class-mmogame-invalid-parameter-exception.php';
require_once MMOGAME_DIR . 'classes/local/rest/class-mmogame-restricted-context-exception.php';

require_once MMOGAME_DIR . 'type/hangman/classes/class-mmogame-hangman-rules.php';
require_once MMOGAME_DIR . 'type/hangman/classes/class-mmogame-hangman-bank.php';
require_once MMOGAME_DIR . 'type/hangman/classes/class-mmogame-hangman-store.php';
require_once MMOGAME_DIR . 'type/hangman/classes/class-mmogame-hangman-service.php';
require_once MMOGAME_DIR . 'type/hangman/classes/class-mmogame-hangman-rest.php';
require_once MMOGAME_DIR . 'type/anagram/classes/class-mmogame-anagram-rules.php';
require_once MMOGAME_DIR . 'type/anagram/classes/class-mmogame-anagram-bank.php';
require_once MMOGAME_DIR . 'type/anagram/classes/class-mmogame-anagram-store.php';
require_once MMOGAME_DIR . 'type/anagram/classes/class-mmogame-anagram-service.php';
require_once MMOGAME_DIR . 'type/anagram/classes/class-mmogame-anagram-rest.php';
require_once MMOGAME_DIR . 'type/crossword/classes/class-mmogame-crossword-bank.php';
require_once MMOGAME_DIR . 'type/crossword/classes/class-mmogame-crossword-grid.php';
require_once MMOGAME_DIR . 'type/crossword/classes/class-mmogame-crossword-rules.php';
require_once MMOGAME_DIR . 'type/crossword/classes/class-mmogame-crossword-store.php';
require_once MMOGAME_DIR . 'type/crossword/classes/class-mmogame-crossword-service.php';
require_once MMOGAME_DIR . 'type/crossword/classes/class-mmogame-crossword-rest.php';
require_once MMOGAME_DIR . 'type/pwn/classes/class-mmogame-pwn-engine.php';
require_once MMOGAME_DIR . 'type/pwn/classes/class-mmogame-pwn-options.php';
require_once MMOGAME_DIR . 'type/pwn/classes/class-mmogame-pwn-store.php';
require_once MMOGAME_DIR . 'type/pwn/classes/class-mmogame-pwn-service.php';
require_once MMOGAME_DIR . 'type/pwn/classes/class-mmogame-pwn-rest.php';
require_once MMOGAME_DIR . 'type/snakes/classes/class-mmogame-snakes-board.php';
require_once MMOGAME_DIR . 'type/snakes/classes/class-mmogame-snakes-round-rules.php';
require_once MMOGAME_DIR . 'type/snakes/classes/class-mmogame-snakes-options.php';
require_once MMOGAME_DIR . 'type/snakes/classes/class-mmogame-snakes-bank.php';
require_once MMOGAME_DIR . 'type/snakes/classes/class-mmogame-snakes-store.php';
require_once MMOGAME_DIR . 'type/snakes/classes/class-mmogame-snakes-service.php';
require_once MMOGAME_DIR . 'type/snakes/classes/class-mmogame-snakes-rest.php';
require_once MMOGAME_DIR . 'type/syllable/classes/class-mmogame-syllable-unicode.php';
require_once MMOGAME_DIR . 'type/syllable/classes/class-mmogame-syllable-segmenter.php';
require_once MMOGAME_DIR . 'type/syllable/classes/class-mmogame-syllable-puzzle.php';
require_once MMOGAME_DIR . 'type/syllable/classes/class-mmogame-syllable-round-rules.php';
require_once MMOGAME_DIR . 'type/syllable/classes/class-mmogame-syllable-options.php';
require_once MMOGAME_DIR . 'type/syllable/classes/class-mmogame-syllable-bank.php';
require_once MMOGAME_DIR . 'type/syllable/classes/class-mmogame-syllable-store.php';
require_once MMOGAME_DIR . 'type/syllable/classes/class-mmogame-syllable-service.php';
require_once MMOGAME_DIR . 'type/syllable/classes/class-mmogame-syllable-rest.php';
require_once MMOGAME_DIR . 'type/wordsearch/classes/class-mmogame-wordsearch-unicode.php';
require_once MMOGAME_DIR . 'type/wordsearch/classes/class-mmogame-wordsearch-word-bank.php';
require_once MMOGAME_DIR . 'type/wordsearch/classes/class-mmogame-wordsearch-puzzle.php';
require_once MMOGAME_DIR . 'type/wordsearch/classes/class-mmogame-wordsearch-round-rules.php';
require_once MMOGAME_DIR . 'type/wordsearch/classes/class-mmogame-wordsearch-options.php';
require_once MMOGAME_DIR . 'type/wordsearch/classes/class-mmogame-wordsearch-bank.php';
require_once MMOGAME_DIR . 'type/wordsearch/classes/class-mmogame-wordsearch-store.php';
require_once MMOGAME_DIR . 'type/wordsearch/classes/class-mmogame-wordsearch-service.php';
require_once MMOGAME_DIR . 'type/wordsearch/classes/class-mmogame-wordsearch-rest.php';
require_once MMOGAME_DIR . 'type/anagram/classes/class-mmogame-anagram-shared-puzzle.php';
require_once MMOGAME_DIR . 'type/anagram/classes/class-mmogame-anagram-shared-rules.php';
require_once MMOGAME_DIR . 'type/anagram/classes/class-mmogame-anagram-shared-engine.php';
require_once MMOGAME_DIR . 'type/anagram/classes/class-mmogame-anagram-shared-store.php';
require_once MMOGAME_DIR . 'type/anagram/classes/class-mmogame-anagram-shared-service.php';
require_once MMOGAME_DIR . 'type/anagram/classes/class-mmogame-anagram-shared-rest.php';

require_once MMOGAME_DIR . 'type/quiz/classes/collaboration/mmogame_collaborative_round.php';
require_once MMOGAME_DIR . 'type/quiz/classes/collaboration/mmogame_collaborative_question.php';
require_once MMOGAME_DIR . 'type/quiz/classes/collaboration/mmogame_arguegraph_matching.php';
require_once MMOGAME_DIR . 'type/quiz/classes/collaboration/mmogame_arguegraph_roster.php';
require_once MMOGAME_DIR . 'type/quiz/classes/collaboration/mmogame_selection.php';
require_once MMOGAME_DIR . 'type/quiz/classes/collaboration/mmogame_selection_heuristic.php';
require_once MMOGAME_DIR . 'type/quiz/classes/collaboration/mmogame_selection_irt.php';
require_once MMOGAME_DIR . 'type/quiz/classes/collaboration/mmogame_collaborative_bank.php';
require_once MMOGAME_DIR . 'type/quiz/classes/collaboration/mmogame_arguegraph_practice.php';
require_once MMOGAME_DIR . 'type/quiz/classes/collaboration/mmogame_arguegraph_phase2.php';
require_once MMOGAME_DIR . 'type/quiz/classes/collaboration/mmogame_arguegraph_scoring.php';
require_once MMOGAME_DIR . 'type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-engine.php';
require_once MMOGAME_DIR . 'type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-store.php';
require_once MMOGAME_DIR . 'type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-service.php';
require_once MMOGAME_DIR . 'type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-security.php';
require_once MMOGAME_DIR . 'type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-rest.php';
require_once MMOGAME_DIR . 'type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-admin.php';

require_once MMOGAME_DIR . 'type/quiz/classes/local/class-mmogame-quiz-feedback.php';
require_once MMOGAME_DIR . 'type/quiz/classes/local/class-mmogame-quiz.php';
require_once MMOGAME_DIR . 'type/quiz/classes/local/class-mmogame-quiz-alone.php';
require_once MMOGAME_DIR . 'type/quiz/classes/local/class-mmogame-quiz-aduel.php';
require_once MMOGAME_DIR . 'type/quiz/classes/local/class-mmogame-quiz-split.php';

require_once MMOGAME_DIR . 'classes/external/class-mmogame-start-session.php';
require_once MMOGAME_DIR . 'classes/external/class-mmogame-start-sessions.php';

require_once MMOGAME_DIR . 'type/quiz/classes/external/class-mmogame-quiz-get-attempt.php';
require_once MMOGAME_DIR . 'type/quiz/classes/external/class-mmogame-quiz-get-attempts-split.php';
require_once MMOGAME_DIR . 'type/quiz/classes/external/class-mmogame-quiz-get-highscore.php';
require_once MMOGAME_DIR . 'type/quiz/classes/external/class-mmogame-quiz-send-answers-split.php';
require_once MMOGAME_DIR . 'type/quiz/classes/external/class-mmogame-quiz-set-answer.php';


/**
 * Get a file modification timestamp for asset versioning.
 *
 * @param string $file Absolute file path.
 * @return int File modification time, or 0 if unavailable.
 */
function mmogame_filemtime( string $file ): int {
	return is_readable( $file ) ? (int) filemtime( $file ) : 0;
}

/* ---------- Enqueue (WordPress-native scripts, no RequireJS) ---------- */
/**
 * Enqueue a script only if the file exists.
 *
 * @param string $handle Script handle.
 * @param string $relative_path Path relative to the plugin directory.
 * @param array  $dependencies Script dependencies.
 * @return bool True if the script was enqueued.
 */
function mmogame_enqueue_script_if_exists( string $handle, string $relative_path, array $dependencies = array() ): bool {
	$file = MMOGAME_DIR . $relative_path;

	if ( ! is_file( $file ) ) {
		return false;
	}

	wp_enqueue_script(
		$handle,
		MMOGAME_URL . $relative_path,
		$dependencies,
		mmogame_filemtime( $file ),
		true
	);

	if ( in_array( 'wp-i18n', $dependencies, true ) ) {
		$languages_path = plugin_dir_path( __FILE__ ) . 'generated/languages';

		wp_set_script_translations(
			$handle,
			'octopus-learning-games',
			$languages_path
		);
	}

	return true;
}

/**
 * Enqueue frontend assets used by Octopus Learning Games shortcodes.
 *
 * @return void
 */
function mmogame_enqueue_assets() {
	$css = MMOGAME_DIR . 'css/mmogame-wp.css';

	if ( is_file( $css ) ) {
		wp_enqueue_style(
			'mmogame-wp',
			MMOGAME_URL . 'css/mmogame-wp.css',
			array(),
			mmogame_filemtime( $css )
		);
	}

	$loaded_handles = array();

	if ( mmogame_enqueue_script_if_exists( 'mmogame-base', 'generated/js/mmogame.js', array( 'wp-i18n' ) ) ) {
		$loaded_handles[] = 'mmogame-base';
	}

	if ( mmogame_enqueue_script_if_exists( 'mmogame-ui', 'generated/js/mmogameui.js', array( 'mmogame-base', 'wp-i18n' ) ) ) {
		$loaded_handles[] = 'mmogame-ui';
	}

	if ( mmogame_enqueue_script_if_exists( 'mmogame-split', 'generated/js/mmogamesplit.js', array( 'mmogame-base', 'wp-i18n' ) ) ) {
		$loaded_handles[] = 'mmogame-split';
	}

	if (
		mmogame_enqueue_script_if_exists( 'mmogame-quiz', 'generated/type/quiz/js/mmogametypequiz.js', array( 'mmogame-ui', 'wp-i18n' ) )
	) {
		$loaded_handles[] = 'mmogame-quiz';

		if ( mmogame_enqueue_script_if_exists( 'mmogame-quiz-alone', 'generated/type/quiz/js/mmogametypequizalone.js', array( 'mmogame-quiz', 'wp-i18n' ) )
		) {
			$loaded_handles[] = 'mmogame-quiz-alone';
		}

		if ( mmogame_enqueue_script_if_exists( 'mmogame-quiz-aduel', 'generated/type/quiz/js/mmogametypequizaduel.js', array( 'mmogame-quiz', 'wp-i18n' ) )
		) {
			$loaded_handles[] = 'mmogame-quiz-aduel';
		}

		if ( mmogame_enqueue_script_if_exists( 'mmogame-quiz-split', 'generated/type/quiz/js/mmogametypequizsplit.js', array( 'mmogame-quiz', 'mmogame-split', 'wp-i18n' ) )
		) {
			$loaded_handles[] = 'mmogame-quiz-split';
		}
	}

	if ( mmogame_enqueue_script_if_exists( 'mmogame-hangman', 'type/hangman/js/mmogame-hangman.js' ) ) {
		$loaded_handles[] = 'mmogame-hangman';
		wp_enqueue_style( 'mmogame-hangman', MMOGAME_URL . 'type/hangman/hangman.css',
			array( 'mmogame-wp' ), mmogame_filemtime( MMOGAME_DIR . 'type/hangman/hangman.css' ) );
	}

	if ( mmogame_enqueue_script_if_exists( 'mmogame-crossword', 'type/crossword/js/mmogame-crossword.js' ) ) {
		$loaded_handles[] = 'mmogame-crossword';
		wp_enqueue_style( 'mmogame-crossword', MMOGAME_URL . 'type/crossword/crossword.css', array( 'mmogame-wp' ), mmogame_filemtime( MMOGAME_DIR . 'type/crossword/crossword.css' ) );
	}

    if ( mmogame_enqueue_script_if_exists( 'mmogame-quiz-collaboration-language', 'generated/type/quiz/js/mmogame-quiz-collaboration-language.js' ) &&
        mmogame_enqueue_script_if_exists( 'mmogame-quiz-collaboration', 'type/quiz/js/mmogame-quiz-collaboration.js', array('mmogame-quiz-collaboration-language') ) ) {
        $loaded_handles[] = 'mmogame-quiz-collaboration';
        wp_enqueue_style( 'mmogame-quiz-collaboration', MMOGAME_URL . 'type/quiz/quiz-collaboration.css', array( 'mmogame-wp' ), mmogame_filemtime( MMOGAME_DIR . 'type/quiz/quiz-collaboration.css' ) );
    }
    if ( mmogame_enqueue_script_if_exists( 'mmogame-wordsearch', 'generated/type/wordsearch/js/mmogame-wordsearch.js' ) ) {
        $loaded_handles[] = 'mmogame-wordsearch';
        wp_enqueue_style( 'mmogame-wordsearch', MMOGAME_URL . 'generated/type/wordsearch/board.css', array( 'mmogame-wp' ), mmogame_filemtime( MMOGAME_DIR . 'generated/type/wordsearch/board.css' ) );
    }

    if ( mmogame_enqueue_script_if_exists( 'mmogame-syllable', 'generated/type/syllable/js/mmogame-syllable.js' ) ) {
        $loaded_handles[] = 'mmogame-syllable';
        wp_enqueue_style( 'mmogame-syllable', MMOGAME_URL . 'generated/type/syllable/board.css', array( 'mmogame-wp' ), mmogame_filemtime( MMOGAME_DIR . 'generated/type/syllable/board.css' ) );
    }

    if ( mmogame_enqueue_script_if_exists( 'mmogame-snakes-board', 'generated/type/snakes/js/board.js' ) &&
        mmogame_enqueue_script_if_exists( 'mmogame-snakes', 'generated/type/snakes/js/mmogame-snakes.js', array('mmogame-snakes-board') ) ) {
        $loaded_handles[] = 'mmogame-snakes';
        wp_enqueue_style( 'mmogame-snakes', MMOGAME_URL . 'generated/type/snakes/board.css', array( 'mmogame-wp' ), mmogame_filemtime( MMOGAME_DIR . 'generated/type/snakes/board.css' ) );
    }

	if ( mmogame_enqueue_script_if_exists( 'mmogame-pwn', 'generated/type/pwn/js/mmogame-pwn.js' ) ) {
        $loaded_handles[] = 'mmogame-pwn';
        wp_enqueue_style( 'mmogame-pwn', MMOGAME_URL . 'generated/type/pwn/board.css', array( 'mmogame-wp' ), mmogame_filemtime( MMOGAME_DIR . 'generated/type/pwn/board.css' ) );
    }

    if ( mmogame_enqueue_script_if_exists( 'mmogame-anagram-shared-language', 'generated/type/anagram/js/mmogame-anagram-shared-language.js' ) &&
        mmogame_enqueue_script_if_exists( 'mmogame-anagram-shared', 'type/anagram/js/mmogame-anagram-shared.js', array('mmogame-anagram-shared-language') ) ) {
        $loaded_handles[] = 'mmogame-anagram-shared';
        wp_enqueue_style( 'mmogame-anagram-shared', MMOGAME_URL . 'type/anagram/anagram-shared.css', array( 'mmogame-wp' ), mmogame_filemtime( MMOGAME_DIR . 'type/anagram/anagram-shared.css' ) );
    }
	if ( mmogame_enqueue_script_if_exists( 'mmogame-anagram', 'type/anagram/js/mmogame-anagram.js' ) ) {
		$loaded_handles[] = 'mmogame-anagram';
		wp_enqueue_style( 'mmogame-anagram', MMOGAME_URL . 'type/anagram/anagram.css',
			array( 'mmogame-wp' ), mmogame_filemtime( MMOGAME_DIR . 'type/anagram/anagram.css' ) );
	}

	if ( mmogame_enqueue_script_if_exists( 'mmogame-multiinput', 'generated/js/mmogame-multiinput.js' ) ) {
        $loaded_handles[] = 'mmogame-multiinput';
        wp_enqueue_style( 'mmogame-multiinput', MMOGAME_URL . 'generated/css/mmogame-multiinput.css', array( 'mmogame-wp' ), mmogame_filemtime( MMOGAME_DIR . 'generated/css/mmogame-multiinput.css' ) );
    }
    if ( ! empty( $loaded_handles ) ) {
		$bootstrap_dependencies = array_merge( $loaded_handles, array( 'wp-i18n' ) );

		mmogame_enqueue_script_if_exists(
			'mmogame-bootstrap',
			'js/mmogame-bootstrap.js',
			$bootstrap_dependencies
		);
	}
}

/**
 * Enqueue frontend assets only when the current singular content contains the Octopus Learning Games shortcode.
 *
 * @return void
 */
function mmogame_enqueue_assets_if_needed() {
	if ( is_admin() ) {
		return;
	}

	if ( ! is_singular() ) {
		return;
	}

	global $post;

	if ( ! $post instanceof WP_Post ) {
		return;
	}

	if ( ! has_shortcode( $post->post_content, 'octopus_learning_games' )
		&& ! has_shortcode( $post->post_content, 'mmogame' ) ) {
		return;
	}

	mmogame_enqueue_assets();
}
add_action( 'wp_enqueue_scripts', 'mmogame_enqueue_assets_if_needed' );



/* ---------- Shortcode ---------- */

/**
 * Render the Octopus Learning Games shortcode output.
 *
 * @param array       $atts Shortcode attributes.
 * @param string|null $content Shortcode content.
 * @param string      $tag Shortcode tag.
 * @return string Shortcode HTML.
 */
function mmogame_shortcode( $atts = array(), $content = null, $tag = '' ) {
	mmogame_enqueue_assets();

	$atts = shortcode_atts(
		array(
			'label' => 'Octopus Learning Games',
			'id'    => '0',
			'lang'  => '',
		),
		$atts,
		$tag
	);

	$label = sanitize_text_field( $atts['label'] );
	$id    = absint( $atts['id'] );

	$cache_key = 'mmogame_shortcode_' . $id;
	$mmogame   = wp_cache_get( $cache_key, 'mmogame' );

	if ( false === $mmogame ) {
		$db = new mmogame_database_wordpress();

		$mmogame = $db->get_record_select( 'mmogame', 'id = ?', array( $id ), '*' );
		wp_cache_set( $cache_key, $mmogame, 'mmogame', HOUR_IN_SECONDS );
	}

	if ( ! $mmogame ) {
		return esc_html__( 'Game not found.', 'octopus-learning-games' );
	}

    $pwn_settings = array();
    if ( 'pwn' === $mmogame->type ) {
        try {
            $pwn_settings = MmoGame_Pwn_Options::get( (string) $mmogame->mode, (string) $mmogame->modeparams );
        } catch ( Throwable $e ) {
            return esc_html__( 'Invalid PWN settings.', 'octopus-learning-games' );
        }
    }
    $snakes_settings = array();
    if ( 'snakes' === $mmogame->type ) {
        try {
            $snakes_settings = MmoGame_Snakes_Options::get( (string) $mmogame->mode, (string) $mmogame->modeparams );
        } catch ( Throwable $e ) {
            return esc_html__( 'Invalid Snakes settings.', 'octopus-learning-games' );
        }
    }
    $syllable_settings = array();
    if ( 'syllable' === $mmogame->type ) {
        try {
            $syllable_settings = MmoGame_Syllable_Options::get( (string) $mmogame->mode, (string) $mmogame->modeparams );
        } catch ( Throwable $e ) {
            return esc_html__( 'Invalid Syllable settings.', 'octopus-learning-games' );
        }
    }
    $wordsearch_settings = array();
    if ( 'wordsearch' === $mmogame->type ) {
        try {
            $wordsearch_settings = MmoGame_WordSearch_Options::get( (string) $mmogame->mode, (string) $mmogame->modeparams );
        } catch ( Throwable $e ) {
            return esc_html__( 'Invalid WordSearch settings.', 'octopus-learning-games' );
        }
    }

	$instance_id = wp_unique_id( 'mmogame_' );

	$session_token = wp_generate_password( 32, false, false );

	set_transient(
		'mmogame_session_' . $session_token,
		array(
			'mmogameid' => $id,
			'created'   => time(),
		),
		DAY_IN_SECONDS
	);

	return '
    <div class="mmogame-wrapper"
        id="' . esc_attr( $instance_id ) . '"
        data-id="' . esc_attr( $id ) . '"
        data-session="' . esc_attr( $session_token ) . '"
        data-type="' . esc_attr( $mmogame->type ) . '"
        data-mode="' . esc_attr( $mmogame->mode ) . '"
        data-kinduser="' . esc_attr( $mmogame->kinduser ) . '"
        data-ajax-url="' . esc_url( rest_url( 'octopus-learning-games/v1/ajax' ) ) . '"
        data-hangman-url="' . esc_url( rest_url( 'octopus-learning-games/v1/hangman' ) ) . '"
        data-hangman-modes="' . ( mmogame_hangman_modes_ready() ? '1' : '0' ) . '"
        data-anagram-url="' . esc_url( rest_url( 'octopus-learning-games/v1/anagram' ) ) . '"
        data-anagram-shared-url="' . esc_url( rest_url( 'octopus-learning-games/v1/anagram-shared' ) ) . '"
        data-quiz-collaboration-url="' . esc_url( rest_url( 'octopus-learning-games/v1/quiz-collaboration' ) ) . '"
        data-pwn-url="' . esc_url( rest_url( 'octopus-learning-games/v1/pwn' ) ) . '"
        data-pwn-settings="' . esc_attr( wp_json_encode( $pwn_settings ) ) . '"
        data-snakes-url="' . esc_url( rest_url( 'octopus-learning-games/v1/snakes' ) ) . '"
        data-snakes-settings="' . esc_attr( wp_json_encode( $snakes_settings ) ) . '"
        data-syllable-url="' . esc_url( rest_url( 'octopus-learning-games/v1/syllable' ) ) . '"
        data-syllable-settings="' . esc_attr( wp_json_encode( $syllable_settings ) ) . '"
        data-wordsearch-url="' . esc_url( rest_url( 'octopus-learning-games/v1/wordsearch' ) ) . '"
        data-wordsearch-settings="' . esc_attr( wp_json_encode( $wordsearch_settings ) ) . '"
        data-crossword-url="' . esc_url( rest_url( 'octopus-learning-games/v1/crossword' ) ) . '"
        data-crossword-seats="' . esc_attr( (string) MmoGame_Crossword_Rules::count_seats( $mmogame ) ) . '"
        data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '"
        data-plugin-url="' . esc_url( plugin_dir_url( __FILE__ ) ) . '">
        <button type="button" class="mmogame-launch">' . esc_html( $label ) . '</button>
        <div class="mmogame-overlay" aria-hidden="true">
            <button type="button" class="mmogame-close">' . esc_html__( 'Close', 'octopus-learning-games' ) . '</button>
            <div class="mmogame-root"></div>
        </div>
    </div>';
}
add_shortcode( 'octopus_learning_games', 'mmogame_shortcode' );

// Keep older pages using the original shortcode working without editing their content.
if ( ! shortcode_exists( 'mmogame' ) ) {
	add_shortcode( 'mmogame', 'mmogame_shortcode' );
}

require_once MMOGAME_DIR . 'classes/local/rest/quiz-permission.php';

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'octopus-learning-games/v1',
			'/ajax',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'mmogame_rest_permission_callback',
				'callback'            => function ( \WP_REST_Request $req ) {
					$body = mmogame_rest_quiz_envelope( $req );
					if ( is_wp_error( $body ) ) {
						return $body;
					}
					$method = $body['methodname'];
					$args = $body['args'];

					switch ( $method ) {
	case 'mmogame_start_sessions':
		$file      = MMOGAME_DIR . 'classes/external/class-mmogame-start-sessions.php';
		$classname = 'MmoGame_Start_Sessions';
		$data      = mmogame_call_external( $classname, $file, is_array( $args ) ? $args : array() );
		return new \WP_REST_Response( array( 'data' => $data ), 200 );

	case 'mmogame_start_session':
		$file      = MMOGAME_DIR . 'classes/external/class-mmogame-start-session.php';
		$classname = 'MmoGame_Start_Session';
		$data      = mmogame_call_external( $classname, $file, is_array( $args ) ? $args : array() );
		return new \WP_REST_Response( array( 'data' => $data ), 200 );

	case 'mmogame_quiz_get_attempt':
		$file      = MMOGAME_DIR . 'type/quiz/classes/external/class-mmogame-quiz-get-attempt.php';
		$classname = 'MmoGame_Quiz_Get_Attempt';
		$data      = mmogame_call_external( $classname, $file, is_array( $args ) ? $args : array() );
		return new \WP_REST_Response( array( 'data' => $data ), 200 );

	case 'mmogame_quiz_set_answer':
		$file      = MMOGAME_DIR . 'type/quiz/classes/external/class-mmogame-quiz-set-answer.php';
		$classname = 'MmoGame_Quiz_Set_Answer';
		$data      = mmogame_call_external( $classname, $file, is_array( $args ) ? $args : array() );
		return new \WP_REST_Response( array( 'data' => $data ), 200 );

	case 'mmogame_quiz_get_attempts_split':
		$file      = MMOGAME_DIR . 'type/quiz/classes/external/class-mmogame-quiz-get-attempts-split.php';
		$classname = 'MmoGame_Quiz_Get_Attempts_Split';
		$data      = mmogame_call_external( $classname, $file, is_array( $args ) ? $args : array() );
		return new \WP_REST_Response( array( 'data' => $data ), 200 );

	case 'mmogame_quiz_send_answers_split':
		$file      = MMOGAME_DIR . 'type/quiz/classes/external/class-mmogame-quiz-send-answers-split.php';
		$classname = 'MmoGame_Quiz_Send_Answers_Split';
		$data      = mmogame_call_external( $classname, $file, is_array( $args ) ? $args : array() );
		return new \WP_REST_Response( array( 'data' => $data ), 200 );

	case 'mmogame_quiz_get_highscore':
		$file      = MMOGAME_DIR . 'type/quiz/classes/external/class-mmogame-quiz-get-highscore.php';
		$classname = 'MmoGame_Quiz_Get_Highscore';
		$data      = mmogame_call_external( $classname, $file, is_array( $args ) ? $args : array() );
		return new \WP_REST_Response( array( 'data' => $data ), 200 );
}

					return new WP_Error(
						'mmogame_unknown_method',
						esc_html__( 'Unknown method.', 'octopus-learning-games' ),
						array( 'status' => 400 )
					);
				},
			)
		);
	}
);


register_activation_hook( __FILE__, 'mmogame_activate' );

/**
 * Run plugin activation tasks.
 *
 * @return void
 */
function mmogame_activate(): void {
	require_once MMOGAME_DIR . 'db/install.php';
	require_once MMOGAME_DIR . 'db/install-main.php';
	require_once MMOGAME_DIR . 'db/install-extra.php';
	require_once MMOGAME_DIR . 'db/install-seed.php';
	require_once MMOGAME_DIR . 'type/quiz/db/install.php';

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
	if ( ! mmogame_verify_feedback_schema() || ! mmogame_verify_hangman_schema() || ! mmogame_verify_hangman_modes_schema() || ! mmogame_verify_anagram_schema() || ! mmogame_verify_crossword_schema() || ! mmogame_verify_pwn_schema() || ! mmogame_verify_snakes_schema() || ! mmogame_verify_syllable_schema() || ! mmogame_verify_wordsearch_schema() || ! mmogame_verify_anagram_shared_schema() || ! mmogame_verify_quiz_collaboration_schema() || ! mmogame_verify_learning_events_schema() || ! mmogame_verify_quiz_rate_schema() ) {
		wp_die( esc_html__( 'Octopus Learning Games database upgrade failed. Check the database permissions.', 'octopus-learning-games' ) );
	}
	update_option( 'mmogame_db_version', MMOGAME_DB_VERSION );

	mmogame_seed_avatars_if_empty();
	mmogame_seed_colorpalettes_if_empty();
}

/**
 * Load and execute an internal REST handler class method.
 *
 * @param string $classname Internal REST handler class name.
 * @param string $file File containing the internal REST handler class.
 * @param array  $args Method arguments.
 * @throws \Exception : Internal REST handler class not found.
 * @return mixed External method return value.
 */
function mmogame_call_external( string $classname, string $file, array $args ) {
	require_once $file;

	if ( ! class_exists( $classname ) ) {
		throw new \Exception( esc_html( "Internal REST handler class not found: {$classname} in {$file}" ) );
	}

	if ( ! is_subclass_of( $classname, 'MmoGame_External_Api' ) ) {
		throw new \Exception( esc_html( "Invalid REST handler class: {$classname}" ) );
	}

	if ( ! method_exists( $classname, 'execute_parameters' ) || ! method_exists( $classname, 'execute' ) ) {
		throw new \Exception( esc_html( "Invalid REST handler methods: {$classname}" ) );
	}

	try {
		$validated = $classname::validate_parameters( $classname::execute_parameters(), $args );
		return $classname::execute( ...array_values( $validated ) );
	} catch ( MmoGame_Invalid_Parameter_Exception $e ) {
		return array( 'errorcode' => 'invalid_parameter' );
	}
}

/**
 * Encode a value as JSON for REST responses.
 *
 * @param mixed $ret Value to encode.
 * @return string JSON-encoded value.
 */
function mmogame_json_encode( $ret ) {
	$json = wp_json_encode( $ret );

	return false === $json ? '{}' : $json;
}

/**
 * Require a valid shortcode game session.
 *
 * @param int    $mmogameid Game ID.
 * @param string $session Session key.
 * @throws mmogame_invalid_parameter_exception  : Invalid or expired session.
 * @return void
 */
function mmogame_require_valid_shortcode_session( int $mmogameid, string $session ): void {
	$valid = mmogame_validate_game_session( $mmogameid, $session );

	if ( is_wp_error( $valid ) ) {
		throw new mmogame_invalid_parameter_exception(
			esc_html__( 'Invalid or expired session.', 'octopus-learning-games' )
		);
	}
}

add_action( 'admin_post_mmogame_install_demo_data', 'mmogame_install_demo_data_from_action_link' );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'mmogame_plugin_action_links' );

/**
 * Add plugin row action links.
 *
 * Adds an "Install Demo Data" action link on the Plugins screen when the
 * plugin has no Octopus Learning Games records yet.
 *
 * @param array<string,string> $links Existing plugin action links.
 * @return array<string,string> Modified plugin action links.
 */
function mmogame_plugin_action_links( array $links ): array {
	if ( ! current_user_can( 'manage_options' ) ) {
		return $links;
	}

	if ( ! mmogame_is_empty() ) {
		return $links;
	}

	$url = wp_nonce_url(
		admin_url( 'admin-post.php?action=mmogame_install_demo_data' ),
		'mmogame_install_demo_data'
	);

	$links[] = sprintf(
		'<a href="%s">%s</a>',
		esc_url( $url ),
		esc_html__( 'Install Demo Data', 'octopus-learning-games' )
	);

	return $links;
}

/**
 * Check whether the plugin has no demo-relevant content.
 *
 * The plugin is considered empty only when both the main mmogame table and
 * the custom question bank questions table contain no records.
 *
 * @return bool True when no games and no question bank questions exist.
 */
function mmogame_is_empty(): bool {
	$db  = new mmogame_database_wordpress();
	$rec = $db->get_record_select( 'mmogame_qb_questions', '', null, 'COUNT(*) as c' );
	if ( $rec && (int) $rec->c > 0 ) {
		return false;
	}

	$rec = $db->get_record_select( 'mmogame', '', null, 'COUNT(*) as c' );
	if ( null !== $rec && $rec->c > 0 ) {
		return false;
	}

	return ! $rec || 0 === (int) $rec->c;
}

/**
 * Install demo data from the Plugins screen action link.
 *
 * Handles the nonce-protected admin-post request created by the
 * "Install Demo Data" plugin action link.
 *
 * @return void
 */
function mmogame_install_demo_data_from_action_link(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to install demo data.', 'octopus-learning-games' ) );
	}

	check_admin_referer( 'mmogame_install_demo_data' );

	require_once MMOGAME_DIR . 'db/install-seed.php';

	if ( mmogame_is_empty() ) {
		mmogame_seed_default_multiple_choice_questions();
	}

	wp_safe_redirect( admin_url( 'plugins.php' ) );
	exit;
}
