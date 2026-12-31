"""Serialized, recoverable file-only deployment.

The WordPress database is deliberately outside this transaction.
A pending marker beside the plugin survives termination and identifies the
verified backup needed for rollback, including across different output folders.
"""
from __future__ import annotations

from contextlib import contextmanager
import json
import os
from pathlib import Path
import re
import stat
from typing import Callable

from .bridge_common import (
    atomic_write, digest, is_link, json_bytes, read, require_disjoint,
    safe_path, sha, snapshot, write_json,
)

ENTRYPOINT = "octopus-learning-games.php"
SCHEMA = "olg-sync-backup-2"
LEGACY_SCHEMA = "olg-sync-backup-1"


def state_path_for(target: Path, output: Path) -> Path:
    # Sync has always used the resolved installation path for its state key.
    # Resolve callers' aliases too (notably Windows' 8.3 temporary paths).
    return safe_path(output, "state-" + sha(str(target.resolve()).encode())[:16] + ".json")


def _sidecar(target: Path, extension: str) -> Path:
    # On Windows, alternate case spellings must share the same lock.
    target = target.resolve()
    key = sha(os.path.normcase(str(target)).encode())[:24]
    return safe_path(target.parent, f".olg-sync-{key}.{extension}")


def pending_path(target: Path) -> Path:
    return _sidecar(target, "pending.json")


def work_path(target: Path) -> Path:
    # Temporaries must be on the target filesystem but outside the plugin.
    # An abrupt exit before os.replace must not leave an unknown file inside it.
    return _sidecar(target, "work")


def _work_directory(target: Path) -> Path:
    path = work_path(target)
    path.mkdir(exist_ok=True)
    if is_link(path) or not path.is_dir():
        raise ValueError(f"Invalid deployment work directory: {path}")
    return path


def _clean_work(target: Path) -> None:
    path = work_path(target)
    if not path.exists():
        return
    if not path.is_dir():
        raise ValueError(f"Invalid deployment work directory: {path}")
    for item in path.iterdir():
        if not item.name.startswith(".olg-") or is_link(item) or not item.is_file():
            raise ValueError(f"Unexpected deployment temporary: {item}")
    for item in path.iterdir():
        item.unlink()
    path.rmdir()


def pending_backup(target: Path) -> Path | None:
    target = target.resolve()
    path = pending_path(target)
    if digest(path) is None:
        return None
    try:
        data = json.loads(path.read_bytes())
        raw_target = data.get("target")
        if (data.get("schema") != SCHEMA or not isinstance(raw_target, str)
                or not Path(raw_target).is_absolute() or Path(raw_target).resolve() != target):
            raise ValueError("Unexpected pending marker")
        raw = data["backup"]
        if not isinstance(raw, str) or not Path(raw).is_absolute():
            raise ValueError("Invalid pending backup")
        return Path(raw).resolve()
    except (ValueError, KeyError, TypeError, AttributeError) as exc:
        raise RuntimeError(f"Unrecognized deployment marker; inspect {path} before continuing") from exc


@contextmanager
def target_lock(target: Path):
    """OS lock in the parent directory; never unlink the lock file during use."""
    path = _sidecar(target, "lock")
    flags = os.O_RDWR | os.O_CREAT | getattr(os, "O_NOFOLLOW", 0) | getattr(os, "O_BINARY", 0)
    fd = os.open(path, flags, 0o600)
    locked = False
    try:
        if is_link(path) or not stat.S_ISREG(os.fstat(fd).st_mode):
            raise ValueError(f"Invalid lock file: {path}")
        try:
            if os.name == "nt":
                import msvcrt
                os.lseek(fd, 0, os.SEEK_SET)
                msvcrt.locking(fd, msvcrt.LK_NBLCK, 1)
            else:
                import fcntl
                fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
            locked = True
        except OSError as exc:
            raise RuntimeError("Another OLG deployment or restore holds the target lock; retry later") from exc
        yield
    finally:
        try:
            if locked:
                if os.name == "nt":
                    import msvcrt
                    os.lseek(fd, 0, os.SEEK_SET)
                    msvcrt.locking(fd, msvcrt.LK_UNLCK, 1)
                else:
                    import fcntl
                    fcntl.flock(fd, fcntl.LOCK_UN)
        finally:
            os.close(fd)


def _assert_no_pending(target: Path) -> None:
    backup = pending_backup(target)
    if backup is not None:
        raise RuntimeError(f'Unfinished deployment. Run main.py --restore "{backup}" before a new apply')


def _mark_pending(target: Path, backup: Path) -> None:
    write_json(pending_path(target), {"schema": SCHEMA, "target": str(target.resolve()), "backup": str(backup.resolve())})


def _clear_pending(target: Path, backup: Path) -> None:
    if pending_backup(target) != backup.resolve():
        raise RuntimeError("Pending marker changed; do not remove it manually")
    pending_path(target).unlink()


def _hash(value, *, optional=False) -> bool:
    return (optional and value is None) or (
        isinstance(value, str) and re.fullmatch(r"[a-f0-9]{64}", value) is not None
    )


def _tree_after(before: dict, entries: list[dict]) -> dict:
    after = before.copy()
    for entry in entries:
        if entry["after"] is None:
            after.pop(entry["path"], None)
        else:
            after[entry["path"]] = entry["after"]
    return after


def _write_or_remove(dest: Path, content: bytes | None, *, temp_dir: Path | None = None) -> None:
    if content is None:
        dest.unlink(missing_ok=True)
    else:
        atomic_write(dest, content, temp_dir=temp_dir)


def _load(backup: Path) -> tuple[dict, Path, Path]:
    """Validate identities, manifest structure, address boundaries and backup bytes."""
    raw = read(backup, "manifest.json")
    if raw is None:
        raise ValueError("Missing backup manifest")
    manifest = json.loads(raw)
    if not isinstance(manifest, dict) or manifest.get("schema") not in {SCHEMA, LEGACY_SCHEMA}:
        raise ValueError("Not an OLG backup")
    if manifest["schema"] == SCHEMA and manifest.get("status") not in {"prepared", "committed", "restored"}:
        raise ValueError("Invalid backup status")
    if not isinstance(manifest.get("target"), str) or not isinstance(manifest.get("state"), str):
        raise ValueError("Invalid backup paths")
    if not Path(manifest["target"]).is_absolute() or not Path(manifest["state"]).is_absolute():
        raise ValueError("Backup paths must be absolute")
    target = Path(manifest["target"]).resolve()
    state = state_path_for(target, backup.parent.parent)
    if Path(manifest["state"]).resolve() != state or is_link(Path(manifest["state"])):
        raise ValueError("Unexpected state path")
    require_disjoint(target, backup)
    require_disjoint(target, state.parent)
    if not target.is_dir() or not (target / ENTRYPOINT).is_file():
        raise ValueError("Backup target is not an existing OLG installation")
    if "state_before" not in manifest or not _hash(manifest["state_before"], optional=True) or not _hash(manifest.get("state_after")):
        raise ValueError("Incomplete or corrupt backup state hashes")
    if digest(safe_path(backup, "state-before.json")) != manifest["state_before"]:
        raise ValueError("Backup state is corrupt")
    entries = manifest.get("files")
    if not isinstance(entries, list):
        raise ValueError("Invalid backup file list")
    seen = set()
    for entry in entries:
        if not isinstance(entry, dict) or set(entry) != {"path", "before", "after"}:
            raise ValueError("Invalid backup entry")
        rel = entry["path"]
        if not isinstance(rel, str) or rel.casefold() in seen:
            raise ValueError("Duplicate or invalid backup path")
        seen.add(rel.casefold())
        safe_path(target, rel)
        if not _hash(entry["before"], optional=True) or not _hash(entry["after"], optional=True) or (entry["before"] is None and entry["after"] is None):
            raise ValueError(f"Invalid hashes for {rel}")
        if digest(safe_path(backup / "files", rel)) != entry["before"]:
            raise ValueError(f"Backup corrupt: {rel}")
    if manifest["schema"] == SCHEMA:
        tree = manifest.get("tree_before")
        if not isinstance(tree, dict):
            raise ValueError("Missing complete pre-deployment inventory")
        from .bridge_common import PortablePaths
        paths = PortablePaths()
        for rel, value in tree.items():
            safe_path(target, rel)
            paths.add(rel, is_file=True)
            if not _hash(value):
                raise ValueError("Invalid inventory digest")
        for entry in entries:
            paths.add(entry["path"], is_file=True)
            if tree.get(entry["path"]) != entry["before"]:
                raise ValueError(f"Backup entry disagrees with inventory: {entry['path']}")
    return manifest, target, state


def _validate_recovery(manifest: dict, target: Path, state: Path, *, partial: bool) -> None:
    """Before any rollback, reject edits outside the journal's known versions."""
    current = snapshot(target)
    entries = manifest["files"]
    before = manifest.get("tree_before")
    if before is not None:
        after = _tree_after(before, entries)
        if not partial and current != after:
            raise ValueError("WordPress files changed since deployment; refusing restore")
        if partial:
            for rel in set(current) | set(before) | set(after):
                if current.get(rel) not in {before.get(rel), after.get(rel)}:
                    raise ValueError(f"WordPress changed outside recoverable versions: {rel}")
    for entry in entries:
        versions = {entry["after"], entry["before"]} if partial else {entry["after"]}
        if current.get(entry["path"]) not in versions:
            raise ValueError(f"Target changed: {entry['path']}")
    allowed = {manifest["state_after"], manifest["state_before"]} if partial else {manifest["state_after"]}
    if digest(state) not in allowed:
        raise ValueError("Sync state changed since deployment")


def _recover(backup: Path, manifest: dict, target: Path, state: Path, *, partial: bool) -> int:
    _validate_recovery(manifest, target, state, partial=partial)
    if pending_backup(target) is None:
        _mark_pending(target, backup)
    # Re-check the file being repaired immediately before each write. Unknown
    # versions are never overwritten, even if an external editor ignores the lock.
    for entry in reversed(manifest["files"]):
        rel = entry["path"]
        dest = safe_path(target, rel)
        now = digest(dest)
        if now == entry["before"]:
            continue
        if now != entry["after"]:
            raise ValueError(f"Target changed during restore: {rel}")
        content = read(backup / "files", rel)
        if sha(content) != entry["before"]:
            raise ValueError(f"Backup changed during restore: {rel}")
        _write_or_remove(dest, content, temp_dir=_work_directory(target))
    now = digest(state)
    if now != manifest["state_before"]:
        if now != manifest["state_after"]:
            raise ValueError("Sync state changed during restore")
        content = read(backup, "state-before.json")
        if sha(content) != manifest["state_before"]:
            raise ValueError("Backup state changed during restore")
        _write_or_remove(state, content)
    if manifest.get("tree_before") is not None and snapshot(target) != manifest["tree_before"]:
        raise ValueError("Final restored inventory differs; pending marker retained")
    if digest(state) != manifest["state_before"]:
        raise ValueError("Final restored state differs; pending marker retained")
    _clean_work(target)
    manifest["status"] = "restored"
    write_json(backup / "manifest.json", manifest)
    _clear_pending(target, backup)
    return len(manifest["files"])


def deploy(
    *, target: Path, state: Path, run: Path, state_before: bytes | None,
    new_state: dict, target_before: dict, proposed: dict[str, bytes | None],
    verify: Callable[[], None],
) -> Path:
    """Back up, journal and deploy a verified candidate, or preserve recovery data."""
    with target_lock(target):
        _assert_no_pending(target)
        if work_path(target).exists():
            raise RuntimeError(f"Unexpected leftover work directory: {work_path(target)}; inspect before continuing")
        verify()
        backup = run / "backup"
        backup.mkdir()
        state_after_bytes = json_bytes(new_state)
        entries = []
        # The entry point is written last and restored first.
        for rel, data in sorted(proposed.items(), key=lambda x: (x[0] == ENTRYPOINT, x[1] is None, x[0])):
            old = read(target, rel)
            if sha(old) != target_before.get(rel):
                raise RuntimeError(f"Target changed while preparing backup: {rel}")
            if old is not None:
                saved = safe_path(backup / "files", rel)
                atomic_write(saved, old)
                if digest(saved) != sha(old):
                    raise RuntimeError(f"Backup verification failed: {rel}")
            entries.append({"path": rel, "before": sha(old), "after": sha(data)})
        if state_before is not None:
            atomic_write(backup / "state-before.json", state_before)
        manifest = {
            "schema": SCHEMA, "status": "prepared", "target": str(target),
            "files": entries, "tree_before": target_before,
            "state": str(state), "state_before": sha(state_before),
            "state_after": sha(state_after_bytes),
        }
        write_json(backup / "manifest.json", manifest)
        _load(backup)  # Verify all saved files and state, including the full inventory.
        verify()
        # No writes to the plugin or sync state can occur before this marker.
        _mark_pending(target, backup)
        try:
            for entry in entries:
                rel = entry["path"]
                dest = safe_path(target, rel)
                if digest(dest) != entry["before"]:
                    raise RuntimeError(f"Target changed before write: {rel}")
                _write_or_remove(dest, proposed[rel], temp_dir=_work_directory(target))
            if snapshot(target) != _tree_after(target_before, entries):
                raise RuntimeError("Candidate inventory differs after write")
            if digest(state) != manifest["state_before"]:
                raise RuntimeError("Sync state changed before commit")
            atomic_write(state, state_after_bytes)
            if digest(state) != manifest["state_after"]:
                raise RuntimeError("Sync state differs after write")
            _clean_work(target)
            manifest["status"] = "committed"
            write_json(backup / "manifest.json", manifest)
            _clear_pending(target, backup)
        except BaseException as exc:
            try:
                # The marker makes this rollback restartable after process termination.
                if pending_backup(target) == backup:
                    _recover(backup, manifest, target, state, partial=True)
                else:
                    raise RuntimeError("Pending marker not found")
            except BaseException as rollback_error:
                raise RuntimeError(
                    f'Deployment interrupted; automatic rollback could not finish. '
                    f'Keep the backup and run main.py --restore "{backup}". '
                    f'Rollback detail: {rollback_error}'
                ) from exc
            raise RuntimeError(f"Deployment failed; original files and state restored: {exc}") from exc
        return backup


def restore(backup: Path) -> dict:
    backup = Path(backup).resolve()
    manifest, target, state = _load(backup)
    with target_lock(target):
        # Re-read after acquiring the lock: a concurrent operation may have changed it.
        manifest, actual_target, state = _load(backup)
        if actual_target != target:
            raise ValueError("Backup target changed")
        pending = pending_backup(target)
        if pending is not None and pending != backup:
            raise RuntimeError(f'Another deployment is pending; restore "{pending}" first')
        if manifest.get("status") == "restored":
            if pending == backup:
                # Crash after final restore manifest was written, before marker removal.
                if snapshot(target) != manifest["tree_before"] or digest(state) != manifest["state_before"]:
                    raise ValueError("Previously restored installation changed")
                _clean_work(target)
                _clear_pending(target, backup)
                return {"restored": len(manifest["files"]), "target": str(target)}
            raise ValueError("Backup already restored")
        partial = pending == backup
        # A prepared journal without its marker never began writes. Refuse to
        # roll back based solely on a possibly obsolete prepared backup.
        if manifest.get("status") == "prepared" and not partial:
            raise ValueError("Prepared backup has no matching pending marker")
        # Migrate older completed backup metadata only after checking its original
        # recorded after-hashes. This does not alter any saved original file bytes.
        if manifest["schema"] == LEGACY_SCHEMA:
            _validate_recovery(manifest, target, state, partial=False)
            tree = snapshot(target)
            for entry in manifest["files"]:
                if entry["before"] is None:
                    tree.pop(entry["path"])
                else:
                    tree[entry["path"]] = entry["before"]
            manifest.update(schema=SCHEMA, status="committed", tree_before=tree)
            write_json(backup / "manifest.json", manifest)
        try:
            restored = _recover(backup, manifest, target, state, partial=partial)
        except (OSError, ValueError, RuntimeError) as exc:
            if pending_backup(target) == backup:
                raise RuntimeError(f'Restore interrupted; keep backup and retry main.py --restore "{backup}": {exc}') from exc
            raise
        return {"restored": restored, "target": str(target)}
