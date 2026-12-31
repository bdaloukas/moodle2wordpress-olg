"""Non-destructive PO and WordPress per-handle JSON generation.

Existing WordPress translations take priority. Append missing keys rather than
rebuild hand-edited sections or rename files over existing translations.
"""
from __future__ import annotations

import json
import re
from pathlib import Path
from .bridge_config import DOMAIN, JS_HANDLES

PHP_STR = re.compile(r"""\$string\[\s*['"](?P<key>[^'"]+)['"]\s*\]\s*=\s*(?P<quote>['"])(?P<value>(?:\\.|(?!\2).)*)\2\s*;""", re.S)
JS_KEY = re.compile(r"""wp\.i18n\.__\(\s*(['"])(?P<key>[^'"]+)\1\s*,\s*['"](?:mmogame|octopus-learning-games)['"]\s*\)""")


def read_moodle(path: Path) -> dict[str, str]:
    if not path.is_file():
        return {}
    values = {}
    for match in PHP_STR.finditer(path.read_text(encoding="utf-8-sig")):
        value = match["value"]
        if match["quote"] == "'":
            value = re.sub(r"\\(['\\])", r"\1", value)
        else:
            value = re.sub(r'\\(["\\$nrt])', lambda m: {"n":"\n", "r":"\r", "t":"\t"}.get(m[1], m[1]), value)
        values[match["key"]] = value
    return values


def singular_po(content: str) -> dict[str, str]:
    """Parse singular, context-free messages; leave other PO data untouched."""
    entries = {}
    for block in re.split(r"\n[ \t]*\n", content):
        if re.search(r"^msgctxt\s|^msgid_plural\s", block, re.M):
            continue
        current = None
        values = {"msgid": "", "msgstr": ""}
        for line in block.splitlines():
            match = re.match(r'^(msgid|msgstr)\s+(".*")$', line)
            if match:
                current = match[1]
                values[current] = json.loads(match[2])
            elif current and line.startswith('"'):
                values[current] += json.loads(line)
            elif not line.startswith("#"):
                current = None
        if values["msgid"]:
            entries[values["msgid"]] = values["msgstr"]
    return entries


def quote(text: str) -> str:
    return json.dumps(text, ensure_ascii=False)


def proposals(source: Path, target: Path, js_texts: dict[str, str]):
    refs = {}
    per_script = {}
    for rel, text in js_texts.items():
        keys = set()
        for match in JS_KEY.finditer(text):
            key = match["key"]
            keys.add(key)
            refs.setdefault(key, set()).add(f"{rel}:{text.count(chr(10), 0, match.start())+1}")
        per_script[rel] = keys
    if not refs:
        return
    for lang, locale in (("en", "en_US"), ("el", "el")):
        main_path = source / f"lang/{lang}/mmogame.php"
        quiz_path = source / f"type/quiz/lang/{lang}/mmogametype_quiz.php"
        english = read_moodle(source / "lang/en/mmogame.php")
        english_quiz = read_moodle(source / "type/quiz/lang/en/mmogametype_quiz.php")
        localized = read_moodle(main_path)
        localized_quiz = read_moodle(quiz_path)
        conflicts = {k for a, b in ((english, english_quiz), (localized, localized_quiz))
                     for k in a.keys() & b.keys() if a[k] != b[k] and k in refs}
        for key, value in english_quiz.items():
            english.setdefault(key, value)
        for key, value in localized_quiz.items():
            localized.setdefault(key, value)
        rel = f"languages/{DOMAIN}-{locale}.po"
        path = target / rel
        content = path.read_text(encoding="utf-8-sig") if path.is_file() else (
            'msgid ""\nmsgstr ""\n' + quote("Language: "+locale+"\n") + "\n" +
            quote("Content-Type: text/plain; charset=UTF-8\n") + "\n" + quote("X-Domain: "+DOMAIN+"\n") + "\n")
        existing = singular_po(content)
        new_keys = sorted(set(refs) - set(existing))
        missing = [key for key in new_keys if key not in localized and key not in english]
        notes = [f"Missing Moodle translation: {key}" for key in missing]
        notes += [f"Conflicting Moodle translation key: {key}; prefer existing WP or core value" for key in sorted(conflicts)]
        if new_keys:
            additions = []
            for key in new_keys:
                value = localized.get(key) or english.get(key) or key
                additions.extend([*(f"#: {ref}" for ref in sorted(refs[key])),
                                  "msgid " + quote(key), "msgstr " + quote(value), ""])
            content = content.rstrip() + "\n\n# Added by python-olg (new JavaScript keys only)\n\n" + "\n".join(additions) + "\n"
        yield rel, content, notes
        for js_rel, keys in per_script.items():
            if not keys or js_rel not in JS_HANDLES:
                continue
            handle = JS_HANDLES[js_rel]
            json_rel = f"languages/{DOMAIN}-{locale}-{handle}.json"
            existing_json = target / json_rel
            blob = json.loads(existing_json.read_text(encoding="utf-8-sig")) if existing_json.is_file() else {
                "translation-revision-date": "", "generator": "python-olg",
                "domain": DOMAIN, "locale_data": {"messages": {
                    "": {"domain": DOMAIN, "lang": locale, "plural-forms": "nplurals=2; plural=(n != 1);"}
                }}}
            # Jed exports can use the actual text-domain rather than "messages".
            loc = blob.setdefault("locale_data", {})
            message_map = loc.get("messages", loc.get(DOMAIN))
            if message_map is None:
                message_map = loc["messages"] = {"": {"domain": DOMAIN, "lang": locale}}
            for key in sorted(keys):
                if key in existing and existing[key]:
                    message_map[key] = [existing[key]]
                elif key not in message_map:
                    message_map[key] = [localized.get(key) or english.get(key) or key]
            blob["domain"] = DOMAIN
            yield json_rel, json.dumps(blob, ensure_ascii=False, indent=2) + "\n", []
