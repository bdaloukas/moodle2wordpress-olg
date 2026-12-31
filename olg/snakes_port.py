"""Checked source boundaries for Snakes (Moodle board rules and client)."""
import json
import re
from .pwn_port import clean, replace, between, strings, ADMISSION

TYPE = 'type/snakes/'
BOARD = TYPE + 'classes/local/board.php'
RULES = TYPE + 'classes/local/round_rules.php'
PROVIDER = TYPE + 'classes/local/provider.php'
CLIENT = TYPE + 'amd/src/mmogametypesnakessplit.js'
GRAPHICS = TYPE + 'amd/src/board.js'
CSS = TYPE + 'board.css'
LANGS = {lang: TYPE + f'lang/{lang}/mmogametype_snakes.php' for lang in ('en','el')}
ART = {TYPE + f'pix/fidaki{suffix}.jpg' for suffix in ('','2','3','4')}
SOURCES = {BOARD,RULES,PROVIDER,CLIENT,GRAPHICS,CSS,*LANGS.values(),*ART}

def php_class(data, old, new):
    text = replace(clean(data), 'namespace mmogametype_snakes\\local;', "defined( 'ABSPATH' ) || exit;")
    return replace(text, f'final class {old} {{', f'final class {new} {{')

def options(data):
    text = clean(data)
    modes = re.search(r'public const MODES = \[(.*?)\n    \];',text,re.S)
    defaults = re.search(r'public const DEFAULTS = \[(.*?)\n    \];',text,re.S)
    if not modes or not defaults or not re.fullmatch(r"[a-z0-9_' ,=>\n\-LS]+", defaults[1]):
        raise ValueError('Unknown Snakes provider schema')
    pairs = re.findall(r"'([a-z]+)' => ([0-9]+)",modes[1])
    if len(pairs) != 7:
        raise ValueError('Unknown Snakes modes')
    modes_php = ', '.join(f"'{name}'=>[{1 if name in ('alone','aduel','split') else 4 if name=='splitteamrace' else 2},{maximum}]" for name,maximum in pairs)
    return ("""<?php
/** Live Moodle defaults and reviewed WordPress validation. */
defined( 'ABSPATH' ) || exit;
final class MmoGame_Snakes_Options {
    public const MODES = [""" + modes_php + """];
    public const DEFAULTS = [""" + defaults[1] + """
    ];
    public const VALUES = [
        'board'=>[0,1,2,3,4], 'rules'=>[1,2], 'goalrule'=>[1,2], 'placement'=>[0,1,2],
        'limit'=>[0,10,15,20,30,50], 'cols'=>[3,4,5,6,7,8,9,10,11,12], 'rows'=>[3,4,5,6,7,8,9,10,11,12],
    ];
    public static function get(string $mode,string $raw=''): array {
        if (!isset(self::MODES[$mode])) { throw new InvalidArgumentException('Unknown Snakes mode'); }
        $saved = $raw === '' ? new stdClass() : json_decode($raw,false,8,JSON_THROW_ON_ERROR);
        if (!$saved instanceof stdClass || array_diff_key((array)$saved,self::DEFAULTS)) {
            throw new InvalidArgumentException('Unknown Snakes option');
        }
        [$min,$max] = self::MODES[$mode];
        $values = self::DEFAULTS;
        $values['seats'] = min($max,max($min,2));
        foreach (self::VALUES + ['seats'=>range($min,$max)] as $key=>$allowed) {
            $value = $saved->$key ?? $values[$key];
            if (!in_array($value,$allowed,true)) { throw new InvalidArgumentException('Invalid Snakes option'); }
            $values[$key] = $value;
        }
        foreach (['links'=>800,'insets'=>16,'picture'=>59000] as $key=>$maxlen) {
            $value = $saved->$key ?? $values[$key];
            if (!is_string($value) || strlen($value)>$maxlen) { throw new InvalidArgumentException('Invalid Snakes map'); }
            $values[$key] = $value;
        }
        MmoGame_Snakes_Board::describe($values);
        return $values;
    }
    public static function valid_count(string $mode,array $options,int $count): bool {
        return $mode==='split' ? $count>=1 && $count<=self::MODES[$mode][1] : $count===$options['seats'];
    }
}
""").encode()

def client(data,langs):
    text = clean(data)
    text = replace(text, "define(['mod_mmogame/mmogamesplit', 'core/ajax', 'mmogametype_snakes/board'], function(Split, Ajax, Board) {",
                   "(function(window, document) {\n    'use strict';\n    const Board = window.MMOGAME.snakesBoard;")
    dictionary=json.dumps({lang:strings(raw) for lang,raw in sorted(langs.items())},ensure_ascii=False,sort_keys=True)
    text=replace(text,"const t = key => M.util.get_string(key, 'mmogametype_snakes');",
        "const translations = "+dictionary+";\n    const t = key => (translations[document.documentElement.lang.toLowerCase().split('-')[0]] || translations.en)[key] || translations.en[key] || key;")
    text=replace(text,"const avatarUrl = path => M.cfg.wwwroot + '/mod/mmogame/assets/avatars/' + path;",
        "const avatarUrl = path => (window.MMOGAME.pluginUrl || '') + 'assets/avatars/' + path;")
    text=replace(text,"img.src = avatarUrl(path);","if (path) img.src = avatarUrl(path); else img.hidden = true;")
    text=replace(text,"return class SnakesSplit extends Split {","class MmoGame_Snakes {")
    text=replace(text,"/** Parent gate handles the browser GUID and Moodle identity exactly as in QuizSplit. */","/** WordPress admission uses per-seat credentials and a browser GUID. */")
    text=replace(text,"this.mode = this.constructor.rules || 'split';","this.mode = this.wrapper.dataset.mode;\n            if (!Object.hasOwn(modes,this.mode)) throw new Error('Invalid Snakes mode');")
    text=replace(text,"this.settings = JSON.parse(params || '{}') || {};","""this.settings = JSON.parse(this.wrapper.dataset.snakesSettings || '{}');
            this.maxSeats = this.mode === 'split' ? 9 : this.settings.seats;
            this.mmogameid = id;
            this.abort = new AbortController();
            this.dead = false;
            const key = 'olg:snakes:guid';
            try { this.guid = window.localStorage.getItem(key); } catch {}
            if (!/^[a-f0-9]{32}$/.test(this.guid || '')) {
                this.guid = Array.from(window.crypto.getRandomValues(new Uint8Array(16)), x => x.toString(16).padStart(2, '0')).join('');
                try { window.localStorage.setItem(key, this.guid); } catch {}
            }""")
    text=replace(text,"this.body.classList.add('snk-active');","")
    text=replace(text,"this.stage = add(this.root, 'div', 'snk-stage');",
        "button(header, 'snk-help', t('close'), () => this.wrapper.querySelector('.mmogame-close').click());\n            this.stage = add(this.root, 'div', 'snk-stage');")
    text=replace(text,"document.addEventListener('keydown', event => this.keyDown(event));",
        "this.keyListener = event => this.keyDown(event);\n            document.addEventListener('keydown', this.keyListener);")
    text=replace(text,"await super.gateOpen(id, pin, kind, user);","await this.gateSendStartSessions();")
    text=between(text,"        /** Use the public AJAX endpoint only for PIN admission. */","        panels(parent) {",ADMISSION.replace('pwnUrl','snakesUrl'))
    text=replace(text,"args.avatarids = this.players.map(person => person.ids[person.choice]).join(',');","args.avatarids = this.players.map(person => person.ids[person.choice]);")
    text=replace(text,"if (this.phase === 'failed' || (p &&","if (this.dead || this.phase === 'failed' || (p &&")
    text=replace(text,"const res = JSON.parse(await this.request('mmogametype_snakes_play', args));",
        "const res = await this.request('play', args);\n                if (this.dead) return;\n                if (res.mode !== this.mode || !res.settings || Object.keys(res.settings).some(k => res.settings[k] !== this.settings[k])) throw new Error('settings_changed');")
    text=replace(text,"}).catch(() => this.failed());","}).catch(() => { if (!this.dead) this.failed(); });")
    text=replace(text,"if (this.queue === job && this.phase !== 'failed')","if (!this.dead && this.queue === job && this.phase !== 'failed')")
    text=replace(text,"} else if (action !== 'sync') {","""} else {
                if (res.boards.length !== this.countAll) {
                    this.notice('loading');
                    this.transmit('open');
                    return;
                }""")
    text=replace(text,"this.map = res.map;","this.map = res.map;\n                const updates = new Set();")
    text=replace(text,"const p = this.players[board.seat];","const p = this.players[board.seat];\n                    if (fresh || p.board?.key !== board.key || p.board?.revision !== board.revision) updates.add(board.seat);")
    text=replace(text,"res.boards.forEach(b => this.render([this.players[b.seat]], action));","res.boards.filter(b => updates.has(b.seat)).forEach(b => this.render([this.players[b.seat]], action));")
    text=replace(text,"} else {\n                    this.render(this.players, action);","} else if (updates.size) {\n                    this.render(this.players, action);")
    text=replace(text,"M.cfg.wwwroot + '/mod/mmogame/type/snakes/pix/fidaki'","(window.MMOGAME.pluginUrl || '') + 'type/snakes/pix/fidaki'")
    text=replace(text,"if (!this.root.isConnected) {","if (this.dead || !this.root.isConnected) {")
    text=replace(text,"    };\n});","    };\n    window.MMOGAME.snakes = {MmoGame_Snakes, modes};\n})(window, document);")
    return text.encode()

def generate(read_source):
    board=php_class(read_source(BOARD),'board','MmoGame_Snakes_Board')
    board=between(board,"    /**\n     * Accept small raster files", "    /**\n     * Decode a bounded JPEG", "")
    board=replace(board,"provider::DEFAULTS","MmoGame_Snakes_Options::DEFAULTS")
    graphics=replace(clean(read_source(GRAPHICS)),"define([], function() {","(function(window, document) {\n    window.MMOGAME = window.MMOGAME || {};")
    graphics=replace(graphics,"    return {create, preview};\n});","    window.MMOGAME.snakesBoard = {create, preview};\n})(window, document);")
    css=replace(clean(read_source(CSS)),"body.snk-active {\n    margin: 0;\n    overflow: hidden;\n}\n","")
    return {
        TYPE+'classes/class-mmogame-snakes-board.php':board.encode(),
        TYPE+'classes/class-mmogame-snakes-round-rules.php':php_class(read_source(RULES),'round_rules','MmoGame_Snakes_Round_Rules').encode(),
        TYPE+'classes/class-mmogame-snakes-options.php':options(read_source(PROVIDER)),
        TYPE+'js/board.js':graphics.encode(),
        TYPE+'js/mmogame-snakes.js':client(read_source(CLIENT),{lang:read_source(path) for lang,path in LANGS.items()}),
        CSS:css.encode(),**{rel:read_source(rel) for rel in ART}
    }
