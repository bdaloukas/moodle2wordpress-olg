"""Reproducible candidate build from the supplied official WordPress release."""
from pathlib import Path
import tempfile
import re
import zipfile

from .bridge_common import digest, snapshot, safe_path, atomic_write, sha, candidate_tree, stage_changes
from .source_sync import Sync, PORTS

BASELINE = PORTS.parent / "baseline" / "octopus-learning-games.1.0.3.zip"
# Pin the exact archive uploaded by the author, not an external download.
BASELINE_HASH = "767f377182bb61675c9f3462f1c5925cf3f4d4b31d5454324b899412fde058a6"

def extract_baseline(archive, directory):
    if digest(archive) != BASELINE_HASH:
        raise ValueError("Official 1.0.3 baseline archive fingerprint differs")
    root = directory / "octopus-learning-games"
    root.mkdir()
    with zipfile.ZipFile(archive) as z:
        if z.testzip() is not None:
            raise ValueError("Official baseline archive is corrupt")
        for entry in z.infolist():
            if entry.is_dir():
                continue
            prefix = "octopus-learning-games/"
            if not entry.filename.startswith(prefix):
                raise ValueError("Unexpected baseline archive path")
            p = safe_path(root,entry.filename.removeprefix(prefix))
            if p.exists():
                raise ValueError("Duplicate baseline file")
            atomic_write(p,z.read(entry))
    return root

def _package_checked(sync, summary):
    """Package verified staged bytes; never copy them into the live plugin."""
    import shutil
    sync.verify_inputs()
    if not sync.checked or sync.checked_signature != sync.plan_signature():
        raise RuntimeError("Package plan changed after validation")
    expected = candidate_tree(sync.target_before, sync.proposed)
    # Root tests/ is native developer-only content. Keep the entire tree
    # in the snapshot and staging/integrity checks, but ship runtime only.
    def development_only(rel):
        return "/" in rel and rel.split("/", 1)[0].casefold() == "tests"
    distributable = {rel: h for rel, h in expected.items() if not development_only(rel)}
    excluded_count = len(expected) - len(distributable)
    for rel in distributable:
        p = Path(rel)
        if any(part.lower() == ".git" or part.lower().startswith(".env") for part in p.parts) or p.name.lower()=="wp-config.php" or p.suffix.lower() in {".sql",".bak",".log",".zip"}:
            raise ValueError(f"Local-only or potentially sensitive file in plugin tree — remove from the distributable copy: {rel}")
    version = sync.candidate_version
    if not isinstance(version,str) or not re.fullmatch(r"[0-9]+(?:\.[0-9]+){1,3}(?:[-+][A-Za-z0-9.-]+)?",version):
        raise ValueError("Invalid WordPress version for package filename")
    name = f"octopus-learning-games.{version}.zip"
    output_zip = sync.run/name
    temporary = sync.run/(name+".tmp")
    try:
        with tempfile.TemporaryDirectory(prefix="olg-package-") as tmp:
            target = Path(tmp)/"plugin"
            shutil.copytree(sync.target,target)
            if snapshot(target)!=sync.target_before:
                raise RuntimeError("WordPress changed during package staging")
            stage_changes(target, sync.proposed)
            if snapshot(target)!=expected:
                raise RuntimeError("Package output differs from validated plan")
            with zipfile.ZipFile(temporary,"w",compression=zipfile.ZIP_DEFLATED,compresslevel=8) as z:
                for rel in sorted(distributable):
                    z.write(safe_path(target,rel),"octopus-learning-games/"+rel)
            with zipfile.ZipFile(temporary) as z:
                names = z.namelist()
                expected_names = {"octopus-learning-games/" + rel for rel in distributable}
                if z.testzip() is not None or set(names) != expected_names or len(names) != len(expected_names):
                    raise RuntimeError("Generated ZIP integrity check failed")
                for rel,h in distributable.items():
                    if sha(z.read("octopus-learning-games/"+rel))!=h:
                        raise RuntimeError(f"ZIP member differs from validated output: {rel}")
            sync.verify_inputs()
            temporary.replace(output_zip)
    finally:
        temporary.unlink(missing_ok=True)
    summary["package"] = str(output_zip)
    summary["package_file_count"] = len(distributable)
    summary["development_files_excluded"] = excluded_count
    return summary

def build_package(source,output,php,node):
    with tempfile.TemporaryDirectory(prefix="olg-official-build-") as tmp:
        target = extract_baseline(BASELINE, Path(tmp))
        sync = Sync(source,target,output,php,node,baseline_snapshot=snapshot(target)).build().check()
        summary = sync.report()
        return summary if sync.blockers else _package_checked(sync,summary)

def package_workspace(source,target,output,php,node):
    sync = Sync(source,target,output,php,node).build()
    sync.check()
    summary = sync.report()
    return summary if sync.blockers else _package_checked(sync,summary)
