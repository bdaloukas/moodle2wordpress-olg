# Historical WordPress schema-upgrade integration tests

Reference runtime 1.10.5, current database version 1.0.22.

These four tests complement the 171 ordinary transaction-based scenarios.
They start with the actual sixteen historical custom tables from the
official plugin 1.0.3/database version 1.0.10 and test the current native
WordPress schema code with synthetic rows in every historical table.

- Directly invoke all twelve registered admin upgrade callbacks at their
  asserted hook priorities, check each version and verifier, and validate
  every original field and row after each step.
- Verify that an anonymous user cannot migrate a database.
- Intercept exactly the second feedback ALTER (simulate its absence);
  the first column exists, the version does not advance, all later
  migrations stop, and a subsequent retry can finish safely.
- Execute the complete table installer twice on the legacy tables and
  verify the preserved rows and final schema; this tests the installer,
  not activation seeding or the full activation hook.

The expected final inventory is 34 tables. These tests use WordPress's
actual database adapter/SQL and options APIs, including real dbDelta
operations, but do not use a previous live database or simulate every
historical partial schema. The failure test intercepts the query; it does
not change user grants or simulate every database failure. Callback
functions are invoked directly, not via a live browser/admin request.

## Isolation and opt-in

**Use only the already configured, disposable olg_phpunit database.**
The existing test bootstrap still runs WordPress's destructive test
installation. This separate suite verifies the database, authenticated
account, WordPress options table, and original prefix before changing
anything. The four methods use the independent
`olgtest_upgrade_mmogame*` scratch table prefix. Only table names mapped
from the verified current OLG inventory are permitted for scratch
creation/alter/drop. The normal `olgtest_mmogame*` tables remain separate.
The prefix is temporarily assigned only to the custom-table lookup:
WordPress's actual options/roles tables remain `olgtest_*`. The test
database's version option and current user are restored on exit.
A guard intercepts DDL outside the scratch inventory. No database grants,
server-wide settings or live tables are modified.

MySQL/MariaDB DDL commits transactions; this is intentionally a separate
PHPUnit suite extending PHPUnit TestCase, not WP_UnitTestCase.
Do not run it concurrently with the normal tests or any other process
using the test database. If PHP is forcibly terminated, scratch tables
may remain and the test option may temporarily contain a legacy version.
The next guarded bootstrap/upgrade run recreates the current test
environment and removes recognized scratch tables; unknown scratch
objects cause refusal instead of broad deletion.

## Run (Windows CMD)

Copy this entire `upgrade/` folder into the plugin's `tests/wordpress/`.
Keep the previously verified standard harness and your existing CMD
environment configuration (OLG_WP_DEV_ROOT, OLG_TEST_DB_PORT,
OLG_TEST_DB_PASSWORD and OLG_RUN_WP_TESTS). Then:

```bat
cd /d C:\wamp64\www\wordpress\wp-content\plugins\octopus-learning-games
set "OLG_RUN_WP_UPGRADE_TESTS=1"
tests\wordpress\upgrade\run-upgrade-tests.cmd
set "OLG_RUN_WP_UPGRADE_TESTS="
tests\wordpress\run-tests.cmd
```

Expected 4 separate upgrade tests and 171 ordinary scenarios. Both use the
same verified WordPress test installation; the upgrade suite requires
the second explicit opt-in before bootstrapping.

## Fixture provenance

`fixtures/legacy-main.php`, `legacy-extra.php`, and `legacy-quiz.php`
are copied from the exact published OLG 1.0.3 archive bundled in
`baseline/octopus-learning-games.1.0.3.zip` (SHA-256
`767f377182bb61675c9f3462f1c5925cf3f4d4b31d5454324b899412fde058a6`).
Only the three function names were prefixed to avoid collisions
with the actual current installers. The historical SQL and column/index
definitions are unchanged. Static converter regression tests verify
the original fixture bytes after renaming, sixteen table names, seed
column membership, callback order and test isolation.

All fixtures and tests are native developer-only files, not generated
runtime code. Normal synchronization never installs them. Release ZIPs
from main.py --package exclude the root tests/ folder. The upgrade suite does not modify production runtime or schema.
