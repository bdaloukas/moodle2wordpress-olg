# Validation

## 3.47.3 — 2 January 2027

- 284 converter regression tests: 282 passed, two native SVN tests skipped.
  Includes the actual Chromium PNG/WebM/MP4 pipeline and three additional
  regression tests for the appearance scene, legacy-plan reuse with saved
  credentials and the no-op behavior for unrelated capture plans.
- Provisioned a fresh disposable Moodle 5.3.2+ instance using the supplied
  unchanged Octopus Learning Games 2027010205 plugin. Captured the new
  `appearance` scene via `--demo-latest --demo-scene appearance`: one
  success and zero failures. ArgueGraph was listed as optional/skipped under
  the test site's forced-login policy. Visual inspection confirmed the real
  1920×1080 pre-game interface, two distinct selected avatars, all loaded
  avatar choices, selected palette and the visible unpressed start button.
  The English caption is appended to the resulting 1920×1152 PNG.
- Package content was compared against converter 3.47.2; only the converter
  demo plan, compatibility, tests, version and documentation changed.
  Moodle and WordPress plugin files and versions are unchanged. The
  specific Windows/WAMP installation was not tested.


## 3.47.2 — 2 January 2027

- 281 converter regression tests: 279 passed, two native SVN tests skipped.
  Includes PHP CLI lint, actual Chromium PNG/WebM/MP4 pipeline and a delayed
  avatar-loading test with a separate deliberately broken asset. The broken
  asset case records HTTP 404, JavaScript TypeError, an unloaded image counter
  and no promotional screenshot, without exposing the test query token.
- Reused an existing native Moodle 5.3.2+ course with the supplied plugin
  2027010205: 13 of 16 scenes passed, including all eight game types,
  two/four-seat Quiz, feedback and MultiInput. Previously played Majority and
  Unanimity activities returned their native resume error; the previously
  saved ArgueGraph scenario had become unavailable after forced login was
  restored on the isolated validation site.
- On a newly provisioned disposable course, reused the latest saved
  credential and captured Quiz Split 2, Quiz Split 4, Majority and Unanimity:
  4 of 4 selected scenes passed. ArgueGraph was correctly listed as optional
  and skipped under the current forced-login policy. No global setting or
  existing collaborative session was reset.
- The converter source snapshot is checked against 3.47.1; Moodle and
  WordPress runtime/plugin files are unchanged. The reported WAMP/Windows
  timeout cannot be reproduced on this Linux validation machine, so the
  updated timeout and diagnostics need a repeat test on the affected PC.


## 3.47.1 — 2 January 2027

- Converter regression suite: 276 tests, 274 passed, two native SVN tests
  skipped. Includes PHP CLI lint and actual Chromium PNG (raw and captioned),
  WebM and MP4 smoke test. Packaged source is validated by the GitHub snapshot
  reader; runtime WordPress assets are unchanged.
- Installed Moodle 5.3.2+ with the supplied Octopus Learning Games 2027010205
  was provisioned from scratch on loopback. Native teacher services activated
  the new solo/Split activities; actual generated credentials were reused
  without a prompt for the browser captures. Explicit plain-text GIFT stems
  resolved the collaborative bank's eligibility issue.
- Full native screenshot run: 16 of 16 successful, including all eight game
  types, real multi-seat (2/4) Quiz Split, MultiInput setup, answer-specific
  feedback, Majority, Unanimity, teacher management and initial ArgueGraph
  teacher controls. Appearance choices were exercised through the real
  gate/profile controls across the scenes. The ArgueGraph test used the
  isolated validation server's GUID-compatible configuration; the converter
  itself makes no site-wide configuration change. Separate native captures
  of Majority and Unanimity verified fullscreen views with all options visible.
  The caption processing was tested pixel-for-pixel
  against real gameplay captures (the original 1920×1080 pixels remain
  unchanged; the captioned image is 1920×1152).
- Four actual-game WebM clips were captured in a separate integration run;
  a combined MP4 was verified using the successful two-seat, MultiInput and
  feedback clips. Native Windows multi-device handling and Windows DPAPI were
  not exercised here; only the real MultiInput setup UI was captured.
- An optional ArgueGraph scenario is omitted on sites where its configured
  GUID security policy denies access. No global setting is changed by the
  converter, no actual hardware is simulated and no publication is performed.

## 3.47.0 — 2 January 2027

- Converter regression suite: 273 tests executed, 270 passed, three skipped
  (PHP not on PATH and two native SVN tests). Separate PHP 8.4 syntax check
  of the demo provisioner passed. Existing WordPress plugin files and port
  assets are byte-identical to converter 3.46.0.
- Real Chromium/Playwright smoke test on a local synthetic test page: PNG,
  WebM, combined MP4 and recorder preflight passed. FFmpeg combination of
  two independent test clips also passed. No test-page media is delivered
  as promotional material.
- Moodle provisioning against an actual installed 2027010205 activity and
  the real gameplay scenes remain to be tested on a disposable Moodle.
  The WordPress manifest is an editable capture template, not an automatic
  WordPress provisioner. Native Windows MultiInput hardware demonstrations
  are manual. No remote publication was attempted.

## 3.46.0 / WordPress 1.11.1 — 1 January 2027

- The 1.11.1 ZIP is based on the verified 1.11.0 release package. All 331
  runtime files were compared by bytes; 329 are identical. Only `readme.txt`
  and `octopus-learning-games.php` changed. The latter differs only in the
  plugin description and the two plugin version declarations; no functional
  PHP, JavaScript, assets or database migration changes.
- Offline package audit: PASS (no blockers); the existing "Tested up to"
  metadata was retained and is not a new compatibility certification.
  Stable tag and plugin version 1.11.1; schema 1.0.23; ownership layout 4.
- Python 3.12.16 on Linux: 262 regression tests, 260 passed, 2 skipped,
  including 9 passed readme-specific tests and one skipped real local SVN
  integration test. The tests cover exact version/metadata, no-op detection,
  scoped status, plan binding, noninteractive refusal, concurrency checks,
  confirmation, only-readme commit targets, protected-tag failure/no retry,
  and post-commit revision/path and tree verification with mocked SVN.
- Native SVN CLI and svnadmin are not installed in the validation environment;
  the two real local SVN integration tests were skipped. WordPress.org
  authentication, release confirmation behavior and public publication have
  not been exercised. No remote writes were made. Full native WordPress
  runtime/Plugin Check gates were not rerun for this documentation-only
  plugin change; run them on staging before publication.
- Source Moodle 2027010101 and database version 1.0.23 are unchanged.

## Previous validation: 3.45.0 / WordPress 1.11.0

Converter **3.45.0**, reference WordPress **1.11.0**, database schema
**1.0.23**, ownership layout 4, reviewed Moodle **2027010101** — candidate
dated 1 January 2027.

## Local candidate results

- Source: final PHPCS-fixed Moodle ZIP, SHA-256
  `9183d2a542903dd259fe00dc737056b0ed6b3c53befe6f0608dacad67a196e7c`.
  Complete clean-build plan reported zero source changes/blockers against
  the reviewed catalog. Its staged runtime matched the validated tree byte
  for byte (331 files).
- Python 3.12.16 on Linux: 252 tests, 251 passed, 1 skipped (real local SVN
  test requires both svn and svnadmin). No failures.
- PHP 8.5.14 WASM CLI: 168 runtime syntax checks and 32 isolated PHP tests
  passed, including REST transport, rate-counter mock, 429/Retry-After,
  migration authorization, index and retry behavior. The updated security
  test was rerun on the same staged runtime. 36 native PHP test sources
  passed syntax checks only.
- Node.js: 21 syntax checks and 15 JavaScript tests passed, including
  collaboration client backoff. All runtime checks were executed on a
  separate pinned-baseline staged tree; not on an installed site.
- Simulated layout-4 upgrade with the exact previous generated vocabulary
  and no external state, after native updates: one managed update, no native
  writes; repeated planning produced no changes. Unknown generated edits
  blocked the operation. This is a file-level check, not a MySQL migration.
- The candidate ZIP was assembled from the byte-verified staged plan and
  checked using the converter's read-only package audit. This does not
  replace a real WordPress installation or Plugin Check.

**Not yet validated for release:** native PHPUnit on real WordPress/MySQL or
MariaDB (including the new rate table and 1.0.23 migration), supported
WordPress/PHP version matrix, Windows CI, actual public HTTPS installation,
multi-device load/concurrency, WordPress Plugin Check or remote publication.
Use the release gate before advocating production deployment. Rate quota
values are provisional until classroom-load testing.

## Previous validation: converter 3.44.6

Converter 3.44.6 — 31 December 2026.
Reference WordPress 1.10.5, database schema 1.0.22, ownership layout 4.

## GitHub source publication validation (3.44.6)

- 21 additional Python regression tests cover CLI routing without plugin
  paths, ZIP/path/credential and baseline guards, source selection, digest-bound
  previews, real single-commit pushes to disposable local Git repositories,
  cancellation, failed tests, candidate mutation, concurrent branch changes,
  ambiguous push handling and Actions status selection.
- The complete converter regression suite ran locally on Linux with Python 3.12:
  250 tests, 249 passed, one skipped (svn/svnadmin unavailable).
- The Git publication tests use only temporary local Git repositories; the
  Actions status tests use mocked responses. Real GitHub authentication,
  publication and Actions results have not been tested or triggered.
- The WordPress reference, reviewed adapters, pinned baseline, native tests and
  official SVN publisher remain unchanged. No WordPress release was attempted.

## Previous converter validation (3.44.5)

- GitHub Actions for 3.44.4 ran 226 tests: Ubuntu passed with one skip;
  Windows reported 16 failures, 10 errors and three skips. The issues
  included implicit Windows code-page decoding, short/long temporary-folder
  aliases in transaction test fixtures and state/recovery helpers, and
  normalization of the deliberately invalid backslash ZIP-member fixture.
- 3.44.5 was checked locally on Linux with Python 3.12: 229 tests,
  228 passed and one skipped, both in the normal environment and with
  Python UTF-8 mode disabled and an ASCII default locale.
- Three added regressions check equivalent paths during interrupted
  deployment, rejection of a relative pending-marker target, and preservation
  and rejection of the raw backslash ZIP-member name. All existing interruption,
  rollback, artwork migration, localization and archive security assertions remain.
- The skipped test requires real svn and svnadmin; the CI workflow now
  provisions them before running the suite. Two case-distinct filesystem
  cases are intentionally skipped on Windows.
- The reviewed WordPress reference, pinned baseline, raw Moodle reference,
  adapter catalog, native test code, and SVN publisher implementation are
  unchanged. Only the converter, Python test fixtures, CI and documentation
  were revised. The WordPress plugin version remains 1.10.5.
- The revised workflow still needs a fresh GitHub Actions run on both Windows
  and Ubuntu. Native WordPress, Plugin Check and live SVN were not rerun
  for this converter-only change.

## Previously confirmed on the maintainer's Windows installation

- Native WordPress: 171 ordinary scenarios (25,311 assertions) and 4
  upgrade tests (2,002 assertions), all passing.
- Converter checks: 268 passed with native development tests present
  (202 PHP lint, 30 PHP mock tests, 21 JS syntax, 15 JS tests).
- WordPress Plugin Check: no errors or warnings reported.
- Official SVN publication of 1.10.5: commit revision 3904467; the
  publisher confirmed that remote trunk and tag match the reviewed ZIP.

Those results describe the prior validated runtime and release, not a fresh
native WordPress or remote SVN execution during this converter-only compatibility update.
For future changes, follow the [release gate](MAINTENANCE.md) and
[manual QA checklist](QA-CHECKLIST.md).
