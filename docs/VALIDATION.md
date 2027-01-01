# Validation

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
