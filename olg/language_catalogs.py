"""Build runtime gettext/Jed catalogs from reviewed Moodle keys and native PO inputs.

The mixed reviewed catalogs remain conversion references, not the developer's
editable translation source. Native inputs live in languages/; all build
products live under generated/languages/.
"""
from __future__ import annotations

import gettext
import io
import json
import re
import struct
from .bridge_config import DOMAIN

# Reviewed keys whose English and Greek values match the Moodle references.
# Ownership must not silently change when a developer edits a PO or source.
MOODLE_KEYS = frozenset("""
js_add_grade js_aduel_cut js_aduel_example1 js_aduel_example2 js_aduel_help
js_aduel_skip js_aduel_wait_opponent js_aduel_wizard js_alone_help js_avatars
js_code js_correct_answer js_feedback_unavailable js_game_over js_grade
js_help js_help_5050 js_help_skip js_name js_next_question js_palette
js_percent js_percent_opponent js_position_opponent js_question_time
js_ranking_order js_sound js_wait_to_start js_wizard js_wrong_answer
""".split())
PREFIX = "languages/" + DOMAIN
LOCALES = ("el", "en_US")
INPUTS = frozenset([PREFIX + "-" + locale + ".po" for locale in LOCALES] + [PREFIX + ".pot"])
RUNTIME = "generated/languages/"


def records(data):
    """Parse UTF-8 singular context-free PO, preserving comments and wrapping.

    Fail closed for unsupported records, duplicates and ambiguous syntax
    rather than silently dropping a translator's work.
    """
    text = data.decode("utf-8-sig").replace("\r\n", "\n")
    result = {}
    pending = []
    for block in re.split(r"\n[ \t]*\n", text.strip()):
        if not block.strip():
            continue
        block = block.strip()
        lines = block.splitlines()
        values = {}
        current = None
        for line in lines:
            if line.startswith("#"):
                if line.startswith("#~") or (line.startswith("#,") and "fuzzy" in line[2:].split(",")):
                    raise ValueError("Obsolete/fuzzy PO records require review")
                if line.startswith("#,") and re.search(r"\bfuzzy\b", line[2:]):
                    raise ValueError("Fuzzy PO records require review")
                continue
            match = re.fullmatch(r'(msgid|msgstr)\s+(".*")', line)
            if match:
                current = match[1]
                if current in values:
                    raise ValueError("Duplicate field in PO record")
                values[current] = json.loads(match[2])
            elif current and line.startswith('"'):
                values[current] += json.loads(line)
            else:
                raise ValueError("Unsupported PO syntax (only singular context-free entries): " + line[:100])
        if not values:
            pending.append(block)
            continue
        if set(values) != {"msgid", "msgstr"}:
            raise ValueError("Incomplete PO record")
        key, value = values["msgid"], values["msgstr"]
        if key in result or "\0" in key or "\0" in value or "\x04" in key:
            raise ValueError("Duplicate or invalid PO message ID: " + key)
        result[key] = (value, "\n\n".join([*pending, block]))
        pending.clear()
    if pending or "" not in result or next(iter(result)) != "":
        raise ValueError("PO must start with exactly one header; no detached trailing comments")
    if "charset=UTF-8" not in result[""][0]:
        raise ValueError("PO header must declare UTF-8")
    return result


def render(entries):
    return ("\n\n".join(record for _, record in entries.values()) + "\n").encode()


def mo_compile(entries):
    """Deterministic GNU MO revision 0; untranslated entries use gettext fallback."""
    keys = sorted((key.encode(), value.encode()) for key, (value, _) in entries.items() if not key or value)
    count = len(keys)
    offset = 28 + count * 16
    ids, values = bytearray(), bytearray()
    itable, vtable = [], []
    for key, _ in keys:
        itable.append((len(key), offset + len(ids)))
        ids.extend(key + b"\0")
    for _, value in keys:
        vtable.append((len(value), offset + len(ids) + len(values)))
        values.extend(value + b"\0")
    out = (struct.pack("<7I", 0x950412de, 0, count, 28, 28+8*count, 0, 0)
           + b"".join(struct.pack("<2I", *x) for x in itable + vtable) + ids + values)
    parsed = gettext.GNUTranslations(io.BytesIO(out))
    if parsed._catalog != {k.decode(): v.decode() for k,v in keys}:
        raise ValueError("Generated MO does not match PO")
    return bytes(out)


def relocate(result, relocated, native_inputs=None):
    """Split the three editable sources, then move/build all runtime catalogs."""
    native_inputs = native_inputs or {}
    if not INPUTS <= result.keys():
        raise ValueError("Incomplete reviewed language catalog")
    merged = {}
    for rel in sorted(INPUTS):
        reviewed = records(result[rel])
        shared = {k:v for k,v in reviewed.items() if k in MOODLE_KEYS}
        if rel.endswith(".po") and set(shared) != MOODLE_KEYS:
            raise ValueError("Missing reviewed Moodle translation: " + rel)
        native = {k:v for k,v in reviewed.items() if k not in MOODLE_KEYS}
        if rel in native_inputs:
            native_bytes = native_inputs[rel]
            native = records(native_bytes)
            overlap = MOODLE_KEYS & native.keys()
            if overlap:
                raise ValueError("Moodle-owned keys in native PO: " + ", ".join(sorted(overlap)))
        else:
            native_bytes = render(native)
        complete = {**native, **shared}
        if rel.endswith(".pot"):
            # The old POT lacked this shared key, although both POs use it.
            if "js_feedback_unavailable" not in complete:
                complete["js_feedback_unavailable"] = ("", 'msgid "js_feedback_unavailable"\nmsgstr ""')
            if any(v for k,(v,_) in complete.items() if k):
                raise ValueError("POT message translations must be empty")
        result[rel] = native_bytes
        dest = "generated/" + rel
        result[dest] = render(complete)
        relocated[rel] = dest
        merged[rel] = complete
    for rel in list(result):
        if not rel.startswith("languages/") or rel in INPUTS:
            continue
        if not rel.startswith(PREFIX + "-"):
            raise ValueError("Unexpected reviewed language file: " + rel)
        suffix = rel[len(PREFIX)+1:]
        locale = next((loc for loc in LOCALES if suffix.startswith((loc+"-",loc+"."))), None)
        if locale is None:
            raise ValueError("Unsupported reviewed locale: " + rel)
        entries = merged[PREFIX+"-"+locale+".po"]
        data = result.pop(rel)
        if rel.endswith(".mo"):
            data = mo_compile(entries)
        elif rel.endswith(".json"):
            blob = json.loads(data)
            for messages in blob["locale_data"].values():
                for key in messages:
                    if key:
                        if key not in entries:
                            raise ValueError("Translation missing for registered script key: " + key)
                        messages[key] = [entries[key][0] or key]
            if json.loads(data) != blob:
                data = (json.dumps(blob, ensure_ascii=False, indent=2)+"\n").encode()
        else:
            raise ValueError("Unexpected reviewed language file: " + rel)
        dest = "generated/" + rel
        if dest in result:
            raise ValueError("Generated language destination collision: " + dest)
        result[dest] = data
        # Record the reviewed adapter path -> final output for packaging/reporting.
        previous = next((old for old,new in relocated.items() if new == rel), rel)
        relocated[previous] = dest
    main = "octopus-learning-games.php"
    if main in result:
        for old,new in (
            (b"Domain Path: /languages", b"Domain Path: /generated/languages"),
            (b". '/languages'", b". '/generated/languages'"),
            (b"'languages/octopus-learning-games-en_US-", b"'generated/languages/octopus-learning-games-en_US-"),
            (b". 'languages';", b". 'generated/languages';"),
        ):
            if result[main].count(old) != 1:
                raise ValueError("Unexpected translation path in WordPress entry point: " + old.decode())
            result[main] = result[main].replace(old,new,1)
