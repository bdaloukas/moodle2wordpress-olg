<?php
/**
 * Seed data for Octopus Learning Games custom tables.
 *
 * @package OctopusLearningGames
 */

defined( 'ABSPATH' ) || exit;

/**
 * Get the plugin database adapter used by activation seed routines.
 *
 * @return mmogame_database_wordpress
 */
function mmogame_seed_db(): mmogame_database_wordpress {
	static $db = null;

	if ( null === $db ) {
		$db = new mmogame_database_wordpress();
	}

	return $db;
}

/**
 * Count rows in a plugin-owned seed table.
 *
 * @param string $table Full database table name.
 * @return int Row count.
 */
function mmogame_seed_count_rows( string $table ): int {
	return mmogame_seed_db()->count_records_select( $table, '' );
}

/**
 * Insert one seed record into a plugin-owned custom table.
 *
 * @param string $table         Full database table name.
 * @param array  $data          Column/value pairs.
 * @param array  $_format       Legacy wpdb insert formats; the adapter builds formats internally.
 * @param string $error_message Error message if insert fails.
 * @return int Insert id.
 * @throws \RuntimeException    Throws Runtime Exception.
 */
function mmogame_seed_insert_record( string $table, array $data, array $_format, string $error_message ): int {
	global $wpdb;

	$insert_id = mmogame_seed_db()->insert_record( $table, $data );

	if ( null === $insert_id ) {
		throw new \RuntimeException(
			esc_html( $error_message . ' ' . $wpdb->last_error )
		);
	}

	return (int) $insert_id;
}

/**
 * Seed a few default multiple-choice questions when the question bank is empty.
 */
function mmogame_seed_default_multiple_choice_questions(): void {
	global $wpdb;

	$questions_table  = $wpdb->prefix . 'mmogame_qb_questions';
	$answers_table    = $wpdb->prefix . 'mmogame_qb_questions_answers';
	$categories_table = $wpdb->prefix . 'mmogame_qb_questioncategories';
	$mmogame_table    = $wpdb->prefix . 'mmogame';

	// Do not insert sample questions if the question bank already contains data.
	$questions_count = mmogame_seed_count_rows( $questions_table );

	if ( $questions_count > 0 ) {
		return;
	}

	$now = time();

	$category_id = mmogame_seed_insert_record(
		$categories_table,
		array(
			'name'   => 'Demo questions',
			'parent' => 0,
		),
		array( '%s', '%d' ),
		'[octopus-learning-games] insert question category failed:'
	);

	$questions = array(
		array(
			'name'            => 'Basic arithmetic',
			'questiontext'    => 'What is 2 + 2?',
			'generalfeedback' => '2 + 2 equals 4.',
			'answers'         => array(
				array( 'Four', 1.0 ),
				array( 'Three', 0.0 ),
				array( 'Five', 0.0 ),
			),
		),
		array(
			'name'            => 'Color recognition',
			'questiontext'    => 'Which color is commonly associated with a clear daytime sky?',
			'generalfeedback' => 'A clear daytime sky is commonly described as blue.',
			'answers'         => array(
				array( 'Blue', 1.0 ),
				array( 'Green', 0.0 ),
				array( 'Red', 0.0 ),
				array( 'Yellow', 0.0 ),
			),
		),
		array(
			'name'            => 'Days of the week',
			'questiontext'    => 'Which day comes after Monday?',
			'generalfeedback' => 'Tuesday comes after Monday.',
			'answers'         => array(
				array( 'Tuesday', 1.0 ),
				array( 'Sunday', 0.0 ),
				array( 'Friday', 0.0 ),
				array( 'Wednesday', 0.0 ),
				array( 'Saturday', 0.0 ),
			),
		),
	);

	foreach ( $questions as $question ) {
		$question_id = mmogame_seed_insert_record(
			$questions_table,
			array(
				'name'               => $question['name'],
				'questiontext'       => $question['questiontext'],
				'generalfeedback'    => $question['generalfeedback'],
				'qtype'              => 'multichoice',
				'questioncategoryid' => $category_id,
				'timecreated'        => $now,
				'timemodified'       => $now,
			),
			array( '%s', '%s', '%s', '%s', '%d', '%d', '%d' ),
			'[octopus-learning-games] insert question failed:'
		);

		foreach ( $question['answers'] as $answer ) {
			mmogame_seed_insert_record(
				$answers_table,
				array(
					'questionid' => $question_id,
					'answertext' => $answer[0],
					'fraction'   => $answer[1],
				),
				array( '%d', '%s', '%f' ),
				'[octopus-learning-games] insert answer failed:'
			);
		}
	}

	$mmogameid = mmogame_seed_insert_record(
		$mmogame_table,
		array(
			'name'        => 'Quiz Alone',
			'qbank'       => 'WordPress',
			'qbankparams' => $category_id,
			'type'        => 'quiz',
			'mode'        => 'alone',
			'kinduser'    => 'guid',
			'numgame'     => 1,
			'enabled'     => 1,
		),
		array( '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%d' ),
		'[octopus-learning-games] insert demo game failed:'
	);
	mmogame_seed_insert_state( $mmogameid );

	$mmogameid = mmogame_seed_insert_record(
		$mmogame_table,
		array(
			'name'        => 'Quiz Aduel',
			'qbank'       => 'WordPress',
			'qbankparams' => $category_id,
			'type'        => 'quiz',
			'mode'        => 'aduel',
			'kinduser'    => 'guid',
			'numgame'     => 1,
			'enabled'     => 1,
		),
		array( '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%d' ),
		'[octopus-learning-games] insert demo game failed:'
	);
	mmogame_seed_insert_state( $mmogameid );

	$mmogameid = mmogame_seed_insert_record(
		$mmogame_table,
		array(
			'name'        => 'Quiz Split',
			'qbank'       => 'WordPress',
			'qbankparams' => $category_id,
			'type'        => 'quiz',
			'mode'        => 'split',
			'kinduser'    => 'guid',
			'numgame'     => 1,
			'enabled'     => 1,
		),
		array( '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%d' ),
		'[octopus-learning-games] insert demo game failed:'
	);
	mmogame_seed_insert_state( $mmogameid );

	mmogame_create_demo_page_if_missing();
}

/**
 * Set the state of game to "Playing"
 *
 * @param int $mmogameid    : The mmogameid.
 */
function mmogame_seed_insert_state( int $mmogameid ) {
	mmogame_seed_insert_record(
		'mmogame_aa_states',
		array(
			'mmogameid' => $mmogameid,
			'numgame'   => 1,
			'state'     => 1,
		),
		array( '%d', '%d', '%d' ),
		'[octopus-learning-games] insert state failed:'
	);
}

/**
 * Seed avatar records when the avatars table is empty.
 *
 * @throws \RuntimeException    Avatar did not found.
 */
function mmogame_seed_avatars_if_empty(): void {
	global $wpdb;

	$table = $wpdb->prefix . 'mmogame_aa_avatars';

	$count = mmogame_seed_count_rows( $table );

	if ( $count > 0 ) {
		return;
	}

	$base_dir = MMOGAME_DIR . 'assets/avatars';
	if ( ! is_dir( $base_dir ) ) {
		throw new \RuntimeException(
			esc_html__( '[octopus-learning-games] avatars dir not found: ', 'octopus-learning-games' ) . esc_html( $base_dir )
		);
	}

	foreach ( new DirectoryIterator( $base_dir ) as $dirinfo ) {
		if ( $dirinfo->isDot() || ! $dirinfo->isDir() ) {
			continue;
		}

		$subdir  = $dirinfo->getFilename();
		$subpath = $dirinfo->getPathname();

		foreach ( new DirectoryIterator( $subpath ) as $fileinfo ) {
			if ( $fileinfo->isDot() || ! $fileinfo->isFile() ) {
				continue;
			}

			$filename = $fileinfo->getFilename();

			// Allow only supported image file extensions.
			if ( ! preg_match( '/\.(png|jpe?g|svg|webp)$/i', $filename ) ) {
				continue;
			}

			// The table is empty, so no duplicate check is needed.
			mmogame_seed_insert_record(
				$table,
				array(
					'directory' => $subdir,
					'filename'  => $filename,
					'numused'   => 0,
					'randomkey' => random_int( 1, PHP_INT_MAX ),
				),
				array( '%s', '%s', '%d', '%d' ),
				'[octopus-learning-games] insert avatar failed:'
			);
		}
	}
}

/**
 * Seed color palette records when the color palettes table is empty.
 */
function mmogame_seed_colorpalettes_if_empty(): void {
	global $wpdb;

	$table = $wpdb->prefix . 'mmogame_aa_colorpalettes';

	$count = mmogame_seed_count_rows( $table );

	if ( 0 < $count ) {
		return;
	}

	$rows = array(
		array( 'Game Design', 'Dragon Idle', 10190553, 7992050, 6799194, 13693522, 12540705, 12540705, 10190553, 6799194, 7992050, 13693522, 22.025316455696 ),
		array( 'Game Design', 'Valheim / UI Redesign', 4506098, 6202559, 3565683, 2310181, 6189872, 2310181, 3565683, 6189872, 6202559, 4506098, 124.13793103448 ),
		array( 'Game Design', 'Luscus art (2016-2018)', 9473522, 3312601, 7520754, 10542066, 15891512, 3312601, 15891512, 9473522, 7520754, 10542066, 208.02395209581 ),
		array( 'Game Design', 'Robin: Sherwood Marauders', 14239842, 3426675, 15918928, 14254616, 15886409, 3426675, 14239842, 15886409, 14254616, 15918928, 220 ),
		array( 'Game Design', 'Illustrations - Crusader Kings III', 15331314, 4014123, 9208134, 12562531, 5848098, 4014123, 5848098, 9208134, 12562531, 15331314, 68.571428571429 ),
		array( 'Game Design', 'Crash On The Run Concept Art', 848411, 15918653, 15909685, 15878412, 7546399, 7546399, 15878412, 848411, 15909685, 15918653, 5 ),
		array( 'Game Design', 'Village Square', 14256587, 8706308, 9486122, 14256968, 12535082, 12535082, 14256968, 9486122, 8706308, 14256587, 10.872483221477 ),
		array( 'Fashion', 'Liubov Pogorela', 9409190, 4606809, 15915221, 14257035, 14268600, 4606809, 9409190, 14257035, 14268600, 15915221, 224.21052631579 ),
		array( 'Fashion', 'Zeynep Çelik', 12538973, 15907739, 14259838, 4202778, 9195586, 4202778, 9195586, 12538973, 14259838, 15907739, 11.052631578947 ),
		array( 'Fashion', 'Edina Csoboth', 2570329, 2064780, 14264203, 7555644, 14251615, 2570329, 7555644, 2064780, 14251615, 14264203, 219.6 ),
		array( 'Architecture', 'IND architects', 6130342, 3170419, 11587033, 3319462, 10916402, 3170419, 6130342, 3319462, 10916402, 11587033, 197.01492537313 ),
		array( 'Architecture', 'HOLZBRÜCKE | FULL CGI', 1329292, 2714790, 15912470, 15889413, 14226948, 1329292, 14226948, 2714790, 15889413, 15912470, 214 ),
		array( 'Travel', 'Yakobchuk Olena', 14145497, 1589337, 6130342, 12548927, 9187099, 1589337, 9187099, 6130342, 12548927, 14145497, 203.07692307692 ),
		array( 'Travel', 'Tryfonov', 4818572, 10541529, 14266726, 12556649, 10890541, 10890541, 4818572, 12556649, 14266726, 10541529, 0 ),
		array( 'Travel', 'Tierney', 5333132, 8820646, 12570073, 12552022, 9195307, 9195307, 5333132, 12552022, 8820646, 12570073, 22.268041237113 ),
		array( 'Illustration', 'Graziela Andrade', 15890819, 15897792, 15916706, 15903633, 7553334, 7553334, 15890819, 15897792, 15903633, 15916706, 10.819672131148 ),
		array( 'Flavour', 'Aliaksandr Barouski', 14273154, 15920095, 14267785, 10911581, 9198666, 9198666, 10911581, 14267785, 14273154, 15920095, 16.363636363636 ),
		array( 'Travel', 'Simona', 5148070, 15911685, 15900421, 15908753, 4205858, 4205858, 5148070, 15900421, 15911685, 15908753, 22 ),
		array( 'Travel', 'RightFramePhotoVideo', 2899801, 12238630, 14014822, 9203789, 15894603, 2899801, 9203789, 15894603, 12238630, 14014822, 214.66666666667 ),
		array( 'Travel', 'Mrton', 6202559, 4020527, 7317048, 6655038, 15921906, 4020527, 6655038, 7317048, 6202559, 15921906, 100 ),
		array( 'Travel', 'Biletskiy Evgeniy', 14240356, 7540265, 1534579, 6004390, 7550761, 7540265, 7550761, 1534579, 14240356, 6004390, 343.9603960396 ),
		array( 'Fashion', 'Alena Saz', 15902281, 14263183, 15911869, 9193786, 14232363, 9193786, 14232363, 14263183, 15902281, 15911869, 10.975609756098 ),
		array( 'Flavour', 'baibaz', 10908312, 11124602, 14259308, 12545616, 15921906, 12545616, 10908312, 14259308, 11124602, 15921906, 16.216216216216 ),
		array( 'Flavour', 'Tatyana Sidyukova', 12518438, 11124602, 14240423, 239270, 15903527, 12518438, 239270, 14240423, 11124602, 15903527, 349.09090909091 ),
		array( 'Travel', 'Tryfonov', 12525356, 8169106, 15266512, 14267652, 9198914, 12525356, 9198914, 8169106, 14267652, 15266512, 355.125 ),
		array( 'Travel', 'Jag_cz', 306623, 311231, 153945, 10528259, 15917257, 153945, 306623, 311231, 10528259, 15917257, 180 ),
		array( 'Travel', 'Sondem', 2244641, 5862221, 3489837, 7048265, 5844002, 2244641, 5844002, 3489837, 5862221, 7048265, 118.06451612903 ),
		array( 'Game Design', 'Carlos Cavalcante', 947049, 887912, 6012716, 15897924, 14254175, 947049, 887912, 6012716, 14254175, 15897924, 174.05940594059 ),
		array( 'Fashion', 'Macarena Ibsen', 7537175, 5846311, 12550763, 15909294, 12539478, 7537175, 5846311, 12539478, 12550763, 15909294, 348.84955752212 ),
		array( 'Wilderness', 'Asian tropical rainforest', 1517057, 2899969, 8955420, 6255382, 14014839, 1517057, 2899969, 6255382, 8955420, 14014839, 84.324324324324 ),
		array( 'Graphic Design', 'Rebranding Casa dos Rapazes', 215718, 219276, 239164, 15903056, 15886409, 215718, 219276, 239164, 15886409, 15903056, 213.86503067485 ),
		array( 'Game Design', 'Merge Game - Objects & Props - Part 3', 14769906, 8664998, 5327858, 8627768, 13955686, 8664998, 5327858, 8627768, 14769906, 13955686, 281.62162162162 ),
		array( 'Game Design', 'Isometric Game Design for Sunny House', 5451174, 296921, 6320925, 15900733, 15891253, 5451174, 6320925, 296921, 15891253, 15900733, 258.84297520661 ),
	);

	foreach ( $rows as $row ) {
		mmogame_seed_insert_record(
			$table,
			array(
				'category'   => sanitize_text_field( $row[0] ),
				'name'       => sanitize_text_field( $row[1] ),
				'color1'     => absint( $row[2] ),
				'color2'     => absint( $row[3] ),
				'color3'     => absint( $row[4] ),
				'color4'     => absint( $row[5] ),
				'color5'     => absint( $row[6] ),
				'colorsort1' => absint( $row[7] ),
				'colorsort2' => absint( $row[8] ),
				'colorsort3' => absint( $row[9] ),
				'colorsort4' => absint( $row[10] ),
				'colorsort5' => absint( $row[11] ),
				'hue'        => (float) $row[12],
			),
			array(
				'%s',
				'%s',
				'%d',
				'%d',
				'%d',
				'%d',
				'%d',
				'%d',
				'%d',
				'%d',
				'%d',
				'%d',
				'%f',
			),
			'[octopus-learning-games] color palette seed insert failed:'
		);
	}
}

/**
 * Create the Octopus Learning Games demo page from existing demo games if it does not already exist.
 *
 * Reads the main mmogame table and creates one shortcode per game, using the
 * game id as the shortcode id and the game name as the shortcode label.
 *
 * @return void
 */
function mmogame_create_demo_page_if_missing(): void {
	$existing_page = get_page_by_path( 'octopus-learning-games-demo' );

	if ( $existing_page ) {
		return;
	}

	$db = new mmogame_database_wordpress();

	$games = $db->get_records_select(
		'mmogame',
		'',
		null,
		'id ASC',
		'id, name'
	);

	if ( empty( $games ) ) {
		return;
	}

	$shortcodes = array();

	foreach ( $games as $game ) {
		$shortcodes[] = sprintf(
			'[octopus_learning_games id=%d label="%s"]',
			(int) $game->id,
			esc_attr( (string) $game->name )
		);
	}

	wp_insert_post(
		array(
			'post_title'   => __( 'Octopus Learning Games Demo', 'octopus-learning-games' ),
			'post_name'    => 'octopus-learning-games-demo',
			'post_content' => implode( "\n\n", $shortcodes ),
			'post_status'  => 'draft',
			'post_type'    => 'page',
		)
	);
}
