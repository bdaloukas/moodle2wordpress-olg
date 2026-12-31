"""Path, hashing and file helpers shared by planning and deployment."""
from __future__ import annotations

import hashlib
import json
import os
import re
import tempfile
from pathlib import Path, PurePosixPath


def is_link(path: Path) -> bool:
    """Reject directory junctions as well as symbolic links (Python 3.12+)."""
    return path.is_symlink() or path.is_junction()


def digest(path: Path) -> str | None:
    if is_link(path):
        raise ValueError(f"Link not allowed: {path}")
    if not path.exists():
        return None
    if not path.is_file():
        raise ValueError(f"Expected regular file: {path}")
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def svg_eol_equal(candidate: bytes, existing: bytes) -> bool:
    """Compare only CRLF/LF spelling in UTF-8 XML assets.

    No whitespace stripping, encoding/BOM normalization or markup rewriting.
    Call only after a successful SVG audit; deployment retains raw SHA-256.
    """
    if candidate == existing:
        return True
    try:
        # Restrict the optimization to UTF-8. Decode without stripping a BOM;
        # any BOM difference remains a byte-level difference.
        candidate.decode("utf-8")
        existing.decode("utf-8")
    except UnicodeDecodeError:
        return False
    if b"\x00" in candidate or b"\x00" in existing:
        return False
    return candidate.replace(b"\r\n", b"\n") == existing.replace(b"\r\n", b"\n")


def safe_path(root: Path, relative: str) -> Path:
    """Only portable paths inside root; reject symlinks, including parent links."""
    p = PurePosixPath(relative)
    if (not relative or p.is_absolute() or "\\" in relative or ":" in relative
            or any(part in {"", ".", ".."} for part in relative.split("/"))
            or any(re.search(r'[<>|?*"\x00-\x1f]', part) or part.endswith((".", " "))
                   or re.fullmatch(r"(?i)(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\..*)?", part)
                   for part in p.parts)):
        raise ValueError(f"Unsafe relative path: {relative!r}")
    root = root.resolve()
    current = root
    for part in p.parts:
        current = current / part
        if is_link(current):
            raise ValueError(f"Link not allowed: {current}")
    if not current.resolve().is_relative_to(root):
        raise ValueError(f"Path outside root: {relative}")
    return current


def require_disjoint(*roots: Path) -> None:
    resolved = [p.resolve() for p in roots]
    for i, p in enumerate(resolved):
        for other in resolved[i + 1:]:
            if p.is_relative_to(other) or other.is_relative_to(p):
                raise ValueError(f"Source, target and review folders must be separate: {p}, {other}")


def atomic_write(path: Path, data: bytes, *, temp_dir: Path | None = None) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    fd, filename = tempfile.mkstemp(prefix=".olg-", dir=temp_dir or path.parent)
    try:
        with os.fdopen(fd, "wb") as stream:
            stream.write(data)
            stream.flush()
            os.fsync(stream.fileno())
        if path.exists():
            os.chmod(filename, path.stat().st_mode & 0o777)
        else:
            os.chmod(filename, 0o644)
        os.replace(filename, path)
    finally:
        if os.path.exists(filename):
            os.unlink(filename)


def json_bytes(value) -> bytes:
    return (json.dumps(value, ensure_ascii=False, indent=2) + "\n").encode()


def write_json(path: Path, value) -> None:
    atomic_write(path, json_bytes(value))


def sha(data: bytes | None) -> str | None:
    return hashlib.sha256(data).hexdigest() if data is not None else None


class PortablePaths:
    """Portable case-sensitive spelling and file/directory identity at every level."""

    def __init__(self) -> None:
        self.entries: dict[str, tuple[str, bool]] = {}

    def add(self, relative: str, *, is_file: bool) -> None:
        parts = relative.split("/")
        for i in range(len(parts)):
            name = "/".join(parts[:i + 1])
            entry = (name, is_file and i == len(parts) - 1)
            key = name.casefold()
            previous = self.entries.setdefault(key, entry)
            if previous != entry:
                raise ValueError(f"Case-insensitive or file/directory collision: {previous[0]} / {name}")


def inspect_tree(root: Path) -> tuple[dict[str, str], PortablePaths]:
    """Inventory all regular files and directory spellings; never follow links."""
    if not root.is_dir():
        raise ValueError(f"Expected directory: {root}")
    entries = {}
    paths = PortablePaths()

    def fail(error):
        raise error

    for folder, dirs, names in os.walk(root, followlinks=False, onerror=fail):
        dirs.sort()
        names.sort()
        for name, file in [(n, False) for n in dirs] + [(n, True) for n in names]:
            path = Path(folder) / name
            rel = path.relative_to(root).as_posix()
            safe_path(root, rel)
            if file and not path.is_file():
                raise ValueError(f"Non-regular file: {path}")
            if not file and not path.is_dir():
                raise ValueError(f"Non-directory: {path}")
            paths.add(rel, is_file=file)
            if file:
                entries[rel] = digest(path)
    return entries, paths


def snapshot(root: Path) -> dict[str, str]:
    return inspect_tree(root)[0]


def read(root: Path, relative: str) -> bytes | None:
    path = safe_path(root, relative)
    if not path.exists():
        return None
    if not path.is_file():
        raise ValueError(f"Expected regular file: {path}")
    return path.read_bytes()



def candidate_tree(before: dict, proposed: dict) -> dict:
    """Apply a write/delete plan to an inventory without touching disk."""
    result = before.copy()
    for rel, content in proposed.items():
        if content is None:
            result.pop(rel, None)
        else:
            result[rel] = sha(content)
    return result


def stage_changes(root: Path, proposed: dict) -> None:
    """Materialize reviewed writes and deletions in the temporary tree only."""
    for rel, data in proposed.items():
        dest = safe_path(root, rel)
        if data is None:
            dest.unlink()
        else:
            atomic_write(dest, data)
