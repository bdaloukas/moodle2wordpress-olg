"""Small current-layout fixtures for transaction tests (no legacy modes)."""
import json
from pathlib import Path
from olg.bridge_common import sha
from olg.ownership import arrange
from olg.list_compat import HELPER_PATH
from olg.source_sync import PORTS, canonical


def write(root, rel, data):
    path = root / rel
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_bytes(data)


def templates():
    root = PORTS / "files"
    return {HELPER_PATH: (root/HELPER_PATH).read_bytes(),
            "octopus-learning-games.php": (root/"octopus-learning-games.php").read_bytes(),
            **{p.relative_to(root).as_posix():p.read_bytes() for p in (root/"languages").iterdir() if p.is_file()}}


def make_layout(source, target, ports, *, extra=None, outputs=None, assets=None):
    """Populate real native/runtime translation inputs, plus test-specific files.

    assets maps Moodle-relative paths to (old installed bytes or None,
    current Moodle bytes or None). No prior sync-state file is fabricated.
    """
    for root in (source/"db",source/"type",target,ports/"files"):
        root.mkdir(parents=True, exist_ok=True)
    write(source,"version.php",b"<?php $plugin->version=2026122706;")
    write(source,"db/install.xml",b"<XMLDB/>")
    raw = {**templates(),**(extra or {})}
    tree, _ = arrange(raw,outputs or {},{},set(assets or {}))
    for rel,data in raw.items():
        write(ports/"files",rel,data)
    for rel,data in tree.items():
        write(target,rel,data)
    catalog = {"schema":1,"ownership_layout":4,"wordpress_version":"1.10.5",
               "source":{"db/install.xml":canonical("db/install.xml",b"<XMLDB/>")},
               "files":{rel:{"sha256":sha(data)} for rel,data in raw.items()},
               "guards":{},"assets":{},"tests":{}}
    for rel,(old,new) in (assets or {}).items():
        if old is not None:
            write(target,"shared/"+rel,old)
            catalog["assets"][rel]=sha(old)
        if new is not None:
            write(source,rel,new)
    (ports/"catalog.json").write_text(json.dumps(catalog), encoding="utf-8")
    return catalog


def svg(text):
    return ('<svg xmlns="http://www.w3.org/2000/svg"><title>'+text+'</title></svg>\n').encode()

def official_has(rel):
    import zipfile
    from olg.build_package import BASELINE
    with zipfile.ZipFile(BASELINE) as archive:
        return "octopus-learning-games/"+rel in archive.namelist()
