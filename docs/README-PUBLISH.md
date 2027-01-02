# Update only the WordPress.org readme

Available since converter 3.46.0. This is separate from changing plugin code
or publishing a new version. First ensure the target version (for example
1.11.1) is already published; the command will not create a tag.

## 1. Prepare and preview

Copy `ports/files/readme.txt` (or the current public version's readme) to a
separate file and edit the Description, FAQ, installation, screenshots
captions or other documentation. Discovery tags may also be edited.
Keep the exact current Stable tag and other metadata, a single summary
line of at most 150 characters, the current-version Changelog entry and
the WordPress readme heading structure. The input must be UTF-8 and at
most 10 KiB. No PHP file or ZIP is required.

```bat
py -3.12 main.py --readme-preview "C:/Downloads/readme.txt"
```

If FILE is omitted, the command uses the converter's reviewed
`ports/files/readme.txt`. It never uses an arbitrary local WordPress
installation automatically. Source, target and output configuration are
not required; the normal SVN executable, username and review directory
options can be reused.

It snapshots the proposed file and retrieves a fresh isolated sparse SVN
checkout of trunk and the active tag at one revision. It checks PHP and
readme versions, metadata, full tree hashes and the exact staged SVN
status. It writes:

- `README-DIFF.txt`: unified text diff for each modified readme.
- `README-PLAN.json`: active tag, baseline SVN revision, original readme
  hashes, proposed readme hash and deterministic plan SHA-256.
- `PUBLICATION-STATUS.txt`: result.

No remote files are written in preview mode. If the readme already
matches (ignoring line-ending differences), there is no commit.

## 2. Publish the exact reviewed plan

```bat
py -3.12 main.py --readme-publish "C:/Downloads/readme.txt" --readme-plan SHA256
```

Replace SHA256 with the exact 64-character plan digest from the preview.
The publisher repeats the checkout and all checks. If text, version or
repository revision differs, it stops and requires another preview.
Review the diff and type the exact confirmation shown in the console,
for example `PUBLISH README 1.11.1`. SVN itself prompts for credentials
when necessary; no password is supplied to Python or cached by the tool.

Only `trunk/readme.txt` and/or `tags/1.11.1/readme.txt` (the active
version, if changed) can be included in the one atomic commit. No
addition, deletion, property modification, asset update, new tag,
PHP change or other working-copy modification is allowed. After the
commit the publisher verifies the modified paths in the SVN log and
exports both trees to verify their contents.

WordPress.org may prevent any changes to a previously confirmed release
tag when Release Confirmation is enabled. In that case the server can
reject the entire readme-only commit. The tool does not bypass this
restriction, fall back to a trunk-only commit, or retry an uncertain
commit. Follow WordPress.org's release procedure and publish a new patch
version instead. The directory's public description may take time to
refresh. See the [SVN guide](https://developer.wordpress.org/plugins/wordpress-org/how-to-use-subversion/)
and [release confirmation](https://developer.wordpress.org/plugins/wordpress-org/release-confirmation/).

## 3. Keep the sources up to date

Readme-only publishing changes SVN, not your working plugin, ZIP or
converter GitHub repository. To avoid a future full release reverting
the listing, also copy the reviewed edit into the native WordPress
workspace used for packaging; update the reviewed converter reference
and catalog as part of the next reviewed source release. Do not edit
integrity hashes to bypass a code or security check.
