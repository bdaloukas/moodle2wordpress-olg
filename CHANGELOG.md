# Changelog

## 3.48.3 — WordPress 1.12.2 candidate
- Handle the single-player Hangman mode selector and preserve compatibility with the direct nickname gate.
- Provision PWN without a question bank, as required by the arithmetic engine. Older synthetic demos must be recreated for PWN.
- Isolate the WordPress game overlay from theme content and move its close control out of the game layout.
- No Moodle, Windows companion or database schema version changes.

## 3.48.2 — WordPress demo capture reliability
- Wait for WordPress DOMContentLoaded before clicking the native launch button, then verify that the game overlay opened.
- Record bounded WordPress REST service summaries and interface state on failed synthetic captures.
- Save diagnostic PNGs only when the generated loopback page, title token and actual shortcode ID match.
- No WordPress, Moodle, MultiInput companion or database schema version changes.

## 3.48.1 — WordPress 1.12.1 candidate
- Normalize the seat count selected in the legacy Split gate to a number; valid Quiz Split attempts now pass the readiness check.
- Preserve gate data while waiting for attempts, so subsequent polls do not access missing avatar metadata.
- Test the actual gate change handler and attempt startup for 2, 4 and 9 learners, and the wait/retry path.
- No Moodle, Windows companion or database schema version change.
 
## 3.48.0 — WordPress 1.12.0 candidate
- Review Moodle 2027010205: separate device capture, optional laptop touchpad, local last assignment and independent seat routing.
- Generate WordPress MultiInput, preserve the shortcode overlay and add an optional common Windows companion 1.5.0.
- Create real WordPress demo pages from synthetic content and capture all eight game types, shared Quiz screens, appearance, feedback and collaboration modes.
- No changes to the WordPress database schema; no automatic deletion or remote publication.


## 3.47.3 — 2027-01-02

- Capture the real two-seat Quiz Split appearance gate, with the shared color
  palette and individual avatar choices visible before play.
- Include the new `appearance` scene in generated plans and add it in memory
  when reusing a compatible older locally generated plan. No new course,
  session reset, password prompt, or manifest rewrite is necessary when its
  saved synthetic credential is available.
- No Moodle or WordPress runtime/plugin version changes.

## 3.47.2 — 2027-01-02

- Wait for actual loaded avatar graphics and allow a configurable browser
  navigation/action timeout (default 120 seconds). Begin game-page readiness
  checks at document commit instead of waiting for all document scripts.
- Add `--demo-latest` to reuse the newest generated local course and protected
  account credential without creating another course.
- Report bounded local resource failures, pending requests, JavaScript error
  types and safe game-interface counters for failed synthetic Moodle scenes.
- Avoid routing callbacks for same-origin requests; preserve the cross-origin
  navigation guard. No changes to either runtime plugin or its version.

## 3.47.1 — 2027-01-02

- Generate a Moodle-policy-compatible random password for new local demo
  accounts without a terminal prompt; automatically reuse a protected local
  credential for later captures.
- Start independent and Split activities through the native teacher services
  during provisioning instead of relying on browser-side teacher buttons.
- Improve live reporting of scene failures, including failed step, expected
  and observed seat counts, incremental reports and separate diagnostic images
  restricted to the synthetic local game pages.
- Use explicit plain-text GIFT quiz questions so the collaborative bank can
  consume the generated questions; skip optional ArgueGraph media when the
  current site security policy disallows GUID access.
- Use 2- and 4-seat Quiz Split promotion scenes rather than a 9-seat image.
- Select visibly different palettes and unused avatars through the native
  choice controls where available; do not recolor the captured gameplay.
- Capture each of the eight game types and append an English caption below
  each promotional screenshot; retain the uncropped real original separately.
- No changes to the Moodle or WordPress plugins or their versions.

## 3.47.0 — 2027-01-02

- Add optional isolated demo course provisioning, original GIFT content,
  Playwright screenshots and FFmpeg promotional video creation.
- Preserve the existing converter, WordPress reference 1.11.1 and publication workflows.


## 3.46.0 — 2027-01-01

Add digest-bound readme-only preview and interactive publication for the
active WordPress.org release. Restrict commits to existing readme.txt files
in trunk and the active tag, verify the version, metadata, SVN status and
published revision, and do not retry an uncertain commit. Update the OLG
reference to 1.11.1 with revised public documentation and description.
Moodle reference 2027010101 and database schema 1.0.23 are unchanged.

## 3.45.0 — 2027-01-01 (candidate)

Review Moodle 2027010101 and update OLG reference to 1.11.0. Enable collaborative Quiz modes after additive schema 1.0.23 migration; enforce HTTPS or loopback transport, bounded keyed-hash request counters and client backoff. Preserve native/source ownership and existing gameplay. Native and public acceptance remain release gates.

## 3.44.6 — 2026-12-31

Add the maintainer-only GitHub source publication and Actions status commands
to the single CLI. Support a full converter ZIP or local source snapshot,
strict path and credential checks, an exact Git blob/tree plan, tested
fast-forward commit, digest-bound preview and interactive confirmation,
concurrent-remote-change checks and no ambiguous push retry. GitHub Actions
status verifies the current commit and both operating-system jobs. No changes
to the WordPress plugin reference, database schema or SVN publication code.

## 3.44.5 — 2026-12-31

Windows regression portability: explicit UTF-8 for test fixtures, canonical
installation paths for state and pending recovery markers, and consistent
paths in interruption/rollback simulations. The ZIP audit fixture now retains
malformed paths on both operating systems. CI provisions the local SVN test
tools. The WordPress reference, database schema, adapters and release publisher
are unchanged.

## 3.44.4 — 2026-12-31

Repository cleanup: current documentation in `docs/` and one native
WordPress update snapshot in `wordpress-dev/native/`, replacing seven
overlapping historical groups. Regression checks use the consolidated
paths and assert equivalence with the reviewed layout. No Moodle source,
WordPress runtime, database schema, generated build reference or SVN
publication logic changes.

## 3.44.3 — 2026-12-31

First GitHub-ready converter: explicit portable configuration, license
notices, Git byte-preservation rules and Python regression CI.

## 3.44.2 — 2026-12-31

Use the native SVN interactive authentication prompt; avoid passing
passwords through Python or caching credentials.

## Earlier development

Earlier internal conversion, migration and test milestones were superseded
by the published WordPress 1.10.5 release. Current maintenance instructions
and validation status are in [docs](docs/).
