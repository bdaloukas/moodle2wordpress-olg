# Upgrade candidate 1.11.0 (converter 3.45.0)

Reference Moodle: 2027010101, final PHPCS-fixed source ZIP. The 21 changed
relevant source files are pinned in the reviewed catalog. Pure Quiz algorithms
are unchanged; the generated collaborative language vocabulary changed. Moodle
HTTP, privacy, access and teacher transport files are not copied as WordPress
code: native WordPress checks and storage are reviewed separately.

## Choose a development workflow

**Fresh reference build (recommended for unmodified 1.10.5):** back up the
plugin and database, stop active sessions and run `py -3.12 main.py --build`
against the 2027010101 source. Install the resulting ZIP in a staging site
first (WordPress plugin-upload replacement). Visit WordPress administration to
perform the additive migration to 1.0.23. Do not use this workflow to overwrite
unmerged custom native code.

**Existing customized WordPress layout-4 tree:** back up, compare and merge the
following native paths from `wordpress-dev/native/` into the actual
development plugin (preserve local edits). This is the complete set of native
runtime changes relative to the reviewed 1.10.5 reference:

- `admin/includes/class-mmogame-admin-question-bank-pages-controller.php`
- `db/install.php`
- `octopus-learning-games.php`
- `readme.txt`
- `type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-admin.php`
- `type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-rest.php`
- `type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-security.php` (new)
- `type/quiz/db/install-collaboration.php`
- `type/quiz/db/install-rate.php` (new)
- `type/quiz/js/mmogame-quiz-collaboration.js`
- `uninstall.php`

The existing selective native snapshot contains earlier reviewed fixes as well;
do not overwrite the entire native directory indiscriminately. The ordinary
sync refuses the old reference or missing security dependencies and does not
write native paths. The old exact generated Quiz vocabulary fingerprint is
accepted for migration even without prior external sync state; unknown edits
still block. Run `py -3.12 main.py --check` then `py -3.12 main.py --apply`,
visit the WordPress administration and check schema 1.0.23. Install the updated
native tests in the development plugin only.

## Security scope and release gates

The production modes are exposed after database migration, not unconditionally
open to guests. Join requires a valid shortcode launch token and the current
teacher-issued classroom code; a station credential is required for subsequent
activity. HTTPS is required publicly; plain HTTP works only with a loopback
socket peer and loopback configured WordPress home and REST URLs. Proper
server-level HTTPS configuration is required behind a trusted reverse proxy.
No client-provided forwarding headers are accepted for authorization.

The separate rate table stores keyed hashes of short-lived fixed window scopes.
The site, peer, game and station quotas are checked before the game-specific
transaction. Join has additional independent quotas. The initial limits are
reviewed parameters, not measured capacity. Site owners should also enforce
upstream request/connection limits and avoid caching shortcode launch tokens.
The rate table is outside educational period storage; the historical state and
CSV format are unchanged. Purge expired counters on subsequent traffic.
The plugin does not promise service availability under arbitrary denial of
service.

Run `py -3.12 main.py --wp-tests` using the guarded disposable test database,
and the documented manual QA. Test public HTTPS, WAMP loopback, real concurrent
stations and shared-NAT use, native database migration and backup restoration,
and WordPress Plugin Check. Only after these pass, package the exact workspace
with `--package`, verify the package and use the existing interactive SVN
publisher. Converter GitHub publication is separate. Nothing is published
automatically by this update.
