"""Publish documentation for the active WordPress release, never plugin code.

A fresh, isolated checkout and a digest-bound preview are mandatory. The
only possible remote write is one explicitly approved commit of readme files.
"""
from __future__ import annotations

import difflib
import hashlib
import json
import re
import sys
import xml.etree.ElementTree as ET
from pathlib import Path

from . import svn_release as release

MAX_README_BYTES = 10 * 1024
# All existing metadata is preserved, except discovery tags. The public
# summary and sections can change, but this operation cannot release code.
EDITABLE_HEADERS = {"tags"}


def readme_parts(data):
    release.require(0 < len(data) <= MAX_README_BYTES,
                    'readme.txt must be nonempty and at most 10 KiB.')
    text = data.decode('utf-8-sig')
    release.require(not any(ord(c) < 32 and c not in '\t\r\n' for c in text),
                    'readme.txt contains invalid control characters.')
    lines = text.splitlines()
    release.require(lines and lines[0].strip() == f'=== {release.NAME} ===',
                    f'Expected === {release.NAME} === on the first line.')
    headers = {}
    i = 1
    while i < len(lines) and lines[i].strip():
        m = re.fullmatch(r'([A-Za-z][A-Za-z ]*):\s*(\S.*)', lines[i])
        release.require(m is not None, f'Invalid readme metadata: {lines[i]!r}.')
        key = m.group(1).lower()
        release.require(key not in headers, f'Duplicate readme metadata: {key}.')
        headers[key] = m.group(2).strip()
        i += 1
    release.require('stable tag' in headers, 'Missing Stable tag.')
    release.version_key(headers['stable tag'])
    while i < len(lines) and not lines[i].strip():
        i += 1
    summary = []
    while i < len(lines) and lines[i].strip() and not lines[i].lstrip().startswith('=='):
        summary.append(lines[i].strip())
        i += 1
    release.require(len(summary) == 1 and len(summary[0]) <= 150,
                    'Use one short-description line (1–150 characters).')
    release.require(re.search(r'^==\s*Description\s*==\s*$', text, re.M | re.I),
                    'Missing Description section.')
    return headers


def compare_metadata(before, proposed, version):
    old, new = readme_parts(before), readme_parts(proposed)
    release.require(new['stable tag'] == version,
                    f'Stable tag must stay {version}. Use --publish for a new version.')
    release.require({k: v for k, v in old.items() if k not in EDITABLE_HEADERS}
                    == {k: v for k, v in new.items() if k not in EDITABLE_HEADERS},
                    'Readme metadata other than Tags must stay unchanged. Use a reviewed release for compatibility or version changes.')


def readme_targets(version):
    return ('trunk/readme.txt', f'tags/{version}/readme.txt')


def prepare(svn, run_dir, data):
    wc, revision = release.checkout(svn, run_dir)
    version = release.validate_package(wc / 'trunk')
    release.require((wc / 'tags' / version).is_dir(),
                    f'Active tag {version} does not exist; publish the release first.')
    svn.run('update', '--set-depth', 'infinity', '--ignore-externals',
            '-r', revision, 'tags/' + version, cwd=wc)
    release.check_status(svn, wc, '.', clean=True)
    tag = wc / 'tags' / version
    release.require(release.validate_package(tag) == version,
                    'Trunk and active tag PHP/readme versions do not agree.')
    # Inventories protect the entire trunk and active tag, not just PHP.
    trees = {rel: release.inventory(wc / rel) for rel in ('trunk', 'tags/' + version)}
    expected_trees = {}
    digest = hashlib.sha256(data).hexdigest()
    changes = []
    diff = []
    for path in readme_targets(version):
        filename = wc / path
        old = filename.read_bytes()
        compare_metadata(old, data, version)
        rel = path.rsplit('/', 1)[0]
        tree = trees[rel]
        expected_trees[rel] = release.Tree({**tree.files, 'readme.txt': digest}, set(tree.dirs))
        if old != data:
            # Reject line-ending-only changes (SVN may normalize these).
            # A user can still publish actual text edits from Windows.
            if old.decode('utf-8-sig').splitlines() == data.decode('utf-8-sig').splitlines():
                expected_trees[rel] = tree
                continue
            changes.append(path)
            diff.extend(difflib.unified_diff(old.decode('utf-8-sig').splitlines(keepends=True),
                                            data.decode('utf-8-sig').splitlines(keepends=True),
                                            fromfile=path + ' (published)', tofile=path + ' (proposed)'))
            filename.write_bytes(data)
        release.require(release.validate_package(wc / rel) == version,
                        'Proposed readme does not validate for the active version.')
    check_staged(svn, wc, expected_trees, changes)
    # Bind approval to remote revision, repository, exact candidate bytes and
    # every changed path's original hash. No temporary path enters the digest.
    plan = {'repository': release.REPO, 'revision': revision, 'version': version,
            'readme_sha256': digest,
            'paths': {p: trees[p.rsplit('/', 1)[0]].files['readme.txt'] for p in changes}}
    plan_digest = hashlib.sha256(json.dumps(plan, sort_keys=True, separators=(',', ':')).encode()).hexdigest()
    (run_dir / 'README-PLAN.json').write_text(json.dumps({**plan, 'plan_sha256': plan_digest}, indent=2) + '\n', encoding='utf-8')
    (run_dir / 'README-DIFF.txt').write_text(''.join(diff), encoding='utf-8')
    return wc, revision, version, expected_trees, changes, plan_digest


def check_staged(svn, wc, trees, changes):
    for rel, expected in trees.items():
        release.equal_trees(release.inventory(wc / rel), expected, f'Readme-only {rel}')
    status = release.check_status(svn, wc, '.')
    actual = set()
    for entry in status.findall('.//entry'):
        st = entry.find('wc-status')
        if st.get('item') in ('normal', 'none'):
            continue
        path = entry.get('path', '').replace('\\', '/').removeprefix('./')
        release.require(st.get('item') == 'modified' and st.get('props', 'none') in ('none', 'normal')
                        and st.get('copied', 'false') != 'true',
                        f'Unexpected SVN change at {path}.')
        actual.add(path)
    release.require(actual == set(changes),
                    f'SVN changes do not match approved readmes: {sorted(actual)}.')
    return status


def verify_published(svn, run_dir, version, trees, changes, baseline):
    # All modified readmes must have been changed in one commit.
    revisions = {svn.last_revision(release.REPO + '/' + p) for p in changes}
    release.require(len(revisions) == 1, 'Readmes do not share one published SVN revision.')
    revision = revisions.pop()
    release.require(int(revision) > int(baseline), 'No new readme commit found.')
    info = svn.xml('info', '-r', revision, release.REPO)
    relative = info.findtext('entry/relative-url')
    release.require(relative is not None and relative.startswith('^/'),
                    'Cannot identify the SVN repository-relative path.')
    prefix = relative[1:].rstrip('/')
    log = svn.xml('log', '--verbose', '-r', revision, release.REPO)
    paths = log.findall('logentry/paths/path')
    release.require({p.text for p in paths} == {prefix + '/' + p for p in changes}
                    and all(p.get('action') == 'M' and p.get('prop-mods', 'false') != 'true' for p in paths),
                    'Published revision changed paths other than the approved readmes.')
    for rel, tree in trees.items():
        out = run_dir / ('verified-trunk' if rel == 'trunk' else 'verified-tag')
        url = release.REPO + '/' + rel
        svn.run('export', '--ignore-externals', '-r', revision, url + '@' + revision, out)
        # SVN eol-style properties can normalize readme line endings on export.
        # Compare other files byte-for-byte, and the readme's text if normalized.
        actual = release.inventory(out)
        if actual.files.get('readme.txt') != tree.files.get('readme.txt'):
            snapshot = (run_dir / 'svn-working-copy' / rel / 'readme.txt').read_bytes()
            if (out / 'readme.txt').read_bytes().decode('utf-8').replace('\r\n', '\n') == snapshot.decode('utf-8').replace('\r\n', '\n'):
                actual.files['readme.txt'] = tree.files['readme.txt']
        release.equal_trees(actual, tree, f'Published {rel} at r{revision}')
        release.require(release.validate_package(out) == version, 'Published release version changed.')
    return revision


def run_readme(path, *, publish=False, svn_executable=None, username=None,
               work_dir=None, expected_plan=None):
    run_dir, attempted, acknowledged = None, False, False
    try:
        if publish:
            release.require(sys.stdin.isatty() and sys.stdout.isatty() and sys.stderr.isatty(),
                            '--readme-publish requires an interactive terminal.')
            release.require(expected_plan and re.fullmatch(r'[0-9a-fA-F]{64}', expected_plan),
                            'Run --readme-preview first and supply its --readme-plan SHA256.')
        path = Path(path).expanduser().resolve()
        release.require(path.is_file() and path.stat().st_size <= MAX_README_BYTES,
                        'Select an existing readme.txt (at most 10 KiB).')
        data = path.read_bytes()
        readme_parts(data)
        run_dir = release.new_run_directory((Path(work_dir) if work_dir else
                                              Path.home() / 'wordpress-svn-release').expanduser().resolve())
        (run_dir / 'readme-input.txt').write_bytes(data)
        svn = release.SVN(release.find_svn(svn_executable), run_dir / 'svn-config')
        print('SVN CLI:', svn.check_version())
        print('Loading the active release; no upload...')
        wc, revision, version, trees, changes, plan = prepare(svn, run_dir, data)
        print(f'Active version: {version} (r{revision})')
        print('Only modified files:', ', '.join(changes) or 'none')
        print('Review:', run_dir / 'README-DIFF.txt')
        print('Plan SHA-256:', plan)
        print('No version bump, new tag, code change, build or local plugin update.')
        if publish:
            release.require(expected_plan.lower() == plan, 'Preview no longer matches. Run a fresh --readme-preview.')
        if not changes:
            release.write_state(run_dir, 'NO CHANGES. No remote writes.')
            return 0
        if not publish:
            release.write_state(run_dir, 'README PREVIEW completed. No remote writes.')
            print('To publish, use --readme-publish with the same file and --readme-plan ' + plan)
            return 0
        release.write_state(run_dir, 'README STAGED ONLY. Awaiting approval.')
        print('If WordPress.org protects confirmed release tags, this operation cannot publish; do not bypass the protection.')
        expected = 'PUBLISH README ' + version
        if input(f'Type exactly {expected} to publish, or anything else to cancel: ').strip() != expected:
            release.write_state(run_dir, 'CANCELLED. No remote writes.')
            return 0
        username = (username or input('WordPress.org SVN username (NOT email): ')).strip()
        release.require(username and '@' not in username and not any(c.isspace() for c in username),
                        'Enter your WordPress.org username, not email.')
        status = check_staged(svn, wc, trees, changes)
        (run_dir / 'SVN-STAGED-STATUS.xml').write_bytes(ET.tostring(status, encoding='utf-8', xml_declaration=True))
        release.require(svn.last_revision(release.REPO) == revision,
                        'Repository changed before commit. No write made. Run a fresh preview.')
        release.write_state(run_dir, 'README COMMIT ATTEMPT STARTED. If interrupted, inspect SVN before trying again.')
        attempted = True
        svn.commit_readme_interactive(wc, version, username, changes)
        acknowledged = True
        release.write_state(run_dir, 'README COMMIT ACCEPTED. Verification pending.')
        published = verify_published(svn, run_dir, version, trees, changes, revision)
        release.write_state(run_dir, f'README COMMIT ACCEPTED and SVN CONTENT VERIFIED. Version {version}, revision {published}. Directory refresh may be pending.')
        print(f'README ONLY VERIFIED: {version} (r{published}).')
        print('Plugin page:', release.PLUGIN_PAGE)
        return 0
    except (release.ReleaseError, OSError, UnicodeError, RuntimeError, EOFError, KeyboardInterrupt) as e:
        if attempted:
            state = 'COMMIT ACCEPTED but verification did not finish' if acknowledged else 'COMMIT SITUATION UNCERTAIN'
            message = f'{state}. Do NOT retry automatically. Check SVN and whether release-tag protection is enabled.\n{e}'
            code = 3
        else:
            message, code = f'STOPPED before any remote write.\n{e}', 2
        print(message, file=sys.stderr)
        if run_dir:
            try:
                release.write_state(run_dir, message)
            except OSError:
                pass
            print('Review directory:', run_dir, file=sys.stderr)
        return code
