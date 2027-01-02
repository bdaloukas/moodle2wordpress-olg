=== Octopus Learning Games ===
Contributors: bdaloukas
Tags: game, quiz, learning, education, multiplayer
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.12.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Educational games for individual, competitive and collaborative learning, with eight game types and 61 game-mode combinations.

== Description ==

Teachers create and embed activities using shortcodes, for individual practice, competition and collaboration on desktop and mobile devices.

= Games =

Eight types: Anagram, Crossword, Hangman, PWN (number practice), Quiz, Snakes, Syllable and WordSearch. Activities cover vocabulary, arithmetic and question-based practice, with individual, competitive and cooperative modes.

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

= Optional multi-device input on Windows =

Shared-screen players can use independent USB mice and keyboards on supported multi-seat modes. Install and explicitly activate the Octopus Learning Games MultiInput companion (Chrome or Edge), then assign devices in the game. Esc releases capture. The last assignment can be restored locally in the same browser and site installation; an optional laptop touchpad is treated as one combined unidentified mouse source. Shared team boards and single-player sessions retain their ordinary controls.

The Windows companion is distributed separately at https://github.com/bdaloukas/moodle2wordpress-olg/releases/tag/multiinput-1.5.0 .

= Suggested research citations =

Please cite one or both relevant studies when publishing research using Octopus Learning Games:

* Daloukas, V., Karatrantou, A., Koutromanos, G., & Panagiotakopoulos, C. (2026). Practice package design in computer-assisted learning: Intrinsic interest and delayed retention. International Journal on Integrating Technology in Education, 15(3), 15–28. https://doi.org/10.5121/ijite.2026.15302
* Daloukas, V., Karatrantou, A., Koutromanos, G., & Panagiotakopoulos, C. (2026). Sharing screens during individualised digital game-based practice: Delayed performance and pupil experience in primary classrooms. International Journal on Integrating Technology in Education, 15(4), 1–18. https://doi.org/10.5121/ijite.2026.15401

The additional Moodle-derived MultiInput controller is licensed GPL-3.0-or-later; other components retain their existing license notices.

== Installation ==

1. Install and activate Octopus Learning Games through the WordPress Plugins page.
2. Create or import question-bank content for game types that use questions.
3. Create and enable an activity, then insert its generated shortcode in a page or post. Example:

`[octopus_learning_games id="1"]`

4. Open the page and start the activity.

The legacy `[mmogame]` shortcode is retained for existing installations.

== Frequently Asked Questions ==

= Can participants play without a WordPress account? =

Yes, where supported. Collaborative Quiz uses a classroom join code and requires HTTPS except on loopback.

= Is multiplayer online? =

ADuel supports asynchronous competition. Other modes support shared screens or teacher-managed sessions.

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

= 1.12.2 =
* Fix opaque game overlays and close-control placement. No database changes.

= 1.12.1 =
* Fixed shared-screen Quiz startup after selecting the number of learners.
* Preserve the appearance gate data when waiting for the game to start.
* No database schema changes.

= 1.12.0 =
* Optional Windows MultiInput: assign separate mice and keyboards to independently owned game panels, release with Esc, and restore the last local assignment.
* MultiInput requires the separately distributed browser extension and Windows helper 1.5.0. No new server-side device identifiers are stored.


= 1.11.1 =

* Updated the plugin description, collaborative learning documentation and FAQ.
* No gameplay or database schema changes.

= 1.11.0 =

* Enabled Quiz ArgueGraph, Majority and Unanimity after database upgrade, with no development switches.
* Added HTTPS/loopback transport checks and short-lived database-backed request limits for collaborative Quiz.
* Updated the collaborative Quiz reference to Moodle mmoGame 2027010101.
* Added a separate rate-counter table via database migration 1.0.23; existing gameplay and history are preserved.

= 1.10.5 =

* Added seven game types, shared-screen modes, GIFT import/export, question-bank management, feedback, reports and analytics.
* Updated Greek and English translations and database schema to 1.0.22.

= 1.0.3 =

* Renamed plugin for WordPress.org slug reservation.

= 1.0.2 =

* Fixes and improvements.

= 1.0.0 =

* Initial public release.

== Upgrade Notice ==

= 1.12.2 =

Fixes game overlays. No database changes.

= 1.12.1 =

Fixes Quiz Split startup after changing seat count. No database schema changes.

= 1.12.0 =

Install the full package; database schema remains 1.0.23. MultiInput requires the separate Windows companion 1.5.0. Back up files and data and test on staging first.

== Privacy ==

The plugin stores activity content, game sessions, participant identifiers (including browser-based identifiers and WordPress user IDs where applicable), attempts, scores, progress and rankings in the local WordPress database. Depending on the mode, it may also store group participation, match records and question snapshots.

Administrators can optionally enable learning-event recording for supported games. Recording is disabled by default. Disabling recording does not delete historical event data. Administrative reports and exports may contain pseudonymous participant identifiers and learning-performance information.

Collaborative Quiz keeps short-lived keyed-hash rate counters in a separate table, not raw peer addresses or station secrets. Expired counters are removed during subsequent traffic.

Administrators should protect reports and backups and define retention practices. Data is retained on uninstall unless permanent deletion is enabled.

== External Services ==

Gameplay and reports stay on the local WordPress site. The optional companion download opens GitHub only on request.

== Credits ==

Octopus Learning Games is developed by Vasileios Daloukas. It includes adapted components from the Moodle mmoGame project and retains source-file copyright and license notices.

See `licenses/assets.txt` and the bundled license files for third-party asset notices and attributions.

== Security ==

Administrative operations use WordPress capabilities and nonce validation. Guest gameplay uses plugin-issued, server-validated session identifiers. Gameplay requests use the WordPress REST API. Logged-in requests use WordPress nonces where required.
