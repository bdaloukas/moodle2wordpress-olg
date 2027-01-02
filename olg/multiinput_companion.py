"""Reproduce the separately distributed, source-only Windows companion ZIP."""
from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
import json
from .multiinput_port import VERSION
FILES=("Install.cmd","Install-MultiInput.ps1","Uninstall.cmd","Uninstall-MultiInput.ps1",
       "README.md","LICENSE","extension-id.txt","extension/background.js","extension/bridge.js",
       "extension/manifest.json","native/MultiInput.cs")

def package(project, output):
    source=Path(project)/"ports"/"multiinput-companion"
    if json.loads((source/"extension/manifest.json").read_text())["version"]!=VERSION:
        raise ValueError("MultiInput companion source version mismatch")
    if set(FILES)!={str(p.relative_to(source).as_posix()) for p in source.rglob("*") if p.is_file()}:
        raise ValueError("Unexpected companion source files")
    output=Path(output).resolve()
    output.mkdir(parents=True,exist_ok=True)
    path=output/f"mmoGame_MultiInput_Windows_{VERSION}.zip"
    with ZipFile(path,"w",ZIP_DEFLATED) as z:
        for rel in FILES:z.write(source/rel,rel)
    with ZipFile(path) as z:
        if z.testzip() is not None or set(z.namelist())!=set(FILES):raise RuntimeError("Companion archive integrity failure")
    return path
