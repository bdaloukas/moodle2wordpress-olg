<?php
// Local CLI only. Creates a fresh, synthetic course, and never modifies a pre-existing course.
define('CLI_SCRIPT', true);
if (PHP_SAPI !== 'cli') {
    exit(2);
}
/**
 * Generate a synthetic user password from the installed site's own policy.
 * The value is only returned through the private machine-to-machine result.
 */
function olg_demo_password(): string {
    global $CFG;
    $groups = [
        ['ABCDEFGHJKLMNPQRSTUVWXYZ', max(4, (int)($CFG->minpasswordupper ?? 0))],
        ['abcdefghijkmnopqrstuvwxyz', max(4, (int)($CFG->minpasswordlower ?? 0))],
        ['0123456789', max(4, (int)($CFG->minpassworddigits ?? 0))],
        ['!@#$%&*+-_=.?', max(4, (int)($CFG->minpasswordnonalphanum ?? 0))],
    ];
    $length = max(32, (int)($CFG->minpasswordlength ?? 0), array_sum(array_column($groups, 1)));
    if ($length > 256) {
        throw new RuntimeException('The local Moodle password policy exceeds the demo generator limit.');
    }
    $all = implode('', array_column($groups, 0));
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $parts = [];
        foreach ($groups as [$alphabet, $minimum]) {
            for ($i = 0; $i < $minimum; $i++) {
                $parts[] = $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        }
        while (count($parts) < $length) {
            $parts[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($parts) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$parts[$i], $parts[$j]] = [$parts[$j], $parts[$i]];
        }
        $candidate = implode('', $parts);
        $error = '';
        if (!function_exists('check_password_policy') || check_password_policy($candidate, $error)) {
            return $candidate;
        }
    }
    throw new RuntimeException('Unable to generate a password that meets the local Moodle password policy.');
}

try {
    $request = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($request) || ($request['disposable'] ?? false) !== true) {
        throw new RuntimeException('An explicit disposable Moodle opt-in is required.');
    }
    $root = realpath($request['root'] ?? '');
    if (!$root || !is_readable($root . '/config.php')) {
        throw new RuntimeException('Point to the Moodle installation containing config.php.');
    }
    $password = $request['password'] ?? null;
    $token = $request['token'] ?? '';
    if (($password !== null && (!is_string($password) || strlen($password) < 12))
        || !preg_match('/^[a-f0-9]{12}$/D', $token)) {
        throw new RuntimeException('Invalid synthetic account settings (password: at least 12 characters).');
    }
    require_once($root . '/config.php');
    $url = parse_url($CFG->wwwroot);
    if (!in_array(strtolower(trim($url['host'] ?? '', '[]')), ['localhost', '127.0.0.1', '::1'], true)
        || !in_array($url['scheme'] ?? '', ['http', 'https'], true)) {
        throw new RuntimeException('Provisioning is restricted to a loopback Moodle site. No course created.');
    }
    // A localhost web server must not point at a remote production database.
    $dbhost = strtolower(trim((string)($CFG->dbhost ?? ''), '[]'));
    if (!in_array($dbhost, ['localhost', '127.0.0.1', '::1'], true)
        && !preg_match('/^(localhost|127\.0\.0\.1):[0-9]+$/D', $dbhost)) {
        throw new RuntimeException('The demo needs a loopback database host as well as a loopback web URL.');
    }
    if (!class_exists('mod_mmogame\\local\\type_registry')
        || !class_exists('mod_mmogame\\local\\qbank\\question_pool_access')) {
        throw new RuntimeException('Install the supported Octopus Learning Games Moodle activity first.');
    }
    require_once($CFG->dirroot . '/course/lib.php');
    require_once($CFG->dirroot . '/course/modlib.php');
    require_once($CFG->dirroot . '/user/lib.php');
    require_once($CFG->libdir . '/questionlib.php');
    require_once($CFG->dirroot . '/question/format.php');
    require_once($CFG->dirroot . '/question/format/gift/format.php');
    $generatedpassword = $password === null;
    if ($generatedpassword) {
        $password = olg_demo_password();
    }
    if (function_exists('check_password_policy')) {
        $passworderror = '';
        if (!check_password_policy($password, $passworderror)) {
            throw new RuntimeException('The synthetic password does not meet the local Moodle password policy.');
        }
    }
    $admin = get_admin();
    if (!$admin) {
        throw new RuntimeException('An installed Moodle database with an administrator is required.');
    }
    \core\session\manager::set_user($admin);
    $categoryid = (int)($request['category'] ?? 0);
    $DB->get_record('course_categories', ['id' => $categoryid], 'id', MUST_EXIST);
    $manual = enrol_get_plugin('manual');
    if (!$manual || !enrol_is_enabled('manual')) {
        throw new RuntimeException('Manual enrolment must be enabled on this disposable site.');
    }
    $roles = [];
    foreach (['student', 'editingteacher'] as $role) {
        $roles[$role] = $DB->get_field('role', 'id', ['shortname' => $role], MUST_EXIST);
    }
    $short = 'OLG-DEMO-' . strtoupper($token);
    if ($DB->record_exists('course', ['shortname' => $short])) {
        throw new RuntimeException('Demo course already exists; choose a fresh run.');
    }
    foreach (['student', 'editingteacher'] as $role) {
        if ($DB->record_exists('user', ['username' => 'olg-demo-' . $role . '-' . $token])) {
            throw new RuntimeException('Synthetic username already exists; no accounts modified.');
        }
    }
    foreach (['words', 'quiz', 'all'] as $key) {
        if (!is_file($request['gift'][$key] ?? '') || !is_readable($request['gift'][$key])) {
            throw new RuntimeException('Missing generated GIFT question file.');
        }
    }
    $gameplans = [
        ['anagram', 'alone'], ['crossword', 'alone'], ['hangman', 'alone'], ['pwn', 'alone'],
        ['quiz', 'alone'], ['snakes', 'alone'], ['syllable', 'alone'], ['wordsearch', 'alone'],
        ['quiz', 'split'], ['quiz', 'split', 'quiz-split-four'],
        ['quiz', 'split', 'quiz-feedback'], ['quiz', 'split', 'quiz-multiinput'], ['quiz', 'majority'], ['quiz', 'unanimity'], ['quiz', 'arguegraph'],
    ];
    // Check compatibility before any database writes.
    foreach ($gameplans as [$type, $mode]) {
        $definition = \mod_mmogame\local\type_registry::get($type)->modes()[$mode] ?? null;
        if (!$definition || !$definition->selectable) {
            throw new RuntimeException('Unsupported demo mode: ' . $type . '-' . $mode);
        }
    }
    $activitybanks = \mod_mmogame\local\qbank\question_pool_access::uses_activity_banks();
    if ($activitybanks && !method_exists(
        \core_question\local\bank\question_bank_helper::class, 'create_default_open_instance')) {
        throw new RuntimeException('Unsupported shared question bank API.');
    }
    // Never use a pre-existing category of QUESTIONS; the course below is new.
    $course = create_course((object)[
        'fullname' => 'Octopus Learning Games – demonstration',
        'shortname' => $short, 'category' => $categoryid, 'summary' => 'Synthetic sample content only.',
        'summaryformat' => FORMAT_PLAIN, 'format' => 'topics', 'visible' => 1, 'lang' => 'en',
    ]);
    // Keep progress visible if setup fails. Do not silently delete any course.
    fwrite(STDERR, "Created demonstration course: " . $course->id . PHP_EOL);
    $PAGE->set_course($course);
    $coursecontext = context_course::instance($course->id);
    $PAGE->set_context($coursecontext);
    $PAGE->set_url(new moodle_url('/course/view.php', ['id' => $course->id]));
    $import = static function ($ctx, $path) use ($course) {
        $category = question_get_default_category($ctx->id, true);
        $format = new qformat_gift();
        $format->setCategory($category);
        $format->setContexts([$ctx]);
        $format->setCourse($course);
        $format->setFilename($path);
        $format->setRealfilename(basename($path));
        $format->setMatchgrades('error');
        $format->setCatfromfile(false);
        $format->setContextfromfile(false);
        $format->setStoponerror(true);
        ob_start();
        try {
            if (!$format->importpreprocess() || !$format->importprocess() || !$format->importpostprocess()) {
                throw new RuntimeException('GIFT question import failed.');
            }
        } finally {
            ob_end_clean();
        }
        return $category->id;
    };
    if ($activitybanks) {
        $helper = '\\core_question\\local\\bank\\question_bank_helper';
        $words = $helper::create_default_open_instance($course, 'Demo vocabulary');
        $quiz = $helper::create_default_open_instance($course, 'Demo science and maths');
        $wordcat = $import(context_module::instance($words->id), $request['gift']['words']);
        $quizcat = $import(context_module::instance($quiz->id), $request['gift']['quiz']);
    } else {
        $wordcat = $quizcat = $import($coursecontext, $request['gift']['all']);
    }
    $manualinstance = null;
    foreach (enrol_get_instances($course->id, true) as $instance) {
        if ($instance->enrol === 'manual') {
            $manualinstance = $instance;
            break;
        }
    }
    if (!$manualinstance) {
        $id = $manual->add_instance($course, ['status' => ENROL_INSTANCE_ENABLED]);
        $manualinstance = $DB->get_record('enrol', ['id' => $id], '*', MUST_EXIST);
    }
    $users = [];
    foreach ($roles as $role => $roleid) {
        $username = 'olg-demo-' . $role . '-' . $token;
        $userid = user_create_user((object)[
            'username' => $username, 'password' => $password, 'auth' => 'manual',
            'firstname' => 'Demo', 'lastname' => $role === 'student' ? 'Learner' : 'Teacher',
            'email' => $username . '@example.invalid', 'confirmed' => 1,
            'mnethostid' => $CFG->mnet_localhost_id, 'lang' => 'en',
        ], true, false);
        $manual->enrol_user($manualinstance, $userid, $roleid);
        $users[$role === 'student' ? 'student' : 'teacher'] = $username;
    }
    $games = [];
    foreach ($gameplans as $plan) {
        [$type, $mode] = $plan;
        $key = $plan[2] ?? ($type . '-' . $mode);
        $data = (object)[
            'modulename' => 'mmogame', 'course' => $course->id, 'section' => 0, 'visible' => 1,
            'name' => ucfirst($type) . ' – ' . ucfirst($mode) . ($key !== $type . '-' . $mode ? ' (' . substr($key, 5) . ')' : ''),
            'introeditor' => ['text' => 'Synthetic game demonstration.', 'format' => FORMAT_HTML, 'itemid' => 0],
            'qbank' => $type === 'pwn' ? '' : 'moodlequestion',
            'categoryid1' => $type === 'pwn' ? 0 : (in_array($type, ['quiz', 'snakes'], true) ? $quizcat : $wordcat),
            'subcategories' => 0, 'pin' => random_int(100000, 999999), 'numgame' => 1, 'enabled' => 1,
            'kinduser' => $mode === 'arguegraph' ? 'guid' : 'moodle', 'selection' => 'heuristic',
            'typemode' => $type . '-' . $mode, 'language' => 'en', 'striptags' => 1, 'specificfeedback' => 1,
            'typecrossword_words' => 4, 'typewordsearch_words' => 4,
        ];
        $module = create_module($data);
        $cmid = (int)$module->coursemodule;
        $games[$key] = ['cmid' => $cmid, 'started' => false];
        // For fresh solo/split fixtures, use exactly the plugin's authenticated
        // teacher services instead of waiting for a browser to click a form.
        // Collaborative modes have their own start/resume UI.
        if (in_array($mode, ['alone', 'split'], true)) {
            try {
                if (in_array($type, ['quiz', 'anagram'], true)) {
                    $service = 'mmogametype_' . $type . '\\local\\legacy_teacher';
                    $service::apply($cmid, ['nextstate']);
                } else if ($type === 'hangman') {
                    $cm = get_coursemodule_from_id('mmogame', $cmid, 0, false, MUST_EXIST);
                    require_capability('mod/mmogame:manage', context_module::instance($cmid));
                    \mmogametype_hangman\local\guard::run((int)$cm->instance, static function () use ($cm) {
                        $game = \mod_mmogame\local\mmogame::create(
                            new \mmogametype_hangman\local\hangman_database(), (int)$cm->instance);
                        if (!$game instanceof \mmogametype_hangman\local\mmogametype_hangman) {
                            throw new RuntimeException('Hangman fixture could not be opened.');
                        }
                        $game->teacher('start', (int)$game->get_rstate()->param1);
                    });
                } else {
                    $service = 'mmogametype_' . $type . '\\local\\teacher';
                    $service::apply($cmid, 'state1', 1);
                }
                $games[$key]['started'] = true;
            } catch (Throwable $e) {
                // Starting one game must not prevent the remaining synthetic
                // fixtures from being created and captured.
                $games[$key]['start_error'] = get_class($e);
                fwrite(STDERR, 'Demo activity start deferred: ' . $key . PHP_EOL);
            }
        }
    }
    echo PHP_EOL . 'OLG_DEMO_RESULT=' . json_encode([
        'base_url' => $CFG->wwwroot, 'course_id' => (int)$course->id, 'shortname' => $short,
        'users' => $users, 'games' => $games,
        'generated_password' => $generatedpassword ? $password : null,
        // GUID ArgueGraph explicitly rejects forced login and proxies. Do not
        // change global Moodle security policy just to create promotional media.
        'arguegraph_unavailable' => !empty($CFG->forcelogin) ? 'ArgueGraph requires GUID access, which is disabled by the site forced-login policy.'
            : ((!empty($CFG->reverseproxy) || !empty($CFG->sslproxy)) ? 'ArgueGraph GUID access is unavailable on proxy-configured sites.' : null),
    ], JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $e) {
    // Do not dump the request, password, stack frames or Moodle configuration.
    $message = $e->getMessage();
    if (isset($password) && is_string($password) && $password !== '') {
        $message = str_replace($password, '[redacted]', $message);
    }
    fwrite(STDERR, 'Demo setup stopped: ' . $message . PHP_EOL);
    exit(1);
}
