"""Generate review-only dbDelta installers from Moodle XMLDB.

No SQL is executed. Do not silently install tables or change DB versions.
"""
from __future__ import annotations

import argparse
from pathlib import Path
import re
import xml.etree.ElementTree as ET

IDENTIFIER = re.compile(r"[A-Za-z_][A-Za-z0-9_]*\Z")
IGNORED_TABLES = {"mmogame_as_irt_key", "mmogame_as_irt_queries", "mmogame_as_irt_ausers"}
IGNORED_FIELDS = {
    "mmogame": {"course", "intro", "introformat", "pin", "language"},
    "mmogame_aa_users": {"lastip"},
    "mmogame_aa_grades": {"thetafull"},
    "mmogame_aa_states": {"param1"},
    "mmogame_as_irt": {"irtrank", "difficultyfull"},
}


def identifier(value: str) -> str:
    if not IDENTIFIER.fullmatch(value):
        raise ValueError(f"Invalid SQL identifier: {value!r}")
    return value


def php_literal(text: str) -> str:
    return "'" + text.replace("\\", "\\\\").replace("'", "\\'") + "'"


def field_sql(field: ET.Element) -> str:
    name = identifier(field.attrib["NAME"])
    kind = field.attrib["TYPE"].lower()
    length = field.get("LENGTH", "")
    if kind == "char":
        size = int(length or 255)
        if not 1 <= size <= 65535:
            raise ValueError(f"Invalid char length for {name}: {size}")
        sql = f"varchar({size})"
    elif kind == "number":
        if "," in length:
            precision, scale = map(int, length.split(","))
        else:
            precision, scale = int(length or 10), int(field.get("DECIMALS", "2"))
        if not 1 <= precision <= 65 or not 0 <= scale <= min(precision, 30):
            raise ValueError(f"Invalid decimal precision for {name}")
        sql = f"decimal({precision},{scale})"
    else:
        types = {"int": "bigint", "text": "longtext", "float": "double",
                 "binary": "longblob", "datetime": "datetime"}
        if kind not in types:
            raise ValueError(f"Unsupported field type: {kind}")
        sql = types[kind]
    if field.get("SEQUENCE", "").lower() == "true":
        if kind != "int":
            raise ValueError(f"Sequence requires an integer: {name}")
        return f"{name} {sql} unsigned NOT NULL AUTO_INCREMENT"
    sql = f"{name} {sql} {'NOT NULL' if field.get('NOTNULL', '').lower() == 'true' else 'NULL'}"
    default = field.get("DEFAULT")
    if default is not None:
        if kind in {"int", "number", "float"}:
            if not re.fullmatch(r"[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?", default):
                raise ValueError(f"Invalid numeric default: {name}={default}")
        else:
            if "\x00" in default or "\n" in default or "\r" in default:
                raise ValueError(f"Unsupported multiline/control default: {name}")
            default = "'" + default.replace("\\", "\\\\").replace("'", "''") + "'"
        sql += " DEFAULT " + default
    return sql


def parse_xml_tables(xml_path: Path) -> tuple[list[dict], list[str]]:
    root = ET.parse(xml_path).getroot()
    tables, notes = [], []
    seen = set()
    for table in root.iter("TABLE"):
        name = identifier(table.attrib["NAME"])
        if name in seen:
            raise ValueError(f"Duplicate table {name} in {xml_path}")
        seen.add(name)
        if name in IGNORED_TABLES:
            notes.append(f"{name}: omitted by legacy WordPress schema policy")
            continue
        omitted = IGNORED_FIELDS.get(name, set())
        fields = {}
        for field in table.findall("./FIELDS/FIELD"):
            col = identifier(field.attrib["NAME"])
            if col in fields:
                raise ValueError(f"{name}: duplicate field {col}")
            if col in omitted:
                notes.append(f"{name}.{col}: omitted by legacy WordPress schema policy")
                continue
            fields[col] = field_sql(field)
        keys = []
        has_pk = False
        key_names = set()
        for key in list(table.findall("./KEYS/KEY")) + list(table.findall("./INDEXES/INDEX")):
            raw_name = key.attrib["NAME"]
            key_name = identifier(raw_name.strip())
            if raw_name != key_name:
                notes.append(f"{name}: normalized surrounding whitespace in index name {raw_name!r}")
            columns = [identifier(col.strip()) for col in key.attrib["FIELDS"].split(",")]
            key_type = key.get("TYPE", "index").lower()
            if not set(columns) <= fields.keys():
                if key_type == "primary":
                    raise ValueError(f"{name}: primary key references omitted or missing fields")
                notes.append(f"{name}.{key_name}: index omitted, references missing/omitted columns {columns}")
                continue
            cols = ", ".join(columns)
            if key_type == "primary":
                if has_pk:
                    raise ValueError(f"{name}: multiple primary keys")
                keys.append(f"PRIMARY KEY  ({cols})")
                has_pk = True
                continue
            if key_name in key_names:
                raise ValueError(f"{name}: duplicate key/index {key_name}")
            key_names.add(key_name)
            if key_type.startswith("foreign"):
                notes.append(f"{name}.{key_name}: foreign relationship needs manual review (index only)")
            unique = key_type in {"unique", "foreign-unique"} or key.get("UNIQUE", "").lower() == "true"
            keys.append(f"{'UNIQUE KEY' if unique else 'KEY'} {key_name} ({cols})")
        if not fields or not has_pk:
            raise ValueError(f"{name}: missing fields or primary key")
        tables.append({"name": name, "fields": list(fields.values()), "keys": keys})
    return tables, notes


def render_installer(tables: list[dict], function: str) -> str:
    identifier(function)
    lines = ["<?php", "/**", " * Review-only WordPress schema generated from Moodle XMLDB.",
             " * @package OctopusLearningGames", " */", "defined( 'ABSPATH' ) || exit;", "",
             f"function {function}() {{", "\tglobal $wpdb;",
             "\trequire_once ABSPATH . 'wp-admin/includes/upgrade.php';",
             "\t$charset_collate = $wpdb->get_charset_collate();", ""]
    for table in tables:
        name = table["name"]
        prefix = "\n\t\t".join(["("] + [line + "," for line in table["fields"] + table["keys"]])
        prefix = prefix.rstrip(",") + "\n\t)"
        lines.extend([f"\t$table = $wpdb->prefix . '{name}';",
                      "\t$sql = 'CREATE TABLE ' . $table . ' ' . "
                      + php_literal(prefix) + " . ' ' . $charset_collate . ';';",
                      "\tdbDelta( $sql );", ""])
    return "\n".join(lines + ["}", ""])


def installers(source: Path):
    """Yield target, original XML, draft text, warnings and table count."""
    seen_tables = set()
    inputs = []
    main = source / "db/install.xml"
    if not main.is_file():
        raise FileNotFoundError(main)
    inputs.append((main, "db/install-main.php", "mmogame_install_tables"))
    for path in sorted((source / "type").glob("*/db/install.xml")):
        name = identifier(path.parents[1].name)
        inputs.append((path, f"type/{name}/db/install.php", f"mmogame_install_tables_{name}"))
    for xml, out, func in inputs:
        if xml.is_symlink() or not xml.resolve().is_relative_to(source.resolve()):
            raise ValueError(f"Unsafe XML input: {xml}")
        tables, notes = parse_xml_tables(xml)
        for t in tables:
            if t["name"] in seen_tables:
                raise ValueError(f"Duplicate table across installers: {t['name']}")
            seen_tables.add(t["name"])
        yield out, xml.relative_to(source).as_posix(), render_installer(tables, func), notes, len(tables)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--source", type=Path, required=True)
    parser.add_argument("--destination", type=Path, required=True, help="New empty review folder")
    args = parser.parse_args()
    from .bridge_common import require_disjoint, safe_path
    require_disjoint(args.source, args.destination)
    args.destination.mkdir(parents=True, exist_ok=False)
    for rel, xml, content, notes, count in installers(args.source):
        target = safe_path(args.destination, rel)
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_text(content, encoding="utf-8")
        print(f"{xml}: {count} tables -> {rel}")
        for note in notes:
            print("  " + note)


if __name__ == "__main__":
    main()
