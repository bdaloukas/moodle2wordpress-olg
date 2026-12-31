# Changelog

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
