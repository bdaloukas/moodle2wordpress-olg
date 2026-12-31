"""Conservative PHP drafts, not an authorization or REST implementation.

Keep Moodle copyright, unknown imports and security checks. Never remove a line
merely because it mentions require_capability or a Moodle-specific API.
"""
from __future__ import annotations

import re
from .bridge_config import PHP_MAP, DOMAIN

CLASS_MAP = {
    "mmogame": "MmoGame",
    "mmogame_database": "MmoGame_Database",
    "mmogame_database_moodle": "MmoGame_Database_WordPress",
    "mmogame_qbank": "MmoGame_Qbank",
    "mmogame_selection": "MmoGame_Selection",
    "mmogame_selection_irt": "MmoGame_Selection_Irt",
    "mmogame_selection_heuristic": "MmoGame_Selection_Heuristic",
    "mmogame_mode_aduel": "MmoGame_Mode_Aduel",
    "mmogametype_quiz": "MmoGame_Quiz",
    "mmogametype_quiz_alone": "MmoGame_Quiz_Alone",
    "mmogametype_quiz_aduel": "MmoGame_Quiz_Aduel",
    "mmogametype_quiz_split": "MmoGame_Quiz_Split",
    "external_api": "MmoGame_External_Api",
    "external_single_structure": "MmoGame_External_Single_Structure",
    "external_multiple_structure": "MmoGame_External_Multiple_Structure",
    "external_function_parameters": "MmoGame_External_Function_Parameters",
    "external_value": "MmoGame_External_Value",
    "coding_exception": "MmoGame_Invalid_Parameter_Exception",
    "invalid_parameter_exception": "MmoGame_Invalid_Parameter_Exception",
    "restricted_context_exception": "MmoGame_Restricted_Context_Exception",
    "SQL_PARAMS_QM": "1",
}
for src, dst in PHP_MAP.items():
    if "/external/" in src or src.startswith("classes/external/"):
        CLASS_MAP[src.rsplit("/", 1)[-1][:-4]] = "_".join(
            part.capitalize() if part != "mmogame" else "MmoGame"
            for part in dst.rsplit("/", 1)[-1][len("class-"):-4].split("-")
        )

TOKEN = re.compile(
    r"(?P<protected>//[^\n]*|/\*[\s\S]*?\*/|\#[^\n]*|'(?:\\.|[^'\\])*'|\"(?:\\.|[^\"\\])*\"|\$[A-Za-z_][A-Za-z0-9_]*)"
    r"|(?P<name>\\?[A-Za-z_][A-Za-z0-9_]*(?:\\[A-Za-z_][A-Za-z0-9_]*)*)"
)
IMPORT = re.compile(r"^\s*use\s+([^;\n]+);[ \t]*$", re.M)
NAMESPACE = re.compile(r"^\s*namespace\s+(?:mod_mmogame|mmogametype_quiz)(?:\\\w+)*\s*;[ \t]*$", re.M)
MOODLE_MARKERS = {
    "legacy_access": "Moodle access/locking layer must have a WordPress equivalent",
    "type_registry": "New Moodle type registry has no verified WordPress adapter",
    "require_capability": "Capability check retained; map to WordPress permission checks",
    "validate_context": "Moodle context validation retained",
    "get_coursemodule_from_instance": "Moodle course context",
    "require_login": "Moodle authentication must be ported",
    "question_pool": "New Moodle question pool interface",
    "MOODLE_INTERNAL": "Moodle-only direct access guard",
    "get_config": "Moodle configuration API",
    "self::get_ip": "Moodle IP collection needs privacy review",
    "get_string": "Moodle localization call needs porting",
    "PARAM_": "Moodle parameter constant needs verification",
}


def convert_php(text: str, source_rel: str) -> tuple[str, list[str]]:
    """Produce a draft only; all PHP plans require manual integration review."""
    notes = ["PHP draft: verify WordPress adapters, interface signatures, authorization and data model."]
    if "/external/" in source_rel:
        notes.append("REST handler is protected: port parameters, session tokens, nonce and permissions manually.")
    if "<<<" in text:
        return text, notes + ["Heredoc/nowdoc: left source unchanged to avoid unsafe lexical edits."]
    names = dict(CLASS_MAP)
    # The same basename can occur in different Moodle namespaces: mapping
    # applies only to files in the explicit registry above.
    def strip_import(match):
        spec = match[1].strip()
        short = spec.rsplit("\\", 1)[-1].lstrip("\\")
        if short in names or short in {"stdClass", "Exception", "Throwable"}:
            return ""
        notes.append("Unmapped import retained: " + spec)
        return match[0]

    text = NAMESPACE.sub("\n", text, count=1)
    text = IMPORT.sub(strip_import, text)

    def convert_token(match):
        token = match[0]
        if match["protected"] is not None:
            return token
        name = token.lstrip("\\")
        short = name.rsplit("\\", 1)[-1]
        if short in names and ("\\" not in name or name.startswith(("mod_mmogame\\", "mmogametype_quiz\\", "core_external\\"))):
            return names[short]
        if name.startswith("PARAM_"):
            return "MMOGAME_TYPE_" + name[len("PARAM_"):]
        if name in {"VALUE_REQUIRED", "VALUE_OPTIONAL", "VALUE_DEFAULT"}:
            return "MMOGAME_VALUE_IS_" + name[len("VALUE_"):]
        # Change only a standalone function call; not a method, string or declaration.
        before = text[:match.start()].rstrip()
        after = text[match.end():].lstrip()
        if after.startswith("(") and not before.endswith(("->", "::", "function")):
            return {"rand": "wp_rand", "mt_rand": "wp_rand", "unlink": "wp_delete_file"}.get(name, token)
        return token

    text = TOKEN.sub(convert_token, text)
    # Do not delete the original Moodle access guard: the draft is intentionally
    # not runnable until it is reviewed and adapted.
    for marker, message in MOODLE_MARKERS.items():
        if marker in text:
            notes.append(message)
    return text, list(dict.fromkeys(notes))
