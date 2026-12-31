<?php
/**
 * Imports GIFT questions into the Octopus Learning Games custom question bank.
 *
 * @package OctopusLearningGames
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles GIFT file uploads and imports questions into custom tables.
 */
class MmoGame_Gift_Importer {
	/**
	 * The database that be used.
	 *
	 * @var db
	 */
	private $db;

	/**
	 * Initializes the importer and registers admin hooks.
	 */
	public function __construct() {
		$this->db = new MmoGame_Database_WordPress();
		add_action( 'admin_menu', array( $this, 'register_admin_page' ), 20 );
	}

	/**
	 * Registers the GIFT import admin submenu page.
	 *
	 * @return void
	 */
	public function register_admin_page(): void {
		add_submenu_page(
			'mmogame-question-bank',
			__( 'Import GIFT', 'octopus-learning-games' ),
			__( 'Import', 'octopus-learning-games' ),
			'manage_options',
			'mmogame-gift-importer',
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Returns existing question categories for the import parent selector.
	 *
	 * @return array<int,object{id:int,name:string,parent:int}>
	 */
	private function get_category_options(): array {
		$records = $this->db->get_records_sql(
			'SELECT id, name, parent FROM {mmogame_qb_questioncategories} ORDER BY parent, name'
		);

		if ( ! is_array( $records ) ) {
			return array();
		}

		return array_values( $records );
	}

	/**
	 * Builds indented labels for the category selector.
	 *
	 * @param array<int,object{id:int,name:string,parent:int}> $categories Existing categories.
	 * @return array<int,string>
	 */
	private function build_category_labels( array $categories ): array {
		$children = array();

		foreach ( $categories as $category ) {
			$parent_category = isset( $category->parent ) ? (int) $category->parent : 0;

			if ( ! isset( $children[ $parent_category ] ) ) {
				$children[ $parent_category ] = array();
			}

			$children[ $parent_category ][] = $category;
		}

		$labels = array();
		$walker = function ( int $parent_category, int $depth ) use ( &$walker, &$labels, $children ): void {
			if ( empty( $children[ $parent_category ] ) ) {
				return;
			}

			foreach ( $children[ $parent_category ] as $category ) {
				$id   = isset( $category->id ) ? (int) $category->id : 0;
				$name = isset( $category->name ) ? (string) $category->name : '';

				if ( $id <= 0 || '' === $name ) {
					continue;
				}

				$labels[ $id ] = str_repeat( '— ', $depth ) . $name;
				$walker( $id, $depth + 1 );
			}
		};

		$walker( 0, 0 );

		foreach ( $categories as $category ) {
			$id   = isset( $category->id ) ? (int) $category->id : 0;
			$name = isset( $category->name ) ? (string) $category->name : '';

			if ( $id > 0 && '' !== $name && ! isset( $labels[ $id ] ) ) {
				$labels[ $id ] = $name;
			}
		}

		return $labels;
	}

	/**
	 * Ensures that the selected import parent category exists.
	 *
	 * @param int $category_id    : The category id.
	 *
	 * @throws RuntimeException  : The selected import category does not exist.
	 */
	private function validate_import_parent_category( int $category_id ): int {
		if ( $category_id <= 0 ) {
			throw new RuntimeException( esc_html__( 'Please select an import category.', 'octopus-learning-games' ) );
		}

		$category = $this->db->get_record_select(
			'mmogame_qb_questioncategories',
			'id = ?',
			array( $category_id )
		);

		if ( null === $category ) {
			throw new RuntimeException( esc_html__( 'The selected import category does not exist.', 'octopus-learning-games' ) );
		}

		return $category_id;
	}

	/**
	 * Renders the GIFT import admin page and processes submitted uploads.
	 *
	 * @return void
	 * @throws RuntimeException : No file was uploaded.
	 */
	public function render_admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'octopus-learning-games' ) );
		}
		$result                    = null;
		$error                     = '';
		$selected_base_category_id = 0;
		$category_labels           = $this->build_category_labels( $this->get_category_options() );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- This only checks whether the form was submitted; the nonce is verified immediately below before processing input.
		if ( isset( $_POST['mmogame_gift_import_submit'] ) ) {
			check_admin_referer( 'mmogame_gift_import_action', 'mmogame_gift_import_nonce' );
			try {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce was verified above; value is cast to int before use.
				$selected_base_category_id = isset( $_POST['import_category_id'] ) ? (int) wp_unslash( $_POST['import_category_id'] ) : 0;
				$selected_base_category_id = $this->validate_import_parent_category( $selected_base_category_id );

				// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce was verified above; raw $_FILES is required by wp_handle_upload().
				if ( empty( $_FILES['gift_file'] ) || ! is_array( $_FILES['gift_file'] ) ) {
					throw new RuntimeException( esc_html__( 'No file was uploaded.', 'octopus-learning-games' ) );
				}

				require_once ABSPATH . 'wp-admin/includes/file.php';

				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_handle_upload() requires the raw $_FILES entry and validates the upload.
				$file = $_FILES['gift_file'];

				// The uploaded file is handled only through WordPress upload APIs.
				// It is restricted to plain-text GIFT files, read as text, imported into
				// custom database tables, and deleted immediately after processing.
				$upload = wp_handle_upload(
					$file,
					array(
						'test_form' => true,
						'action'    => 'mmogame_gift_import',
						'mimes'     => array(
							'txt'  => 'text/plain',
							'gift' => 'text/plain',
						),
					)
				);

				if ( isset( $upload['error'] ) ) {
					throw new RuntimeException( esc_html( $upload['error'] ) );
				}

				if ( empty( $upload['file'] ) || ! is_string( $upload['file'] ) ) {
					throw new RuntimeException( esc_html__( 'Unable to read the file.', 'octopus-learning-games' ) );
				}

				$path = $upload['file'];

				if ( ! is_readable( $path ) ) {
					wp_delete_file( $path );
					throw new RuntimeException( esc_html__( 'Unable to read the file.', 'octopus-learning-games' ) );
				}

				$filesize = filesize( $path );

				if ( false === $filesize || $filesize <= 0 || $filesize > 2 * 1024 * 1024 ) {
					wp_delete_file( $path );
					throw new RuntimeException( esc_html__( 'The file is empty or too large.', 'octopus-learning-games' ) );
				}

				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a validated uploaded text file after wp_handle_upload().
				$contents = file_get_contents( $path );

				wp_delete_file( $path );

				if ( false === $contents || '' === trim( $contents ) ) {
					throw new RuntimeException( esc_html__( 'The file is empty or too large.', 'octopus-learning-games' ) );
				}

				$contents = $this->validate_uploaded_gift_contents( $contents );
				$result   = $this->import_gift( $contents, $selected_base_category_id );
			} catch ( Throwable $e ) {
				$error = __( 'The import could not be completed. Please check the file and try again.', 'octopus-learning-games' );
			}
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Octopus Learning Games GIFT Importer', 'octopus-learning-games' ); ?></h1>
			<p><?php esc_html_e( 'Uploads a GIFT file and imports categories, questions, and answers into the plugin custom tables.', 'octopus-learning-games' ); ?></p>
			<?php if ( $error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
			<?php endif; ?>
			<?php if ( is_array( $result ) ) : ?>
				<div class="notice notice-success">
					<p><strong><?php esc_html_e( 'Import completed.', 'octopus-learning-games' ); ?></strong></p>
					<ul>
<li>
				<?php
				echo esc_html(
					sprintf(
					/* translators: %d: number of categories created during import. */
						__( 'Categories created: %d', 'octopus-learning-games' ),
						(int) $result['categories_created']
					)
				);
				?>
</li>
<li>
				<?php
				echo esc_html(
					sprintf(
					/* translators: %d: number of questions imported during import. */
						__( 'Questions imported: %d', 'octopus-learning-games' ),
						(int) $result['questions_inserted']
					)
				);
				?>
</li>
<li>
				<?php
				echo esc_html(
					sprintf(
					/* translators: %d: number of answers imported during import. */
						__( 'Answers imported: %d', 'octopus-learning-games' ),
						(int) $result['answers_inserted']
					)
				);
				?>
</li>
<li>
				<?php
				echo esc_html(
					sprintf(
					/* translators: %d: number of duplicate questions skipped during import. */
						__( 'Questions skipped as duplicates: %d', 'octopus-learning-games' ),
						(int) $result['questions_skipped']
					)
				);
				?>
</li>
<li>
				<?php
				echo esc_html(
					sprintf(
					/* translators: %d: total number of questions parsed from the uploaded GIFT file. */
						__( 'Parsed questions total: %d', 'octopus-learning-games' ),
						(int) $result['questions_parsed']
					)
				);
				?>
</li>
					</ul>
				</div>
			<?php endif; ?>
			<form method="post" enctype="multipart/form-data">
				<input type="hidden" name="action" value="mmogame_gift_import" />
				<?php wp_nonce_field( 'mmogame_gift_import_action', 'mmogame_gift_import_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="import_category_id"><?php esc_html_e( 'Import under category', 'octopus-learning-games' ); ?></label></th>
						<td>
							<select name="import_category_id" id="import_category_id" required>
								<option value=""><?php esc_html_e( 'Select category', 'octopus-learning-games' ); ?></option>
								<?php foreach ( $category_labels as $category_id => $category_label ) : ?>
									<option value="<?php echo esc_attr( (string) $category_id ); ?>" <?php selected( $selected_base_category_id, (int) $category_id ); ?>>
										<?php echo esc_html( $category_label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'All categories found in the GIFT file will be imported as children of this category.', 'octopus-learning-games' ); ?></p>
							<?php if ( empty( $category_labels ) ) : ?>
								<p class="description"><strong><?php esc_html_e( 'No question categories were found. Create a category before importing.', 'octopus-learning-games' ); ?></strong></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="gift_file"><?php esc_html_e( 'GIFT file', 'octopus-learning-games' ); ?></label></th>
						<td>
							<input type="file" name="gift_file" id="gift_file" accept=".txt,.gift,text/plain" required />
							<p class="description"><?php esc_html_e( 'Select the exported GIFT file or another compatible text file.', 'octopus-learning-games' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Import', 'octopus-learning-games' ), 'primary', 'mmogame_gift_import_submit', true, empty( $category_labels ) ? array( 'disabled' => 'disabled' ) : array() ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Validate uploaded GIFT text content before parsing/importing it.
	 *
	 * @param string $contents    : The contents.
	 * @throws RuntimeException  : The uploaded file does not appear to be a valid GIFT file.
	 */
	private function validate_uploaded_gift_contents( string $contents ): string {
		if ( '' === trim( $contents ) ) {
			throw new RuntimeException( esc_html__( 'The file is empty or too large.', 'octopus-learning-games' ) );
		}

		// Reject executable or embedded HTML content in imported files.
		// The <script> pattern below is part of validation, not inline JavaScript output.
		if ( preg_match( '/<\?php|<script\b|<iframe\b|<object\b|<embed\b/iu', $contents ) ) {
			throw new RuntimeException( esc_html__( 'The uploaded file contains disallowed content.', 'octopus-learning-games' ) );
		}

		if ( ! preg_match( '/::.*?::.*?\{/s', $contents ) && ! preg_match( '/^\s*\$CATEGORY\s*:/mi', $contents ) ) {
			throw new RuntimeException( esc_html__( 'The uploaded file does not appear to be a valid GIFT file.', 'octopus-learning-games' ) );
		}

		return $contents;
	}

	/**
	 * Imports parsed GIFT contents under the selected base category.
	 *
	 * @param string $contents Uploaded GIFT file contents.
	 * @param int    $base_category_id Parent category selected by the administrator.
	 * @return array<string,int>
	 * @throws RuntimeException  : Can't import question.
	 */
	private function import_gift( string $contents, int $base_category_id ): array {
		if ( ! mmogame_feedback_schema_ready() ) {
			throw new RuntimeException( esc_html__( 'Octopus Learning Games database upgrade failed. Check the database permissions.', 'octopus-learning-games' ) );
		}
		$contents  = $this->normalize_text( $contents );
		$questions = $this->parse_gift( $contents );
		if ( ! $questions ) {
			throw new RuntimeException( esc_html__( 'No questions were found in the GIFT file.', 'octopus-learning-games' ) );
		}
		if ( count( $questions ) > 1000 ) {
			throw new RuntimeException( esc_html__( 'The file contains too many questions.', 'octopus-learning-games' ) );
		}
		$stats = array(
			'categories_created' => 0,
			'questions_inserted' => 0,
			'answers_inserted'   => 0,
			'questions_skipped'  => 0,
			'questions_parsed'   => count( $questions ),
		);
		$now   = time();
		foreach ( $questions as $question ) {
			$category_id = $this->get_or_create_category_path( $question['category_path'], $stats, $base_category_id );
			if ( $this->question_exists( $question['name'], $question['question_text'], $category_id ) ) {
				++$stats['questions_skipped'];
				continue;
			}

			$question_id = $this->db->insert_record(
				'mmogame_qb_questions',
				array(
					'name'               => $question['name'],
					'questiontext'       => $question['question_text'],
					'generalfeedback'    => $question['generalfeedback'],
					'qtype'              => $question['qtype'],
					'questioncategoryid' => $category_id,
					'timecreated'        => $now,
					'timemodified'       => $now,
				)
			);
			if ( null === $question_id ) {
				throw new RuntimeException(
					sprintf(
						/* translators: %s: database error message. */
						esc_html__( "Can't import question: %s", 'octopus-learning-games' ),
						esc_html( $question['name'] )
					)
				);
			}
			++$stats['questions_inserted'];
			foreach ( $question['answers'] as $answer ) {
				$inserted_answer = $this->db->insert_record(
					'mmogame_qb_questions_answers',
					array(
						'questionid' => $question_id,
						'answertext' => $answer['answertext'],
						'fraction'   => $answer['fraction'],
						'feedback'   => $answer['feedback'],
					)
				);
				if ( null === $inserted_answer ) {
					throw new RuntimeException(
						sprintf(
							/* translators: %s: database error message. */
							esc_html__( "Can't import answer: %s", 'octopus-learning-games' ),
							esc_html( $answer['answertext'] )
						)
					);
				}
				++$stats['answers_inserted'];
			}
		}
		return $stats;
	}

	/**
	 * Normalizes uploaded GIFT text by removing the UTF-8 BOM, converting line endings,
	 * and ensuring the text ends with a single newline.
	 *
	 * @param string $text Raw uploaded GIFT text.
	 * @return string Normalized GIFT text.
	 */
	private function normalize_text( string $text ): string {
		// Remove UTF-8 BOM.
		$text = preg_replace( '/^\xEF\xBB\xBF/', '', $text ) ?? $text;
		// Normalize line endings.
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		return trim( $text ) . "\n";
	}

	/**
	 * Parses normalized GIFT text into question data arrays.
	 *
	 * @param string $text Normalized GIFT text.
	 * @return array<int,array{
	 *   category_path: array<int,string>,
	 *   name: string,
	 *   question_text: string,
	 *   generalfeedback: string,
	 *   answers: array<int,array{answertext:string,fraction:float,feedback:string}>
	 * }>
	 * @throws RuntimeException : An incomplete question block was found in the GIFT file.
	 */
	private function parse_gift( string $text ): array {
		$current_category_path = array();
		$questions             = array();
		$buffer                = array();
		$brace_depth           = 0;
		$opened                = false;
		foreach ( explode( "\n", $text ) as $line ) {
			// A full-line GIFT comment is not part of a question or its braces.
			if ( preg_match( '/^\s*\/\//u', $line ) ) {
				continue;
			}
			$is_category = preg_match( '/^\s*\$CATEGORY\s*:\s*(.+)\s*$/u', $line, $m );
			$is_question = preg_match( '/^\s*::/u', $line );
			if ( empty( $buffer ) ) {
				if ( $is_category ) {
					$current_category_path = $this->parse_category_path( $m[1] );
					continue;
				}
				if ( ! $is_question ) {
					continue;
				}
				$opened      = false;
				$brace_depth = 0;
			} elseif ( $is_category || $is_question ) {
				// Do not consume a later named question or category as part of
				// an incomplete previous block.
				throw new RuntimeException( esc_html__( 'An incomplete question block was found in the GIFT file.', 'octopus-learning-games' ) );
			}
			$buffer[]     = $line;
			$brace_depth += $this->gift_brace_delta( $line, $opened );
			if ( $brace_depth < 0 ) {
				throw new RuntimeException( esc_html__( 'An incomplete question block was found in the GIFT file.', 'octopus-learning-games' ) );
			}
			// Zero depth before the first opening brace is not a complete
			// question: Moodle exports can put the opening brace on its own line.
			if ( $opened && 0 === $brace_depth ) {
				$questions[] = $this->parse_question_block(
					implode( "\n", $buffer ),
					$current_category_path
				);
				$buffer = array();
			}
		}
		if ( ! empty( $buffer ) ) {
			throw new RuntimeException( esc_html__( 'An incomplete question block was found in the GIFT file.', 'octopus-learning-games' ) );
		}
		return $questions;
	}

	private function gift_brace_delta( string $line, bool &$opened ): int {
		$delta = 0;
		for ( $i = 0, $n = strlen( $line ); $i < $n; ++$i ) {
			if ( '\\' === $line[ $i ] ) {
				++$i;
			} elseif ( '{' === $line[ $i ] ) {
				$opened = true;
				++$delta;
			} elseif ( '}' === $line[ $i ] ) {
				--$delta;
			}
		}
		return $delta;
	}

	/**
	 * Parses and cleans a GIFT category path.
	 *
	 * @param string $raw Raw category path from the GIFT file.
	 * @return array<int,string> Cleaned category path segments.
	 */
	private function parse_category_path( string $raw ): array {
		$raw     = trim( $raw );
		$parts   = array();
		$segment = '';
		// Split only on unescaped separators. Keep escape sequences intact
		// until the entire category name is decoded.
		for ( $i = 0, $n = strlen( $raw ); $i < $n; ++$i ) {
			if ( '\\' === $raw[ $i ] && $i + 1 < $n ) {
				$segment .= $raw[ $i ] . $raw[ ++$i ];
			} elseif ( '/' === $raw[ $i ] ) {
				$parts[] = $segment;
				$segment = '';
			} else {
				$segment .= $raw[ $i ];
			}
		}
		$parts[] = $segment;
		$clean = array();
		$at_root = true;
		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( '' === $part ) {
				continue;
			}
			if ( $at_root && in_array( $part, array( '$module$', '$course$', '$coursecat$', '$system$' ), true ) ) {
				continue;
			}
			if ( $at_root && 'top' === strtolower( $part ) ) {
				$at_root = false;
				continue;
			}
			$at_root = false;
			$clean[] = sanitize_text_field( $this->decode_gift_text( $part ) );
		}
		return $clean;
	}

	/**
	 * Parses question block.
	 *
	 * @param string            $block Raw GIFT question block.
	 * @param array<int,string> $category_path Current category path.
	 * @return array{
	 *   category_path: array<int,string>,
	 *   name: string,
	 *   question_text: string,
	 *   generalfeedback: string,
	 *   answers: array<int,array{answertext:string,fraction:float,feedback:string}>
	 * }
	 * @throws RuntimeException  : Invalid question block.
	 */
	private function parse_question_block( string $block, array $category_path ): array {
		$block = trim( $block );
		if ( ! preg_match( '/^::(.*?)::((?:\\\\.|[^\\\\{])*)\{(.*)\}\s*$/us', $block, $m ) ) {
			throw new RuntimeException(
				sprintf(
					/* translators: %s: beginning of the invalid question block. */
					esc_html__( 'Invalid question block: %s', 'octopus-learning-games' ),
					esc_html( mb_substr( $block, 0, 200 ) )
				)
			);
		}
		$name             = trim( $this->decode_gift_text( $m[1] ) );
		$question_textraw = trim( $m[2] );
		list( $answers_block, $general_feedback ) = $this->split_general_feedback( trim( $m[3] ) );
		$question_text    = wp_kses_post( $this->cleanup_question_text( $question_textraw ) );
		$general_feedback = wp_kses_post( $this->cleanup_question_text( $general_feedback ) );
		$answers          = $this->parse_answers_block( $answers_block );
		if ( '' === $name ) {
			$name = sanitize_text_field( mb_substr( wp_strip_all_tags( $question_text ), 0, 255 ) );
		}
		if ( ! $answers ) {
			throw new RuntimeException(
				sprintf(
					/* translators: %s: question name. */
					esc_html__( 'Question "%s" has no answers.', 'octopus-learning-games' ),
					esc_html( $name )
				)
			);
		}
		return array(
			'category_path' => $category_path,
			'name'          => $name,
			'question_text' => $question_text,
			'generalfeedback' => $general_feedback,
			'qtype'         => $this->gift_question_type( $answers_block ),
			'answers'       => $answers,
		);
	}

	/**
	 * Cleans imported question text by removing leading format tags and decoding
	 * escaped GIFT characters.
	 *
	 * @param string $text Raw question text.
	 * @return string Cleaned question text.
	 */
	private function cleanup_question_text( string $text ): string {
		$text = trim( $text );
		// Remove leading format tags like [html] etc.
		$text = preg_replace( '/^\[[^\]]+\]/u', '', $text ) ?? $text;
		$text = $this->decode_gift_text( $text );
		return trim( $text );
	}

	/** The first unescaped #### starts question-wide feedback, not an answer. */
	private function split_general_feedback( string $block ): array {
		$lines = array_filter( explode( "\n", $block ), static function ( $line ) {
			return ! preg_match( '/^\s*\/\//u', $line );
		} );
		$block = implode( "\n", $lines );
		for ( $i = 0, $n = strlen( $block ); $i < $n; ++$i ) {
			if ( '\\' === $block[ $i ] ) {
				++$i;
			} elseif ( '####' === substr( $block, $i, 4 ) ) {
				return array( substr( $block, 0, $i ), substr( $block, $i + 4 ) );
			}
		}
		return array( $block, '' );
	}

	/** Split GIFT answer markers, respecting escaped reserved characters and comments. */
	private function gift_answer_parts( string $block ): array {
		$lines = array_filter( explode( "\n", $block ), static function ( $line ) {
			return ! preg_match( '/^\s*\/\//u', $line );
		} );
		$block = implode( "\n", $lines );
		$parts = array();
		$start = null;
		for ( $i = 0, $n = strlen( $block ); $i < $n; ++$i ) {
			if ( '\\' === $block[$i] ) {
				++$i;
			} elseif ( '=' === $block[$i] || '~' === $block[$i] ) {
				if ( null !== $start ) {
					$parts[] = substr( $block, $start, $i - $start );
				}
				$start = $i;
			}
		}
		if ( null !== $start ) {
			$parts[] = substr( $block, $start );
		}
		return $parts;
	}

	private function gift_question_type( string $block ): string {
		foreach ( $this->gift_answer_parts( $block ) as $part ) {
			if ( '~' === $part[0] ) {
				return 'multichoice';
			}
		}
		return 'shortanswer';
	}

	/**
	 * Parses a GIFT answer block into answer text and fraction values.
	 *
	 * @param string $answers_block Raw answers section from a GIFT question block.
	 * @return array<int,array{answertext:string,fraction:float,feedback:string}> Parsed answers.
	 */
	private function parse_answers_block( string $answers_block ): array {
		$lines   = $this->gift_answer_parts( $answers_block );
		$answers = array();
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line || preg_match( '/^\s*\/\//u', $line ) ) {
				continue;
			}
			if ( ! preg_match( '/^([~=])(?:%(-?\d+(?:\.\d+)?)%)?(.*)$/us', $line, $m ) ) {
				continue;
			}
			$prefix  = $m[1];
			$percent = isset( $m[2] ) && '' !== $m[2] ? (float) $m[2] : null;
			list( $text, $feedback ) = $this->split_answer_feedback( trim( $m[3] ) );
			// Remove answer format tags like [html] etc.
			$text = preg_replace( '/^\[[^\]]+\]/u', '', $text ) ?? $text;
			$text = trim( $this->decode_gift_text( $text ) );
			if ( '' === $text ) {
				continue;
			}
			if ( null !== $percent ) {
				if ( ! is_finite( $percent ) || $percent < -100.0 || $percent > 100.0 ) {
					throw new RuntimeException( esc_html__( 'Answer fractions must be numbers between -1 and 1.', 'octopus-learning-games' ) );
				}
				$fraction = $percent / 100.0;
			} else {
				$fraction = ( '=' === $prefix ) ? 1.0 : 0.0;
			}
			$answers[] = array(
				'answertext' => wp_kses_post( $text ),
				'fraction'   => $fraction,
				'feedback'   => wp_kses_post( trim( $this->decode_gift_text( preg_replace( '/^\[[^\]]+\]/u', '', trim( $feedback ) ) ?? $feedback ) ) ),
			);
		}
		return $answers;
	}

	/**
	 * Decodes escaped GIFT characters back to their literal text values.
	 *
	 * @param string $text Escaped GIFT text.
	 * @return string Decoded text.
	 */
	/** Split on the first unescaped GIFT feedback separator. */
	private function split_answer_feedback( string $text ): array {
		$length = strlen( $text );
		for ( $i = 0; $i < $length; ++$i ) {
			if ( '\\' === $text[ $i ] ) {
				++$i;
			} elseif ( '#' === $text[ $i ] ) {
				return array( substr( $text, 0, $i ), substr( $text, $i + 1 ) );
			}
		}
		return array( $text, '' );
	}

	private function decode_gift_text( string $text ): string {
		$replacements = array(
			'\\\\' => '\\',
			'\\n' => "\n",
			'\\:' => ':',
			'\\=' => '=',
			'\\~' => '~',
			'\\{' => '{',
			'\\}' => '}',
			'\\#' => '#',
			'\\/' => '/',
		);
		return strtr( $text, $replacements );
	}

	/**
	 * Gets or creates the category path under the selected base category.
	 *
	 * @param array<int,string> $path Category path parsed from the GIFT file.
	 * @param array<string,int> &$stats Import statistics.
	 * @param int               $base_category_id Selected parent category for this import.
	 * @return int Final category id.
	 * @throws RuntimeException When a category cannot be created.
	 */
	private function get_or_create_category_path( array $path, array &$stats, int $base_category_id ): int {
		$parent_category = $base_category_id;
		foreach ( $path as $segment ) {
			$segment = trim( $segment );
			if ( '' === $segment ) {
				continue;
			}

			$rec = $this->db->get_record_select(
				'mmogame_qb_questioncategories',
				'name = ? AND parent = ?',
				array( $segment, $parent_category )
			);

			if ( null !== $rec ) {
				$parent_category = $rec->id;
				continue;
			}
			$inserted = $this->db->insert_record(
				'mmogame_qb_questioncategories',
				array(
					'name'   => $segment,
					'parent' => $parent_category,
				)
			);
			if ( null === $inserted ) {
				throw new RuntimeException( esc_html__( "Can't create category.", 'octopus-learning-games' ) );
			}
			$parent_category = $inserted;
			++$stats['categories_created'];
		}
		return $parent_category;
	}

	/**
	 * Checks whether a question already exists in the selected category.
	 *
	 * @param string $name Question name.
	 * @param string $question_text Question text.
	 * @param int    $category_id Question category id.
	 * @return bool True when the question already exists.
	 */
	private function question_exists( string $name, string $question_text, int $category_id ): bool {
		$rec = $this->db->get_record_select(
			'mmogame_qb_questions',
			'name = ? AND questiontext = ? AND questioncategoryid = ?',
			array( $name, $question_text, $category_id )
		);

		return null !== $rec;
	}
}
new MmoGame_Gift_Importer();
