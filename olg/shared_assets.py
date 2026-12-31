"""Reviewed layout-2 migration of the Moodle-owned web assets.

The directory names and avatar identifiers are preserved; only the static
URL prefix changes.  No WordPress database rows need rewriting.
"""
from pathlib import PurePosixPath
import re

# Old WordPress aliases duplicate the corresponding Moodle Quiz assets.
ALIASES = {f"assets/{name}.svg":f"type/quiz/assets/{name}.svg"
           for name in ("cutred", "skip", "wizard", "idea")}

# Runtime paths actually used by the reviewed WordPress clients and seed code.
DIRECT = frozenset(f"assets/{name}.{ext}" for name, ext in (
    ("home","svg"),("save","svg"),("help","svg"),("highscore","svg"),
    ("start","svg"),("refresh","svg"),("sound-on","svg"),("next","svg"),
    ("yes1","mp3"),("sound-off","svg"),("no1","mp3"),("submit","svg")))


def dest(source):
    return "shared/" + source


def rewrite(data: bytes, path: str) -> bytes:
    """Change reviewed URL prefixes, not arbitrary strings or identifiers.

    This is performed after Moodle port generation and reference checking.
    Only the code files containing the reviewed asset literals and the
    attribution list are passed through here.
    """
    suffix = PurePosixPath(path).suffix
    if suffix not in {".php", ".js", ".css"} and path != "licenses/assets.txt":
        return data
    # Full literals only. Never match an already relocated path or the
    # suffix of a longer URL. Avatars use a family prefix because the
    # filename is supplied by the existing database/API.
    token = rb"(?<![A-Za-z0-9_/-])(?:type/quiz/assets/(?:aduel/example[12]\.png|(?:cutred|skip|wizard|idea)\.svg)|assets/avatars(?=/|[\x27\x22])|assets/(?:" + b"|".join(re.escape(p.split("/",1)[1]).encode() for p in sorted(DIRECT | ALIASES.keys())) + rb"))(?![A-Za-z0-9_.-])"
    def move(match):
        old = match[0].decode("ascii")
        return dest(ALIASES.get(old,old)).encode()
    result = re.sub(token, move, data)
    if path == "type/quiz/js/mmogametypequiz.js":
        # Original used URLs relative to the shortcode page, not the plugin.
        for name in (b"yes1", b"no1"):
            old = b"new Audio( 'shared/assets/" + name + b".mp3' )"
            new = b"new Audio( window.MMOGAME.pluginUrl + 'shared/assets/" + name + b".mp3' )"
            result = result.replace(old,new)
    return result
