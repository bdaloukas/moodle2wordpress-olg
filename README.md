# Moodle to WordPress OLG

**moodle2wordpress-olg** is a source-aware Python development, testing and
release tool for the educational multiplayer game plugins:

- [Moodle mmoGame](https://moodle.org/plugins/mod_mmogame)
- [WordPress Octopus Learning Games (OLG)](https://wordpress.org/plugins/octopus-learning-games/)

It maintains the WordPress port from reviewed Moodle inputs while preserving
WordPress-specific development. It also builds and audits release ZIPs and
supports controlled publication to the official WordPress.org SVN repository.

Converter version **3.48.3** · WordPress reference **1.12.2** · layout **4**.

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
- The current WordPress plugin uses layout 4 (reference 1.12.2). The
  minimum declared runtime versions are WordPress 6.2 and PHP 8.1.
- SVN CLI for WordPress release previews and maintainer publication.
- Git CLI for publishing this converter source repository; GitHub CLI (`gh`)
  is optional for GitHub Actions status and native HTTPS authentication.
- WordPress-develop, Composer, PHPUnit and a dedicated disposable database
  for the optional native WordPress release suite (Windows runner).

## Demonstration and promotion tools (optional)

Generate original GIFT question banks, provision a new **disposable local**
Moodle demo course, and capture real browser screenshots and a short MP4.
These actions are independent of synchronization, packaging and publication.

```bat
python main.py --demo-questions
python -m pip install playwright
python -m playwright install chromium
python main.py --demo-all --demo-root C:\wamp64\www\moodle --demo-disposable
```

FFmpeg must be available for video. Use only a test Moodle installation and
synthetic users. Existing courses are not changed; each provisioning run creates
a new course and automatically generates the synthetic account password.
Retry screenshot capture on the newest generated course with
`python main.py --demo-screenshots --demo-latest` (no video or password prompt
when the protected local generated credential is available).
Promotional shared-screen scenes use at most four pupils. To capture only the
pre-game palette and avatar selection screen, run
`python main.py --demo-screenshots --demo-latest --demo-scene appearance`.
Compatible earlier local demo manifests are upgraded in memory. WordPress pages can
be captured via an editable scene manifest.
See [Demo and promotion guide](docs/DEMO-MEDIA.md) for all commands, requirements,
manual hardware captures and review safeguards.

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
  "svn_work_dir": null,
  "git": "git",
  "gh": "gh",
  "github_repo": "bdaloukas/moodle2wordpress-olg",
  "github_branch": "main",
  "github_work_dir": null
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

For the 1.12.2 reference upgrade, use the reviewed Moodle 2027010205 source.
First build a candidate with `--build` or merge the updated native WordPress
files from `wordpress-dev/native/` into the development workspace. Back up
files and the database; visit WordPress administration to migrate to schema
1.0.23. Ordinary `--apply` still never replaces native files.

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
| `--readme-preview [FILE]` | Review only readme changes for the active SVN version |
| `--readme-publish [FILE] --readme-plan SHA256` | Publish only the previously reviewed readme changes to trunk and the existing active tag |
| `--github-preview [ZIP]` | Compare complete converter source snapshot against the GitHub branch; no remote writes or tests run |
| `--github-publish [ZIP]` | Test, review and publish one fast-forward converter commit after exact confirmation |
| `--github-status` | Read the exact branch HEAD's converter Actions workflow and both OS jobs |
| `--version` / `--help` | Show version and command options |

## Publish the converter source on GitHub

This is separate from releasing the WordPress plugin. The default destination
is `bdaloukas/moodle2wordpress-olg`, branch `main`; it can be changed explicitly
with `github_repo` and `github_branch` in the local config or command arguments.
The remote repository and branch must already exist and accept your account's push.

Install Git for Windows (or an equivalent Git CLI), configure your Git author
identity, and authenticate using its credential manager. Alternatively, with
GitHub CLI installed:

```bat
gh auth login --hostname github.com --git-protocol https --web
gh auth setup-git --hostname github.com
```

No password or token is passed to the Python tool. The HTTPS URL is fixed to
the selected GitHub repository; URL redirections to other destinations are
rejected. Branch protection and review rules on GitHub are not bypassed.

From the extracted new converter folder:

```bat
py -3.12 main.py --github-preview
py -3.12 main.py --github-publish --github-message "Update converter to 3.48.3"
py -3.12 main.py --github-status
```

Or publish a **complete converter source ZIP**, not an incremental patch or
WordPress plugin ZIP:

```bat
py -3.12 main.py --github-preview "C:/Downloads/moodle2wordpress-olg_3.48.3.zip" --github-message "Update converter to 3.48.3"
py -3.12 main.py --github-publish "C:/Downloads/moodle2wordpress-olg_3.48.3.zip" --github-message "Update converter to 3.48.3"
```

Review all additions, changes and deletions in `GITHUB-PLAN.txt`. To require
the identical earlier preview, copy its full plan SHA-256 into
`--github-plan SHA256` on the publish command (same ZIP and message).
Absent tracked files in a complete snapshot are explicit deletions. A ZIP
alone cannot prove it was built from the latest GitHub commit: review the plan
carefully. If publishing from an actual local Git checkout, its HEAD must match
the remote branch. The tool does not update that local checkout after pushing.

Publishing tests the trusted private snapshot, verifies its bytes, creates
one commit with the remote base as parent, requires the exact printed approval,
checks the base again, pushes without force, and verifies the remote commit ID.
Use only your own reviewed source; tests execute Python locally. Private files,
unexpected ZIP members and obvious credential patterns are blocked, but this
is not a general secret scanner. Local reports are written under
`~/moodle2wordpress-olg-github-release/` unless `github_work_dir` is set.
An ambiguous push is never retried automatically: check the repository first.
`--github-status` requires `gh` and reports success only for a successful
converter workflow at the current branch HEAD with both OS jobs successful;
no run or running/incomplete coverage is not success.

See [GitHub publishing guide](docs/GITHUB-PUBLISH.md) for the full safeguards
and return codes.

## Tests and publication

Run the converter's local regression tests:

```bat
py -3.12 -m unittest discover -s tests -v
```

GitHub Actions runs the converter suite on Ubuntu and Windows; it installs
both `svn` and `svnadmin` for the isolated local SVN repository test. No
remote repository credentials are required by the regression suite. Two
case-distinct filesystem cases intentionally skip on Windows. See
[validation status](docs/VALIDATION.md) for what has actually been run.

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

## Update only the WordPress.org listing

After the current plugin version is published, edit a standalone copy of
`readme.txt`. This operation updates documentation without a ZIP, build,
version bump, database migration or GitHub push:

```bat
py -3.12 main.py --readme-preview "C:/Downloads/readme.txt"
py -3.12 main.py --readme-publish "C:/Downloads/readme.txt" --readme-plan SHA256
```

Replace `SHA256` with the full preview plan digest and keep the same input
file. Review `README-DIFF.txt` before publishing. The exact current Stable tag
must remain unchanged. The command modifies only `trunk/readme.txt` and the
active tag's `readme.txt` (where necessary), in one confirmed SVN commit.
It cannot bypass WordPress.org release-tag protection. See
[readme-only publishing](docs/README-PUBLISH.md) for all checks and for
keeping development copies in sync.

## Repository layout

| Path | Purpose |
| --- | --- |
| `main.py` | Single command-line entry point |
| `olg/` | Source review, conversion, packaging, safety and SVN implementation |
| `ports/` | Reviewed adapters, source snapshots, integrity catalog and build inputs |
| `baseline/` | Pinned public WordPress 1.0.3 release for reproducible reference builds |
| `wordpress-dev/native/` | Current native WordPress update snapshot for explicit review/merge |
| `wordpress-dev/tests/` | Native WordPress integration tests |
| `docs/` | Current maintenance, QA, collaborative Quiz and validation guides |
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
- [Quiz collaboration](docs/QUIZ-COLLABORATION.md)

Maintainer: Vasileios Daloukas.
The original converter is GPL-3.0-or-later; bundled reference material,
WordPress code and individual assets retain their respective licenses
and notices as described in [LICENSES.md](LICENSES.md).


## WordPress demo and independent devices (3.48.3)

Install the complete WordPress 1.12.2 candidate on a disposable LOCAL site first.
The normal synchronization operation preserves native WordPress files; it must
not be used instead of the full 1.12.2 upgrade.

```bat
python main.py --demo-all --demo-disposable --demo-platform wordpress --demo-root "C:\wamp64\www\wordpress"
```

For screenshots without recording, run `--demo-setup` with the same options
then `python main.py --demo-screenshots --demo-platform wordpress --demo-latest`.
No WordPress user password is needed. The helper creates new synthetic
questions, game sessions and published shortcode pages on loopback only;
never deletes existing data, and does not change native site settings. The
private demo manifest contains synthetic classroom station tokens; do not
publish it. Only publish captioned screenshots/MP4 after reviewing the report.
The capture waits for WordPress footer scripts and verifies the native game overlay
opened; failed local synthetic captures include guarded diagnostic PNGs and bounded
REST/DOM diagnostics. Reuse an existing manifest without recreating demo pages,
including for individual capture retries via repeatable `--demo-scene` flags.
For PWN created before converter 3.48.3, provision a fresh local demo: PWN uses
its internal arithmetic engine rather than a question bank. Existing games
are never silently rewritten.
The script varies the available native palette and avatar selections; native
WordPress Anagram, Crossword, Hangman and collaboration do not expose the same
appearance choosers as the corresponding Moodle games.

### MultiInput companion

The same 1.5.0 Windows companion supports Moodle and WordPress. The source and
installer are built separately (no binary/native installer in the WordPress ZIP):

```bat
python main.py --multiinput-package
```

Before publishing the WordPress plugin, publish the generated source ZIP
`mmoGame_MultiInput_Windows_1.5.0.zip` as a GitHub Release asset on tag
`multiinput-1.5.0` of bdaloukas/moodle2wordpress-olg. The WordPress download
link is pinned to that asset. Open the game overlay before clicking the
Chrome/Edge extension. Independent control is available for the reviewed
separate-panel modes only; cooperative or shared boards retain ordinary input.
An older companion continues to work with Moodle, but WordPress requires the
1.5.0 extension. Install the companion only from a trusted source.

```bat
gh release create multiinput-1.5.0 "..\olg-multiinput-release\mmoGame_MultiInput_Windows_1.5.0.zip" --repo bdaloukas/moodle2wordpress-olg --title "Octopus Learning Games MultiInput 1.5.0" --notes "Windows companion for Moodle and WordPress"
```

The Moodle-derived controller and companion retain GPL-3.0-or-later notices.
