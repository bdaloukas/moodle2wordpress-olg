"""Read-only, offline audit of a distributable layout-4 WordPress plugin ZIP.

This is not WordPress.org Plugin Check or a replacement for an installation test.
"""
from pathlib import Path, PurePosixPath
import hashlib
import json
import re
import stat
import zipfile

from .ownership import LAYOUT, MARKER, LEGACY_REGISTRY
from .list_compat import HELPER_PATH
from .release_policy import ARTWORK_RENAMES, SNAKES_CLIENT, OLD_URL, NEW_URL, RELICENSED, LICENSE_NEW, SHORT_NEW

PREFIX = "octopus-learning-games/"
REQUIRED = {
    "octopus-learning-games.php", "readme.txt", MARKER, HELPER_PATH,
    "generated/js/mmogameui.js", "db/install.php", "licenses/assets.txt",
    *ARTWORK_RENAMES.values(), *RELICENSED,
    *("type/" + t + "/db/install.php" for t in (
        "anagram", "crossword", "hangman", "pwn", "quiz", "snakes", "syllable", "wordsearch")),
}
SECURITY_REQUIRED = {
    "type/quiz/db/install-rate.php", "type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-security.php",
}
LOCAL_DIRS = {"tests", ".git", ".svn", ".hg", "__pycache__", ".pytest_cache",
              ".idea", ".vscode", ".mypy_cache"}
LOCAL_FILES = {"wp-config.php", "config.json", LEGACY_REGISTRY, "auth.json",
               ".ds_store", "thumbs.db"}
LOCAL_SUFFIXES = {".sql", ".bak", ".log", ".zip", ".pyc", ".pyo"}
WINDOWS_RESERVED = {"con", "prn", "aux", "nul", *(f"com{i}" for i in range(1, 10)),
                    *(f"lpt{i}" for i in range(1, 10))}
MAX_BYTES = 256 * 1024 * 1024
MAX_FILES = 10000


def _unsafe_part(part):
    return (not part or part in {".", ".."} or part.endswith((".", " "))
            or any(ord(c) < 32 or c in '<>:"\\|?*' for c in part)
            or part.split(".")[0].casefold() in WINDOWS_RESERVED)


def _path_problem(rel):
    parts = rel.split("/")
    if any(_unsafe_part(part) for part in parts):
        return "Unsafe or non-portable ZIP path"
    low = [p.casefold() for p in parts]
    if (low[0] == "tests" or any(p in LOCAL_DIRS - {"tests"} or p.startswith(".env") for p in low)
            or low[-1] in LOCAL_FILES or PurePosixPath(low[-1]).suffix in LOCAL_SUFFIXES):
        return "Development/private file in distribution"
    return None


def _field(body, key):
    # Plugin PHP comment and WordPress readme header share these labels.
    m = re.search(r"^\s*\*?\s*" + re.escape(key) + r":\s*([^\r\n]+)", body, re.M | re.I)
    return m.group(1).strip() if m else None


def _constant(body, name):
    m = re.search(r"\bdefine\s*\(\s*['\"]" + re.escape(name) + r"['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*\)", body)
    return m.group(1) if m else None


def audit_package(path: Path) -> dict:
    """Validate published ZIP bytes without extracting or executing any member."""
    path = Path(path)
    blockers = []
    warnings = []
    result = {"package": str(path.resolve()), "blockers": blockers, "warnings": warnings}
    try:
        # Hash and inspect the same opened file. No extraction to disk.
        with path.open("rb") as stream:
            result["sha256"] = hashlib.file_digest(stream, "sha256").hexdigest()
            stream.seek(0)
            with zipfile.ZipFile(stream) as archive:
                files = {}
                seen = {}
                info = archive.infolist()
                result["file_count"] = sum(not entry.is_dir() for entry in info)
                result["uncompressed_bytes"] = sum(entry.file_size for entry in info)
                if len(info) > MAX_FILES or result["uncompressed_bytes"] > MAX_BYTES:
                    blockers.append("Package exceeds audit limits")
                    return result
                for entry in info:
                    name = entry.filename
                    if entry.orig_filename != name or not name.startswith(PREFIX):
                        blockers.append(f"Unexpected ZIP root or malformed path: {entry.orig_filename!r}")
                        continue
                    rel = name[len(PREFIX):]
                    if not rel and entry.is_dir():
                        continue
                    rel = rel[:-1] if entry.is_dir() else rel
                    problem = _path_problem(rel)
                    if problem:
                        blockers.append(f"{problem}: {rel}")
                        continue
                    file_type = stat.S_IFMT(entry.external_attr >> 16)
                    if file_type not in (0, stat.S_IFDIR if entry.is_dir() else stat.S_IFREG):
                        blockers.append(f"Non-regular ZIP member: {rel}")
                        continue
                    if entry.flag_bits & 1:
                        blockers.append(f"Encrypted ZIP member: {rel}")
                        continue
                    # Also catch mixed-case directory spellings and file/directory
                    # collisions on Windows, even for implicit parent directories.
                    parts = rel.split("/")
                    for index in range(1, len(parts) + 1):
                        current = "/".join(parts[:index])
                        is_dir = index < len(parts) or entry.is_dir()
                        key = current.casefold()
                        if key in seen and seen[key] != (current, is_dir):
                            blockers.append(f"Case or file/directory collision: {rel}")
                            break
                        seen[key] = (current, is_dir)
                    if not entry.is_dir():
                        if rel in files:
                            blockers.append(f"Duplicate ZIP member: {rel}")
                        files[rel] = entry
                result["ownership_counts"] = {
                    "generated": sum(p.startswith("generated/") for p in files),
                    "shared": sum(p.startswith("shared/") for p in files),
                    "wordpress": sum(not p.startswith(("generated/", "shared/")) for p in files),
                }
                for rel in sorted(ARTWORK_RENAMES.keys() & files.keys()):
                    blockers.append(f"Obsolete Snakes artwork name: {rel}")
                for rel in sorted(REQUIRED - files.keys()):
                    blockers.append(f"Missing runtime file: {rel}")
                if not any(p.startswith("generated/languages/") for p in files):
                    blockers.append("Missing generated language catalogs")
                if not any(p.startswith("shared/") for p in files):
                    blockers.append("Missing shared assets")
                if blockers:
                    return result
                bad = archive.testzip()
                if bad is not None:
                    blockers.append(f"ZIP CRC check failed: {bad}")
                    return result
                snakes = archive.read(files[SNAKES_CLIENT])
                if NEW_URL not in snakes or OLD_URL in snakes:
                    blockers.append("Snakes client does not use the renamed artwork")
                notices = archive.read(files["licenses/assets.txt"])
                for rel in sorted(ARTWORK_RENAMES.values()):
                    if rel.encode() not in notices:
                        blockers.append(f"Missing Snakes artwork attribution: {rel}")
                for rel in sorted(RELICENSED):
                    data = archive.read(files[rel])
                    if (LICENSE_NEW not in data and SHORT_NEW not in data) or b"GPL v3 or later" in data or b"either version 3 of the License" in data:
                        blockers.append(f"Incorrect reviewed WordPress license notice: {rel}")
                for rel in sorted(files):
                    if rel.endswith(".php") and re.search(rb"(?<![\w])array_is_list\s*\(", archive.read(files[rel])):
                        blockers.append(f"Unadapted list-key compatibility call: {rel}")
                plugin = archive.read(files["octopus-learning-games.php"]).decode("utf-8-sig")
                readme = archive.read(files["readme.txt"]).decode("utf-8-sig")
                layout = json.loads(archive.read(files[MARKER]))
                version = _field(plugin, "Version")
                version_constant = _constant(plugin, "MMOGAME_VERSION")
                db_version = _constant(plugin, "MMOGAME_DB_VERSION")
                stable = _field(readme, "Stable tag")
                tested = _field(readme, "Tested up to")
                result.update(version=version, stable_tag=stable, database_version=db_version,
                              requires_wp=_field(plugin, "Requires at least"),
                              requires_php=_field(plugin, "Requires PHP"), tested_up_to=tested,
                              layout=layout)
                if not version or version != version_constant or version != stable:
                    blockers.append("Plugin header, MMOGAME_VERSION and Stable tag must match")
                if not db_version or not re.fullmatch(r"\d+(?:\.\d+){1,3}", db_version):
                    blockers.append("Invalid or missing database version")
                if version and re.fullmatch(r"\d+(?:\.\d+){1,3}", version) and tuple(map(int, version.split("."))) >= (1, 11, 0):
                    for rel in sorted(SECURITY_REQUIRED - files.keys()):
                        blockers.append(f"Missing production security file: {rel}")
                    if db_version and re.fullmatch(r"\d+(?:\.\d+){1,3}", db_version) and tuple(map(int, db_version.split("."))) < (1, 0, 23):
                        blockers.append("Production Quiz collaboration requires database schema 1.0.23 or later")
                if layout != {"schema": LAYOUT}:
                    blockers.append(f"Expected ownership layout {LAYOUT}")
                for label in ("Requires at least", "Requires PHP"):
                    if not _field(plugin, label) or _field(plugin, label) != _field(readme, label):
                        blockers.append(f"Missing or inconsistent {label} metadata")
                if _field(plugin, "Text Domain") != "octopus-learning-games":
                    blockers.append("Unexpected or missing plugin text domain")
                if not tested:
                    blockers.append("Missing Tested up to metadata")
                else:
                    warnings.append("Tested up to is declared metadata, not verified compatibility; review before publication.")
                if version and path.name != f"octopus-learning-games.{version}.zip":
                    warnings.append("Archive filename differs from the declared plugin version.")
    except (OSError, ValueError, RuntimeError, NotImplementedError, zipfile.BadZipFile) as exc:
        blockers.append(f"Cannot audit ZIP: {exc}")
    return result
