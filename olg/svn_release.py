"""SVN publishing backend for main.py (adapted from publish_wordpress.py).

Never publish automatically: prepare and verify an isolated package and
working copy, then require an interactive, version-specific confirmation.
"""
from __future__ import annotations

import json
import hashlib
import os
import re
import shutil
import stat
import subprocess
import sys
import tempfile
import unicodedata
import xml.etree.ElementTree as ET
import zipfile
from dataclasses import dataclass
from pathlib import Path

from .release_audit import audit_package
from .source_sync import VERSION as TOOL_VERSION
SLUG = 'octopus-learning-games'
NAME = 'Octopus Learning Games'
REPO = 'https://plugins.svn.wordpress.org/octopus-learning-games'
PLUGIN_PAGE = 'https://wordpress.org/plugins/octopus-learning-games/'
MAIN = SLUG + '.php'
README = 'readme.txt'
MAX_FILES = 20000
MAX_BYTES = 512 * 1024 * 1024
MAX_ONE = 256 * 1024 * 1024
VERSION_RE = re.compile(r'(?:0|[1-9][0-9]*)(?:\.(?:0|[1-9][0-9]*)){1,3}\Z')
RESERVED = {'CON', 'PRN', 'AUX', 'NUL', 'CONIN$', 'CONOUT$'} | {
    f'{prefix}{i}' for prefix in ('COM', 'LPT') for i in '123456789¹²³'}
BLOCKED_NAMES = {'.svn', '.git', '.hg', '.bzr', '.env', '.DS_Store'.casefold(),
                 'thumbs.db', '__macosx', '__pycache__', 'node_modules'}


class ReleaseError(Exception):
    """An expected problem; no automatic recovery or write retry."""


def require(ok, message):
    if not ok:
        raise ReleaseError(message)


def sha256(path):
    h = hashlib.sha256()
    with path.open('rb') as f:
        for block in iter(lambda: f.read(1024 * 1024), b''):
            h.update(block)
    return h.hexdigest()


def version_key(value):
    require(bool(VERSION_RE.fullmatch(value)), f'Invalid numeric release version: {value!r} (example: 1.10.5)')
    parts = tuple(map(int, value.split('.')))
    return parts + (0,) * (4 - len(parts))


def portable_key(path):
    return unicodedata.normalize('NFC', path).casefold()


def valid_parts(parts):
    for p in parts:
        require(bool(p) and p not in ('.', '..') and not p.endswith((' ', '.')),
                f'Unsafe path component: {p!r}')
        require(not any(ord(c) < 32 or c in '<>:"\\|?*@' for c in p),
                f'Unsafe Windows/SVN filename: {p!r}')
        require(p.split('.')[0].upper() not in RESERVED, f'Reserved Windows filename: {p!r}')
        require(p.casefold() not in BLOCKED_NAMES, f'Unexpected metadata/development file: {p!r}')
        require(not p.casefold().startswith('.env.'), f'Potential secret file: {p!r}')
        require(not p.casefold().endswith(('.pem', '.key', '.p12', '.pfx')), f'Potential private key: {p!r}')


def check_collisions(files, dirs):
    require(not (set(files) & set(dirs)), 'File/directory name collision in plugin tree.')
    names = {}
    for p in sorted(set(files) | set(dirs)):
        k = portable_key(p)
        require(k not in names or names[k] == p,
                f'Case/Unicode filename collision: {names.get(k)!r} and {p!r}')
        names[k] = p


@dataclass
class Tree:
    files: dict[str, str]  # POSIX relative path -> SHA-256
    dirs: set[str]


def inventory(folder):
    """Do not follow symlinks/junctions; compare regular files by exact bytes."""
    require(folder.is_dir() and not folder.is_symlink(), f'Not an ordinary directory: {folder}')
    files, dirs = {}, set()
    for root, dnames, fnames in os.walk(folder, followlinks=False):
        root = Path(root)
        for name in sorted(dnames + fnames):
            p = root / name
            rel = p.relative_to(folder).as_posix()
            st = p.lstat()
            reparse = getattr(st, 'st_file_attributes', 0) & getattr(stat, 'FILE_ATTRIBUTE_REPARSE_POINT', 0)
            require(not (p.is_symlink() or reparse), f'Symlink/junction is not supported: {p}')
            # A modern SVN working copy has .svn at its root, not in trunk/tag.
            # Block unexpected metadata inside either tree instead of ignoring it.
            valid_parts(rel.split('/'))
            if stat.S_ISDIR(st.st_mode):
                dirs.add(rel)
            elif stat.S_ISREG(st.st_mode):
                files[rel] = sha256(p)
            else:
                raise ReleaseError(f'Unsupported special file: {p}')
    check_collisions(files, dirs)
    return Tree(files, dirs)


def equal_trees(actual, expected, label):
    diff = differences(actual, expected)
    if any(diff[k] for k in ('add', 'modify', 'delete', 'add_dirs', 'delete_dirs')):
        fields = [f'{k}: {len(diff[k])}' for k in ('add', 'modify', 'delete', 'add_dirs', 'delete_dirs')]
        raise ReleaseError(f'{label} does not match package ({", ".join(fields)}). Stop and inspect.')


def extract_package(zip_path, folder):
    require(zip_path.is_file(), f'ZIP not found: {zip_path}')
    require(zip_path.suffix.lower() == '.zip', 'Select a .zip plugin package.')
    require(zip_path.stat().st_size <= MAX_BYTES, 'ZIP exceeds the 512 MiB input safety limit.')
    folder.mkdir()
    with zipfile.ZipFile(zip_path) as z:
        items = z.infolist()
        require(0 < len(items) <= MAX_FILES, 'ZIP is empty or has too many entries.')
        require(sum(i.file_size for i in items) <= MAX_BYTES, 'Expanded ZIP exceeds 512 MiB.')
        records, raw_seen = [], set()
        for i in items:
            raw = i.orig_filename
            require(raw == i.filename and '\x00' not in raw, 'ZIP filename contains an invalid NUL.')
            require(not raw.startswith('/') and '\\' not in raw, f'Unsafe ZIP path: {raw!r}')
            parts = raw.removesuffix('/').split('/')
            valid_parts(parts)
            require(raw not in raw_seen, f'Duplicate ZIP entry: {raw!r}')
            raw_seen.add(raw)
            mode = (i.external_attr >> 16) & 0xFFFF if i.create_system == 3 else 0
            kind = stat.S_IFMT(mode)
            require(kind in (0, stat.S_IFDIR, stat.S_IFREG), f'ZIP contains a symbolic link or special file: {raw!r}')
            require(not (kind == stat.S_IFDIR and not i.is_dir()) and not (kind == stat.S_IFREG and i.is_dir()),
                    f'Inconsistent ZIP entry type: {raw!r}')
            require(not i.flag_bits & 1, 'Encrypted ZIP entries are not supported.')
            require(i.file_size <= MAX_ONE, f'ZIP file exceeds 256 MiB: {raw!r}')
            require(not i.is_dir() or i.file_size == 0, f'Invalid nonempty directory entry: {raw!r}')
            records.append((i, parts))
        wrapped = all(parts[0] == SLUG for _, parts in records)
        if wrapped:
            records = [(i, parts[1:]) for i, parts in records]
        files, dirs, mappings = {}, set(), []
        for i, parts in records:
            if not parts:
                require(i.is_dir(), 'Invalid plugin root entry.')
                continue
            rel = '/'.join(parts)
            for k in range(1, len(parts)):
                dirs.add('/'.join(parts[:k]))
            if i.is_dir():
                dirs.add(rel)
            else:
                require(rel not in files, f'Duplicate path after unwrapping: {rel}')
                files[rel] = ''
                mappings.append((i, rel))
        require(MAIN in files and README in files,
                f'ZIP must contain {MAIN} and {README} at its root or in a single {SLUG}/ folder.')
        check_collisions(files, dirs)
        for d in sorted(dirs, key=lambda x: (x.count('/'), x)):
            (folder / d).mkdir(exist_ok=True)
        for i, rel in mappings:
            dst = folder / rel
            # zipfile verifies CRC when the entry is read to EOF.
            with z.open(i) as src, dst.open('xb') as out:
                shutil.copyfileobj(src, out, length=1024 * 1024)
            require(dst.stat().st_size == i.file_size, f'ZIP size mismatch: {rel}')
            files[rel] = sha256(dst)
    return Tree(files, dirs)


def get_header(text, name):
    # WordPress plugin PHP headers (#, *, // comments) and readme headers.
    pattern = rf'^\s*(?:(?:\*|//|#)\s*)?{re.escape(name)}\s*:\s*([^\r\n]+?)\s*$'
    values = re.findall(pattern, text, flags=re.MULTILINE | re.IGNORECASE)
    require(len(values) == 1, f'Expected exactly one {name!r} header; found {len(values)}.')
    return values[0].strip()


def readme_version(folder):
    readme = (folder / README).read_text(encoding='utf-8-sig')
    # The WordPress readme metadata appears before the first section heading.
    header = re.split(r'^==\s*[^=\n]+\s*==\s*$', readme, maxsplit=1, flags=re.MULTILINE)[0]
    return get_header(header, 'Stable tag'), readme


def validate_package(folder):
    php = (folder / MAIN).read_text(encoding='utf-8-sig')
    header = php[:8192]
    version = get_header(header, 'Version')
    version_key(version)
    require(get_header(header, 'Plugin Name') == NAME, f'Not the expected {NAME} plugin.')
    require(get_header(header, 'Text Domain') == SLUG, f'Plugin Text Domain must be {SLUG}.')
    stable, readme = readme_version(folder)
    require(stable == version, f'Version mismatch: PHP {version!r}, readme Stable tag {stable!r}.')
    constants = re.findall(r"\bdefine\s*\(\s*['\"]MMOGAME_VERSION['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*\)", php)
    require(constants == [version], f'MMOGAME_VERSION must be defined exactly once as {version!r}. Found: {constants}')
    section = re.search(r'^==\s*Changelog\s*==\s*$([\s\S]*?)(?=^==\s*[^=\n]+\s*==\s*$|\Z)',
                        readme, flags=re.MULTILINE | re.IGNORECASE)
    require(section and re.search(rf'^=\s*{re.escape(version)}\s*=\s*$', section.group(1), re.MULTILINE),
            f'readme.txt is missing a Changelog entry for {version} (expected: = {version} =).')
    return version


def differences(old, new):
    a, b = set(old.files), set(new.files)
    return {'add': sorted(b - a),
            'modify': sorted(p for p in a & b if old.files[p] != new.files[p]),
            'delete': sorted(a - b),
            'unchanged': sorted(p for p in a & b if old.files[p] == new.files[p]),
            'add_dirs': sorted(new.dirs - old.dirs),
            'delete_dirs': sorted(old.dirs - new.dirs)}


def check_transition(old, new):
    # On a case-insensitive Windows filesystem, spelling-only renames and
    # changing a path from a file to a directory need deliberate SVN operations.
    old_paths = {portable_key(p): p for p in set(old.files) | old.dirs}
    new_paths = {portable_key(p): p for p in set(new.files) | new.dirs}
    for k in old_paths.keys() & new_paths.keys():
        a, b = old_paths[k], new_paths[k]
        require(a == b, f'Case/Unicode-only rename needs manual SVN handling: {a} -> {b}')
        require((a in old.files) == (b in new.files), f'File/directory type change needs manual SVN handling: {a}')


def find_svn(explicit):
    if explicit:
        p = Path(explicit).expanduser()
        exe = str(p.resolve()) if p.is_file() else shutil.which(explicit)
        require(exe, f'SVN executable not found: {explicit}')
        return exe
    exe = shutil.which('svn.exe' if os.name == 'nt' else 'svn') or shutil.which('svn')
    if exe:
        return exe
    for variable in ('ProgramFiles', 'ProgramW6432', 'ProgramFiles(x86)'):
        if os.environ.get(variable):
            p = Path(os.environ[variable]) / 'TortoiseSVN' / 'bin' / 'svn.exe'
            if p.is_file():
                return str(p)
    raise ReleaseError('svn.exe not found. Install TortoiseSVN with the optional command-line client tools, or use --svn "C:\\Program Files\\TortoiseSVN\\bin\\svn.exe".')


class SVN:
    def __init__(self, exe, config):
        self.exe, self.config = exe, config
        config.mkdir()

    def command(self, args, *, interactive=False):
        # Keep global options before a standalone "--" used by SVN to
        # mark the end of the options (not among the deletion targets).
        arguments = list(map(str, args))
        options = ['--force-interactive' if interactive else '--non-interactive',
                   '--no-auth-cache', '--config-dir', str(self.config)]
        delimiter = arguments.index('--') if '--' in arguments else len(arguments)
        return [self.exe, *arguments[:delimiter], *options, *arguments[delimiter:]]

    def run(self, *args, cwd=None, timeout=600):
        cmd = self.command(args)
        try:
            result = subprocess.run(cmd, cwd=cwd, input=b'', stdout=subprocess.PIPE,
                                    stderr=subprocess.PIPE, timeout=timeout, check=False)
        except subprocess.TimeoutExpired as e:
            raise ReleaseError(f'SVN {args[0]} timed out; no write will be retried automatically.') from e
        except OSError as e:
            raise ReleaseError(f'Cannot run SVN {args[0]}: {e}') from e
        if result.returncode:
            error = (result.stderr or result.stdout).decode('utf-8', 'replace').strip()
            raise ReleaseError(f'SVN {args[0]} failed (exit {result.returncode}):\n{error}')
        return result.stdout

    def commit_interactive(self, wc, version, username, *, timeout=1200):
        """One commit in the real terminal; SVN itself reads the secret."""
        self._commit_interactive(wc, username, f'Release {NAME} {version}',
                                 ('trunk', 'tags/' + version), timeout=timeout)

    def commit_readme_interactive(self, wc, version, username, paths, *, timeout=1200):
        """One atomic commit of existing, explicitly named readme files only."""
        version_key(version)
        allowed = {'trunk/readme.txt', f'tags/{version}/readme.txt'}
        require(bool(paths) and len(paths) == len(set(paths)) and set(paths) <= allowed,
                'Readme-only commit contains an unexpected path.')
        self._commit_interactive(wc, username, f'Update {NAME} {version} readme only',
                                 paths, timeout=timeout)

    def _commit_interactive(self, wc, username, message, paths, *, timeout):
        require(sys.stdin.isatty() and sys.stdout.isatty() and sys.stderr.isatty(),
                'The SVN authentication prompt needs an interactive terminal.')
        cmd = self.command(
            ('commit', '--username', username, '--message', message, '--', *paths),
            interactive=True)
        print('Enter your SVN-specific password at the SVN client prompt. '
              'Reject any unexpected certificate warning. No password is passed through Python.',
              flush=True)
        try:
            # Inherit all three terminal handles; no Python password input,
            # pipe, capture, argv credential, or automatic credential retry.
            result = subprocess.run(cmd, cwd=wc, timeout=timeout, check=False)
        except subprocess.TimeoutExpired as e:
            raise ReleaseError('Interactive SVN commit timed out; do not retry automatically.') from e
        except OSError as e:
            raise ReleaseError(f'Cannot launch interactive SVN commit: {e}') from e
        if result.returncode:
            raise ReleaseError(f'Interactive SVN commit failed (exit {result.returncode}); '
                               'see the SVN messages already printed in this terminal.')

    def xml(self, *args, cwd=None):
        try:
            return ET.fromstring(self.run(*args, '--xml', cwd=cwd))
        except ET.ParseError as e:
            raise ReleaseError(f'Unexpected XML response from SVN {args[0]}: {e}') from e

    def check_version(self):
        value = self.run('--version', '--quiet').decode('ascii', 'replace').strip()
        m = re.match(r'^(\d+)\.(\d+)', value)
        require(m and tuple(map(int, m.groups())) >= (1, 10), f'SVN CLI 1.10 or later is required; found {value!r}.')
        # Publication requires the native interactive prompt and disabled
        # credential caching. Never pass a password as a command argument.
        helptext = self.run('help', 'commit', '--verbose').decode('utf-8', 'replace')
        require('--force-interactive' in helptext and '--no-auth-cache' in helptext,
                'This SVN client does not advertise --force-interactive and --no-auth-cache.')
        return value

    def last_revision(self, url):
        doc = self.xml('log', '--limit', '1', url)
        entry = doc.find('logentry')
        require(entry is not None and entry.get('revision', '').isdigit(), f'No SVN revision found for {url}.')
        return entry.get('revision')


def check_status(svn, wc, *targets, clean=False):
    xml = svn.xml('status', '--no-ignore', *targets, cwd=wc)
    acceptable = {'normal', 'none'} if clean else {'normal', 'none', 'added', 'modified', 'deleted'}
    for entry in xml.findall('.//entry'):
        st = entry.find('wc-status')
        require(st is not None, f'Missing SVN status for {entry.get("path")}.')
        # New binary files may acquire SVN's built-in mime-type property on add.
        props_ok = st.get('props', 'none') in ('normal', 'none') or (
            not clean and st.get('item') == 'added' and st.get('props') == 'modified')
        require(st.get('item') in acceptable and props_ok
                and st.get('switched', 'false') != 'true' and st.get('tree-conflicted', 'false') != 'true',
                f'Unexpected SVN status at {entry.get("path")}: {st.attrib}')
    return xml


def checkout(svn, run_dir):
    # Use the same repository revision for all parts of the sparse checkout.
    revision = svn.last_revision(REPO)
    wc = run_dir / 'svn-working-copy'
    svn.run('checkout', '--depth', 'immediates', '--ignore-externals', '-r', revision, REPO, wc)
    require((wc / 'trunk').is_dir() and (wc / 'tags').is_dir(), 'Expected trunk/ and tags/ are missing from SVN.')
    svn.run('update', '--set-depth', 'infinity', '--ignore-externals', '-r', revision, 'trunk', cwd=wc)
    svn.run('update', '--set-depth', 'immediates', '--ignore-externals', '-r', revision, 'tags', cwd=wc)
    check_status(svn, wc, 'trunk', 'tags', clean=True)
    return wc, revision


def check_release_version(wc, version):
    old_stable, _ = readme_version(wc / 'trunk')
    require(version_key(version) > version_key(old_stable),
            f'New version {version} must be higher than current trunk Stable tag {old_stable}.')
    for p in (wc / 'tags').iterdir():
        require(portable_key(p.name) != portable_key(version), f'Tag {version} already exists. Never overwrite a release tag.')
        if VERSION_RE.fullmatch(p.name):
            require(version_key(version) > version_key(p.name),
                    f'New version {version} is not higher than existing tag {p.name}. Stop for manual review.')
    old_header = get_header((wc / 'trunk' / MAIN).read_text(encoding='utf-8-sig')[:8192], 'Version')
    require(version_key(version) >= version_key(old_header), f'Trunk PHP is already at a higher version: {old_header}.')
    return old_stable, old_header


def deletion_roots(old, new):
    gone_dirs = old.dirs - new.dirs
    roots = []
    for p in sorted(gone_dirs, key=lambda x: (x.count('/'), x)):
        if not any(p == r or p.startswith(r + '/') for r in roots):
            roots.append(p)
    files = [p for p in sorted(set(old.files) - set(new.files))
             if not any(p.startswith(r + '/') for r in roots)]
    return roots + files


def stage_release(svn, wc, package_dir, old, new, version):
    trunk, tag = wc / 'trunk', wc / 'tags' / version
    check_transition(old, new)
    require(not tag.exists(), f'Tag already exists locally: {tag}')
    equal_trees(inventory(package_dir), new, 'Extracted package before staging')
    # Delete whole removed directories first, not duplicate descendant paths.
    doomed = deletion_roots(old, new)
    for i in range(0, len(doomed), 20):
        svn.run('delete', '--', *('trunk/' + p for p in doomed[i:i+20]), cwd=wc)
    for d in sorted(new.dirs, key=lambda x: (x.count('/'), x)):
        (trunk / d).mkdir(exist_ok=True)
    for p, digest in sorted(new.files.items()):
        if old.files.get(p) != digest:
            shutil.copyfile(package_dir / p, trunk / p)
    svn.run('add', '--force', '--no-ignore', '--no-auto-props', 'trunk', cwd=wc)
    equal_trees(inventory(trunk), new, 'Staged trunk')
    check_status(svn, wc, 'trunk')
    # Working-copy to working-copy copy, with history. No network write yet.
    svn.run('copy', 'trunk', 'tags/' + version, cwd=wc)
    equal_trees(inventory(tag), new, 'Staged tag')
    status = check_status(svn, wc, 'trunk', 'tags/' + version)
    added_tag = any(e.get('path', '').replace('\\', '/').removeprefix('./').rstrip('/') == 'tags/' + version
                    and e.find('wc-status') is not None and e.find('wc-status').get('item') == 'added'
                    for e in status.findall('.//entry'))
    require(added_tag, 'New tag was not scheduled for addition by SVN. No commit will be made.')
    (wc.parent / 'SVN-STAGED-STATUS.xml').write_bytes(ET.tostring(status, encoding='utf-8', xml_declaration=True))


def report_plan(run_dir, version, zip_path, digest, new, old=None, current=None, trunk_version=None, revision=None):
    lines = [f'{NAME} | SVN release plan', f'Tool version: {TOOL_VERSION}', f'Repository: {REPO}',
             f'ZIP: {zip_path}', f'ZIP SHA-256: {digest}', f'Release version: {version}',
             f'Plugin files: {len(new.files)}', f'Plugin directories: {len(new.dirs)}',
             'Version / Stable tag / MMOGAME_VERSION / Changelog: PASS',
             'WordPress.org assets and previous tags: NOT touched', '']
    if old is not None:
        diff = differences(old, new)
        lines.extend([f'Current SVN Stable tag: {current}', f'Current trunk PHP version: {trunk_version}',
                      f'Baseline repository revision: {revision}', ''])
        for label, key in [('ADD', 'add'), ('MODIFY', 'modify'), ('DELETE', 'delete'),
                           ('UNCHANGED', 'unchanged'), ('ADD DIRECTORIES', 'add_dirs'), ('DELETE DIRECTORIES', 'delete_dirs')]:
            lines.append(f'{label}: {len(diff[key])}')
        for label, key in [('ADD', 'add'), ('MODIFY', 'modify'), ('DELETE', 'delete'),
                           ('ADD DIRECTORIES', 'add_dirs'), ('DELETE DIRECTORIES', 'delete_dirs')]:
            lines += ['', f'[{label}]'] + diff[key]
    else:
        diff = None
        lines.append('Offline package validation only. SVN was not contacted.')
    lines += ['', 'Note: the separate PACKAGE-AUDIT.json checks layout and reviewed license notices; neither check replaces PHP, JavaScript, native WordPress tests or Plugin Check.',
              'Release confirmation on WordPress.org, if enabled, remains manual.']
    (run_dir / 'RELEASE-PLAN.txt').write_text('\n'.join(lines) + '\n', encoding='utf-8')
    (run_dir / 'PACKAGE-SHA256.txt').write_text(''.join(f'{h}  {p}\n' for p, h in sorted(new.files.items())), encoding='utf-8')
    print(f'\nPackage check: PASS | {version} | {len(new.files)} files')
    print(f'ZIP SHA-256: {digest}')
    if diff is not None:
        print(f'SVN baseline: stable {current}, trunk {trunk_version}, r{revision}')
        print('Files: ' + ' | '.join(f'{key}: {len(diff[key])}' for key in ('add', 'modify', 'delete', 'unchanged')))
        print('Directories: ' + ' | '.join(f'{key}: {len(diff[key])}' for key in ('add_dirs', 'delete_dirs')))
    print('Full review:', run_dir / 'RELEASE-PLAN.txt')
    print('File hashes: ', run_dir / 'PACKAGE-SHA256.txt')
    return diff


def verify_published(svn, run_dir, version, tree):
    # The commit is atomic; verify the revision of the new tag and both trees.
    tag_url = REPO + '/tags/' + version
    revision = svn.last_revision(tag_url)
    for label, url in [('tag', tag_url), ('trunk', REPO + '/trunk')]:
        out = run_dir / ('verified-' + label)
        svn.run('export', '--ignore-externals', '-r', revision, url + '@' + revision, out)
        equal_trees(inventory(out), tree, f'Published {label} at r{revision}')
        require(validate_package(out) == version, f'Published {label} version mismatch.')
    return revision


def write_state(run_dir, text):
    (run_dir / 'PUBLICATION-STATUS.txt').write_text(text.rstrip() + '\n', encoding='utf-8')


def new_run_directory(parent):
    parent.mkdir(parents=True, exist_ok=True)
    return Path(tempfile.mkdtemp(prefix='release-', dir=parent))


def run_release(zip_path, *, publish=False, svn_executable=None, username=None, work_dir=None):
    """Preview or explicitly publish the exact, offline-audited ZIP from main.py."""
    run_dir, commit_attempted, commit_acknowledged = None, False, False
    try:
        zip_path = Path(zip_path).expanduser().resolve()
        require(zip_path.is_file(), f'ZIP not found: {zip_path}')
        if publish:
            require(sys.stdin.isatty() and sys.stdout.isatty() and sys.stderr.isatty(),
                    '--publish requires an interactive terminal for confirmation and the native SVN prompt.')
        run_dir = new_run_directory((Path(work_dir) if work_dir else Path.home() / 'wordpress-svn-release').expanduser().resolve())
        print(f'{NAME} | publish tool {TOOL_VERSION}')
        print(f'Run directory: {run_dir}')
        # Snapshot privately; never mutate or re-open the user's original as a release source.
        snapshot = run_dir / 'input' / zip_path.name
        snapshot.parent.mkdir()
        require(zip_path.stat().st_size <= MAX_BYTES, 'ZIP exceeds 512 MiB.')
        shutil.copyfile(zip_path, snapshot)
        digest = sha256(snapshot)
        # Audit the immutable private copy, not a second read of the user's ZIP.
        audit = audit_package(snapshot)
        (run_dir / 'PACKAGE-AUDIT.json').write_text(json.dumps(audit, ensure_ascii=False, indent=2)+'\n', encoding='utf-8')
        require(not audit['blockers'], 'Package audit blocked: ' + '; '.join(audit['blockers']))
        require(audit['sha256'] == digest, 'Snapshot hash changed during audit.')
        for warning in audit['warnings']:
            print('Package audit warning:', warning)
        package = run_dir / 'package' 
        tree = extract_package(snapshot, package)
        version = validate_package(package)
        svn = SVN(find_svn(svn_executable), run_dir / 'svn-config')
        print('SVN CLI:', svn.check_version())
        print('Loading a fresh sparse checkout; no upload...')
        wc, revision = checkout(svn, run_dir)
        old = inventory(wc / 'trunk')
        current, trunk_version = check_release_version(wc, version)
        check_transition(old, tree)
        report_plan(run_dir, version, zip_path, digest, tree, old, current, trunk_version, revision)
        if not publish:
            write_state(run_dir, 'PREVIEW completed. No remote writes; no commit/tag created.')
            print('\nPREVIEW ONLY — no repository changes. Use main.py --publish with the reviewed ZIP after testing and inspecting the plan.')
            return 0
        print('\nPreparing and verifying the local SVN trunk/tag (still no upload)...')
        stage_release(svn, wc, package, old, tree, version)
        require(svn.last_revision(REPO) == revision, 'Repository changed since checkout. Run a fresh preview; nothing published.')
        write_state(run_dir, 'STAGED ONLY. Awaiting explicit user approval; no commit yet.')
        print(f'\nTarget: {REPO}\nNew tag: tags/{version}\nBoth trunk and tag match the ZIP.')
        print('Review RELEASE-PLAN.txt and ensure WordPress Plugin Check, runtime tests and asset licenses are satisfactory.')
        expected = 'PUBLISH ' + version
        if input(f'Type exactly {expected} to publish, or anything else to cancel: ').strip() != expected:
            write_state(run_dir, 'CANCELLED. No remote writes.')
            print('Cancelled. No remote changes.')
            return 0
        username = (username or input('WordPress.org SVN username (NOT email): ')).strip()
        require(username and '@' not in username and not any(c.isspace() for c in username), 'Enter your exact WordPress.org username, not email.')
        # Recheck the approved content and the baseline immediately before writing.
        equal_trees(inventory(wc / 'trunk'), tree, 'Trunk before commit')
        equal_trees(inventory(wc / 'tags' / version), tree, 'Tag before commit')
        check_status(svn, wc, 'trunk', 'tags/' + version)
        require(svn.last_revision(REPO) == revision, 'Repository changed before commit. No write made. Run a fresh preview.')
        write_state(run_dir, f'COMMIT ATTEMPT STARTED for {version}. If interrupted, inspect the remote repository before retrying.')
        commit_attempted = True
        svn.commit_interactive(wc, version, username)
        commit_acknowledged = True
        (run_dir / 'SVN-COMMIT.txt').write_text(
            'Interactive SVN commit exited 0. Output was displayed directly in the terminal; '
            'remote content verification follows.\n', encoding='utf-8')
        write_state(run_dir, f'COMMIT ACCEPTED for {version}. Remote verification pending.')
        print('Commit accepted. Verifying the published SVN trunk and tag...')
        published_revision = verify_published(svn, run_dir, version, tree)
        write_state(run_dir, f'COMMIT ACCEPTED and SVN CONTENT VERIFIED. Version {version}, revision {published_revision}. WordPress.org directory rollout/confirmation may still be pending.')
        print(f'\nSVN RELEASE VERIFIED: {version} (revision {published_revision})')
        print('Tag:', REPO + '/tags/' + version + '/')
        print('Plugin page:', PLUGIN_PAGE)
        print('If release confirmation is enabled, approve it on WordPress.org. The directory/update service may take time to refresh.')
        return 0
    except (ReleaseError, OSError, UnicodeError, zipfile.BadZipFile, RuntimeError, EOFError, KeyboardInterrupt) as e:
        message = str(e) or type(e).__name__
        if commit_attempted:
            state = ('COMMIT ACCEPTED, but verification could not finish' if commit_acknowledged else
                     'COMMIT SITUATION UNCERTAIN (may or may not have been accepted)')
            msg = f'{state}. Do NOT rerun publish automatically. Check {REPO}/tags/ and the plugin page first.\n{message}'
            code = 3
        else:
            msg, code = f'STOPPED before any remote write.\n{message}', 2
        print('\n' + msg, file=sys.stderr)
        if run_dir is not None:
            try:
                write_state(run_dir, msg)
            except OSError:
                pass
            print(f'Review directory: {run_dir}', file=sys.stderr)
        return code

