# Changelog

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
