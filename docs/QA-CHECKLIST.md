# Functional acceptance checklist — WAMP and browser

This is a manual validation plan, not a claim that the 61 modes have passed
live testing. Run in an isolated WordPress test installation with a file AND
MySQL backup. Each item starts unchecked. The automated all-mode registry test
only verifies constructor routing, launch/close, session binding and filtering.

## Suggested order

- [ ] Stop active games and isolate the WordPress development copy. Back up
  both the plugin files and database.
- [ ] Run `py -3.12 main.py --apply`, which validates and applies only if
  there are no blockers. A separate `--check` is optional. Review the
  generated REPORT.md and CHECKS.log. A repeat check should report no planned
  changes; counts depend on installed development files and source assets.
- [ ] Visit the admin dashboard and verify the current database schema
  (1.0.22 for reference 1.10.5) without altering previous grades.
- [ ] Test from at least two separate browser profiles/device identities.
  For same-screen modes distinguish the local seat controls and input devices.
- [ ] For every game: create and enable it, link its correct shortcode,
  start and complete a round, submit a wrong and a correct response where
  applicable, refresh or reconnect, check scoring/no duplicate submission,
  close/reopen, start a new period and verify the prior results remain.
- [ ] Repeat key flows in English and Greek, including processing Greek
  accented/capitalized words in word games.
- [ ] In Greek, inspect Grades and history, session selection, dashboard
  labels, status messages, pagination and all available research datasets.
  Load a dashboard view, switch to page 2 and export its full CSV;
  confirm that the file includes page 1 as well and is scoped to the selected
  game/session/dataset. Compare against the standard research CSV export.
  Repeat with the English account locale.
- [ ] Verify a disabled game cannot play, a different station/session key
  cannot change its data, stale requests cannot double-score, and a pending
  teacher-controlled stage cannot be bypassed.
- [ ] Restore only on an isolated copy with a matching database backup.
  Do not perform destructive failure simulation on the working installation.

## Question bank list

- [ ] Use a disposable bank with at least 51 questions. Verify 50 results per
  full page, descending IDs, accurate totals and working first/last and
  previous/next navigation.
- [ ] Search for a Greek word in a title and in question text; try a numeric
  question ID and literal percent/underscore characters. Verify combinations
  with the exact category and question type; test empty results and clear filters.
- [ ] Edit a question from page 2; cancel and verify the same filters/page.
  Repeat with a successful save, then delete a disposable question.
  Verify page clamping if the last page becomes empty.
- [ ] Create a disposable question from a filtered list; verify the default
  category/type, that both remain editable, and that saving retains filters.
  Verify invalid filter arrays produce an error, not an unrestricted list.
- [ ] Switch account locale between Greek and English. Verify list labels,
  notices and pagination. Verify existing quiz play, GIFT import/export and
  Grades/history CSV are unchanged.

## Question quality

- [ ] In a disposable bank, create questions with full, partial and
  zero credit, missing feedback, and blank or absent answers (if available
  from previous imports). Do not corrupt a production database to make
  fixtures. Enable the check on the filtered question list and verify the
  warnings and feedback notices match the stored data.
- [ ] Confirm an ordinary single accepted short answer is not flagged
  for having fewer than two choices. An MCQ with all positive-credit
  options receives an advisory warning, not an automatic change.
- [ ] On a bank of more than 50 records, navigate between pages with
  the quality option enabled; confirm the summary describes only
  the displayed page. Edit/cancel and save a disposable question;
  check that the option remains enabled and updates the result.
- [ ] Disable the check and verify normal search/list behavior; repeat
  with Greek and English locales. Review a question with HTML feedback
  or image-only content (the check only inspects stored text).
- [ ] Verify playing a game or exporting GIFT/Grades/CSV is unaffected.

## Manual question editor

- [ ] Stop games; use a disposable WordPress site and InnoDB question-bank
  tables. Back up files/database. Create an unused test question with two
  or more answers and per-answer feedback.
- [ ] Note question and answer IDs in the database. Save without changes:
  IDs and modification timestamp should remain intact. Modify answer feedback,
  then its fraction, then add a new answer. Surviving answer IDs must remain
  intact. Clear a test answer's text and verify only that answer is removed.
- [ ] Open the same question in two tabs, edit/save from the first and then
  save from the second. The second request should fail rather than overwrite.
  Repeat with two edits during the same second.
- [ ] If the target contains used tests, use a test question with a stored
  Quiz attempt in a disposable session. Attempt an edit and deletion; both
  should be rejected. Choose "Save as new question" with a separate category,
  then check the source question, answers, attempt and grade are unchanged.
- [ ] Submit a malformed fraction, missing category, and incomplete form
  in an isolated test environment; verify the database remains unchanged.
  The editor supports up to 200 rows per manual form. Large legacy questions
  beyond that limit are not silently truncated.
- [ ] For an unused question, check deletion/last-page clamping. In Greek,
  verify fixed error notices and button labels. Check GIFT import/export
  and real game behavior independently; they use separate code paths.
- [ ] Use the packaged PHP mock failure tests; do not inject database
  failures into any real classroom data.

## Anagram (9)

- [ ] ADuel — two separate profiles, same challenge, delayed second player.
- [ ] Alone — one scramble, incorrect order, retry, correct solution.
- [ ] Majority — majority threshold, differing proposals, tied ballot/revote.
- [ ] Split — two independent seats, input routing and scores.
- [ ] SplitCoop — allocated letters, attempt to move another seat's letter,
  incorrect shared permutation, unanimous pass.
- [ ] SplitRace — same scramble, independent submissions, placement scores.
- [ ] SplitRelay — active-seat change on wrong answer or pass, next word.
- [ ] SplitTeamRace — four or more seats, two teams, team order and finish.
- [ ] Unanimity — disagreement, re-ballot, unanimous correct word.

## Crossword (5)

- [ ] ADuel — asynchronous shared puzzle and completed-word bonus.
- [ ] Alone — intersections, wrong answer, retry, reveal for zero points.
- [ ] Cooperative — two seats with horizontal/vertical clues, locked crossings.
- [ ] Split — two independent puzzles and scores.
- [ ] SplitRace — shared grid, finishing order and delayed reveal.

## Hangman (4)

- [ ] ADuel — two identities on separate profiles, eligible bank of at least four distinct words.
- [ ] Alone — incorrect letters consume attempts, correct word and next.
- [ ] Split — independent viewpoints, lowercase/uppercase input, separate score.
- [ ] Step — teacher-controlled progress/reveal, waiting player cannot bypass.

## PWN (16)

- [ ] ADuel — different identities, comparable round and pending opponent.
- [ ] Alone — stack number groups, clearing and overflow.
- [ ] ClassChallenge — multiple stations, class round and teacher progress.
- [ ] Cooperative — shared target, both players' inputs.
- [ ] Majority — all votes, majority/revote and one resolved move.
- [ ] Marathon — successive moves and continuing round.
- [ ] Puzzle — solve goal, correct completion.
- [ ] Split — independent board state, two input channels.
- [ ] SplitCoop — coordinated shared goal, separate contributions.
- [ ] SplitRace — same start and race completion.
- [ ] SplitRelay — turn changes, blocked inactive seat.
- [ ] SplitSurvival — elimination and last active player.
- [ ] SplitTeamRace — two teams and race outcome.
- [ ] Sprint — target and finish.
- [ ] Step — controlled discrete advances.
- [ ] Unanimity — differing choices, re-vote and consensus.

## Quiz (6)

- [ ] ADuel — two profiles, asynchronous opponent, feedback, repeat behavior.
- [ ] Alone — one correct and incorrect MCQ, specific feedback, score.
- [ ] ArgueGraph — two or more stations, independent
  first phase, maximum disagreement assignment, right relocation, bilateral
  ballots, additional practice feedback/retry, terminal report and period restart.
- [ ] Majority — 2–4 learners; first ballots immutable,
  no grading before all votes, strict majority, unresolved teacher close.
- [ ] Split — two seats, independent requests, feedback and stale replies.
- [ ] Unanimity — disagreement, re-vote, full agreement,
  no invented score for an unresolved round.

For the three additional Quiz modes, use [QUIZ-COLLABORATION.md](QUIZ-COLLABORATION.md). Confirm the
feature is disabled without the development constant, then enable it only
inside the isolated environment. Verify pseudonymous CSV and no modification
to legacy grades.

## Snakes (7)

- [ ] ADuel — comparable board/challenge, second device and final result.
- [ ] Alone — correct/incorrect answers, moves, snakes/ladders, finish.
- [ ] Cooperative — joint play and shared result.
- [ ] Split — independent boards and scores.
- [ ] SplitRace — parallel race progress and finish.
- [ ] SplitRelay — rotating active seat, inactive seat blocked.
- [ ] SplitTeamRace — two teams, separate team progress.

## Syllable (7)

- [ ] ADuel — separate identities on comparable questions.
- [ ] Alone — Greek uppercase syllables, ordering, incorrect/correct.
- [ ] Cooperative — shared puzzle and contribution coordination.
- [ ] Split — two independent seats.
- [ ] SplitRace — common puzzle and first/second finish.
- [ ] SplitRelay — turn changes and pass.
- [ ] SplitTeamRace — odd/even teams, shared team scoring.

## WordSearch (7)

- [ ] ADuel — same challenge on separate profiles.
- [ ] Alone — valid and invalid selections, score and next grid.
- [ ] Cooperative — shared grid, distinct word contributions.
- [ ] Split — independent selections and scores.
- [ ] SplitRace — common grid and independent timing.
- [ ] SplitRelay — active seat/word order and pass.
- [ ] SplitTeamRace — separate team progress and finish.

## What to report for each failure

Game and mode; WordPress plugin/database version; shortcode ID; browser/device
and language; number of seats; traceable reproduction steps; expected and actual
result; browser console/network response excluding credentials; relevant server
log excluding personal data; and whether refresh or a new period changes the
behavior. Do not share real student identifiers, session secrets or join codes.

## Collaborative Quiz security (1.11.0)

- [ ] Direct public HTTPS and loopback WAMP work; public HTTP and spoofed forwarding headers fail.
- [ ] Schema 1.0.22 upgrades additively to 1.0.23; existing periods and CSV remain unchanged.
- [ ] Storage failure fails closed; 429 and Retry-After back off; ordinary shared-NAT use remains available.
- [ ] Mis-scoped credentials, stale sessions and unauthorized administrative commands are rejected.
- [ ] Simulate the intended number of simultaneous stations on real MySQL/MariaDB and test cached shortcode pages/reconnect.
