"""Reviewed platform boundaries for live Moodle PWN source conversion."""
from __future__ import annotations

import json
import re
from .mmogame_po import PHP_STR

ENGINE = "type/pwn/classes/local/engine.php"
PROVIDER = "type/pwn/classes/local/provider.php"
CLIENT = "type/pwn/amd/src/mmogametypepwnsplit.js"
CSS = "type/pwn/board.css"
LANGS = {lang: f"type/pwn/lang/{lang}/mmogametype_pwn.php" for lang in ("en", "el")}
ENGINE_TARGET = "type/pwn/classes/class-mmogame-pwn-engine.php"
OPTIONS_TARGET = "type/pwn/classes/class-mmogame-pwn-options.php"
CLIENT_TARGET = "type/pwn/js/mmogame-pwn.js"
CSS_TARGET = CSS
SOURCES = {ENGINE, PROVIDER, CLIENT, CSS, *LANGS.values()}


def clean(data: bytes) -> str:
    return data.decode("utf-8-sig").replace("\r\n", "\n")


def replace(text: str, old: str, new: str) -> str:
    if text.count(old) != 1:
        raise ValueError(f"Unknown PWN source boundary: {old[:100]}")
    return text.replace(old, new, 1)


def between(text: str, left: str, right: str, replacement: str) -> str:
    start = text.index(left) if text.count(left) == 1 else -1
    end = text.index(right, start + len(left)) if start >= 0 and text.count(right) == 1 else -1
    if start < 0 or end < 0:
        raise ValueError(f"Unknown PWN source section: {left}")
    return text[:start] + replacement + text[end:]


def convert_engine(data: bytes) -> bytes:
    text = clean(data)
    text = replace(text, "namespace mmogametype_pwn\\local;", "defined( 'ABSPATH' ) || exit;")
    text = replace(text, "final class engine {", "final class MmoGame_Pwn_Engine {")
    if text.count("\\invalid_parameter_exception") != 2:
        raise ValueError("Unexpected engine exceptions")
    return text.replace("\\invalid_parameter_exception", "\\InvalidArgumentException").encode()


def convert_options(data: bytes) -> bytes:
    """Extract the exact Moodle modes, defaults and enumerated values."""
    text = clean(data)
    constants = []
    for name in ("MODES", "DEFAULTS", "VALUES"):
        found = re.findall(r"(?:public|private) const " + name + r" = \[(.*?)\n    \];", text, re.S)
        if len(found) != 1 or not re.fullmatch(r"[a-z0-9_'\[\] ,=>\n]+", found[0]):
            raise ValueError(f"Unknown PWN option schema: {name}")
        constants.append(f"    public const {name} = [{found[0]}\n    ];")
    return ("""<?php
/** Moodle PWN mode and option constants, generated from the live provider.
 * WordPress validates every setting and keeps the question bank empty.
 */
defined( 'ABSPATH' ) || exit;
final class MmoGame_Pwn_Options {
""" + "\n".join(constants) + """
    public static function get(string $mode, string $raw = ''): array {
        if (!isset(self::MODES[$mode])) {
            throw new InvalidArgumentException('Unknown PWN mode');
        }
        $saved = $raw === '' ? new stdClass() : json_decode($raw, false, 8, JSON_THROW_ON_ERROR);
        if (!$saved instanceof stdClass || array_diff_key((array)$saved, self::DEFAULTS)) {
            throw new InvalidArgumentException('Unknown PWN option');
        }
        [$min, $max] = self::MODES[$mode];
        $values = self::DEFAULTS;
        $values['seats'] = min($max, max($min, 2));
        foreach (self::VALUES + ['seats' => range($min, $max)] as $key => $allowed) {
            $value = $saved->$key ?? $values[$key];
            if (!in_array($value, $allowed, true)) {
                throw new InvalidArgumentException('Invalid PWN option: ' . esc_html( $key ));
            }
            $values[$key] = $value;
        }
        return $values;
    }

    /** Only independent Split permits selecting a different seat count in the lobby. */
    public static function valid_count(string $mode, array $options, int $count): bool {
        return $mode === 'split' ? $count >= 1 && $count <= self::MODES[$mode][1] : $count === $options['seats'];
    }
}
""").encode()


def strings(data: bytes) -> dict[str, str]:
    result = {}
    for match in PHP_STR.finditer(clean(data)):
        value = match["value"]
        if match["quote"] == "'":
            value = re.sub(r"\\(['\\])", r"\1", value)
        else:
            value = re.sub(r'\\(["\\$nrt])', lambda m: {"n":"\n", "r":"\r", "t":"\t"}.get(m[1], m[1]), value)
        result[match["key"]] = value
    if len(result) < 70:
        raise ValueError("Incomplete PWN language file")
    return result


ADMISSION = """        /** WordPress REST transport; never send a client-computed score. */
        async request(methodname, args) {
            const response = await window.fetch(this.wrapper.dataset.pwnUrl, {
                method: 'POST', credentials: 'same-origin', signal: this.abort.signal,
                headers: {'Content-Type': 'application/json', 'X-WP-Nonce': this.wrapper.dataset.nonce || ''},
                body: JSON.stringify({id: this.mmogameid, ...args})
            });
            if (!response.ok) throw new Error('network');
            const value = (await response.json()).data;
            if (!value || value.errorcode) throw new Error(value?.errorcode || 'network');
            return value;
        }

        async gateSendStartSessions() {
            if (this.dead) return;
            this.notice('loading');
            try {
                const info = await this.request('admission', {
                    action: 'admit', session: this.mmogameSession, guid: this.guid,
                    count: this.countAll
                });
                if (this.dead) return;
                if (info.mode !== this.mode || !info.settings || Object.keys(info.settings).some(k => info.settings[k] !== this.settings[k])) {
                    throw new Error('settings_changed');
                }
                if (!Array.isArray(info.sessionkeys) || info.sessionkeys.length !== this.countAll ||
                    !info.sessionkeys.every(key => /^[a-f0-9]{64}$/.test(key))) {
                    throw new Error('sessions');
                }
                this.keys = info.sessionkeys;
                this.players = Array.from({length: this.countAll}, (_, i) => ({
                    i, paths: info.avatars.map(a => a.path), ids: info.avatars.map(a => a.id),
                    choice: 0, accent: accents[i], cursor: 0
                }));
                this.colours = [['#006f68','#f4be60'],['#6943ab','#debaff'],['#235ba6','#98c4ff']];
                this.lobby();
            } catch {
                if (!this.dead) this.failed();
            }
        }

        dispose() {
            this.dead = true;
            clearTimeout(this.timer);
            this.abort?.abort();
            document.removeEventListener('keydown', this.keyListener);
        }

"""


def convert_client(data: bytes, languages: dict[str, bytes]) -> bytes:
    text = clean(data)
    text = replace(text, "define(['mod_mmogame/mmogamesplit', 'core/ajax'], function(Split, Ajax) {",
                   "(function(window, document) {\n    'use strict';")
    dictionary = json.dumps({lang: strings(raw) for lang, raw in sorted(languages.items())}, ensure_ascii=False, sort_keys=True)
    text = replace(text, "const t = key => M.util.get_string(key, 'mmogametype_pwn');",
                   "const translations = " + dictionary + ";\n    const t = key => (translations[document.documentElement.lang.toLowerCase().split('-')[0]] || translations.en)[key] || translations.en[key] || key;")
    text = replace(text, "const avatarUrl = path => M.cfg.wwwroot + '/mod/mmogame/assets/avatars/' + path;",
                   "const avatarUrl = path => (window.MMOGAME.pluginUrl || '') + 'assets/avatars/' + path;")
    text = replace(text, "img.src = avatarUrl(path);", "if (path) img.src = avatarUrl(path); else img.hidden = true;")
    text = replace(text, "return class PWNSplit extends Split {", "class MmoGame_Pwn {")
    text = replace(text, "/** Parent gate handles the browser GUID and Moodle identity exactly as in QuizSplit. */", "/** WordPress gate: a browser GUID with ordered, separate seat credentials. */")
    text = replace(text, "this.mode = this.constructor.rules || 'split';",
                   "this.mode = this.wrapper.dataset.mode;\n            if (!Object.hasOwn(modes, this.mode)) throw new Error('Invalid PWN mode');")
    text = replace(text, "this.settings = {sum: 9, height: 10, ...JSON.parse(params || '{}')};",
                   """this.settings = {sum: 9, height: 10, ...JSON.parse(this.wrapper.dataset.pwnSettings || '{}')};
            this.mmogameid = id;
            this.abort = new AbortController();
            this.dead = false;
            const key = 'olg:pwn:guid';
            try { this.guid = window.localStorage.getItem(key); } catch {}
            if (!/^[a-f0-9]{32}$/.test(this.guid || '')) {
                this.guid = Array.from(window.crypto.getRandomValues(new Uint8Array(16)), x => x.toString(16).padStart(2, '0')).join('');
                try { window.localStorage.setItem(key, this.guid); } catch {}
            }""")
    text = replace(text, "this.body.classList.add('pwn-active');", "")
    text = replace(text, "this.stage = add(this.root, 'div', 'pwn-stage');",
                   "button(header, 'pwn-help', t('close'), () => this.wrapper.querySelector('.mmogame-close').click());\n            this.stage = add(this.root, 'div', 'pwn-stage');")
    text = replace(text, "document.addEventListener('keydown', event => this.keyDown(event));",
                   "this.keyListener = event => this.keyDown(event);\n            document.addEventListener('keydown', this.keyListener);")
    text = replace(text, "await super.gateOpen(id, pin, kind, user);", "await this.gateSendStartSessions();")
    text = between(text, "        /** Use the public AJAX endpoint only for PIN admission. */", "        panels(parent) {", ADMISSION)
    text = replace(text, "args.avatarids = this.players.map(person => person.ids[person.choice]).join(',');",
                   "args.avatarids = this.players.map(person => person.ids[person.choice]);")
    text = replace(text, "if (this.phase === 'failed' || (p &&", "if (this.dead || this.phase === 'failed' || (p &&")
    text = replace(text, "const res = JSON.parse(await this.request('mmogametype_pwn_play', args));",
                   "const res = await this.request('play', args);\n                if (this.dead) return;\n                if (res.mode !== this.mode || !res.settings || Object.keys(res.settings).some(k => res.settings[k] !== this.settings[k])) throw new Error('settings_changed');")
    text = replace(text, "}).catch(() => this.failed());", "}).catch(() => { if (!this.dead) this.failed(); });")
    text = replace(text, "if (this.queue === job && this.phase !== 'failed')", "if (!this.dead && this.queue === job && this.phase !== 'failed')")
    text = replace(text, "} else if (action !== 'sync') {", """} else {
                if (action === 'sync' && res.tables.length !== (this.mode === 'split' ? this.countAll : 1)) {
                    this.notice('loading');
                    this.transmit('open');
                    return;
                }""")
    text = replace(text, "this.install(table, res.feedback, action === 'open');",
                   """const prior = this.tables.get(table.leader);
                    if (action === 'open' || !prior || JSON.stringify(prior.users) !== JSON.stringify(table.users)) {
                        this.install(table, res.feedback, action === 'open');
                    }""")
    text = replace(text, "if (!this.root.isConnected) {", "if (this.dead || !this.root.isConnected) {")
    text = replace(text, "    };\n});", "    };\n    window.MMOGAME = window.MMOGAME || {};\n    window.MMOGAME.pwn = {MmoGame_Pwn, modes};\n})(window, document);")
    return text.encode()


def convert_css(data: bytes) -> bytes:
    text = clean(data)
    text = replace(text, "body.pwn-active {\n    margin: 0;\n    overflow: hidden;\n}\n", "")
    return text.encode()


def generate(read_source) -> dict[str, bytes]:
    return {
        ENGINE_TARGET: convert_engine(read_source(ENGINE)),
        OPTIONS_TARGET: convert_options(read_source(PROVIDER)),
        CLIENT_TARGET: convert_client(read_source(CLIENT), {lang: read_source(path) for lang, path in LANGS.items()}),
        CSS_TARGET: convert_css(read_source(CSS)),
    }
