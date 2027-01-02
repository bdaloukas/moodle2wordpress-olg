"""Source-aware Moodle to OLG synchronization. Only reviewed adapters are writable."""
from __future__ import annotations

import collections
import difflib
import json
import re
import shutil
import subprocess
import tempfile
from datetime import datetime
from pathlib import Path
from uuid import uuid4

from .bridge_common import (
    atomic_write, digest, inspect_tree, read, require_disjoint, safe_path,
    sha, snapshot, write_json, candidate_tree, stage_changes,
)
from .bridge_config import JS_MAP, ASSET_EXTENSIONS, PHP_MAP
from .olg_public_identity import plugin_version
from . import mmogame_js
from .mmogame_php import convert_php
from .audit_files import audit_asset
from .source_language import merge_language, literal_changes
from .mmogame_po import JS_KEY
from .mmogame_db import parse_xml_tables, render_installer
from .deployment import deploy, pending_backup, restore, state_path_for
from .port_registry import GENERATOR_SOURCES, PORTS_REGISTRY, SUPPORTED
from .ownership import LAYOUT, MARKER, LEGACY_REGISTRY, arrange, require_layout, kind
from .language_catalogs import INPUTS, MOODLE_KEYS
from . import shared_assets
from .release_policy import ARTWORK_RENAMES, REVIEWED_PREVIOUS_GENERATED, REVIEWED_LIST_COMPAT_GENERATED, apply_publication

from .list_compat import HELPER_PATH, GENERATED_CALL_COUNTS, NATIVE_CALL_COUNTS, OLD_CALL

VERSION = "3.48.3"
PORTS = Path(__file__).resolve().parent.parent / "ports"
TEXT = {".php", ".js", ".css", ".svg", ".txt", ".json", ".po", ".pot", ".xml", ".md"}


def canonical(rel, data):
    if data is None:
        return None
    if Path(rel).suffix.lower() in TEXT:
        data = data.replace(b"\r\n", b"\n")
    return sha(data)


def relevant(rel):
    if rel in GENERATOR_SOURCES:
        return True
    parts = Path(rel).parts
    if not parts or parts[0] in {"docs", "tests", "backup", "pix", "assets"}:
        return False
    if parts[0] == "type":
        if len(parts) < 3 or parts[1] not in SUPPORTED or parts[2] in {"docs", "tests", "assets", "pix"}:
            return False
    if "amd" in parts and "src" not in parts:
        return False
    return Path(rel).suffix in {".php", ".xml", ".css", ".js"} and Path(rel).name != "version.php"


def discover_modes(folder):
    """Discover registered modes, never confuse provider form options with modes."""
    prefix = "mmogametype" + folder.name
    modes = {p.stem[len(prefix):] for p in (folder/"amd/src").glob(prefix+"*.js") if p.stem!=prefix}
    provider = folder/"classes/local/provider.php"
    if provider.is_file():
        source = provider.read_text(encoding="utf-8-sig")
        method = re.search(r"(?ms)^[ ]+public function modes\(\): array \{(.*?)^[ ]{4}\}", source)
        if method:
            body = method[1]
            for group in re.findall(r"foreach\s*\(\s*\[([^\]]+)\]\s+as\s+\$name",body):
                modes.update(re.findall(r"['\"]([a-z][a-z0-9_]*)['\"]",group))
            if "self::MODES" in body:
                constant = re.search(r"const MODES\s*=\s*\[(.*?)\];",source,re.S)
                if constant:
                    modes.update(re.findall(r"['\"]([a-z][a-z0-9_]*)['\"]\s*=>",constant[1]))
    return sorted(modes)


def asset(rel):
    return rel.startswith(("assets/", "type/quiz/assets/", "type/hangman/assets/", "type/anagram/assets/", "type/crossword/assets/")) and Path(rel).suffix.lower() in ASSET_EXTENSIONS


def converted_js(source_bytes, destination):
    with tempfile.TemporaryDirectory(prefix="olg-js-") as directory:
        path = Path(directory) / Path(destination).name
        path.write_bytes(source_bytes)
        result = mmogame_js.convert_file(path)
        if not (result["define_converted"] or result["skipped_already_converted"]):
            raise ValueError("AMD conversion failed")
        value = path.read_text(encoding="utf-8-sig")
        return re.sub(r"(wp\.i18n\.__\(\s*['\"][^'\"]+['\"]\s*,\s*['\"])mmogame(['\"]\s*\))", r"\1octopus-learning-games\2", value)


def transplant(previous, current, adapted):
    """Apply each source delta only when exact surrounding context occurs once.

    Never replace the reviewed WordPress adapter with generic converted output.
    Reject overlapping/missing/ambiguous context; this requires an adapter review.
    """
    before = previous.splitlines(keepends=True)
    after = current.splitlines(keepends=True)
    target = adapted.splitlines(keepends=True)
    groups = list(difflib.SequenceMatcher(None, before, after, autojunk=False).get_grouped_opcodes(3))
    for group in groups:
        a, b = group[0][1], group[-1][2]
        c, d = group[0][3], group[-1][4]
        old, new = before[a:b], after[c:d]
        if not old:
            raise ValueError("Source delta has no anchor")
        matched = [i for i in range(len(target)-len(old)+1) if target[i:i+len(old)] == old]
        if not matched:
            # Moodle AMD uses four-space indent; WordPress uses tabs. Only
            # translate leading indentation, never change code or punctuation.
            # Do not attempt formatting of multiline template strings.
            if any("`" in line for line in old+new):
                raise ValueError("Template-literal indentation requires review")
            def wp_indent(line):
                indent=len(line)-len(line.lstrip(" "))
                return "\t"*(indent//4)+" "*(indent%4)+line[indent:]
            old=[wp_indent(line) for line in old]
            new=[wp_indent(line) for line in new]
            matched=[i for i in range(len(target)-len(old)+1) if target[i:i+len(old)]==old]
        if len(matched) != 1:
            raise ValueError("Source delta overlaps an adapter or has ambiguous context")
        i = matched[0]
        target[i:i+len(old)] = new
    return "".join(target)


def validate_js(text, bootstrap):
    if re.search(r"\brequire\s*\(\s*\[|\bdefine\s*\(\s*\[|\bAjax\.call\b|\bM\.(?:util|cfg)\b", text):
        raise ValueError("Residual Moodle runtime dependency")
    methods = set(re.findall(r"callExternal\(\s*['\"]([^'\"]+)['\"]", text))
    registered = set(re.findall(r"case\s+['\"]([^'\"]+)['\"]\s*:", bootstrap))
    if methods - registered:
        raise ValueError("Unregistered REST methods: " + ", ".join(sorted(methods - registered)))


class Sync:
    def __init__(self, source, target, output, php="php", node="node", ports=PORTS, *, baseline_snapshot=None):
        self.source, self.target, self.output, self.ports = [Path(p).resolve() for p in (source, target, output, ports)]
        require_disjoint(self.source, self.target, self.output, self.ports)
        if not (self.source/"version.php").is_file() or not (self.source/"db/install.xml").is_file():
            raise ValueError("Source is not a Moodle mmoGame plugin folder")
        main = read(self.target, "octopus-learning-games.php")
        if main is None:
            raise ValueError("Target is not an existing Octopus Learning Games plugin folder")
        self.installed = plugin_version(main.decode("utf-8-sig"))
        # Clean builds are a separate operation on a private extraction of
        # the pinned official baseline; daily sync never migrates layouts.
        self.bootstrap = baseline_snapshot is not None
        layout_marker = None if self.bootstrap else require_layout(self.target)
        catalog_bytes = read(self.ports, "catalog.json")
        if catalog_bytes is None:
            raise ValueError("Missing reviewed adapter catalog")
        self.catalog = json.loads(catalog_bytes)
        if (not isinstance(self.catalog, dict) or self.catalog.get("schema") != 1
                or self.catalog.get("ownership_layout") != LAYOUT):
            raise ValueError("Unsupported adapter catalog (requires ownership layout 4)")
        self.candidate_version = self.catalog["wordpress_version"] if self.bootstrap else self.installed
        self.php, self.node = php or "php", node or "node"
        self.run = self.output/("sync-"+datetime.now().strftime("%Y%m%d-%H%M%S")+"-"+uuid4().hex[:8])
        self.run.mkdir(parents=True)
        self.state_path = state_path_for(self.target, self.output)
        self.state_before = read(self.output, self.state_path.name)
        self.state = json.loads(self.state_before) if self.state_before is not None else {}
        if self.state_before is not None:
            if not isinstance(self.state, dict) or self.state.get("target") != str(self.target):
                raise ValueError("Invalid sync state or state belongs to another installation")
            for key in ("managed", "assets"):
                values = self.state.get(key)
                if not isinstance(values, dict):
                    raise ValueError(f"Invalid sync state section: {key}")
                for rel, value in values.items():
                    safe_path(self.target, rel)
                    if not isinstance(value, str) or re.fullmatch(r"[a-f0-9]{64}", value) is None:
                        raise ValueError(f"Invalid sync state fingerprint: {rel}")
        self.new_state = {"target":str(self.target),"managed":{},"assets":{},"layout":LAYOUT}
        self.blockers, self.notes, self.records = [], [], []
        self.input_changes = []
        self.checked = False
        self.proposed = {}
        self.source_before = snapshot(self.source)
        self.target_before, self.target_paths = inspect_tree(self.target)
        self.ports_before = snapshot(self.ports)
        if self.ports_before.get("catalog.json") != sha(catalog_bytes) or self.target_before.get("octopus-learning-games.php") != sha(main):
            raise RuntimeError("Adapter catalog or WordPress entry point changed during planning; rerun")
        self.checked_signature = None
        if self.bootstrap:
            if (self.installed != "1.0.3" or self.target_before != baseline_snapshot
                    or any(p.startswith(("generated/","shared/")) or p == LEGACY_REGISTRY
                           for p in self.target_before)):
                raise ValueError("Clean build baseline changed or is not the official 1.0.3 layout")
        else:
            if self.target_before.get(MARKER) != sha(layout_marker) or LEGACY_REGISTRY in self.target_before:
                raise RuntimeError("Ownership layout changed during planning; rerun")
            if self.state_before is not None:
                if self.state.get("layout") != LAYOUT:
                    raise ValueError("Sync state is not layout 4; use the matching converter or restore the verified state")
                if any(kind(p) == "wordpress" for p in self.state["managed"]):
                    raise ValueError("Sync state claims native WordPress paths")
        if not self.bootstrap and tuple(map(int, re.findall(r"^\d+|(?<=\.)\d+", self.catalog.get("wordpress_version") or ""))) >= (1, 11, 0):
            # The security schema/REST adapter are native; never silently install a
            # generated production registry on a still-experimental installation.
            required = ("type/quiz/db/install-rate.php",
                        "type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-security.php")
            if tuple(map(int, re.findall(r"^\d+|(?<=\.)\d+", self.installed or ""))) < (1, 11, 0) or any(
                    not (self.target / path).is_file() for path in required):
                self.blockers.append("Merge the reviewed 1.11.0 native files or install the clean reference first; normal synchronization preserves native code.")
        if (not self.bootstrap and tuple(map(int,re.findall(r"^\d+|(?<=\.)\d+",self.catalog.get("wordpress_version") or ""))) >= (1,12,0)
                and (tuple(map(int,re.findall(r"^\d+|(?<=\.)\d+",self.installed or ""))) < (1,12,0)
                     or b"mmogame-multiinput" not in main)):
            self.blockers.append("Install the complete 1.12.0 reference first; native MultiInput integration is intentionally not overwritten by daily sync.")
        pending = pending_backup(self.target)
        if pending:
            self.blockers.append(f'Unfinished deployment: run main.py --restore "{pending}" first')
        for rel, item in self.catalog["files"].items():
            if digest(safe_path(self.ports/"files",rel)) != item["sha256"]:
                raise ValueError(f"Corrupted reviewed adapter: {rel}")
        for rel, value in self.catalog["tests"].items():
            if not rel.startswith("tests/") or self.ports_before.get(rel) != value:
                raise ValueError(f"Corrupted or invalid catalog test: {rel}")
        extra_tests = {
            rel for rel in self.ports_before
            if rel.startswith("tests/") and rel.endswith((".test.php", ".test.cjs"))
            and rel not in self.catalog["tests"]
        }
        if extra_tests:
            self.blockers.append(f"Unregistered executable tests: {', '.join(sorted(extra_tests))}")

    def propose(self, rel, data, allowed, kind, *, exact_bytes=False):
        try:
            self.target_paths.add(rel, is_file=True)
            old = read(self.target, rel)
        except ValueError as exc:
            self.blockers.append(f"Unsafe WordPress destination: {rel}: {exc}")
            self.records.append({"path": rel, "category": kind, "status": "conflict",
                                 "before": None, "after": sha(data)})
            return "conflict"
        oldhash, newhash = canonical(rel, old), canonical(rel, data)
        if old is not None and (old == data if exact_bytes else oldhash == newhash):
            status = "unchanged"
        elif oldhash not in allowed and sha(old) not in allowed:
            status = "conflict"
            self.blockers.append(f"Unrecognized WordPress changes: {rel}")
        else:
            status = "update" if old is not None else "create"
            self.proposed[rel] = data
            atomic_write(safe_path(self.run/"files", rel), data)
            if Path(rel).suffix.lower() in TEXT:
                delta = difflib.unified_diff((old or b"").decode("utf-8",errors="replace").splitlines(True), data.decode("utf-8",errors="replace").splitlines(True), fromfile="wordpress/"+rel,tofile="candidate/"+rel)
                atomic_write(safe_path(self.run/"diff",rel+".diff"), "".join(delta).encode())
        self.records.append({"path":rel,"category":kind,"status":status,"before":sha(old),"after":sha(data)})
        return status

    def retire_baseline_paths(self, desired, relocated, copy_paths):
        """Remove only superseded paths in the verified, private baseline."""
        if not self.bootstrap:
            raise RuntimeError("Legacy retirement is only allowed in a clean package build")
        obsolete = set(relocated) - set(desired)
        obsolete.update(old for old, source in shared_assets.ALIASES.items() if source in copy_paths)
        for rel in sorted(obsolete & self.target_before.keys()):
            old = read(self.target, rel)
            if sha(old) != self.target_before[rel]:
                self.blockers.append(f"Baseline changed before retirement: {rel}")
                continue
            self.proposed[rel] = None
            self.records.append({"path":rel,"category":"bootstrap-retired","status":"delete",
                                 "before":sha(old),"after":None})

    def retire_renamed_artwork(self, legacy_desired, desired):
        """Remove only exact, known old Snakes files during this one rename.

        Both deletions and new files are staged, checked and backed up by
        normal deployment. Unexpected edits or destination collisions block.
        """
        retired = set()
        for old, new in ARTWORK_RENAMES.items():
            if old not in legacy_desired or new not in desired or old not in self.target_before:
                continue
            actual = read(self.target, old)
            if actual != legacy_desired[old] or sha(actual) != self.target_before[old]:
                self.blockers.append(f"Unrecognized WordPress changes: {old}")
                continue
            self.proposed[old] = None
            self.records.append({"path":old,"category":"shared-renamed","status":"delete",
                                 "before":sha(actual),"after":None})
            retired.add(old)
        return retired

    def sync_shared_assets(self, paths, previous_assets):
        """Copy exact Moodle bytes; unknown local edits or collisions block."""
        for rel in sorted(paths):
            target = shared_assets.dest(rel)
            prior = previous_assets.get(rel, self.catalog["assets"].get(rel))
            old = read(self.target, target)
            data = read(self.source, rel)
            if data is None:
                if old is None or prior is None or not ({canonical(target, old), sha(old)} & {prior}):
                    self.blockers.append(f"Missing Moodle asset cannot be safely synchronized: {rel}")
                    continue
                data = old
                self.notes.append(f"Removed Moodle asset retained in shared/: {rel}")
            elif (problems := audit_asset(safe_path(self.source, rel))):
                self.blockers.append(f"Invalid asset {rel}: {problems}")
                continue
            if old is not None and (self.bootstrap or prior is None):
                self.blockers.append(f"New shared path already exists: {target}")
                continue
            status = self.propose(target, data, {None} if self.bootstrap else {None, prior},
                                  "shared", exact_bytes=True)
            if status != "conflict":
                self.new_state["assets"][rel] = sha(data)

    def generate_ports(self, current, expected, desired, accepted_language_changes=()):
        """Generate one reviewed port at a time; changed sources produce drafts only."""
        outputs = {}
        for port in PORTS_REGISTRY:
            if not port.sources <= current.keys():
                if port.sources & expected.keys():
                    self.blockers.append(f"Incomplete {port.label} Moodle source; reviewed source paths are missing.")
                continue
            try:
                generated = port.generate(lambda rel: read(self.source, rel))
                for dest in generated:
                    if dest in outputs:
                        raise ValueError(f"Duplicate port output: {dest}")
                    outputs[dest] = port.label
                changed_sources = {rel for rel in port.sources if current[rel] != expected.get(rel)}
                # A reviewed literal core/Quiz translation edit may also be
                # present in a generator's source set. It may pass only when
                # every generated output still matches the reviewed adapter.
                if changed_sources <= set(accepted_language_changes):
                    for dest, data in generated.items():
                        if dest not in desired or canonical(dest, data) != canonical(dest, desired[dest]):
                            raise ValueError(f"Reviewed {port.label} conversion mismatch: {dest}")
                    desired.update(generated)
                    self.notes.append(port.note)
                else:
                    for dest, data in generated.items():
                        atomic_write(safe_path(self.run / "drafts", dest), data)
            except (ValueError, KeyError) as exc:
                self.blockers.append(f"{port.label} adapter review required: {exc}")
        return outputs

    def build(self):
        pattern = re.search(r"\$plugin->version\s*=\s*(\d+)",(self.source/"version.php").read_text(encoding="utf-8-sig"))
        self.moodle_version = pattern[1] if pattern else "unknown"
        self.types = {}
        for folder in sorted((self.source/"type").iterdir()):
            if folder.is_dir() and (folder/"version.php").is_file():
                modes = discover_modes(folder)
                self.types[folder.name] = {"supported":SUPPORTED.get(folder.name,[]),"discovered":modes,"unported":sorted(set(modes)-set(SUPPORTED.get(folder.name,[])))}
        for game, entry in self.types.items():
            if game not in SUPPORTED:
                self.blockers.append(f"Unreviewed Moodle game type: {game}")
            elif entry["unported"]:
                self.blockers.append(f"Unreviewed Moodle {game} modes: {', '.join(entry['unported'])}")
        self.notes.append(
            "Coverage lists reviewed candidate adapters, not completed live gameplay tests."
        )
        expected = self.catalog["source"]
        current = {p: canonical(p, read(self.source, p)) for p in self.source_before if relevant(p)}
        changed = sorted(p for p in expected.keys() | current.keys() if expected.get(p) != current.get(p))
        self.source_changes = changed
        desired = {p: read(self.ports / "files", p) for p in self.catalog["files"]}
        accepted_language_changes = set()
        language_errors = {}
        # Resolve reviewed shared translation deltas first. The core
        # language file is also read by Quiz collaboration; its separate
        # generated vocabulary must remain byte-equivalent to reference.
        for rel in changed:
            if "lang" not in Path(rel).parts or rel not in expected or rel not in current:
                continue
            try:
                reference = read(self.ports/"source-lang", rel)
                if canonical(rel, reference) != expected[rel]:
                    raise ValueError("Missing or corrupted source language reference")
                data = read(self.source, rel)
                if not set(literal_changes(reference,data)) <= MOODLE_KEYS:
                    raise ValueError("Changed keys are not in the reviewed shared translation set")
                updates = merge_language(rel,reference,data,desired)
            except (ValueError, KeyError) as exc:
                language_errors[rel] = str(exc)
                continue
            desired.update(updates)
            accepted_language_changes.add(rel)
            self.notes.append(f"Synchronized existing Moodle translation: {rel}")
        outputs = self.generate_ports(current, expected, desired, accepted_language_changes)
        for rel in changed:
            if rel in accepted_language_changes:
                continue
            matching = [port.label for port in PORTS_REGISTRY if rel in port.sources]
            if matching:
                self.blockers.append(f"{' / '.join(matching)} source change requires reviewed adapter: {rel}")
                continue
            if rel in JS_MAP and rel in expected and rel in current:
                dest = JS_MAP[rel]
                try:
                    reference = read(self.ports/"source-js",rel)
                    if canonical(rel,reference)!=expected[rel]:
                        raise ValueError("Corrupted Moodle JS reference")
                    before = converted_js(reference,dest)
                    after = converted_js(read(self.source,rel),dest)
                    candidate = transplant(before,after,desired[dest].decode("utf-8-sig").replace("\r\n","\n"))
                    validate_js(candidate,(read(self.target,"octopus-learning-games.php") if not self.bootstrap else desired["octopus-learning-games.php"]).decode("utf-8-sig"))
                    old_keys={m["key"] for m in JS_KEY.finditer(desired[dest].decode("utf-8-sig"))}
                    new_keys={m["key"] for m in JS_KEY.finditer(candidate)}
                    if new_keys-old_keys:
                        raise ValueError("New translation keys require reviewed language registration")
                    desired[dest] = candidate.encode()
                    self.notes.append(f"Converted and merged live Moodle JS change: {rel} -> {dest}")
                    continue
                except (ValueError,RuntimeError) as exc:
                    self.blockers.append(f"JS adapter review required: {rel}: {exc}")
                    continue
            if rel in language_errors:
                self.blockers.append(f"Language adapter review required: {rel}: {language_errors[rel]}")
                continue
            self.blockers.append(f"Moodle source change requires reviewed adapter: {rel} (PHP, schema, language, CSS or unsupported JS)")
            if rel in PHP_MAP and rel in current:
                draft, notes = convert_php(read(self.source,rel).decode("utf-8-sig"),rel)
                atomic_write(safe_path(self.run/"drafts",PHP_MAP[rel]),draft.encode())
            if rel.endswith("/db/install.xml") or rel=="db/install.xml":
                if rel in current:
                    tables,notes=parse_xml_tables(safe_path(self.source,rel))
                    if rel=="db/install.xml":
                        name,func="db/install-main.php","mmogame_install_tables"
                    else:
                        game=Path(rel).parts[1]
                        name,func=f"type/{game}/db/install.php",f"mmogame_install_tables_{game}"
                    atomic_write(safe_path(self.run/"drafts",name),render_installer(tables,func).encode())
        self.plan_layout(desired, outputs)
        return self

    def plan_layout(self, desired, outputs):
        """Prepare layout 4 and plan only paths owned by this operation."""
        previous_assets = self.state.get("assets",{})
        copies = ({p for p in self.source_before if asset(p)}
                  | {p for p in self.catalog["assets"] if asset(p)}
                  | {p for p in previous_assets if asset(p)})
        relocated = {}
        try:
            native_inputs = {}
            if not self.bootstrap:
                for rel in INPUTS:
                    data = read(self.target,rel)
                    if data is None:
                        raise ValueError(f"Missing native translation source: {rel}")
                    native_inputs[rel] = data
            legacy_desired, legacy_relocated = arrange(desired,outputs,JS_MAP,copies,native_inputs, publication=False)
            desired, relocated = apply_publication(legacy_desired, legacy_relocated)
            if not self.bootstrap and GENERATED_CALL_COUNTS.keys() & desired.keys() and HELPER_PATH not in self.target_before:
                self.blockers.append(f"Required WordPress dependency missing: {HELPER_PATH}; install wordpress-dev/native first")
            if not self.bootstrap:
                for rel in sorted(NATIVE_CALL_COUNTS.keys() & self.target_before.keys()):
                    if OLD_CALL in read(self.target, rel):
                        self.blockers.append(f"Unadapted native list-key call: {rel}; review wordpress-dev/native")
        except (ValueError, KeyError) as exc:
            self.blockers.append(f"Ownership layout: {exc}")
            desired = {}
        self.ownership = {"phase":"bootstrap" if self.bootstrap else "sync",
                          "layout":LAYOUT,"relocated":relocated,"exceptions":0}
        if desired:
            auto = {p for p in desired if kind(p)!="wordpress"} | {shared_assets.dest(p) for p in copies}
            if self.bootstrap:
                self.retire_baseline_paths(desired,relocated,copies)
            else:
                retired = self.retire_renamed_artwork(legacy_desired, desired)
                for p in self.target_before:
                    if kind(p)!="wordpress" and p not in auto and p not in retired:
                        self.blockers.append(f"Unexpected file in reserved folder: {p}")
            for rel,data in desired.items():
                owner = kind(rel)
                if owner=="wordpress" and not self.bootstrap:
                    if rel not in self.target_before:
                        self.notes.append(f"WordPress-owned file absent; not regenerated: {rel}")
                    continue
                if self.bootstrap:
                    # Only the exact pinned baseline (copied to a private
                    # directory) can authorize native replacement.
                    allowed = {self.target_before.get(rel)}
                else:
                    allowed = {self.state.get("managed",{}).get(rel)}
                    for fingerprints in (REVIEWED_PREVIOUS_GENERATED, REVIEWED_LIST_COMPAT_GENERATED):
                        reviewed_previous = fingerprints.get(rel)
                        if reviewed_previous is not None:
                            allowed.add(reviewed_previous)
                    # Recognize the exact old reviewed layout even if the
                    # previous external state file is unavailable.
                    old = legacy_desired.get(rel)
                    if old is not None and old != data:
                        allowed.add(canonical(rel,old))
                status = self.propose(rel,data,allowed,owner)
                if status!="conflict" and owner!="wordpress":
                    self.new_state["managed"][rel] = canonical(rel,data)
            for rel,expected_hash in self.catalog["guards"].items():
                if self.bootstrap:
                    if canonical(rel,read(self.target,rel))!=expected_hash:
                        self.blockers.append(f"Unchanged WordPress dependency differs: {rel}")
                elif not (self.target/rel).is_file():
                    self.blockers.append(f"Required WordPress dependency missing: {rel}")
            self.sync_shared_assets(copies,previous_assets)
        self.notes.append("Ownership: " + ("clean package from pinned official baseline" if self.bootstrap
                          else "layout 4 source sync — native WordPress files preserved"))
        # Account for the entire tree; native files are never passed to
        # propose() during ordinary sync.
        recorded = {r["path"] for r in self.records}
        for rel,h in sorted(self.target_before.items()):
            if rel not in recorded:
                self.records.append({"path":rel,"category":kind(rel),"status":"preserved","before":h,"after":h})

    def run_checks(self, stage):
        checks = []
        log = self.run / "CHECKS.log"
        def execute(command, kind, path):
            with log.open("a", encoding="utf-8") as out:
                out.write("\n$ " + " ".join(map(str, command)) + "\n")
                row = {"kind": kind, "path": str(path), "command": list(map(str, command))}
                try:
                    result = subprocess.run(row["command"], capture_output=True, encoding="utf-8",
                                            errors="replace", timeout=120)
                    out.write(result.stdout + result.stderr)
                    row["returncode"] = result.returncode
                    if result.returncode:
                        self.blockers.append(f"Check failed ({result.returncode}): {kind} {path}")
                except (OSError, subprocess.TimeoutExpired) as exc:
                    row["returncode"] = None
                    row["error"] = str(exc)
                    self.blockers.append(f"Could not run {kind} {path}: {exc}")
                checks.append(row)

        # Only the catalog-listed, fingerprint-verified copies of tests execute.
        tests = stage.parent / "tests"
        for runtime, command, suffix, test_pattern, lint in (
            ("PHP CLI", self.php, "*.php", "*.test.php", "-l"),
            ("Node.js", self.node, "*.js", "*.test.cjs", "--check"),
        ):
            executable = shutil.which(command)
            if executable is None:
                self.blockers.append(
                    f"{runtime} not found: configure {'php' if lint == '-l' else 'node'} in config.json"
                )
                continue
            for path in sorted(stage.rglob(suffix)):
                execute([executable, lint, path], "php-lint" if lint == "-l" else "js-syntax",
                        path.relative_to(stage))
            for path in sorted(tests.rglob(test_pattern)):
                execute([executable, path, stage], "php-test" if lint == "-l" else "js-test", path.relative_to(tests))
        self.checks = checks

    def verify_inventory(self, label, phase, expected, actual, message):
        """Report byte-level changes without weakening the full-tree guard."""
        changes = []
        for rel in sorted(expected.keys() | actual.keys()):
            before, after = expected.get(rel), actual.get(rel)
            if before != after:
                status = "added" if before is None else "removed" if after is None else "modified"
                changes.append({"tree": label, "phase": phase, "path": rel,
                                "status": status, "before": before, "after": after})
        if changes:
            self.input_changes.extend(changes)
            preview = "; ".join(f"{row['status']}: {row['path']}" for row in changes[:5])
            remaining = f"; +{len(changes)-5} more (see REPORT.md)" if len(changes)>5 else ""
            raise RuntimeError(f"{message} [{phase}; {len(changes)} file(s): {preview}{remaining}]")

    def verify_inputs(self, phase="before deployment or packaging"):
        for label, root, expected in (
            ("Moodle source", self.source, self.source_before),
            ("Reviewed adapter/test package", self.ports, self.ports_before),
        ):
            self.verify_inventory(label, phase, expected, snapshot(root),
                                  f"{label} changed since planning; rerun")
        files, paths = inspect_tree(self.target)
        self.verify_inventory("WordPress target", phase, self.target_before, files,
                              "WordPress target changed since planning; rerun")
        # A newly created, empty directory may not change the file hashes.
        # Still check every proposed destination against its portable spelling.
        for rel in self.proposed:
            paths.add(rel, is_file=True)
        before, after = sha(self.state_before), digest(self.state_path)
        self.verify_inventory("Sync state", phase,
                              {self.state_path.name: before} if before else {},
                              {self.state_path.name: after} if after else {},
                              "Sync state changed since planning; rerun")

    def plan_signature(self):
        # Bind the successful check to the exact proposed bytes and next sync state.
        return sha(json.dumps([sorted((rel, sha(data)) for rel, data in self.proposed.items()),
                               self.new_state], sort_keys=True).encode())

    def stage_tests(self, destination):
        destination.mkdir()
        for rel, expected in self.catalog["tests"].items():
            data = read(self.ports, rel)
            if sha(data) != expected:
                raise RuntimeError(f"Test changed during staging: {rel}")
            atomic_write(safe_path(destination, rel.removeprefix("tests/")), data)

    def assert_daily_paths(self):
        if not self.bootstrap:
            invalid = sorted(p for p in self.proposed if kind(p)=="wordpress")
            if invalid:
                raise RuntimeError("Daily sync cannot write native WordPress paths: " + ", ".join(invalid))

    def check(self):
        self.checks = []
        self.input_changes = []
        self.checked = False
        self.checked_signature = None
        if not self.blockers:
            try:
                self.assert_daily_paths()
                pending = pending_backup(self.target)
                if pending:
                    raise RuntimeError(f'Unfinished deployment: run main.py --restore "{pending}" first')
                self.verify_inputs("before staging")
                signature = self.plan_signature()
                with tempfile.TemporaryDirectory(prefix="olg-check-") as tmp:
                    stage = Path(tmp) / "plugin"
                    shutil.copytree(self.target, stage)
                    self.verify_inventory("Temporary plugin copy", "initial staging", self.target_before,
                                          snapshot(stage), "WordPress changed during staging")
                    stage_changes(stage, self.proposed)
                    expected = candidate_tree(self.target_before, self.proposed)
                    self.verify_inventory("Staged candidate", "after staging", expected, snapshot(stage),
                                          "Staged candidate differs from the plan")
                    self.stage_tests(stage.parent / "tests")
                    tests_before = snapshot(stage.parent / "tests")
                    self.run_checks(stage)
                    self.verify_inventory("Staged candidate", "after runtime checks", expected, snapshot(stage),
                                          "A staged check modified plugin or test files")
                    self.verify_inventory("Staged tests", "after runtime checks", tests_before,
                                          snapshot(stage.parent / "tests"), "A staged check modified plugin or test files")
                self.verify_inputs("after runtime checks")
                if signature != self.plan_signature():
                    raise RuntimeError("The plan changed during validation")
                if not self.blockers:
                    self.checked_signature = signature
            except (OSError, ValueError, RuntimeError) as exc:
                self.blockers.append(str(exc))
        self.checked = not self.blockers
        return self

    def report(self, applied=False, backup=None):
        data = {"schema":1,"converter":VERSION,"moodle_version":self.moodle_version,"installed_wordpress_version":self.installed,
                "candidate_wordpress_version":self.candidate_version,"types":self.types,
                "counts":dict(collections.Counter(r["status"] for r in self.records)),"source_changes":self.source_changes,
                "blockers":self.blockers,"notes":self.notes,"files":self.records,"checks":self.checks,
                "applied":applied,"backup":str(backup) if backup else None,"ownership":self.ownership,
                "target":str(self.target),"target_file_count":len(self.target_before),"input_changes":self.input_changes}
        data["coverage"] = {
            "detected_types": len(self.types),
            "detected_modes": sum(len(e["discovered"]) for e in self.types.values()),
            "candidate_modes": sum(len(e["supported"]) for e in self.types.values()),
            "unported_modes": sum(len(e["unported"]) for e in self.types.values()),
        }
        data["check_summary"] = dict(collections.Counter(
            row["kind"] + (":passed" if row["returncode"] == 0 else ":failed")
            for row in self.checks
        ))
        write_json(self.run/"sync-plan.json",data)
        lines = ["# Moodle to WordPress OLG synchronization",f"Moodle: {self.moodle_version}",f"WordPress: {self.installed} -> {self.candidate_version}",
                 f"Target: {self.target}",f"Files in target at planning: {len(self.target_before)}",
                 f"Applied: {applied}",f"Ownership phase: {self.ownership['phase']}",f"File status: {data['counts']}","\n## Game coverage"]
        for game,entry in self.types.items():
            lines.append(f"- {game}: supported {', '.join(entry['supported']) or 'none'}; detected {', '.join(entry['discovered']) or 'none'}; unported detected modes: {', '.join(entry['unported']) or 'none'}.")
        lines.extend(["\n## Validation", *(f"- {k}: {v}" for k, v in data["check_summary"].items()), "\n## Blockers",*(f"- {x}" for x in self.blockers),"\n## Live Moodle source differences",*(f"- {x}" for x in self.source_changes),"\n## Notes",*(f"- {x}" for x in self.notes),"\n## File status",*(f"- {x['status']}: {x['path']}" for x in self.records)])
        if self.ownership["relocated"]:
            lines.extend(["\n## Managed path relocations",
                          *(f"- {old} -> {new}" for old,new in sorted(self.ownership["relocated"].items()))])
        if self.input_changes:
            lines.extend(["\n## Files that changed during synchronization",
                          *(f"- {row['tree']} / {row['phase']}: {row['status']} {row['path']}"
                            for row in self.input_changes)])
        atomic_write(self.run/"REPORT.md",("\n".join(lines)+"\n").encode())
        return {"report":str(self.run/"REPORT.md"),"counts":data["counts"],"blockers":self.blockers,"applied":applied,"backup":data["backup"],"checks":len(self.checks),"coverage":data["coverage"],"check_summary":data["check_summary"],
                "ownership": {"phase":self.ownership["phase"], "layout":LAYOUT,
                              "relocated_count":len(self.ownership["relocated"]), "exceptions":self.ownership["exceptions"]},
                "installed_wordpress_version":self.installed,"candidate_wordpress_version":self.candidate_version,
                "target_file_count":len(self.target_before),
                "input_changes":[{k:v for k,v in row.items() if k not in {"before","after"}} for row in self.input_changes]}

    def apply(self):
        if self.bootstrap:
            raise RuntimeError("A clean baseline build can only create a package; never apply it to a live target")
        self.assert_daily_paths()
        if self.blockers or not self.checked or self.checked_signature != self.plan_signature():
            raise RuntimeError("Sync blocked, plan changed or not checked; no plugin files changed")
        return deploy(
            target=self.target, state=self.state_path, run=self.run,
            state_before=self.state_before, new_state=self.new_state,
            target_before=self.target_before, proposed=self.proposed,
            verify=self.verify_inputs,
        )
