# Validation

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
