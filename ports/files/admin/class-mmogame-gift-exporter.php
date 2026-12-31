<?php
/**
 * GIFT exporter admin page.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'MmoGame_Gift_Exporter' ) ) {
	/**
	 * Exports custom question bank questions to GIFT format.
	 */
	final class MmoGame_Gift_Exporter {
		private const PARENT_SLUG = 'mmogame-question-bank';
		private const PAGE_SLUG   = 'mmogame-gift-exporter';

		/**
		 * Database variable.
		 *
		 * @var MmoGame_Database_WordPress
		 */
		private $db;

		/**
		 * Initializes the exporter and registers admin hooks.
		 */
		public function __construct() {
			$this->db = new MmoGame_Database_WordPress();

			add_action( 'admin_menu', array( $this, 'register_admin_page' ), 20 );
			add_action( 'admin_init', array( $this, 'handle_export_request' ) );
		}

		/**
		 * Registers the GIFT export admin submenu page.
		 *
		 * @return void
		 */
		public function register_admin_page(): void {
			add_submenu_page(
				self::PARENT_SLUG,
				__( 'Export Questions', 'octopus-learning-games' ),
				__( 'Export Questions', 'octopus-learning-games' ),
				'manage_options',
				self::PAGE_SLUG,
				array( $this, 'render_admin_page' )
			);
		}

		/**
		 * Renders the GIFT export admin page.
		 *
		 * @return void
		 */
		public function render_admin_page(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You are not allowed to access this page.', 'octopus-learning-games' ) );
			}

			$categories = $this->get_category_tree_options();
			?>
			<div class="wrap">
				<h1><?php esc_html_e( 'Export Questions', 'octopus-learning-games' ); ?></h1>

				<p>
					<?php esc_html_e( 'Export questions from the selected question category and all of its subcategories in GIFT format.', 'octopus-learning-games' ); ?>
				</p>

				<?php if ( empty( $categories ) ) : ?>
					<div class="notice notice-warning">
						<p><?php esc_html_e( 'No question categories were found.', 'octopus-learning-games' ); ?></p>
					</div>
				<?php endif; ?>

				<form method="post">
					<?php wp_nonce_field( 'mmogame_gift_export_action', 'mmogame_gift_export_nonce' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row">
								<label for="mmogame_export_category_id"><?php esc_html_e( 'Question category', 'octopus-learning-games' ); ?></label>
							</th>
							<td>
								<select name="mmogame_export_category_id" id="mmogame_export_category_id" required>
									<option value=""><?php esc_html_e( 'Select category', 'octopus-learning-games' ); ?></option>
									<?php foreach ( $categories as $category ) : ?>
										<option value="<?php echo esc_attr( (string) $category['id'] ); ?>">
											<?php echo esc_html( $category['label'] ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<p class="description">
									<?php esc_html_e( 'The export will include the selected category and all of its subcategories.', 'octopus-learning-games' ); ?>
								</p>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Export GIFT File', 'octopus-learning-games' ), 'primary', 'mmogame_gift_export_submit', true, empty( $categories ) ? array( 'disabled' => 'disabled' ) : array() ); ?>
				</form>
			</div>
			<?php
		}

		/**
		 * Handles the submitted GIFT export request and streams the export file.
		 *
		 * @return void
		 */
		public function handle_export_request(): void {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified below before processing the submitted export request.
			if ( ! isset( $_POST['mmogame_gift_export_submit'] ) ) {
				return;
			}

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You are not allowed to export questions.', 'octopus-learning-games' ) );
			}

			check_admin_referer( 'mmogame_gift_export_action', 'mmogame_gift_export_nonce' );

			$category_id = isset( $_POST['mmogame_export_category_id'] ) ? absint( wp_unslash( $_POST['mmogame_export_category_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified immediately above.

			if ( $category_id <= 0 || ! $this->get_category_by_id( $category_id ) ) {
				wp_die( esc_html__( 'Invalid question category.', 'octopus-learning-games' ) );
			}

			$gift     = $this->export_gift( $category_id );
			$filename = 'mmogame-questions-' . gmdate( 'Y-m-d-His' ) . '.gift';

			nocache_headers();
			header( 'Content-Type: text/plain; charset=UTF-8' );
			header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
			header( 'Content-Length: ' . strlen( $gift ) );

			// Plain text export response. Escaping would corrupt the GIFT format.
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text export, not HTML output. Question values are escaped with mmogame_escape_gift_text().
			echo $gift;
			exit;
		}

		/**
		 * Export questions from the selected category and all descendant categories.
		 *
		 * @param int $category_id  // The $category_id.
		 */
		private function export_gift( int $category_id ): string {
			$category_ids = $this->get_descendant_category_ids( $category_id );

			if ( empty( $category_ids ) ) {
				return '';
			}

			$placeholders = implode( ',', array_fill( 0, count( $category_ids ), '?' ) );

			$questions = $this->db->get_records_select(
				'mmogame_qb_questions',
				'questioncategoryid IN (' . $placeholders . ')',
				$category_ids,
				'questioncategoryid ASC, id ASC',
				'id, name, questiontext, generalfeedback, qtype, questioncategoryid'
			);

			if ( empty( $questions ) ) {
				return '';
			}

			$output           = '';
			$current_category = null;

			foreach ( $questions as $question ) {
				$category_path = $this->get_category_gift_path( (int) $question->questioncategoryid, $category_id );

				if ( $category_path !== $current_category ) {
					if ( '' !== $category_path ) {
						$output .= '$CATEGORY: ' . $category_path . "\n\n";
					} elseif ( null !== $current_category ) {
						// A category can be moved under a newer parent. Sorting by
						// ID can then return to the export root after a child.
						$output .= '$CATEGORY: top' . "\n\n";
					}
					$current_category = $category_path;
				}

				$question_name = $this->gift_escape_text( (string) $question->name );
				$question_text = $this->gift_escape_text( (string) $question->questiontext );

				$output .= '::' . $question_name . '::' . $question_text . " {\n";

				$answers = $this->db->get_records_select(
					'mmogame_qb_questions_answers',
					'questionid = ?',
					array( (int) $question->id ),
					'id ASC',
					'answertext, fraction' . ( mmogame_feedback_schema_ready() ? ', feedback' : '' )
				);

				$shortanswer = 'shortanswer' === $question->qtype;
				$has_distractor = false;
				foreach ( $answers as $answer ) {
					$has_distractor = $has_distractor || (float) $answer->fraction < 1.0;
				}
				foreach ( $answers as $answer ) {
					$fraction    = (float) $answer->fraction;
					$answer_text = $this->gift_escape_text( (string) $answer->answertext );
					$feedback = (string) ( $answer->feedback ?? '' );
					if ( '' !== $feedback ) {
						$answer_text .= '#' . $this->gift_escape_text( $feedback );
					}

					if ( $shortanswer ) {
						$weight = $fraction >= 1.0 ? '' : '%' . $this->gift_format_fraction( $fraction ) . '%';
						$output .= '=' . $weight . $answer_text . "\n";
					} elseif ( $fraction >= 1.0 ) {
						$output .= ( $has_distractor ? '=' : '~%100%' ) . $answer_text . "\n";
					} elseif ( 0.0 !== $fraction ) {
						$output .= '~%' . $this->gift_format_fraction( $fraction ) . '%' . $answer_text . "\n";
					} else {
						$output .= '~' . $answer_text . "\n";
					}
				}

				$general_feedback = (string) ( $question->generalfeedback ?? '' );
				if ( '' !== $general_feedback ) {
					$output .= '####' . $this->gift_escape_text( $general_feedback ) . "\n";
				}
				$output .= "}\n\n";
			}

			return $output;
		}

		/**
		 * Returns category options in parent-before-child order, with indentation labels.
		 *
		 * @return array<int,array{id:int,label:string}>
		 */
		private function get_category_tree_options(): array {
			$categories = $this->db->get_records_select(
				'mmogame_qb_questioncategories',
				'',
				null,
				'parent ASC, name ASC, id ASC',
				'id, name, parent'
			);

			if ( empty( $categories ) ) {
				return array();
			}

			$children = array();

			foreach ( $categories as $category ) {
				$parent = (int) $category->parent;

				if ( ! isset( $children[ $parent ] ) ) {
					$children[ $parent ] = array();
				}

				$children[ $parent ][] = $category;
			}

			foreach ( $children as &$items ) {
				usort(
					$items,
					static function ( $a, $b ): int {
						$name_compare = strnatcasecmp( (string) $a->name, (string) $b->name );

						if ( 0 !== $name_compare ) {
							return $name_compare;
						}

						return (int) $a->id <=> (int) $b->id;
					}
				);
			}
			unset( $items );

			$options = array();
			$this->append_category_tree_options( 0, 0, $children, $options );

			return $options;
		}

		/**
		 * Appends category options recursively.
		 *
		 * @param int   $parent_id  : The parent_id.
		 * @param int   $depth    : The depth.
		 * @param array $children   : The children.
		 * @param array $options    : The options.
		 */
		private function append_category_tree_options( int $parent_id, int $depth, array $children, array &$options ): void {
			if ( empty( $children[ $parent_id ] ) ) {
				return;
			}

			foreach ( $children[ $parent_id ] as $category ) {
				$prefix    = str_repeat( '— ', $depth );
				$options[] = array(
					'id'    => (int) $category->id,
					'label' => $prefix . (string) $category->name,
				);

				$this->append_category_tree_options( (int) $category->id, $depth + 1, $children, $options );
			}
		}

		/**
		 * Returns the selected category id and all descendant category ids.
		 *
		 * @param int $category_id  : The categoryid.
		 * @return array<int,int>
		 */
		private function get_descendant_category_ids( int $category_id ): array {
			$categories = $this->db->get_records_select(
				'mmogame_qb_questioncategories',
				'',
				null,
				'parent ASC, id ASC',
				'id, parent'
			);

			$children = array();

			foreach ( $categories as $category ) {
				$parent = (int) $category->parent;

				if ( ! isset( $children[ $parent ] ) ) {
					$children[ $parent ] = array();
				}

				$children[ $parent ][] = (int) $category->id;
			}

			$ids   = array();
			$stack = array( $category_id );

			while ( ! empty( $stack ) ) {
				$current = array_pop( $stack );

				if ( in_array( $current, $ids, true ) ) {
					continue;
				}

				$ids[] = $current;

				if ( ! empty( $children[ $current ] ) ) {
					foreach ( array_reverse( $children[ $current ] ) as $child_id ) {
						$stack[] = $child_id;
					}
				}
			}

			return $ids;
		}

		/**
		 * Returns the exported category path relative to the selected export root.
		 *
		 * @param int $category_id  : The selected root category.
		 * @param int $root_category_id : The root category_id.
		 */
		private function get_category_gift_path( int $category_id, int $root_category_id ): string {
			if ( $category_id <= 0 || $category_id === $root_category_id ) {
				return '';
			}

			$segments = array();

			while ( $category_id > 0 && $category_id !== $root_category_id ) {
				$category = $this->get_category_by_id( $category_id );

				if ( ! $category ) {
					break;
				}

				array_unshift( $segments, (string) $category->name );
				$category_id = (int) $category->parent;
			}

			if ( empty( $segments ) ) {
				return '';
			}

			$escaped_segments = array_map(
				array( $this, 'gift_escape_category_segment' ),
				$segments
			);

			// A leading top/context token is reserved by the importer. Add
			// an explicit root marker when that token is a literal category.
			if ( 'top' === strtolower( $escaped_segments[0] ) ||
				in_array( $escaped_segments[0], array( '$module$', '$course$', '$coursecat$', '$system$' ), true ) ) {
				array_unshift( $escaped_segments, 'top' );
			}
			return implode( '/', $escaped_segments );
		}


		/**
		 * Returns a question category by its id.
		 *
		 * @param int $category_id Question category id.
		 * @return object|null Question category record, or null when not found.
		 */
		private function get_category_by_id( int $category_id ) {
			return $this->db->get_record_select(
				'mmogame_qb_questioncategories',
				'id = ?',
				array( $category_id ),
				'id, name, parent'
			);
		}

		/**
		 * Escapes question text for safe use in GIFT format.
		 *
		 * @param string $text Raw question or answer text.
		 * @return string Escaped GIFT text.
		 */
		private function gift_escape_text( string $text ): string {
			$text = wp_strip_all_tags( $text );
			$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
	
			return strtr(
				$text,
				array(
					'\\' => '\\\\',
					"\n" => '\\n',
					':'  => '\\:',
					'{'  => '\\{',
					'}'  => '\\}',
					'='  => '\\=',
					'~'  => '\\~',
					'#'  => '\\#',
				)
			);
		}

		/**
		 * Escapes a category path segment for safe use in GIFT format.
		 *
		 * @param string $text Raw category segment text.
		 * @return string Escaped category segment.
		 */
		private function gift_escape_category_segment( string $text ): string {
			$text = trim( wp_strip_all_tags( $text ) );
			// Escape both a literal backslash and the hierarchy separator.
			return strtr( $text, array( '\\' => '\\\\', '/' => '\\/' ) );
		}

		/**
		 * Formats the fraction.
		 *
		 * @param float $fraction   : The fraction.
		 */
		private function gift_format_fraction( float $fraction ): string {
			$percent = $fraction * 100;

			if ( abs( $percent - round( $percent ) ) < 0.00001 ) {
				return (string) round( $percent );
			}

			return rtrim( rtrim( number_format( $percent, 5, '.', '' ), '0' ), '.' );
		}
	}

	new MmoGame_Gift_Exporter();
}
