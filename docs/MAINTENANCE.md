# Maintenance and release

## Ownership and the daily workflow

Folder ownership in the installed WordPress plugin:

- `generated/` — generated code and runtime translations. Never edit directly.
- `shared/` — shared source assets. Edit the Moodle source instead.
- `languages/` — native PO/POT inputs. Edit directly in WordPress.
- `tests/` — native development tests, excluded from release ZIPs.
- Every other path — native WordPress code or assets. Edit directly.

There is no ownership registry. `generated/layout.json` marks layout 4;
external state stores transaction fingerprints, not an ownership list.
Keep the external review/state directory and backups.

Daily synchronization reads the actual Moodle tree and the live native
WordPress translation inputs. Run `py -3.12 main.py --apply`; the
converter plans, validates, backs up and applies only if all checks pass.
A preview with `--check` is optional. Stop active games and avoid concurrent
edits before apply. Back up files and databases. `--restore BACKUP` restores
verified files only; it does not restore databases.

Unknown changes to managed files, missing dependencies and unreviewed
Moodle changes block the operation. Read the report and merge/review
changes instead of resetting hashes to bypass the safeguards.
Normal sync does not install or overwrite native WordPress files.

For an outdated ownership layout, use an appropriate migration tool or
build/install a clean package on a new test installation. Do not delete
legacy ownership metadata or fabricate a layout marker.

For the native/security schema transition from 1.10.5, follow [Upgrade 1.11.0](UPGRADE-1.11.0.md).

## Translation workflow

Native editable sources are the Greek and English PO files and the POT
template in `languages/`. Runtime PO/POT/MO/Jed catalogs belong in
`generated/languages/`. The converter merges thirty reviewed Moodle JS
keys from the core/Quiz language sources, and the remaining native records
from the actual WordPress development directory. Edit native msgstr values
directly; run apply to compile and update the registered runtime catalogs.
Do not place Moodle-owned keys in the native PO files.

The standard-library compiler deliberately rejects duplicate, fuzzy,
obsolete, contextual, plural or invalid PO syntax; unreviewed locales,
new Moodle keys and new JS translation registrations need adapter review.

## Native WordPress changes and reference builds

See [WordPress development files](../wordpress-dev/README.md) for the
consolidated manual native snapshot. It is not automatically deployed.

- `--inventory` groups installed paths by owner.
- `--ownership PATH` identifies an installed path's owner.
- `--package` stages and validates the real current development workspace,
  including its native edits, excluding root tests from the release ZIP.
- `--build` constructs a clean reference in an isolated temporary directory
  using the pinned official 1.0.3 baseline and current reviewed templates.
  It cannot apply its private baseline plan to a live WordPress tree.

Keep the exact baseline archive, raw Moodle source snapshots, templates
and catalog hashes. Changes to reference inputs and the catalog must be
reviewed together. The original Snakes images are stored with their
Moodle names; the WordPress output renames them to snakes*.jpg without
changing the image bytes. Reviewed license adaptation happens at the
publication boundary only.

## Release gate

1. Synchronize and run the complete native WordPress release gate on a
   disposable development environment. The full setup is in
   [native tests](../wordpress-dev/tests/wordpress/README.md).
2. Run the [manual acceptance checklist](QA-CHECKLIST.md), including
   representative browser smoke tests for the eight game families,
   Greek/English, shared-screen, asynchronous duel, teacher, anonymous
   and authenticated flows, and collaborative Quiz HTTPS and admission controls.
3. Build the actual workspace package:

   ```bat
   py -3.12 main.py --package
   ```

4. Use the exact ZIP path printed by the tool:

   ```bat
   py -3.12 main.py --verify-package "C:/path/to/reviewed/octopus-learning-games.VERSION.zip"
   py -3.12 main.py --svn-preview "C:/path/to/reviewed/octopus-learning-games.VERSION.zip"
   ```

   Review the audit, RELEASE-PLAN.txt and SHA-256. Install the exact ZIP on
   a separate clean site, exercise activation and upgrade from the supported
   baseline, and run WordPress Plugin Check. Review warnings, requirements,
   readme, changelog, stable tag, licenses and attributes. An offline audit
   is not a comprehensive security review or a substitute for Plugin Check.
   If any files change, rebuild and rerun the gates.
5. For an authorized OLG maintainer only:

   ```bat
   py -3.12 main.py --publish "C:/path/to/reviewed/octopus-learning-games.VERSION.zip"
   ```

   The tool takes a private ZIP snapshot, compares against a fresh sparse
   checkout, stages and verifies trunk and the new tag, and asks for exact
   version-specific approval (`PUBLISH VERSION`). Existing tags and old
   or current versions are refused. SVN's native interactive prompt reads
   the WordPress.org SVN-specific password; Python never handles it.
   The isolated SVN configuration and `--no-auth-cache` are retained.
   Remote writes occur only after explicit approval and authentication.
   The commit targets trunk and the new tag, and the publisher verifies
   both remotely after a successful commit. If the outcome is uncertain,
   inspect the repository before repeating the operation. Never retry
   automatically, and reject unexpected certificate warnings.
   WordPress.org release confirmation, if enabled, remains manual.

The official SVN target is fixed to Octopus Learning Games. The optional
config values `svn`, `svn_username` and `svn_work_dir` default to
autodetection, interactive username and a separate local release directory.
No password config field is accepted. Do not publish from CI.

## GitHub source repository maintenance

The converter source itself can be previewed, tested and published using
`main.py --github-preview [ZIP]`, `--github-publish [ZIP]` and
`--github-status`. This is independent of the installed WordPress plugin
and its SVN release gate. Follow [GitHub publishing](GITHUB-PUBLISH.md).
