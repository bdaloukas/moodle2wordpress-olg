# Native WordPress integration tests

The runtime candidate is OLG 1.11.1, database schema 1.0.23, layout 4.
The prior release gate had 171 ordinary scenarios and 4 separate upgrade tests. The candidate adds two collaboration scenarios and an additive schema step; these need a fresh run. The prior scenarios were confirmed by the maintainer on WordPress 7.2, PHP 8.4.15 and
PHPUnit 9.6.39. See the [validation record](../../../docs/VALIDATION.md).

The ordinary tests use actual WordPress APIs, the in-process REST dispatcher,
and database tables. Coverage includes:

- Installation, database adapter, shortcode/session admission and REST security.
- Quiz attempts, ADuel, split and collaboration with transport and rate-counter checks.
- All eight game types and the 61-mode candidate inventory (55 non-Quiz
  mode smoke cases plus six Quiz combinations), including session identity,
  reconnect and forged/expired credentials.
- Scoring, replay protection, teacher controls, learning events, history,
  analytics and CSV, erasure, question bank, GIFT, administrator authorization
  and frontend assets/integration.

These scenarios are not exhaustive browser, concurrent-device, accessibility,
or Moodle gameplay-parity tests. GIFT plain-text export does not preserve all
HTML/media, and not every GIFT question type is supported.

## One-time setup (WAMP, Windows)

**Important: the WordPress PHPUnit harness can drop/reset database tables.
Only use a NEW disposable database and a dedicated account. Never use your
normal WordPress database, its credentials or a root MySQL account.**

1. Install Git and Composer if not already available. Use a WordPress
   core development checkout matching the WordPress version you want to test.
   The verified WordPress 7.2 setup uses this exact release commit:

   ```bat
   set "PATH=C:\wamp64\bin\php\php8.4.15;%PATH%"
   cd /d "%USERPROFILE%\Downloads"
   git clone --depth 1 --branch 7.2 https://github.com/WordPress/wordpress-develop.git olg-wp-dev
   cd olg-wp-dev
   git fetch --deepen=200 origin 7.2
   git switch --detach ed2e74a
   php -r "require 'src/wp-includes/version.php'; echo $wp_version, PHP_EOL;"
   composer install
   ```

   Execute one command at a time. The 7.2 branch is moving and is **not**
   the exact public release. The verified release commit is `ed2e74a`
   ("WordPress 7.2."), which reports `7.2-src`. If Git cannot find the
   commit, deepen the history further; do not turn off the version guard.
   For another WordPress version, pin its corresponding release commit
   and check that its source version matches the built release. If Composer
   says lockfile creation is disabled, that is informational: dependencies
   are resolved within the requirements of the checked-out composer.json.
   The checkout is a separate development directory, **not** the live WAMP
   WordPress folder. Keep the upstream dependencies in the checkout, not the
   plugin. If Composer reports missing PHP extensions, enable the extensions
   for the WAMP **CLI** PHP version. PHP must also have mysqli and mbstring.
   The checkout provides the official PHPUnit harness and its compatible
   PHPUnit/Polyfills versions; do not install an arbitrary latest PHPUnit.

   Also download the matching fully built official WordPress release (for
   example, https://wordpress.org/wordpress-7.2.zip; choose the same version
   as the pinned release commit). Extract its internal `wordpress` directory and rename
   it to `core` inside `%USERPROFILE%\Downloads\olg-wp-dev`.
   Confirm that `olg-wp-dev/core/wp-settings.php` exists. Do not copy
   wp-config.php, existing wp-content or any data from your production site.
   The test configuration uses the release files, not the unbuilt development
   source, for complete runtime PHP and JavaScript asset manifests.

2. In phpMyAdmin (or a local MySQL/MariaDB administration client), create the
   separate test database and minimally scoped account. Choose a new password
   reserved for this account, and replace the example password below.

   ```sql
   CREATE DATABASE olg_phpunit CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'olg_phpunit'@'127.0.0.1' IDENTIFIED BY 'REPLACE_WITH_TEST_PASSWORD';
   GRANT ALL PRIVILEGES ON olg_phpunit.* TO 'olg_phpunit'@'127.0.0.1';
   ```

   Run these commands only once on a new database/account. If either name
   exists, stop and inspect before proceeding. The grant applies only to
   the dedicated test database, not to other WordPress databases. Use your
   actual local TCP port; default 3306. Do not grant global privileges.

3. Copy the native tests into the existing WordPress plugin (copy, do not
   replace the plugin). For example, from the extracted converter:

   ```bat
   xcopy "wordpress-dev\tests" "C:\wamp64\www\wordpress\wp-content\plugins\octopus-learning-games\tests\" /E /I
   ```

   If asked about overwriting files you already edited, decline/merge those
   files manually. The native tests must not be overwritten by later syncs.

4. In a CMD window set the environment variables for the disposable test
   credentials. Do not save the test password in the plugin or converter.

   ```bat
   set "PATH=C:\wamp64\bin\php\php8.4.15;%PATH%"
   set "OLG_WP_DEV_ROOT=%USERPROFILE%\Downloads\olg-wp-dev"
   set "OLG_TEST_DB_PORT=3306"
   set "OLG_RUN_WP_TESTS=1"
   set "OLG_TEST_DB_PASSWORD="
   ```

   Run the next command **on its own**. At the prompt type only the dedicated
   test database password and press Enter; wait until CMD returns.

   ```bat
   set /p "OLG_TEST_DB_PASSWORD=Dedicated test DB password: "
   ```

   Then run:

   ```bat
   cd /d "C:\wamp64\www\wordpress\wp-content\plugins\octopus-learning-games"
   tests\wordpress\run-tests.cmd
   ```

   The password prompt uses ordinary CMD input (not masked); use it only in
   your private terminal. Repeat the environment setup in a new CMD session. When finished, clear the session variables with
   `set OLG_TEST_DB_PASSWORD=` and `set OLG_RUN_WP_TESTS=`.

   To run an individual class:

   ```bat
   tests\wordpress\run-tests.cmd --filter OLG_QuizRestTest
   ```

The runner works independently of Moodle/Python. It will refuse a non-CLI
bootstrap, a missing explicit test opt-in, a live-configured WordPress source or mismatched release version,
a non-local DB, the wrong database/account, or unexpected tables/views in the
test DB (only `olgtest_` base tables allowed). The harness installs WordPress
using the dedicated account; the OLG activation routine runs once outside the
per-test transactions. The verified bootstrap sets the storage engine to
InnoDB **only for the test connection** before activation, converts any
existing nontransactional OLG tables in the dedicated test database, and
rechecks that all are transactional. No global setting or live site
tables are changed. Use one test run at a time. Never reuse this
database for a real site.

On Linux/macOS, the equivalent is to export the same variables and run
`php "$OLG_WP_DEV_ROOT/vendor/bin/phpunit" -c tests/wordpress/phpunit.xml.dist --do-not-cache-result`
from the plugin's root. The Windows runner uses the Composer batch proxy.

## Run the full release gate

After completing the one-time setup, from the plugin root in CMD:

```bat
set "OLG_RUN_WP_TESTS=1"
set "OLG_RUN_WP_UPGRADE_TESTS=1"
tests\wordpress\run-release-tests.cmd
set "OLG_RUN_WP_UPGRADE_TESTS="
```

Alternatively run `py -3.12 main.py --wp-tests` from the converter
directory with both opt-ins set and a valid config.json. The combined
runner refuses filters and stops if either suite fails. The separate
[upgrade suite](upgrade/README.md) runs four real-DDL tests; do not merge
them into the ordinary transaction-based suite.

To run just one ordinary class, use the standard runner, for example:

```bat
tests\wordpress\run-tests.cmd --filter OLG_GiftRoundTripTest
```

Normal converter checks/application work without this suite or a test
database. If the suite is installed, converter PHP syntax checks include
its PHP files but do not execute PHPUnit. Run the native release gate
after changing source or native files. Keep Composer dependencies,
credentials and logs outside the plugin. Root `tests/` is development-only
and excluded from `--package`. See [maintenance and release instructions](../../../docs/MAINTENANCE.md).
