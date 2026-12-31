# Quiz collaboration — experimental modes

The reference Moodle release 2026122706 already implements ArgueGraph, Majority
and Unanimity behind an experimental development guard. OLG follows
that policy. The converter reads the live Moodle tree and generates the pure
rules, matching, roster, question snapshots, adaptive model helpers, phase-2
discussion and scoring; the WordPress integration is a reviewed adapter.

## Local WAMP test

1. Back up files AND the WordPress database. Run **main.py --apply** on the isolated layout-4 development tree; it
   checks before applying. Verify the current schema (1.0.22 for reference 1.10.5).
2. On an isolated test installation only, add the following line in
   wp-config.php before its final stop-editing comment:
   
   ```php
   define('MMOGAME_QUIZ_COLLABORATION_DEV', true);
   ```
   
   This is a WordPress runtime opt-in, not another conversion program.
   Do not enable on a public production installation. Remove the constant
   to disable experimental modes without deleting their saved data.
3. In the OLG question bank, choose a category containing text-only
   multiple-choice questions with 2–9 options and exactly one full-credit
   answer (all other options have no positive fractional credit).
   Feedback is optional plain text; media, embedded scripts, tables,
   mathematical markup and non-text questions are excluded.
   Make one **new** enabled Quiz game per mode instead of converting an
   existing game. Choose a category, specific feedback on/off and, for
   ArgueGraph, Heuristic or IRT for additional practice.
4. Insert the normal shortcode, e.g.
   `[mmogame id=12 label="Quiz ArgueGraph"]`
   (replace the ID with the actual game ID). Open the link in each station's
   browser. Use separate browser profiles/devices to simulate distinct stations.
5. In OLG administration choose **Quiz collaboration** and the game. Configure
   the number of stations and the number of initial questions (0 = flexible
   teacher-controlled initial ArgueGraph; voting modes use up to 100 eligible
   questions). Configuring freezes the bank, creates a randomly generated
   classroom join code and opens enrollment. Enter the code on each station,
   choose the group size, then start from the teacher page when all are enrolled.
   The same browser profile can resume using its station secret; do not clear
   local storage during a session.

## Majority and Unanimity (2–4 learners at each station)

- All group members first commit an answer independently; initial ballots
  cannot be revised. Other ballots and answer correctness are hidden until
  all have answered. On one shared display, physical visibility of a fellow
  learner's action remains possible; this is not personal-screen privacy.
- Majority: strictly more than half of the members must agree. Unanimity:
  everyone must agree. When no threshold is reached, participants discuss and
  revise their current choices; initial answers remain frozen.
- Only a resolved round is graded. Reveal the correct answer and optional
  incorrect-answer-specific feedback; then advance. A teacher can close an
  unresolved current round without grading it or stop the session.
- The player display offers seats with buttons. Lower/uppercase letter keys
  and digit/numpad keys are mapped for the first two seats; actual keyboard
  hardware, gamepad mappings and touch devices need WAMP/browser testing.

## ArgueGraph (exactly two learners per station, 2–100 stations)

1. **Individual answers.** Left and right answer independently from the same
   frozen question ordering. Fixed question count requires every learner to
   complete that count. Flexible allows the teacher to stop after partial
   vectors, with some answers from each side. Initial correctness is withheld.
2. **Close and match.** Moodle's original maximum-weight assignment computes
   pairing with the maximum total disagreements over commonly answered items.
   With flexible vectors, the secondary objective is the absolute gap in the
   numbers correct; with the default strategy, fewer right-player relocations
   break remaining ties. For fixed vectors the default is maximum disagreement,
   then minimum moves. Maximum-disagreement-only is also available.
3. **Release new seating plan.** Left learners stay at their stations;
   right learners move to their displayed destination (or stay when matched
   locally). Confirm that physical moves are completed before starting discussion.
4. **Discussion.** Newly formed pairs answer original disagreements with
   bilateral agreement. When votes differ, another bilateral ballot is needed.
   Original correct keys are withheld during discussion. If an issue remains
   unresolved, the teacher may close it without assigning a final answer.
5. **Additional practice.** Original Moodle logic selects unused questions
   (not answered initially by either new partner) from the frozen eligible pool,
   with session-local Heuristic or IRT ranking, bilateral answers, immediate
   post-agreement feedback, retry timing and limits from the reference engine.
   An insufficient eligible bank can reduce achievable extra practice; use
   a test bank that contains more eligible questions than the initial count.
6. **Results.** At completion or teacher stop, final local and teacher reporting
   retains initial/final answers, correctness, disagreement, relocation and
   additional practice. Missing or unresolved answers are not counted as
   successful responses. A new period preserves the previous snapshot and
   requires new enrollment and code.

## Limits and differences

- Teacher controls require manage_options and a WordPress nonce. Device
  admission requires the shortcode session, current period and a classroom
  code; subsequent operations are bound to a locally generated secret.
  Station numbers are pseudonyms, not WordPress profiles.
- The join code is meant for a supervised classroom, not public internet
  authentication. Polling, transaction behavior and load limits still need
  multi-device MySQL and browser testing.
- Results are deliberately separate from legacy Quiz grades. The teacher
  can view preserved periods and export pseudonymous CSV from terminal
  sessions; this is a WordPress report, not a byte-compatible Moodle archive.
  Do not assume that Moodle profile links or archive import are supported.
- The validated native suite covers API and persistence scenarios, not every
  hardware or live classroom configuration. See [VALIDATION.md](VALIDATION.md).
  The modes remain experimental; keep the opt-in disabled in production.
