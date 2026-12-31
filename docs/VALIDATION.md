# Validation

Converter 3.44.4 — 31 December 2026.
Reference WordPress 1.10.5, database schema 1.0.22, ownership layout 4.

## Current repository cleanup

- 226 Python regression tests: 225 passed, one skipped. The isolated local SVN
  integration test requires svn and svnadmin, unavailable in this environment.
- A new test checks all 48 files in the single native WordPress snapshot
  against the complete arranged reference. Each matches a previously supplied
  reviewed native update exactly. The existing per-feature regressions also
  pass against the consolidated paths.
- The pinned baseline, raw Moodle reference files, adapter catalog,
  clean-build templates, all native PHPUnit test code, and SVN publisher
  implementation remain byte-identical to 3.44.3.
- The current change reorganizes repository documentation and the manual
  native snapshot. It requires no new WordPress publication. Native WordPress
  and live SVN were not rerun here; the GitHub workflow has not run on GitHub.

## Previously confirmed on the maintainer's Windows installation

- Native WordPress: 171 ordinary scenarios (25,311 assertions) and 4
  upgrade tests (2,002 assertions), all passing.
- Converter checks: 268 passed with native development tests present
  (202 PHP lint, 30 PHP mock tests, 21 JS syntax, 15 JS tests).
- WordPress Plugin Check: no errors or warnings reported.
- Official SVN publication of 1.10.5: commit revision 3904467; the
  publisher confirmed that remote trunk and tag match the reviewed ZIP.

Those results describe the prior validated runtime and release, not a fresh
native WordPress or remote SVN execution during this repository cleanup.
For future changes, follow the [release gate](MAINTENANCE.md) and
[manual QA checklist](QA-CHECKLIST.md).
