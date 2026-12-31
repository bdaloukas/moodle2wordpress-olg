# Publishing the converter source on GitHub

This maintainer workflow operates on the **converter project**, not on the
Moodle source, a live WordPress installation, a generated WordPress ZIP or the
official WordPress.org SVN repository. It requires Python 3.12+, Git and an
existing GitHub branch. GitHub CLI is optional for publication (authentication
can use Git's own credential helper) and required for status.

## Set up once

Install Git and configure the author identity in Git. Sign in via Git
Credential Manager, or authenticate GitHub CLI with HTTPS:

```bat
git config --global user.name "Your name"
git config --global user.email "Your GitHub commit email"
gh auth login --hostname github.com --git-protocol https --web
gh auth setup-git --hostname github.com
```

Use the values suitable for your account. Do not copy tokens or passwords into
the Python configuration. GitHub's authorization, branch protection and required
checks still apply; the tool never bypasses them. If a protected branch disallows
direct pushes, use the normal GitHub pull-request workflow instead.

Optional local config settings (defaults are shown):

| Key | Default |
| --- | --- |
| `git` | `git` on PATH |
| `gh` | `gh` on PATH |
| `github_repo` | `bdaloukas/moodle2wordpress-olg` |
| `github_branch` | `main` |
| `github_work_dir` | `~/moodle2wordpress-olg-github-release` |

The GitHub mode does not need the Moodle source/WordPress target/output
settings. Never put the work directory inside the source tree. Configured Git
or GitHub CLI executable paths refer to trusted installed native programs.

## Review and publish

Extract a full converter release in its own folder, or use an up-to-date
local Git checkout with uncommitted reviewed source changes:

```bat
py -3.12 main.py --github-preview
py -3.12 main.py --github-publish --github-message "Update converter"
py -3.12 main.py --github-status
```

Or pass a full converter source ZIP (including `main.py`, `olg/`, `tests/`,
`ports/`, pinned baseline and workflow):

```bat
py -3.12 main.py --github-preview "C:/Downloads/moodle2wordpress-olg_3.44.6.zip" --github-message "Update converter to 3.44.6"
py -3.12 main.py --github-publish "C:/Downloads/moodle2wordpress-olg_3.44.6.zip" --github-message "Update converter to 3.44.6"
```

A Git checkout's untracked, nonignored project files can be included; ignored
files are never silently force-added. With no Git metadata, the known source
roots are collected and other local root folders (including `config.json`) are
excluded. Unexpected/private files inside project source roots are blocked.
A ZIP is always treated as a **complete** authoritative snapshot: absent files
will be listed as deletions. Do not pass an incremental patch. A ZIP has no
provable remote base, so carefully inspect the file-level plan and check it does
not revert other changes already on GitHub. If a local Git checkout is used,
its HEAD must equal the remote branch; update the checkout separately after
publication. The automation never alters the existing checkout.

Open the printed review directory and inspect `GITHUB-PLAN.txt` and
`GITHUB-PLAN.json`. To bind publication to an earlier preview, use the full
64-character SHA-256 printed in that plan:

```bat
py -3.12 main.py --github-publish "C:/Downloads/moodle2wordpress-olg_3.44.6.zip" --github-message "Update converter to 3.44.6" --github-plan FULL_PREVIEW_SHA256
```

Use the same source, destination and message in both commands. Any difference
in the base commit, snapshot bytes, paths, or message changes the digest and
blocks publication before tests. Without this optional constraint, publication
always generates a fresh plan and requires its own approval.

## Guarantees and limits

- Preview is read-only on GitHub and does not execute candidate code. The private
  copy contains the source and Git metadata, not your personal configuration.
- ZIP names, duplicate paths, links, nonportable names, unexpected paths/types,
  private files, binary text and high-confidence credential patterns are rejected.
  The public pinned baseline is checked by SHA-256. This is not a comprehensive
  scanner; inspect your source, including possible confidential data.
- Publish executes trusted converter tests on the copied snapshot, not against
  a live WordPress database. Only run this command with trusted source written
  or reviewed by you. Tests are local Python code, not sandboxed. The test log
  and exact plan remain in the private review folder. The source must still
  match its approved bytes after tests and before publication.
- Git stores exact reviewed file bytes without newline conversion or clean
  filters. Existing regular-file modes are preserved; new files use 100644.
  A single commit is constructed with the remote base as its parent. There is
  no remote tag, release, generated WordPress package, deletion of a remote
  branch or force push. Existing user Git hooks from other checkouts are not
  copied into the private review repository.
- The user must enter the exact printed confirmation in an interactive terminal.
  Remote changes after the clone or before the push cause an abort. Git's
  non-force push rejects divergent branch updates.
- A push is accepted as verified only after the remote ref equals the exact
  commit. A failed/interrupted push may have been accepted by the server;
  the review status explicitly instructs you to inspect it before retrying.
  The publisher never retries a write. If a different later commit appears
  during post-push verification, the result is deliberately uncertain.
- GitHub Actions is independent of the push acknowledgment. Use
  `--github-status` to see the run and its matrix jobs for the exact current
  commit, not a previous passing commit. This command never starts or reruns
  workflows.

## Exit codes

| Mode | Code | Meaning |
| --- | ---: | --- |
| Preview/publish | 0 | Preview completed, no change/cancel, or verified push (inspect status text) |
| Preview/publish | 2 | Blocked before remote write |
| Publish | 3 | Push outcome/verification uncertain; inspect remote before retry |
| Status | 0 | Successful workflow and both expected OS jobs successful |
| Status | 1 | Completed but unsuccessful workflow |
| Status | 2 | Pending, missing, incomplete, or unavailable status |

The workflow logs and commit information are visible at the repository's
Actions tab. No native WordPress/SVN release was required for this feature.
