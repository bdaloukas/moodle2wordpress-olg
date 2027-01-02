=== Octopus Learning Games ===
Contributors: bdaloukas
Tags: game, quiz, learning, education, multiplayer
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.11.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Educational games for individual, competitive and collaborative learning, with eight game types and 61 game-mode combinations.

== Description ==

Octopus Learning Games is an educational gaming platform for WordPress. Its eight game types and 61 game-mode combinations support individual practice, competition and collaboration. Teachers create learning activities, select content and embed games in pages using shortcodes. The responsive interface adapts to desktops, laptops, tablets and smartphones.

= Games =

* Anagram: rearrange letter tiles to reconstruct words.
* Crossword: solve connected word grids using short-answer questions.
* Hangman: discover words by selecting letters, with individual, competitive and teacher-controlled rounds.
* PWN: a number-based game that does not require a question bank.
* Quiz: answer questions individually or in competitive and shared-device sessions.
* Snakes: answer questions and move around a game board.
* Syllable: combine syllables to construct words.
* WordSearch: find words hidden in a letter grid.

Available modes depend on the game type. They include individual play (Alone), asynchronous two-player competition (ADuel), independent split-screen play, races, team tasks, relay play and cooperative modes.

= Game modes by type =

* Anagram: Alone, ADuel, Split, SplitRace, SplitCoop, SplitRelay, Majority, Unanimity and SplitTeamRace.
* Crossword: Alone, ADuel, Split, SplitRace and Cooperative.
* Hangman: Alone, ADuel, Split and Step.
* PWN: ADuel, Alone, ClassChallenge, Cooperative, Majority, Marathon, Puzzle, Split, SplitCoop, SplitRace, SplitRelay, SplitSurvival, SplitTeamRace, Sprint, Step and Unanimity.
* Quiz: Alone, ADuel, Split, ArgueGraph, Majority and Unanimity.
* Snakes: Alone, ADuel, Split, SplitRace, Cooperative, SplitRelay and SplitTeamRace.
* Syllable: Alone, ADuel, Split, SplitRace, Cooperative, SplitRelay and SplitTeamRace.
* WordSearch: Alone, ADuel, Split, SplitRace, Cooperative, SplitRelay and SplitTeamRace.

= Collaborative Quiz =

* ArgueGraph: pairs learners who initially disagree to encourage peer discussion and argumentation.
* Majority: groups make decisions through majority voting.
* Unanimity: groups discuss and work toward unanimous agreement.

Teachers manage classroom sessions and issue join codes. Public participation requires HTTPS; local HTTP is restricted to loopback development sites.

= Features =

* Individual and shared-device activities with scoring, rankings and feedback.
* Adaptive question selection and answer-specific feedback in supported Quiz modes.
* Keyboard and touch controls, avatars and other supported input options.
* Question bank with filters, search, pagination, optional quality review and editing.
* GIFT import and export for supported question types and feedback.
* Session administration, grades, history, research CSV exports and learning analytics.
* Optional learning-event recording, disabled by default.
* Greek and English translations.

Reports describe observed practice performance. They do not measure delayed learning retention on their own.

== Installation ==

1. Install and activate Octopus Learning Games through the WordPress Plugins page.
2. Create or import question-bank content for game types that use questions.
3. Create and enable an activity, then insert its generated shortcode in a page or post. Example:

`[octopus_learning_games id="1"]`

4. Open the page and start the activity.

The legacy `[mmogame]` shortcode is retained for existing installations.

== Frequently Asked Questions ==

= Can participants play without a WordPress account? =

Yes, where supported and enabled. Collaborative Quiz participants join a teacher-managed session using a classroom code. Authentication options depend on the activity configuration; public Collaborative Quiz requires HTTPS.

= Is multiplayer online? =

ADuel supports asynchronous competition against a recorded opponent. Other modes support shared-device or split-screen participants, and some modes use teacher-controlled sessions. The available arrangements depend on the game.

= Does every game need a question bank? =

No. PWN is a number-based game that does not require one. Other game types use suitable questions or words from the question bank.

= Does the plugin require JavaScript? =

Yes. Gameplay requires a modern browser with JavaScript enabled.

= Which languages are supported? =

English and Greek translation catalogs are bundled. Word-based activities also depend on the available question-bank content.

= What happens to game data when the plugin is uninstalled? =

Gameplay data is retained by default. Administrators may enable permanent data removal in the plugin settings before uninstalling. Back up the database before enabling that option.

= Are all game modes available by default? =

Yes, after the database upgrade. The three collaborative Quiz modes require teacher-managed sessions, not development switches.

== Requirements ==

* WordPress 6.2 or newer.
* PHP 8.1 or newer.
* A modern browser with JavaScript enabled.
* InnoDB database tables for operations that require transactions, including question editing.
* PHP GD for the custom Snakes board image functionality where used.

== Screenshots ==

1. Starting game with one player on the device.
2. Quiz gameplay screen with answers, timer, and score (QuizAlone).
3. Quiz gameplay screen with answers, timer, and score (QuizAduel).
4. Starting game with two players in one computer using gamepads (gamepads are optional).
5. Quiz gameplay screen with answers, timer, and score (QuizSplit).
6. Quiz gameplay screen with answers, timer, and score (mobile phone).
7. Administrative page.

== Changelog ==

= 1.11.1 =

* Updated the plugin description, collaborative learning documentation and FAQ.
* No gameplay or database schema changes.

= 1.11.0 =

* Enabled Quiz ArgueGraph, Majority and Unanimity after database upgrade, with no development switches.
* Added HTTPS/loopback transport checks and short-lived database-backed request limits for collaborative Quiz.
* Updated the collaborative Quiz reference to Moodle mmoGame 2027010101.
* Added a separate rate-counter table via database migration 1.0.23; existing gameplay and history are preserved.

= 1.10.5 =

* Expanded the WordPress edition from the 1.0.3 public release to eight game types and their mode-specific activities.
* Added Anagram, Crossword, Hangman, PWN, Snakes, Syllable and WordSearch game types alongside Quiz.
* Added individual, asynchronous, shared-device, competitive and collaborative modes where applicable.
* Extended Quiz feedback, supported GIFT imports and exports, and legacy shortcode compatibility.
* Added question-bank search, filters, pagination, quality review and the question editor.
* Added game-session history, research reporting, learning analytics and optional learning-event recording.
* Included experimental Quiz collaboration modes for isolated test installations; these remain disabled by default.
* Updated Greek and English PHP and JavaScript translation catalogs.
* Updated the database schema to 1.0.22, with additive migrations from the original public version.

= 1.0.3 =

* Renamed plugin for WordPress.org slug reservation.

= 1.0.2 =

* Fixes and improvements.

= 1.0.0 =

* Initial public release.

== Upgrade Notice ==

= 1.11.1 =

Documentation update; schema remains 1.0.23.

= 1.11.0 =

Back up plugin files and the database, finish active games, and visit WordPress administration to complete schema 1.0.23. Verify the three collaborative Quiz modes on an HTTPS staging site before deployment.

= 1.10.5 =

Back up plugin files and the database before upgrading. Visit the WordPress administration to complete any pending database migrations to schema 1.0.22. Verify existing questions, shortcodes and game history on a staging installation before deploying to a production site.

== Privacy ==

The plugin stores activity content, game sessions, participant identifiers (including browser-based identifiers and WordPress user IDs where applicable), attempts, scores, progress and rankings in the local WordPress database. Depending on the mode, it may also store group participation, match records and question snapshots.

Administrators can optionally enable learning-event recording for supported games. Recording is disabled by default. Disabling recording does not delete historical event data. Administrative reports and exports may contain pseudonymous participant identifiers and learning-performance information.

Collaborative Quiz keeps short-lived keyed-hash rate counters in a separate table, not raw peer addresses or station secrets. Expired counters are removed during subsequent traffic.

Site administrators should review who can access reports and exports, define appropriate retention practices for their educational context, and protect any exported data and backups. Gameplay records are retained on uninstall unless permanent deletion has been explicitly enabled.

== External Services ==

The plugin's gameplay and reporting features operate on the local WordPress site. Gameplay data is not sent by the plugin to a third-party service.

== Credits ==

Octopus Learning Games is developed by Vasileios Daloukas. It includes adapted components from the Moodle mmoGame project and retains source-file copyright and license notices.

See `licenses/assets.txt` and the bundled license files for third-party asset notices and attributions.

== Security ==

Administrative operations use WordPress capabilities and nonce validation. Guest gameplay uses plugin-issued, server-validated session identifiers. Gameplay requests use the WordPress REST API. Logged-in requests use WordPress nonces where required.
