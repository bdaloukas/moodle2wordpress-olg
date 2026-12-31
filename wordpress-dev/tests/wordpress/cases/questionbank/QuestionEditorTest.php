<?php
/** Native editor transactions, content revisions, stable IDs and historical protection. */
defined( 'OLG_WP_TEST_BOOTSTRAPPED' ) || exit;
require_once dirname( __DIR__ ) . '/stations/StationTestCase.php';
require_once MMOGAME_DIR . 'admin/includes/class-mmogame-admin-question-editor.php';
require_once MMOGAME_DIR . 'admin/includes/class-mmogame-admin-question-editor-store.php';

final class OLG_QuestionEditorTest extends OLG_StationTestCase {
    private array $categories = array();
    private MmoGame_Admin_Question_Editor_Store $editor;

    public function set_up(): void {
        parent::set_up();
        global $wpdb;
        $this->categories = array();
        $this->editor = new MmoGame_Admin_Question_Editor_Store( $wpdb );
    }

    private function category(): int {
        $id = $this->insert_fixture( 'mmogame_qb_questioncategories', array(
            'name' => 'OLG editor ' . bin2hex( random_bytes( 6 ) ), 'parent' => 0,
        ) );
        $this->categories[] = $id;
        return $id;
    }

    private function option( string $text, string $fraction, string $feedback = '', int $id = 0 ): array {
        return array( 'id' => (string) $id, 'answertext' => $text, 'fraction' => $fraction, 'feedback' => $feedback );
    }

    private function fresh( int $category ): array {
        return array(
            'question_id' => '0', 'question_operation' => 'save', 'question_complete' => '1',
            'question_revision' => '', 'question_rows' => '3',
            'name' => "Άθροισμα O'Reilly", 'qtype' => 'multichoice', 'questioncategoryid' => (string) $category,
            'questiontext' => '<p>Πόσο κάνει 2 + 2;</p>', 'generalfeedback' => '<p>Πρόσθεσε τους αριθμούς.</p>',
            'answers' => array(
                $this->option( '4', '1', 'Σωστά!' ),
                $this->option( '3', '0.123456789', "Σκέψου ξανά.\nΔοκίμασε πρόσθεση." ),
                $this->option( '2', '0', 'Όχι ακόμη.' ),
            ),
        );
    }

    private function save( array $raw ): array {
        // This is the actual form parser and storage service, bypassing only
        // access-control/redirect transport in the admin action controller.
        return $this->editor->save( MmoGame_Admin_Question_Editor::parse( wp_slash( $raw ) ) );
    }

    private function create( int $category ): int {
        $result = $this->save( $this->fresh( $category ) );
        $this->assertSame( 'added', $result['result'] );
        $this->assertGreaterThan( 0, $result['id'] );
        return $result['id'];
    }

    private function snapshot( int $id ): array {
        $state = $this->editor->snapshot( $id );
        $this->assertIsArray( $state );
        $this->assertSame( $id, (int) $state['question']->id );
        return $state;
    }

    private function raw_form( array $state ): array {
        $q = $state['question'];
        $rows = array();
        foreach ( $state['answers'] as $a ) {
            $rows[] = $this->option( (string) $a->answertext, (string) $a->fraction, (string) $a->feedback, (int) $a->id );
        }
        return array(
            'question_id' => (string) $q->id, 'question_operation' => 'save', 'question_complete' => '1',
            'question_revision' => MmoGame_Admin_Question_Editor::revision( $q, $state['answers'] ),
            'question_rows' => (string) count( $rows ), 'name' => (string) $q->name, 'qtype' => (string) $q->qtype,
            'questioncategoryid' => (string) $q->questioncategoryid, 'questiontext' => (string) $q->questiontext,
            'generalfeedback' => (string) $q->generalfeedback, 'answers' => $rows,
        );
    }

    private function answer_ids( array $state ): array {
        return array_map( static fn( $a ) => (int) $a->id, $state['answers'] );
    }

    private function rejected( string $code, callable $operation ): void {
        try {
            $operation();
        } catch ( MmoGame_Question_Edit_Error $e ) {
            $this->assertSame( $code, $e->getMessage() );
            return;
        }
        $this->fail( 'Expected editor rejection: ' . $code );
    }

    private function cache_keys( int $id, array $categories ): array {
        $keys = array( 'get_question' . $id, 'get_answers_for_question' . $id, 'get_questions0' );
        foreach ( $categories as $category ) {
            $keys[] = 'get_questions' . $category;
            $keys[] = 'category_has_questions_' . $category;
        }
        return $keys;
    }

    private function prime_caches( array $keys ): void {
        foreach ( $keys as $key ) {
            wp_cache_set( $key, 'OLG-test-sentinel', 'mmogame' );
        }
    }

    private function assert_caches( array $keys, bool $preserved ): void {
        foreach ( $keys as $key ) {
            $found = null;
            $value = wp_cache_get( $key, 'mmogame', false, $found );
            $this->assertSame( $preserved, $found, $key );
            if ( $preserved ) {
                $this->assertSame( 'OLG-test-sentinel', $value );
            }
        }
    }

    public function test_create_sanitizes_new_content_and_unchanged_save_preserves_rows_and_cache(): void {
        $category = $this->category();
        $form = $this->fresh( $category );
        $form['questiontext'] = '<p onclick="alert(1)">Πόσο κάνει 2 + 2;</p>';
        $result = $this->save( $form );
        $this->assertSame( 'added', $result['result'] );
        $id = $result['id'];
        $state = $this->snapshot( $id );
        $this->assertSame( "Άθροισμα O'Reilly", $state['question']->name );
        $this->assertStringContainsString( 'Πόσο κάνει 2 + 2;', $state['question']->questiontext );
        $this->assertStringNotContainsString( 'onclick', $state['question']->questiontext );
        $this->assertStringNotContainsString( 'alert(1)', $state['question']->questiontext );
        $this->assertSame( $category, (int) $state['question']->questioncategoryid );
        $this->assertCount( 3, $state['answers'] );
        $this->assertCount( 3, array_unique( $this->answer_ids( $state ) ) );
        $this->assertEqualsWithDelta( 0.123456789, (float) $state['answers'][1]->fraction, 1e-12 );
        $this->assertSame( "Σκέψου ξανά.\nΔοκίμασε πρόσθεση.", $state['answers'][1]->feedback );

        $keys = $this->cache_keys( $id, array( $category ) );
        $this->prime_caches( $keys );
        $unchanged = $this->save( $this->raw_form( $state ) );
        $this->assertSame( 'unchanged', $unchanged['result'] );
        $this->assertFalse( $unchanged['changed'] );
        $this->assertEquals( $state, $this->snapshot( $id ) );
        $this->assert_caches( $keys, true );
    }

    public function test_edit_moves_category_preserves_surviving_answer_ids_and_invalidates_caches(): void {
        $old = $this->category();
        $new = $this->category();
        $id = $this->create( $old );
        $before = $this->snapshot( $id );
        $ids = $this->answer_ids( $before );
        $form = $this->raw_form( $before );
        $form['questioncategoryid'] = (string) $new;
        $form['answers'][1]['feedback'] = 'Νέα ανατροφοδότηση.';
        $form['answers'][2]['answertext'] = '';
        $form['answers'][] = $this->option( '5', '0', 'Νέα επιλογή.' );
        $form['question_rows'] = '4';

        $keys = $this->cache_keys( $id, array( $old, $new ) );
        $this->prime_caches( $keys );
        $result = $this->save( $form );
        $this->assertSame( 'updated', $result['result'] );
        $this->assertSame( $id, $result['id'] );
        $after = $this->snapshot( $id );
        $this->assertSame( $new, (int) $after['question']->questioncategoryid );
        $this->assertGreaterThan( (int) $before['question']->timemodified, (int) $after['question']->timemodified );
        $this->assertSame( $before['question']->timecreated, $after['question']->timecreated );
        $this->assertCount( 3, $after['answers'] );
        $newids = $this->answer_ids( $after );
        $this->assertSame( array_slice( $ids, 0, 2 ), array_slice( $newids, 0, 2 ) );
        $this->assertNotContains( $ids[2], $newids );
        $this->assertNotContains( $newids[2], $ids );
        $this->assertSame( $before['answers'][1]->fraction, $after['answers'][1]->fraction );
        $this->assertSame( 'Νέα ανατροφοδότηση.', $after['answers'][1]->feedback );
        $this->assertSame( '5', $after['answers'][2]->answertext );
        $this->assert_caches( $keys, false );
    }

    public function test_stale_content_forged_ids_and_incomplete_forms_cannot_overwrite_data(): void {
        $category = $this->category();
        $id = $this->create( $category );
        $other = $this->create( $category );
        $snapshot = $this->snapshot( $id );
        $otherstate = $this->snapshot( $other );
        $stale = $this->raw_form( $snapshot );
        // A separate writer changes only an answer, without changing the
        // question timestamp. The full stored-content revision must catch it.
        global $wpdb;
        $this->assertSame( 1, $wpdb->update( $wpdb->prefix . 'mmogame_qb_questions_answers',
            array( 'feedback' => 'Άλλος συντάκτης' ), array( 'id' => (int) $snapshot['answers'][0]->id ) ) );
        $current = $this->snapshot( $id );
        $this->assertSame( $snapshot['question']->timemodified, $current['question']->timemodified );
        $keys = $this->cache_keys( $id, array( $category ) );
        $this->prime_caches( $keys );
        $stale['name'] = 'Stale change';
        $this->rejected( 'stale', fn() => $this->save( $stale ) );

        $base = $this->raw_form( $current );
        $bad = $base;
        $bad['answers'][1]['id'] = (string) $otherstate['answers'][0]->id;
        $this->rejected( 'stale', fn() => $this->save( $bad ) );
        $bad = $base;
        unset( $bad['answers'][1] );
        $this->rejected( 'invalid', fn() => $this->save( $bad ) );
        $bad = $base;
        $bad['answers'][1]['fraction'] = '1e999';
        $this->rejected( 'fraction', fn() => $this->save( $bad ) );
        $bad = $base;
        $bad['question_complete'] = '0';
        $this->rejected( 'invalid', fn() => $this->save( $bad ) );
        $this->assertEquals( $current, $this->snapshot( $id ) );
        $this->assertEquals( $otherstate, $this->snapshot( $other ) );
        $this->assert_caches( $keys, true );
    }

    public function test_copy_and_delete_are_distinct_operations_and_leave_original_intact(): void {
        $category = $this->category();
        $target = $this->category();
        $id = $this->create( $category );
        $original = $this->snapshot( $id );
        $form = $this->raw_form( $original );
        $form['question_operation'] = 'copy';
        $form['questioncategoryid'] = (string) $target;
        $form['name'] = 'Αντίγραφο';
        $saved = $this->save( $form );
        $this->assertSame( 'copied', $saved['result'] );
        $copy = $saved['id'];
        $this->assertNotSame( $id, $copy );
        $cloned = $this->snapshot( $copy );
        $this->assertSame( 'Αντίγραφο', $cloned['question']->name );
        $this->assertSame( $target, (int) $cloned['question']->questioncategoryid );
        $this->assertCount( 3, $cloned['answers'] );
        $this->assertEmpty( array_intersect( $this->answer_ids( $original ), $this->answer_ids( $cloned ) ) );
        foreach ( $cloned['answers'] as $i => $answer ) {
            $this->assertSame( $copy, (int) $answer->questionid );
            $this->assertSame( $original['answers'][$i]->answertext, $answer->answertext );
            $this->assertSame( $original['answers'][$i]->feedback, $answer->feedback );
            $this->assertSame( $original['answers'][$i]->fraction, $answer->fraction );
        }
        $modified = (int) $cloned['question']->timemodified;
        $this->rejected( 'stale', fn() => $this->editor->remove( $copy, $modified - 1 ) );
        $this->assertEquals( $cloned, $this->snapshot( $copy ) );
        $keys = $this->cache_keys( $copy, array( $target ) );
        $this->prime_caches( $keys );
        $deleted = $this->editor->remove( $copy, $modified );
        $this->assertSame( 'deleted', $deleted['result'] );
        $this->assertNull( $this->editor->snapshot( $copy ) );
        $this->assertSame( 0, ( new MmoGame_Database_WordPress() )->count_records_select(
            'mmogame_qb_questions_answers', 'questionid = ?', array( $copy ) ) );
        $this->assert_caches( $keys, false );
        $this->assertEquals( $original, $this->snapshot( $id ) );
    }

    private function quiz_call( string $method, array $args ): array {
        $request = new WP_REST_Request( 'POST', '/octopus-learning-games/v1/ajax' );
        $request->set_header( 'Content-Type', 'application/json' );
        $request->set_body( wp_json_encode( array( 'methodname' => $method, 'args' => $args ) ) );
        $response = rest_do_request( $request );
        $this->assertInstanceOf( WP_REST_Response::class, $response );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $body = $response->get_data();
        $this->assertIsArray( $body );
        $this->assertArrayHasKey( 'data', $body );
        $data = is_string( $body['data'] ) ? json_decode( $body['data'], true, 64, JSON_THROW_ON_ERROR ) : $body['data'];
        $this->assertIsArray( $data );
        return $this->ok( $data );
    }

    public function test_real_quiz_history_blocks_mutation_but_allows_copy(): void {
        $category = $this->category();
        $target = $this->category();
        // Keep this gameplay fixture a conventional single-correct MCQ.
        $initial = $this->fresh( $category );
        $initial['answers'][1]['fraction'] = '0';
        $id = $this->save( $initial )['id'];
        $original = $this->snapshot( $id );
        $game = array( 'id' => $this->insert_fixture( 'mmogame', array(
            'name' => 'Editor history integration', 'qbank' => 'WordPress', 'qbankparams' => (string) $category,
            'numgame' => 1, 'type' => 'quiz', 'mode' => 'alone', 'kinduser' => 'guid', 'enabled' => 1,
            'selection' => 'heuristic', 'specificfeedback' => 1,
        ) ), 'type' => 'quiz', 'mode' => 'alone' );
        $this->insert_fixture( 'mmogame_aa_states', array(
            'mmogameid' => $game['id'], 'numgame' => 1, 'state' => 1, 'hashcompute' => '',
        ) );
        $session = $this->quiz_call( 'mmogame_start_session', array(
            'mmogameid' => $game['id'], 'session' => $this->launch( $game ), 'kinduser' => 'guid',
            'user' => $this->device_guid(), 'avatars' => 0, 'colorpalettes' => 0,
        ) );
        $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $session['sessionkey'] );
        $attempt = $this->quiz_call( 'mmogame_quiz_get_attempt', array( 'sessionkey' => $session['sessionkey'] ) );
        $this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/D', $attempt['attemptkey'] );
        $saved = $this->record( 'mmogame_quiz_attempts', 'mmogameid = ? AND attemptkey = ?',
            array( $game['id'], $attempt['attemptkey'] ) );
        $this->assertSame( $id, (int) $saved->queryid );
        $correct = (int) $original['answers'][0]->id;
        $answer = $this->quiz_call( 'mmogame_quiz_set_answer', array(
            'sessionkey' => $session['sessionkey'], 'attemptkey' => $attempt['attemptkey'],
            'answer' => (string) $correct, 'subcommand' => '',
        ) );
        $this->assertSame( 1, (int) $answer['iscorrect'] );
        $saved = $this->record( 'mmogame_quiz_attempts', 'id = ?', array( $saved->id ) );
        $this->assertSame( $correct, (int) $saved->useranswerid );
        $this->assertGreaterThan( 0, (int) $saved->timeanswer );

        $form = $this->raw_form( $original );
        $form['name'] = 'Αλλαγή ιστορικής ερώτησης';
        $this->rejected( 'history', fn() => $this->save( $form ) );
        $this->rejected( 'history', fn() => $this->editor->remove( $id, (int) $original['question']->timemodified ) );
        $this->assertEquals( $original, $this->snapshot( $id ) );

        $form['question_operation'] = 'copy';
        $form['questioncategoryid'] = (string) $target;
        $copy = $this->save( $form );
        $this->assertSame( 'copied', $copy['result'] );
        $this->assertNotSame( $id, $copy['id'] );
        $this->assertEmpty( array_intersect( $this->answer_ids( $original ), $this->answer_ids( $this->snapshot( $copy['id'] ) ) ) );
        $this->assertEquals( $original, $this->snapshot( $id ) );
        $this->assertEquals( $saved, $this->record( 'mmogame_quiz_attempts', 'id = ?', array( $saved->id ) ) );
    }

    /**
     * The editor's own commits can end PHPUnit's outer SQL transaction.
     * Parent cleanup tracks the created categories/game/session. Rows inserted
     * by the editor itself (including a copy on an assertion failure) must
     * also be removed, strictly by the fresh categories owned by this test.
     */
    public function tear_down(): void {
        global $wpdb;
        try {
            if ( 'olg_phpunit' !== DB_NAME || 'olg_phpunit' !== DB_USER || 'olgtest_' !== $wpdb->prefix ||
                'olg_phpunit' !== $wpdb->get_var( 'SELECT DATABASE()' ) ||
                'olg_phpunit' !== explode( '@', (string) $wpdb->get_var( 'SELECT CURRENT_USER()' ), 2 )[0] ) {
                throw new RuntimeException( 'Refusing editor fixture cleanup outside the OLG disposable database.' );
            }
            if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
                throw new RuntimeException( 'Could not begin editor fixture cleanup.' );
            }
            try {
                foreach ( $this->categories as $category ) {
                    $ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE questioncategoryid=%d',
                        $wpdb->prefix . 'mmogame_qb_questions', $category ) );
                    if ( $wpdb->last_error || ! is_array( $ids ) ) {
                        throw new RuntimeException( 'Could not enumerate editor fixtures.' );
                    }
                    foreach ( $ids as $id ) {
                        if ( false === $wpdb->delete( $wpdb->prefix . 'mmogame_qb_questions_answers', array( 'questionid' => (int) $id ) ) ||
                            false === $wpdb->delete( $wpdb->prefix . 'mmogame_qb_questions', array( 'id' => (int) $id, 'questioncategoryid' => $category ) ) ) {
                            throw new RuntimeException( 'Could not remove editor fixture.' );
                        }
                        wp_cache_delete( 'get_question' . $id, 'mmogame' );
                        wp_cache_delete( 'get_answers_for_question' . $id, 'mmogame' );
                    }
                    wp_cache_delete( 'get_questions' . $category, 'mmogame' );
                    wp_cache_delete( 'category_has_questions_' . $category, 'mmogame' );
                }
                wp_cache_delete( 'get_questions0', 'mmogame' );
                if ( false === $wpdb->query( 'COMMIT' ) ) {
                    throw new RuntimeException( 'Could not commit editor fixture cleanup.' );
                }
            } catch ( Throwable $e ) {
                $wpdb->query( 'ROLLBACK' );
                throw $e;
            }
        } finally {
            parent::tear_down();
        }
    }
}
