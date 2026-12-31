# Moodle to WordPress OLG

**moodle2wordpress-olg** is a source-aware Python development, testing and
release tool for the educational multiplayer game plugins:

- [Moodle mmoGame](https://moodle.org/plugins/mod_mmogame)
- [WordPress Octopus Learning Games (OLG)](https://wordpress.org/plugins/octopus-learning-games/)

It maintains the WordPress port from reviewed Moodle inputs while preserving
WordPress-specific development. It also builds and audits release ZIPs and
supports controlled publication to the official WordPress.org SVN repository.

Converter version **3.44.4** · WordPress reference **1.10.5** · layout **4**.

This is not a universal Moodle-to-WordPress converter, a site migration tool,
or a replacement for either plugin. New game modes, schema changes and
unsupported upstream changes require human review. Eight game types and 60
detected Moodle modes are inventoried; this is not proof of gameplay parity
in every mode.

## How it works

The Moodle source provides reviewed inputs for generated code and shared
assets. Python stages, validates and synchronizes those files. Native
WordPress code continues to be maintained in the WordPress plugin itself.

| Installed WordPress path | Maintenance |
| --- | --- |
| `generated/` | Automatically produced; change the source or reviewed adapter |
| `shared/` | Shared source assets; change the Moodle source |
| `languages/` | Native PO/POT sources; edit directly |
| `tests/` | Native development tests; edit directly; excluded from release ZIP |
| All other files | Native WordPress code/assets; edit directly |

The folder structure defines ownership. There is no separate ownership
registry. External transaction state uses hashes to protect managed files
and prevent unexpected overwrites. Keep that state and your backups.
See [maintenance guide](docs/MAINTENANCE.md) for details.

## Requirements

- Python 3.12+ (standard library only).
- PHP CLI and Node.js for the candidate syntax and regression checks.
- A local Moodle `mod/mmogame` source tree and a separate WordPress
  development plugin directory for normal synchronization.
- The current WordPress plugin uses layout 4 (reference 1.10.5). The
  minimum declared runtime versions are WordPress 6.2 and PHP 8.1.
- SVN CLI for release previews and maintainer publication.
- WordPress-develop, Composer, PHPUnit and a dedicated disposable database
  for the optional native WordPress release suite (Windows runner).

## Get started

Extract or clone this repository outside both plugin folders. In Windows CMD:

```bat
copy config.example.json config.json
notepad config.json
```

Set the paths to your actual local installations and an external review
directory. Use forward slashes or escaped double backslashes in Windows
JSON paths. Example (replace these illustrative paths):

```json
{
  "source": "C:/path/to/moodle/mod/mmogame",
  "target": "C:/path/to/wordpress/wp-content/plugins/octopus-learning-games",
  "output": "C:/olg-review",
  "php": "php",
  "node": "node",
  "svn": null,
  "svn_username": null,
  "svn_work_dir": null
}
```

`config.json` is local and ignored by Git. Never store passwords in it.
A PHP or SVN executable may be specified by its full path if not on PATH.
CLI arguments override JSON settings. On Linux/macOS, substitute
`python3.12` for `py -3.12` and use the corresponding paths.

### Everyday development

```bat
py -3.12 main.py --apply
```

This one command plans, checks, backs up and applies managed file changes
**only if all required checks pass**. It preserves native files. A separate
dry run is optional:

```bat
py -3.12 main.py --check
```

Both commands report blockers and validation results in the external review
directory. A blocked check does not change installed plugin files. Stop
active games, avoid concurrent changes and back up files and the database
before applying updates. File restoration does not restore databases.

For a new installation, retrieve the current official WordPress version,
or construct a reviewed reference ZIP independently with `--build`.
The current converter intentionally refuses to migrate outdated layouts.
Do not manually delete legacy ownership metadata to bypass that guard.

## Single entry point

All operations use `main.py`. Without an action, it performs a dry run.

| Action | Purpose |
| --- | --- |
| `--check` | Validate staged synchronization, without installing |
| `--apply` | Check, back up and apply in one operation |
| `--inventory` | Inspect paths by ownership |
| `--ownership PATH` | Inspect one installed plugin-relative path |
| `--build` | Build and validate a reference ZIP from the pinned official 1.0.3 baseline, without touching the live plugin |
| `--package` | Build a validated ZIP from the actual layout-4 development tree, including native edits and staged automatic changes |
| `--verify-package ZIP` | Audit a release ZIP |
| `--restore BACKUP` | Restore a verified file-only backup |
| `--wp-tests` | Run the guarded native WordPress release suites (Windows) |
| `--svn-preview [ZIP]` | Build or inspect a package and prepare an SVN release plan without remote writes |
| `--publish [ZIP]` | Publish an explicitly approved OLG release via SVN |
| `--version` / `--help` | Show version and command options |

## Tests and publication

Run the converter's local regression tests:

```bat
py -3.12 -m unittest discover -s tests -v
```

The optional integration tests use actual WordPress APIs and tables.
Install the native test files from `wordpress-dev/tests/` into the
development plugin, following the [WordPress test setup guide](wordpress-dev/tests/wordpress/README.md).
Configure a separate WordPress-develop checkout and disposable database;
enable the two explicit opt-ins only after verifying that environment.
Never run these suites against production or personal learner data.

For a maintainer release, first run the native tests and WordPress Plugin
Check; then preview the package:

```bat
py -3.12 main.py --wp-tests
py -3.12 main.py --svn-preview
```

Inspect the generated report, ZIP SHA-256 and full SVN release plan.
Use the exact reviewed ZIP for publication:

```bat
py -3.12 main.py --publish "C:/path/to/reviewed/octopus-learning-games.VERSION.zip"
```

**Only an authorized OLG maintainer can publish.** The publisher targets
the official `octopus-learning-games` SVN repository, prepares and
verifies the isolated working copy and asks for a version-specific
interactive confirmation before any remote write. SVN reads the
credentials directly. The publisher verifies the remote trunk/tag after
a successful commit. If the commit outcome is uncertain, check the
repository before retrying. Preview never uploads, and CI never publishes.

See [manual QA checklist](docs/QA-CHECKLIST.md) and [release guide](docs/MAINTENANCE.md).

## Repository layout

| Path | Purpose |
| --- | --- |
| `main.py` | Single command-line entry point |
| `olg/` | Source review, conversion, packaging, safety and SVN implementation |
| `ports/` | Reviewed adapters, source snapshots, integrity catalog and build inputs |
| `baseline/` | Pinned public WordPress 1.0.3 release for reproducible reference builds |
| `wordpress-dev/native/` | Current native WordPress update snapshot for explicit review/merge |
| `wordpress-dev/tests/` | Native WordPress integration tests |
| `docs/` | Current maintenance, QA, experimental collaboration and validation guides |
| `tests/` | Python regression tests |
| `.github/workflows/` | Regression CI without credentials or publication |

Preserve byte-level integrity of the reviewed reference files. Git
attributes prevent platform-dependent line-ending conversion. Do not edit
the snapshots or recalibrate hashes simply to bypass a blocker.

## Project information

- [Changelog](CHANGELOG.md) and [validation record](docs/VALIDATION.md)
- [Contributing](CONTRIBUTING.md) and [security reporting](SECURITY.md)
- [License and component provenance](LICENSES.md)
- [Native WordPress development files](wordpress-dev/README.md)
- [Experimental Quiz collaboration](docs/QUIZ-COLLABORATION.md)

Maintainer: Vasileios Daloukas.
The original converter is GPL-3.0-or-later; bundled reference material,
WordPress code and individual assets retain their respective licenses
and notices as described in [LICENSES.md](LICENSES.md).
