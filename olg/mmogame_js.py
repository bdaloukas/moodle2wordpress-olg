import re
from pathlib import Path


MODULE_TO_GLOBAL = {
    "mmogame/mmogame": "window.MMOGAME.MmoGame",
    "mmogame/mmogameui": "window.MMOGAME.MmoGameUI",
    "mmogame/mmogamesplit": "window.MMOGAME.MmoGameSplit",

    "mmogame_quiz/mmogame_quiz": "window.MMOGAME.quiz.MmoGame_Quiz",
    "mmogame_quiz/mmogametypequiz": "window.MMOGAME.quiz.MmoGame_Quiz",
    "mmogame_quiz/mmogame_quiz_alone": "window.MMOGAME.quiz.MmoGame_Quiz_Alone",
    "mmogame_quiz/mmogame_quiz_split": "window.MMOGAME.MmoGameSplit",
    "mmogame_quiz/mmogame_quiz_aduel": "window.MMOGAME.quiz.MmoGame_Quiz_Aduel",
}

CLASS_RENAMES = {
    "MmoGameTypeSplit": "MmoGameSplit",
    "MmoGameTypeQuiz": "MmoGame_Quiz",
    "MmoGameTypeQuizAlone": "MmoGame_Quiz_Alone",
    "MmoGameTypeQuizSplit": "MmoGame_Quiz_Split",
    "MmoGameTypeQuizAduel": "MmoGame_Quiz_Aduel",
    "MmoGameQuizSplit": "MmoGame_Quiz_Split",
}

CLASS_EXPORTS = {
    "MmoGame": "window.MMOGAME.MmoGame",
    "MmoGameUI": "window.MMOGAME.MmoGameUI",
    "MmoGameSplit": "window.MMOGAME.MmoGameSplit",

    "MmoGame_Quiz": "window.MMOGAME.quiz.MmoGame_Quiz",
    "MmoGame_Quiz_Alone": "window.MMOGAME.quiz.MmoGame_Quiz_Alone",
    "MmoGame_Quiz_Split": "window.MMOGAME.quiz.MmoGame_Quiz_Split",
    "MmoGame_Quiz_Aduel": "window.MMOGAME.quiz.MmoGame_Quiz_Aduel",
}

EXTENDS_GLOBALS = {
    "MmoGame": "window.MMOGAME.MmoGame",
    "MmoGameUI": "window.MMOGAME.MmoGameUI",
    "MmoGameSplit": "window.MMOGAME.MmoGameSplit",

    "MmoGame_Quiz": "window.MMOGAME.quiz.MmoGame_Quiz",
    "MmoGame_Quiz_Alone": "window.MMOGAME.quiz.MmoGame_Quiz_Alone",
    "MmoGame_Quiz_Split": "window.MMOGAME.quiz.MmoGame_Quiz_Split",
    "MmoGame_Quiz_Aduel": "window.MMOGAME.quiz.MmoGame_Quiz_Aduel",
}


def convert_mmogame_js(destination_dir: str) -> None:
    root = Path(destination_dir)

    if not root.exists():
        raise FileNotFoundError(root)
    if not root.is_dir():
        raise NotADirectoryError(root)

    total = changed = converted_define = removed_comments = skipped = 0

    for path in root.rglob("*.js"):
        total += 1
        result = convert_file(path)

        changed += int(result["changed"])
        converted_define += int(result["define_converted"])
        removed_comments += int(result["removed_initial_comments"])
        skipped += int(result["skipped_already_converted"])

        print(
            f"{path.relative_to(root)} | "
            f"changed={result['changed']} | "
            f"removed_initial_comments={result['removed_initial_comments']} | "
            f"define_converted={result['define_converted']} | "
            f"skipped_already_converted={result['skipped_already_converted']}"
        )

    print("----")
    print(f"JS files checked: {total}")
    print(f"JS files changed: {changed}")
    print(f"Initial comment headers removed: {removed_comments}")
    print(f"AMD define wrappers converted: {converted_define}")
    print(f"Already converted files skipped: {skipped}")


def convert_file(path: Path) -> dict:
    old = path.read_text(encoding="utf-8")
    text = old

    if "(function(window, document, wp)" in text:
        # Already converted files must normally be skipped, but older converted
        # outputs may still contain Moodle Ajax.call blocks. In that case, fix
        # only those blocks without reconverting the whole file.
        if "require(['core/ajax']" in text or 'require(["core/ajax"]' in text or "Ajax.call" in text:
            text = fix_quiz_split_ajax_methods(text)
            text = fix_remaining_moodle_ajax_methods(text)
            text = fix_specific_feedback_ajax(text)
            text = ensure_call_external_method(text)
            text = text.replace("})(window, document, wp);", "})(window, document, window.wp);")

            if text != old:
                path.write_text(text, encoding="utf-8", newline="")

            return {
                "changed": text != old,
                "removed_initial_comments": False,
                "define_converted": False,
                "skipped_already_converted": False,
            }

        return {
            "changed": False,
            "removed_initial_comments": False,
            "define_converted": False,
            "skipped_already_converted": True,
        }

    removed_initial_comments = False  # Preserve copyright and licence notices.

    text = normalize_project_names(text)
    text = normalize_license(text)
    # Keep diagnostics; removing code is not part of platform conversion.
    text = convert_string_helpers(text)
    text = remove_get_string_methods(text)
    text = fix_asset_paths(text)
    text = rename_classes(text)
    text = fix_known_inheritance_rules(text)

    text, define_converted = convert_amd_define_to_iife(text)

    text = rename_classes(text)
    text = fix_known_inheritance_rules(text)
    text = ensure_extends_globals(text)
    text = remove_wrong_split_parent_const(text)
    text = fix_quiz_split_ajax_methods(text)
    text = fix_remaining_moodle_ajax_methods(text)
    text = fix_specific_feedback_ajax(text)
    text = ensure_call_external_method(text)
    text = ensure_export_for_first_class(text)
    text = text.replace("})(window, document, wp);", "})(window, document, window.wp);")
    
    text = text.replace('* @package\n', '* @package MmoGame\n')
    text = text.replace('item.style.left = sp.answersLeft + "px";', 'item.style.left = (sp.answersLeft + 2 * this.padding) + "px";');
    text = text.replace("elem.style.left = `${leftLabel}px`;", "elem.style.left = `${leftLabel + 2 * this.padding}px`;");
    
    text = text.replace('@package MMOGame', '@package MmoGame');
    text = text.replace('@package mmogame', '@package MmoGame');
    
    text = text.replace('const definitionDiv = this.createDOMElement(\n', 'width -= this.padding\n            const definitionDiv = this.createDOMElement(\n');
    
    text = text.replace(' (e.g., "moodle" or "guid")', ' (e.g., "WordPress" or "guid")')
    
    text = text.replace( 'Moodle Web Service', 'the MMO Game REST endpoint')
    text = text.replace( "Moodle's AJAX API", 'the MMO Game REST endpoint')

    if text != old:
        path.write_text(text, encoding="utf-8", newline="")

    return {
        "changed": text != old,
        "removed_initial_comments": removed_initial_comments,
        "define_converted": define_converted,
        "skipped_already_converted": False,
    }


def remove_initial_line_comments(text: str) -> tuple[str, bool]:
    original = text
    text = text.lstrip("\ufeff")
    lines = text.splitlines(keepends=True)
    index = 0

    while index < len(lines):
        stripped = lines[index].strip()

        if stripped == "":
            index += 1
            continue

        if stripped.startswith("//"):
            index += 1
            continue

        break

    new_text = "".join(lines[index:]).lstrip()
    return new_text, new_text != original


def normalize_project_names(text: str) -> str:
    text = text.replace("mod_mmogame", "mmogame")
    text = text.replace("mmogametype_quiz", "mmogame_quiz")

    text = text.replace("define([''], function()", "define([], function()")
    text = text.replace('define([""], function()', "define([], function()")

    text = text.replace(
        "define(['mmogame/mmogame', ''], function(MmoGame)",
        "define(['mmogame/mmogame'], function(MmoGame)"
    )
    text = text.replace(
        'define(["mmogame/mmogame", ""], function(MmoGame)',
        'define(["mmogame/mmogame"], function(MmoGame)'
    )

    return text


def normalize_license(text: str) -> str:
    return re.sub(
        r"https?://www\.gnu\.org/copyleft/gpl\.html\s+GNU\s+GPL\s+v2\s+or\s+later",
        "GPL-2.0-or-later",
        text
    )


def remove_console_logs(text: str) -> str:
    return re.sub(r"^\s*console\.log\s*\([^;]*\);\s*$", "", text, flags=re.MULTILINE)


def convert_string_helpers(text: str) -> str:
    text = re.sub(r"this\.getStringT\(\s*['\"]([^'\"]+)['\"]\s*\)", r"wp.i18n.__('\1', 'mmogame')", text)
    text = re.sub(r"this\.getStringM\(\s*['\"]([^'\"]+)['\"]\s*\)", r"wp.i18n.__('\1', 'mmogame')", text)
    return text


def remove_get_string_methods(text: str) -> str:
    """
    Removes only the old Moodle getStringT/getStringM method.

    Important:
    This regex is intentionally specific. The previous generic regex could remove
    a very large part of the class, because it matched from an earlier JSDoc block
    up to getStringM().
    """
    pattern_with_doc = r"""
    \n[ \t]*/\*\*\s*\n
    [ \t]*\*[ \t]+Retrieves\ localized\ strings\.\s*\n
    (?:[ \t]*\*.*\n)*?
    [ \t]*\*/\s*\n
    [ \t]*getString[TM]\s*\(\s*name\s*\)\s*\{\s*
    [ \t]*return\s+M\.util\.get_string\s*\(\s*name\s*,\s*['\"][^'\"]+['\"]\s*\)\s*;\s*
    [ \t]*\}\s*
    """

    text = re.sub(
        pattern_with_doc,
        "\n",
        text,
        flags=re.MULTILINE | re.VERBOSE
    )

    pattern_without_doc = r"""
    \n[ \t]*getString[TM]\s*\(\s*name\s*\)\s*\{\s*
    [ \t]*return\s+M\.util\.get_string\s*\(\s*name\s*,\s*['\"][^'\"]+['\"]\s*\)\s*;\s*
    [ \t]*\}\s*
    """

    text = re.sub(
        pattern_without_doc,
        "\n",
        text,
        flags=re.MULTILINE | re.VERBOSE
    )

    return text


def fix_asset_paths(text: str) -> str:
    text = re.sub(r"(?<!pluginUrl \+ )'assets/([^']+\.svg)'", r"window.MMOGAME.pluginUrl + 'assets/\1'", text)
    text = re.sub(r'src="assets/([^"]+\.svg)"', r'src="${window.MMOGAME.pluginUrl}assets/\1"', text)
    text = text.replace("'assets/avatars/'", "window.MMOGAME.pluginUrl + 'assets/avatars/'")
    
    text = text.replace("const dirassets = '';", "const dirassets = window.MMOGAME.pluginUrl")
    return text


def rename_classes(text: str) -> str:
    for old, new in CLASS_RENAMES.items():
        text = re.sub(rf"\bclass\s+{re.escape(old)}\b", f"class {new}", text)
        text = re.sub(rf"\bextends\s+{re.escape(old)}\b", f"extends {new}", text)
    return text


def convert_amd_define_to_iife(text: str) -> tuple[str, bool]:
    parsed = parse_amd_define(text)

    if parsed is None:
        return text, False

    prefix, deps, params, body, suffix = parsed

    cleaned_suffix = remove_stray_global_exports(suffix).strip()
    if cleaned_suffix:
        return text, False

    body = body.strip()

    body = re.sub(r"^\s*return\s+class\s+([A-Za-z_$][\w$]*)", r"class \1", body, count=1)
    body = re.sub(r"\n\s*};\s*$", "\n}", body, count=1)
    body = rename_classes(body)
    body = fix_known_inheritance_rules(body)

    class_name = detect_first_class(body)
    namespace = CLASS_EXPORTS.get(class_name)

    dependency_lines = []
    needs_quiz_namespace = namespace is not None and namespace.startswith("window.MMOGAME.quiz.")

    if len(deps) != len(params):
        return text, False

    for dep, param in zip(deps, params):
        dep = dep.replace("mod_mmogame", "mmogame")
        dep = dep.replace("mmogametype_quiz", "mmogame_quiz")

        global_name = MODULE_TO_GLOBAL.get(dep)
        if global_name:
            if global_name.startswith("window.MMOGAME.quiz."):
                needs_quiz_namespace = True
            if not param or not re.fullmatch(r"[A-Za-z_$][\w$]*", param):
                return text, False
            dependency_lines.append(f"    const {param} = {global_name};")
        else:
            return text, False

    header = [
        "(function(window, document, wp) {",
        "    'use strict';",
        "",
        "    window.MMOGAME = window.MMOGAME || {};",
    ]

    if needs_quiz_namespace:
        header.append("    window.MMOGAME.quiz = window.MMOGAME.quiz || {};")

    header.extend(dependency_lines)

    footer = []
    if namespace:
        footer.append("")
        footer.append(f"    {namespace} = {class_name};")

    footer.extend(["", "})(window, document, wp);", ""])

    converted = "\n".join(header)
    converted += "\n\n"
    converted += indent_block(body)
    converted += "\n"
    converted += "\n".join(footer)

    if prefix.strip():
        converted = prefix.rstrip() + "\n\n" + converted

    return converted, True


def parse_amd_define(text: str) -> tuple[str, list[str], list[str], str, str] | None:
    """
    Returns:
        prefix, deps, params, body, suffix

    Supports both AMD shapes:

        define([], function() {
            return class X {
                ...
            };
        });

    and files where the first balanced brace scan stops at the class closing brace.
    In that case, the remaining text begins with:
        ;
        });
    """
    match = re.search(
        r"define\s*\(\s*\[(?P<deps>[\s\S]*?)\]\s*,\s*function\s*\((?P<params>[^)]*)\)\s*\{",
        text,
        flags=re.DOTALL
    )

    if not match:
        return None

    prefix = text[:match.start()]
    deps = split_js_list(match.group("deps"))
    params = split_params(match.group("params"))

    opening_brace = match.end() - 1
    closing_brace = find_matching_js_brace(text, opening_brace)

    if closing_brace is None:
        return None

    after_brace = text[closing_brace + 1:]

    # Normal case: scanner found the closing brace of function(...) { ... }.
    wrapper_close = re.match(r"\s*\)\s*;\s*", after_brace)

    if wrapper_close:
        body = text[match.end():closing_brace]
        suffix = after_brace[wrapper_close.end():]
        return prefix, deps, params, body, suffix

    # Common `return class X { ... };` case:
    # scanner may stop at the class closing brace. Then after_brace starts with:
    #     ;
    #     });
    return_class_close = re.match(r"\s*;\s*}\s*\)\s*;\s*", after_brace)

    if return_class_close:
        body_end = closing_brace + 1

        # Include the semicolon after the returned class.
        semicolon_match = re.match(r"\s*;", after_brace)
        if semicolon_match:
            body_end = closing_brace + 1 + semicolon_match.end()

        body = text[match.end():body_end]
        suffix = after_brace[return_class_close.end():]
        return prefix, deps, params, body, suffix

    return None


def find_matching_js_brace(text: str, opening_brace: int) -> int | None:
    if opening_brace < 0 or opening_brace >= len(text) or text[opening_brace] != "{":
        return None

    depth = 0
    i = opening_brace
    state = "code"

    while i < len(text):
        ch = text[i]
        nxt = text[i + 1] if i + 1 < len(text) else ""

        if state == "code":
            if ch == "/" and nxt == "/":
                state = "line_comment"
                i += 2
                continue
            if ch == "/" and nxt == "*":
                state = "block_comment"
                i += 2
                continue
            if ch == "'":
                state = "single"
                i += 1
                continue
            if ch == '"':
                state = "double"
                i += 1
                continue
            if ch == "`":
                state = "template"
                i += 1
                continue
            if ch == "{":
                depth += 1
                i += 1
                continue
            if ch == "}":
                depth -= 1
                if depth == 0:
                    return i
                i += 1
                continue
            i += 1
            continue

        if state == "line_comment":
            if ch in "\r\n":
                state = "code"
            i += 1
            continue

        if state == "block_comment":
            if ch == "*" and nxt == "/":
                state = "code"
                i += 2
                continue
            i += 1
            continue

        if state == "single":
            if ch == "\\":
                i += 2
                continue
            if ch == "'":
                state = "code"
            i += 1
            continue

        if state == "double":
            if ch == "\\":
                i += 2
                continue
            if ch == '"':
                state = "code"
            i += 1
            continue

        if state == "template":
            if ch == "\\":
                i += 2
                continue
            if ch == "`":
                state = "code"
                i += 1
                continue
            # Treat ${...} as text for this project conversion. This avoids false brace counting
            # from nested template interpolations used only inside class methods.
            i += 1
            continue

    return None


def remove_stray_global_exports(text: str) -> str:
    return re.sub(
        r"^\s*window\.MMOGAME(?:\.quiz)?\.[A-Za-z_$][\w$]*\s*=\s*[A-Za-z_$][\w$]*\s*;\s*$",
        "",
        text,
        flags=re.MULTILINE
    )


def split_js_list(value: str) -> list[str]:
    if not value.strip():
        return []
    return [item.strip().strip("'\"") for item in value.split(",") if item.strip().strip("'\"")]


def split_params(value: str) -> list[str]:
    return [item.strip() for item in value.split(",") if item.strip()]


def detect_first_class(text: str) -> str | None:
    match = re.search(r"\bclass\s+([A-Za-z_$][\w$]*)", text)
    return match.group(1) if match else None


def replace_balanced_method(text: str, method_name: str, new_method_text: str) -> tuple[str, bool]:
    """
    Replaces a class method by name using JavaScript brace matching.
    """
    pattern = re.compile(
        rf"\n(?P<indent>[ \t]*)(?:async\s+)?{re.escape(method_name)}\s*\([^)]*\)\s*\{{"
    )

    match = pattern.search(text)
    if not match:
        return text, False

    start = match.start() + 1
    opening_brace = text.find("{", match.start())
    closing_brace = find_matching_js_brace(text, opening_brace)

    if closing_brace is None:
        return text, False

    return text[:start] + new_method_text.rstrip() + text[closing_brace + 1:], True



def fix_known_inheritance_rules(text: str) -> str:
    """
    Project-specific inheritance rules.

    Correct:
        MmoGame_Quiz_Alone extends MmoGame_Quiz
        MmoGame_Quiz_Aduel extends MmoGame_Quiz
        MmoGame_Quiz_Split extends MmoGameSplit

    The split game is not a subclass of MmoGame_Quiz.
    """
    text = re.sub(
        r"\bclass\s+MmoGame_Quiz_Alone\s+extends\s+[A-Za-z_$][\w$]*",
        "class MmoGame_Quiz_Alone extends MmoGame_Quiz",
        text
    )

    text = re.sub(
        r"\bclass\s+MmoGame_Quiz_Aduel\s+extends\s+[A-Za-z_$][\w$]*",
        "class MmoGame_Quiz_Aduel extends MmoGame_Quiz",
        text
    )

    text = re.sub(
        r"\bclass\s+MmoGame_Quiz_Split\s+extends\s+[A-Za-z_$][\w$]*",
        "class MmoGame_Quiz_Split extends MmoGameSplit",
        text
    )

    return text


def fix_quiz_split_ajax_methods(text: str) -> str:
    """
    Converts the two remaining Moodle AJAX methods in MmoGame_Quiz_Split to WordPress REST.

    Target methods:
        callGetAttemptsSplit()
        askNextQuestions(sp)
    """
    if "class MmoGame_Quiz_Split" not in text:
        return text

    new_call_get_attempts_split = """            async callGetAttemptsSplit() {
                let avatarids = [];
                const info = this.info;
                this.avatarfiles = [];

                const n = this.splits.length;
                for (let i = 0; i < n; i++) {
                    const sp = this.splits[i];
                    avatarids.push(sp.avatarid);
                    this.avatarfiles.push(info.avatars[this.gategetavatar(i, sp.avatarpos)]);
                }

                const params = {
                    sessionkeys: this.sessionkeys.join(','),
                    avatarids: avatarids.join(','),
                };

                try {
                    const response = await this.callExternal(
                        'mmogame_quiz_get_attempts_split',
                        params
                    );

                    const {
                        avatars,
                        attemptkeys,
                        attemptqueryids,
                        querydefinitions,
                        querytips,
                        queryanswerids,
                        numattempts,
                        answertexts,
                        queryanswerids0,
                        grades,
                        countqueries,
                        countmastered,
                        islastcorrect,
                        ranks,
                        queryranks,
                        hasidea,
                        state,
                        statetime
                    } = response;

                    this.info = {
                        avatars: avatars,
                        attemptkeys: attemptkeys,
                        paletteid: this.paletteid,
                        attemptqueryids: attemptqueryids,
                        numattempts: numattempts,
                        querydefinitions: querydefinitions,
                        querytips: querytips,
                        queryanswerids: queryanswerids,
                        answertexts: answertexts,
                        queryanswerids0: queryanswerids0,
                        grades: grades,
                        countqueries: countqueries,
                        countmastered: countmastered,
                        islastcorrect: islastcorrect,
                        ranks: ranks,
                        queryranks: queryranks,
                        hasidea: hasidea,
                        state: state,
                        statetime: statetime,
                    };

                    if (this.palette !== undefined) {
                        this.setColors(this.palette);
                    }

                    if (this.info.state === 0) {
                        this.createDivMessageStart(wp.i18n.__('js_wait_to_start', 'mmogame'));
                        setTimeout(
                            function() {
                                this.callGetAttemptsSplit();
                            }.bind(this),
                            15000
                        );
                        return;
                    }

                    if (this.info.statetime !== 0) {
                        setTimeout(function() {
                            this.askNextQuestions();
                        }.bind(this), 1000 * this.info.statetime);
                    }

                    this.computeSizes(0, this.getMinIconSize(this.info.countqueries));
                    this.createScreen();
                } catch (error) {
                    this.showError('mmogametypequizsplit.getattemptssplit', error);
                }
            }"""

    new_ask_next_questions = """            async askNextQuestions(sp) {
                const split = sp.position;
                this.showCursor(sp, true);

                let sessionkeys = [];
                let attemptkeys = [];
                let answers = [];
                let timestarts = [];
                let timeanswers = [];
                let tools = [];

                let spidea = -1;

                const csplits = this.splits.length;
                for (let i = 0; i < csplits; i++) {
                    const sp2 = this.splits[i];
                    const sessionkey = this.sessionkeys[i];

                    const n = sp2.server.length;
                    for (let j = 0; j < n; j++) {
                        const temp = sp2.server[j];
                        sessionkeys.push(sessionkey);
                        attemptkeys.push(temp.attemptkey);
                        answers.push(temp.answer);
                        timestarts.push(temp.timestart);
                        timeanswers.push(temp.timeanswer);
                        tools.push(temp.tools);

                        if (temp.tools === 4) {
                            spidea = i;
                        }
                    }
                }

                const params = {
                    sessionkeys: sessionkeys.join(','),
                    attemptkeys: attemptkeys.join(','),
                    answers: answers.join(','),
                    timestarts: timestarts.join(','),
                    timeanswers: timeanswers.join(','),
                    returnsessionkey: this.sessionkeys[sp.position],
                    tools: tools.join(','),
                };

                try {
                    const response = await this.callExternal(
                        'mmogame_quiz_send_answers_split',
                        params
                    );

                    const {
                        avatars,
                        attemptkeys,
                        attemptqueryids,
                        numattempts,
                        querydefinitions,
                        querytips,
                        queryanswerids,
                        answertexts,
                        queryanswerids0,
                        grades,
                        countqueries,
                        countmastered,
                        islastcorrect,
                        ranks,
                        queryranks,
                        state,
                        statetime
                    } = response;

                    if (spidea >= 0) {
                        this.showIdea(spidea, querydefinitions, queryanswerids0, querytips, answertexts);
                        return;
                    }

                    this.info = {
                        avatars: avatars,
                        attemptkeys: attemptkeys,
                        paletteid: this.paletteid,
                        attemptqueryids: attemptqueryids,
                        numattempts: numattempts,
                        querydefinitions: querydefinitions,
                        querytips: querytips,
                        queryanswerids: queryanswerids,
                        answertexts: answertexts,
                        queryanswerids0: queryanswerids0,
                        grades: grades,
                        countqueries: countqueries,
                        countmastered: countmastered,
                        islastcorrect: islastcorrect,
                        ranks: ranks,
                        queryranks: queryranks,
                        state: state,
                        statetime: statetime,
                    };
                    this.removeFromServer(attemptkeys);
                    if (this.info.state === 0) {
                        this.createDivMessageStart(wp.i18n.__('js_wait_to_start', 'mmogame'));
                        setTimeout(
                            function() {
                                this.callGetAttemptsSplit();
                            }.bind(this),
                            15000
                        );
                        return;
                    }

                    this.copySplitData(0, split);
                    this.showNextQuestion(split);
                    this.updatePercent(this.splits[split]);

                    this.showCursor(sp, false);
                } catch (error) {
                    this.showError('mmogametypequizsplit.asknextquestion', error);
                    this.showCursor(sp, false);
                }
            }"""

    text, _ = replace_balanced_method(text, "callGetAttemptsSplit", new_call_get_attempts_split)
    text, _ = replace_balanced_method(text, "askNextQuestions", new_ask_next_questions)

    return text




def fix_remaining_moodle_ajax_methods(text: str) -> str:
    """
    Converts the remaining known Moodle Ajax.call blocks to WordPress REST.

    Covers:
        MmoGameSplit.gateSendStartSessions()
        MmoGameUI.gateSendStartSessions()
        MmoGameUI.gateSendStartSession(...)
        MmoGameUI.callGetAttempt(...)
        MmoGame_Quiz.callSetAnswer(...)
        MmoGame_Quiz_Aduel.sendGetHighScore()
    """
    if "require(['core/ajax']" not in text and 'require(["core/ajax"]' not in text and "Ajax.call" not in text:
        return text

    new_gate_send_start_sessions = """            async gateSendStartSessions() {
                const params = {
                    mmogameid: this.mmogameid,
                    kinduser: this.kinduser,
                    user: this.user,
                    countsplit: this.countAll !== undefined ? this.countAll : 1,
                    countpalettes: this.countPalettes,
                    countavatars: this.countXavatars * this.countYavatars,
                };

                try {
                    const response = await this.callExternal('mmogame_start_sessions', params);
                    const {
                        avatarids,
                        avatars,
                        colorpaletteids,
                        colorpalettes,
                        numavatars,
                        sessionkeys
                    } = response;

                    this.info = {
                        avatarids: avatarids,
                        avatars: avatars,
                        colorpaletteids: colorpaletteids,
                        colorpalettes: colorpalettes,
                        numavatars: numavatars,
                        sessionkeys: sessionkeys,
                    };

                    this.sessionkeys = sessionkeys;
                    this.gateCreateScreen();
                } catch (error) {
                    this.showError('gateSendStartSessions', error);
                }
            }"""

    new_gate_send_start_session = """            async gateSendStartSession(
                leftPalette,
                topPalette,
                countXpalette,
                countYpalette,
                leftAvatars,
                topAvatars,
                countXavatars,
                countYavatars,
                updatePalettes = true,
                updateAvatars = true) {
                const params = {
                    mmogameid: this.mmogameid,
                    kinduser: this.kinduser,
                    user: this.user,
                    avatars: updateAvatars ? countXavatars * countYavatars : 0,
                    colorpalettes: updatePalettes ? countXpalette * countYpalette : 0,
                };

                try {
                    const response = await this.callExternal('mmogame_start_session', params);
                    const {
                        avatarids,
                        avatars,
                        colorpaletteids,
                        colorpalettes,
                        sessionkey
                    } = response;

                    this.sessionkey = sessionkey;

                    if (updatePalettes) {
                        this.gateShowColorPalettes(
                            this.area,
                            leftPalette,
                            topPalette,
                            countXpalette,
                            countYpalette,
                            colorpaletteids,
                            colorpalettes
                        );
                    }

                    if (updateAvatars) {
                        this.gateShowAvatars(
                            leftAvatars,
                            topAvatars,
                            countXavatars,
                            countYavatars,
                            avatarids,
                            avatars
                        );
                    }
                } catch (error) {
                    this.showError('mmogameui.gateEndGetColorsAvatars', error);
                }
            }"""

    new_call_get_attempt = """            async callGetAttempt(extraparams = undefined) {
                if (this.kindSound === undefined) {
                    const option = await this.getOption('kindSound');
                    this.kindSound = option !== null ? option.value : 1;
                }

                let params = {
                    sessionkey: this.sessionkey,
                    nickname: null,
                    colorpaletteid: null,
                    avatarid: null,
                    subcommand: '',
                };

                if (extraparams !== undefined) {
                    params = {...params, ...extraparams};
                }

                try {
                    const response = await this.callExternal('mmogame_quiz_get_attempt', params);
                    const json = typeof response === 'string' ? JSON.parse(response) : response;

                    if (json.errorcode === 'no_user') {
                        this.gateCreateScreen();
                        return;
                    }

                    if (this.area !== undefined) {
                        this.body.removeChild(this.area);
                        this.area = undefined;
                    }

                    if (this.iconSize === undefined) {
                        this.openGame();
                    }

                    this.processGetAttempt(json);
                } catch (error) {
                    this.showError('mmogameui.callGetAttempt', error);
                }
            }"""

    new_call_set_answer = """            async callSetAnswer(subcommand = '') {
                if (this.timerTimeout !== undefined) {
                    clearTimeout(this.timerTimeout);
                }

                this.timerTimeout = undefined;

                const params = {
                    sessionkey: this.sessionkey,
                    attemptkey: this.attemptkey,
                    answer: this.answerid || '',
                    subcommand: subcommand,
                };

                try {
                    const response = await this.callExternal('mmogame_quiz_set_answer', params);
                    const json = typeof response === 'string' ? JSON.parse(response) : response;
                    this.processSetAnswer(json);
                } catch (error) {
                    this.showError('mmogametypequizsplit.setanswer', error);
                }
            }"""

    new_send_get_high_score = """        async sendGetHighScore() {
            if (this.highScore !== undefined) {
                this.body.removeChild(this.highScore);
                this.highScore = undefined;
                this.strip.style.visibility = 'visible';
                this.strip.style.zIndex = '1';
                this.callGetAttempt();
                return;
            }

            const params = {
                sessionkey: this.sessionkey,
                count: 10,
            };

            try {
                const response = await this.callExternal('mmogame_quiz_get_highscore', params);
                const json = typeof response === 'string' ? JSON.parse(response) : response;
                this.createScreenHighScore(json);
            } catch (error) {
                this.showError('mmogametypequizsplit.getHighScore', error);
            }
        }"""

    if "gateSendStartSessions" in text:
        text, _ = replace_balanced_method(text, "gateSendStartSessions", new_gate_send_start_sessions)

    if "gateSendStartSession" in text:
        text, _ = replace_balanced_method(text, "gateSendStartSession", new_gate_send_start_session)

    if "callGetAttempt" in text and "mmogame_quiz_get_attempt" in text:
        text, _ = replace_balanced_method(text, "callGetAttempt", new_call_get_attempt)

    if "callSetAnswer" in text and "mmogame_quiz_set_answer" in text:
        text, _ = replace_balanced_method(text, "callSetAnswer", new_call_set_answer)

    if "sendGetHighScore" in text and "mmogame_quiz_get_highscore" in text:
        text, _ = replace_balanced_method(text, "sendGetHighScore", new_send_get_high_score)

    return text

def ensure_call_external_method(text: str) -> str:
    """
    Adds callExternal() to a class if the file uses this.callExternal(...)
    and the method is not already defined.
    """
    if "this.callExternal(" not in text:
        return text

    if "async callExternal(" in text:
        return text

    class_match = re.search(
        r"\bclass\s+[A-Za-z_$][\w$]*(?:\s+extends\s+[A-Za-z_$][\w$]*)?\s*\{",
        text
    )

    if not class_match:
        return text

    method = """
        async callExternal(methodname, args) {
            const response = await fetch(window.MMOGAME.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': window.MMOGAME.nonce
                },
                body: JSON.stringify({ methodname, args })
            });

            if (!response.ok) {
                throw new Error('Request failed: ' + response.status);
            }

            const json = await response.json().catch(function() {
                return null;
            });

            if (json && json.data !== undefined) {
                return json.data;
            }

            return json;
        }
"""

    return text[:class_match.end()] + "\n" + method + text[class_match.end():]



def ensure_extends_globals(text: str) -> str:
    """
    If a class inside the IIFE extends a global class, add a local const.

    Example:
        class MmoGameUI extends MmoGame

    becomes valid inside the IIFE by adding:
        const MmoGame = window.MMOGAME.MmoGame;

    It creates window.MMOGAME.quiz only when the required parent is under
    window.MMOGAME.quiz.*.
    """
    if "})(window, document, wp);" not in text:
        return text

    extended_names = re.findall(
        r"\bclass\s+[A-Za-z_$][\w$]*\s+extends\s+([A-Za-z_$][\w$]*)",
        text
    )

    if not extended_names:
        return text

    lines_to_add = []
    needs_quiz_namespace = False

    for name in extended_names:
        global_expr = EXTENDS_GLOBALS.get(name)
        if not global_expr:
            continue

        if global_expr.startswith("window.MMOGAME.quiz."):
            needs_quiz_namespace = True

        const_line = f"    const {name} = {global_expr};"

        if const_line not in text:
            lines_to_add.append(const_line)

    if not lines_to_add and not needs_quiz_namespace:
        return text

    mmogame_anchor = "    window.MMOGAME = window.MMOGAME || {};\n"
    quiz_line = "    window.MMOGAME.quiz = window.MMOGAME.quiz || {};\n"

    if mmogame_anchor not in text:
        return text

    if quiz_line in text:
        insertion = "".join(line + "\n" for line in lines_to_add if line not in text)
        if not insertion:
            return text
        return text.replace(quiz_line, quiz_line + insertion, 1)

    insertion = ""

    if needs_quiz_namespace:
        insertion += quiz_line

    insertion += "".join(line + "\n" for line in lines_to_add if line not in text)

    if not insertion:
        return text

    return text.replace(mmogame_anchor, mmogame_anchor + insertion, 1)


def remove_wrong_split_parent_const(text: str) -> str:
    """
    If this file defines MmoGame_Quiz_Split, it must not import MmoGame_Quiz
    as parent. Its parent is MmoGameSplit.
    """
    if "class MmoGame_Quiz_Split extends MmoGameSplit" not in text:
        return text

    text = text.replace(
        "    const MmoGame_Quiz = window.MMOGAME.quiz.MmoGame_Quiz;\n",
        ""
    )

    if "    const MmoGameSplit = window.MMOGAME.MmoGameSplit;\n" not in text:
        anchor = "    window.MMOGAME.quiz = window.MMOGAME.quiz || {};\n"
        if anchor in text:
            text = text.replace(
                anchor,
                anchor + "    const MmoGameSplit = window.MMOGAME.MmoGameSplit;\n",
                1
            )
        else:
            anchor = "    window.MMOGAME = window.MMOGAME || {};\n"
            text = text.replace(
                anchor,
                anchor + "    const MmoGameSplit = window.MMOGAME.MmoGameSplit;\n",
                1
            )

    return text


def ensure_export_for_first_class(text: str) -> str:
    if "define(" in text:
        return text
    if "})(window, document, wp);" not in text:
        return text

    class_name = detect_first_class(text)
    if not class_name:
        return text

    namespace = CLASS_EXPORTS.get(class_name)
    if not namespace:
        return text

    export_line = f"{namespace} = {class_name};"
    if export_line in text:
        return text

    return text.replace("\n})(window, document, wp);", f"\n    {export_line}\n\n}})(window, document, wp);")


def indent_block(text: str) -> str:
    lines = text.splitlines()
    return "\n".join("    " + line if line.strip() else line for line in lines)


def fix_specific_feedback_ajax(text: str) -> str:
    """Port the known new QuizSplit method; do not guess other AJAX shapes.

    The planner separately blocks deployment if the WordPress handler lacks
    the feedbackonly/feedbacksaved/specificfeedback contract.
    """
    match = re.search(r"(?m)^(?P<indent>[ \t]*)requestSpecificFeedback\(sp\)\s*\{", text)
    if not match:
        return text
    opening = match.end() - 1
    end = find_matching_js_brace(text, opening)
    if end is None:
        return text
    original = text[match.start():end + 1]
    if not all(token in original for token in ("feedbackonly: true", "Ajax.call", "sp.server.slice()", "feedbacksaved")):
        return text
    method = '''async requestSpecificFeedback(sp) {
    if (sp.feedbackPending || !sp.server.length) {
        return;
    }
    const batch = sp.server.slice();
    const attempt = batch[batch.length - 1].attemptkey;
    const key = this.sessionkeys[sp.position];
    sp.feedbackPending = true;

    const show = message => {
        if (!message || sp.attempts[0]?.attemptkey !== attempt || !sp.isWaitingContinue) {
            return;
        }
        sp.specificFeedbackPanel?.remove();
        sp.specificFeedbackPanel = this.createSpecificFeedbackPanel(sp.parent, message, {
            left: this.padding, top: sp.definitionTop, width: sp.definitionWidth,
            height: sp.definitionHeight
        });
    };
    const unavailable = () => show(wp.i18n.__('js_feedback_unavailable', 'mmogame'));

    const args = {
        sessionkeys: batch.map(() => key).join(','),
        attemptkeys: batch.map(row => row.attemptkey).join(','),
        answers: batch.map(row => row.answer).join(','),
        timestarts: batch.map(row => row.timestart).join(','),
        timeanswers: batch.map(row => row.timeanswer).join(','),
        tools: batch.map(row => row.tools).join(','),
        returnsessionkey: key,
        feedbackonly: true
    };
    try {
        const response = await this.callExternal('mmogame_quiz_send_answers_split', args);
        if (!response || !response.feedbacksaved) {
            unavailable();
            return;
        }
        // Remove only the submitted records; retain records queued meanwhile.
        const saved = new Set(batch.map(row => row.attemptkey));
        sp.server = sp.server.filter(row => !saved.has(row.attemptkey));
        show(response.specificfeedback);
    } catch (error) {
        // On failed transport, the normal batch can retry queued records.
        unavailable();
    } finally {
        // Also release the lock when the user has moved to another attempt.
        sp.feedbackPending = false;
    }
}'''
    indent = match["indent"]
    converted = "\n".join(indent + line if line else "" for line in method.splitlines())
    return text[:match.start()] + converted + text[end + 1:]


if __name__ == "__main__":
    import argparse

    parser = argparse.ArgumentParser()
    parser.add_argument("destination_dir")
    args = parser.parse_args()

    convert_mmogame_js(args.destination_dir)
