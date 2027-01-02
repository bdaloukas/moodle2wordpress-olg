"""The only supported ownership layout: generated/, shared/, native WordPress."""
from pathlib import PurePosixPath
import json

LAYOUT = 4
MARKER = "generated/layout.json"
LEGACY_REGISTRY = "generated-files.json"


def kind(path):
    if path == MARKER:
        return "metadata"
    if path.startswith("generated/"):
        return "generated"
    if path.startswith("shared/"):
        return "shared"
    return "wordpress"


def marker_bytes():
    return b'{"schema": 4}\n'


def require_layout(root):
    """Recognize the current layout, never interpret an obsolete registry."""
    from .bridge_common import read
    if read(root, LEGACY_REGISTRY) is not None:
        raise ValueError("Obsolete ownership registry: use converter 3.23.0 to migrate this installation to layout 4 first")
    marker = read(root, MARKER)
    if marker is None:
        raise ValueError("Layout 4 marker missing: restore it from a verified backup, or use 3.23.0 for migration / --build for a clean package")
    if json.loads(marker) != {"schema": LAYOUT}:
        raise ValueError("Unsupported ownership layout: expected generated/layout.json schema 4")
    return marker


def php_loader(path):
    depth = len(PurePosixPath(path).parts) - 1
    return (f"<?php\n/** WordPress compatibility loader; implementation generated from Moodle. */\n"
            f"defined( 'ABSPATH' ) || exit;\n"
            f"require_once dirname(__DIR__, {depth}) . '/generated/{path}';\n").encode()


def generated_php(data, label):
    if not data.startswith(b"<?php"):
        raise ValueError(f"Invalid generated PHP from {label}")
    header = f"\n/** AUTO-GENERATED from Moodle ({label}). Do not edit directly. */\n".encode()
    return data[:5] + header + data[5:]


def arrange(desired, outputs, js_map, copy_paths, native_inputs=None, *, publication=True):
    """Map reviewed adapter inputs directly to the final folder layout.

    Native WordPress templates (including compatibility loaders) are only
    written by a clean package build. Ownership of the result is determined
    solely by the path, not by a registry or saved list.
    """
    from . import shared_assets, frontend_assets, language_catalogs

    result = dict(desired)
    relocated = {p: shared_assets.dest(p) for p in copy_paths}
    frontend = {dst for dst in js_map.values() if dst in result}

    for rel, label in sorted(outputs.items()):
        if rel not in result:
            raise ValueError(f"Missing generated output: {rel}")
        if rel.endswith(".php"):
            dest = "generated/" + rel
            if dest in result:
                raise ValueError(f"Generated destination collision: {dest}")
            result[dest] = generated_php(result[rel], label)
            result[rel] = php_loader(rel)
            relocated[rel] = dest
        elif rel.endswith(".jpg") and rel.startswith("type/snakes/pix/"):
            dest = shared_assets.dest(rel)
            if dest in result:
                raise ValueError(f"Shared destination collision: {dest}")
            result[dest] = result.pop(rel)
            relocated[rel] = dest
        elif rel.endswith((".js", ".css")):
            frontend.add(rel)
        else:
            raise ValueError(f"Unsupported generated file: {rel}")

    snakes = "type/snakes/js/mmogame-snakes.js"
    if any(p.startswith("type/snakes/pix/") for p in relocated):
        old = b"'type/snakes/pix/fidaki'"
        if result[snakes].count(old) != 1:
            raise ValueError("Unexpected Snakes board artwork path")
        result[snakes] = result[snakes].replace(old, b"'shared/type/snakes/pix/fidaki'", 1)

    # Live copies are handled separately: no duplicate template assets.
    for rel in copy_paths:
        result.pop(rel, None)
    for rel in result:
        result[rel] = shared_assets.rewrite(result[rel], rel)

    if "js/mmogame-multiinput.js" in result:
        from .multiinput_port import mark_seats
        mark_seats(result)

    frontend_assets.relocate(result, frontend, relocated)
    language_catalogs.relocate(result, relocated, native_inputs)
    result[MARKER] = marker_bytes()
    if publication:
        from .release_policy import apply_publication
        return apply_publication(result, relocated)
    return result, relocated
