"""Reviewed live-source conversion for WordSearch's portable rules and interface."""
import json
import re
from .pwn_port import clean, replace, between, strings, ADMISSION

TYPE = 'type/wordsearch/'
WORD_BANK = TYPE + 'classes/local/word_bank.php'
PUZZLE = TYPE + 'classes/local/puzzle.php'
RULES = TYPE + 'classes/local/round_rules.php'
PROVIDER = TYPE + 'classes/local/provider.php'
CLIENT = TYPE + 'amd/src/mmogametypewordsearchsplit.js'
CSS = TYPE + 'board.css'
LANGS = {lang: TYPE + f'lang/{lang}/mmogametype_wordsearch.php' for lang in ('en','el')}
SOURCES = {WORD_BANK,PUZZLE,RULES,PROVIDER,CLIENT,CSS,*LANGS.values()}

def php_class(data,old,new):
    text=replace(clean(data),'namespace mmogametype_wordsearch\\local;', "defined( 'ABSPATH' ) || exit;")
    return replace(text,f'final class {old} {{',f'final class {new} {{')

def normaliser(data):
    """Retain the Moodle plain-text/normalisation methods, not its DB query."""
    text=php_class(data,'word_bank','MmoGame_WordSearch_Word_Bank')
    text=replace(text,r'use mod_mmogame\local\qbank\question_pool;'+'\n','')
    text=replace(text,'public static function plain(string $html): string {',
                 "public static function plain(string $html): string {\n        if (!preg_match('//u',$html)) { return ''; }")
    marker='    /**\n     * Accept one literal full-credit answer per item and one item per distinct line.'
    if text.count(marker)!=1:
        raise ValueError('Unknown WordSearch bank boundary')
    text=text[:text.index(marker)]+'}\n'
    text=replace(text,'strip_tags($html)','wp_strip_all_tags($html)')
    text=replace(text,r'\Normalizer::normalize(self::plain($answer), \Normalizer::FORM_D)','MmoGame_WordSearch_Unicode::nfd(self::plain($answer))')
    text=replace(text,"mb_strtoupper($text, 'UTF-8')","MmoGame_WordSearch_Unicode::upper($text)")
    return text.encode()

def options(data):
    text=clean(data)
    modes=re.search(r'public const MODES = \[(.*?)\n    \];',text,re.S)
    defaults=re.search(r'public const DEFAULTS = \[([^\]]+)\];',text)
    if not modes or not defaults or not re.fullmatch(r"[a-z0-9_' ,=>]+",defaults[1]):
        raise ValueError('Unknown WordSearch provider schema')
    pairs=re.findall(r"'([a-z]+)' => ([0-9]+)",modes[1])
    if len(pairs)!=7:
        raise ValueError('Unknown WordSearch modes')
    modes_php=', '.join(f"'{name}'=>[{1 if name in ('alone','aduel','split') else 4 if name=='splitteamrace' else 2},{maximum}]" for name,maximum in pairs)
    minimum=re.search(r'public static function minimum\(string \$mode, int \$seats\): int \{.*?\n    \}',text,re.S)
    if not minimum:
        raise ValueError('Unknown WordSearch minimum rule')
    return ("""<?php
/** Live Moodle defaults and reviewed WordPress validation. */
defined( 'ABSPATH' ) || exit;
final class MmoGame_WordSearch_Options {
    public const MODES = [""" + modes_php + """];
    public const DEFAULTS = [""" + defaults[1] + """];
    public const VALUES = ['words'=>[1,2,3,4,5,6,7,8], 'directions'=>[2,3,8]];
    """+minimum[0]+"""
    public static function grouped(string $mode): bool {
        return in_array($mode,['splitrace','cooperative','splitrelay','splitteamrace'],true);
    }
    public static function get(string $mode,string $raw=''): array {
        if (!isset(self::MODES[$mode])) { throw new InvalidArgumentException('Unknown WordSearch mode'); }
        $saved=$raw==='' ? new stdClass() : json_decode($raw,false,8,JSON_THROW_ON_ERROR);
        if (!$saved instanceof stdClass || array_diff_key((array)$saved,self::DEFAULTS)) {
            throw new InvalidArgumentException('Unknown WordSearch option');
        }
        [$min,$max]=self::MODES[$mode];
        $values=self::DEFAULTS;
        $values['seats']=min($max,max($min,2));
        foreach (self::VALUES+['seats'=>range($min,$max)] as $key=>$allowed) {
            $value=property_exists($saved,$key)?$saved->$key:$values[$key];
            if (!in_array($value,$allowed,true)) { throw new InvalidArgumentException('Invalid WordSearch option'); }
            $values[$key]=$value;
        }
        $values['words']=max($values['words'],self::minimum($mode,$values['seats']));
        return $values;
    }
    public static function valid_count(string $mode,array $options,int $count): bool {
        return $mode==='split' ? $count>=1 && $count<=self::MODES[$mode][1] : $count===$options['seats'];
    }
}
""").encode()

def client(data,langs):
    text=clean(data)
    text=replace(text,"define(['mod_mmogame/mmogamesplit', 'core/ajax'], function(Split, Ajax) {","(function(window, document) {\n    'use strict';")
    dictionary=json.dumps({lang:strings(raw) for lang,raw in sorted(langs.items())},ensure_ascii=False,sort_keys=True)
    text=replace(text,"const t = key => M.util.get_string(key, 'mmogametype_wordsearch');",
        "const translations = "+dictionary+";\n    const t = key => (translations[document.documentElement.lang.toLowerCase().split('-')[0]] || translations.en)[key] || translations.en[key] || key;")
    text=replace(text,"const avatarUrl = path => M.cfg.wwwroot + '/mod/mmogame/assets/avatars/' + path;",
        "const avatarUrl = path => (window.MMOGAME.pluginUrl || '') + 'assets/avatars/' + path;")
    text=replace(text,"img.src = avatarUrl(path);","if (path) img.src = avatarUrl(path); else img.hidden = true;")
    text=replace(text,"return class WordSearchSplit extends Split {","class MmoGame_WordSearch {")
    text=replace(text,"/** Parent gate handles the browser GUID and Moodle identity exactly as in QuizSplit. */","/** WordPress admission uses per-seat credentials and a browser GUID. */")
    text=replace(text,"this.mode = this.constructor.rules || 'split';","this.mode = this.wrapper.dataset.mode;\n            if (!Object.hasOwn(modes,this.mode)) throw new Error('Invalid WordSearch mode');")
    text=replace(text,"this.settings = JSON.parse(params || '{}') || {};","""this.settings = JSON.parse(this.wrapper.dataset.wordsearchSettings || '{}');
            this.maxSeats = this.mode === 'split' ? 9 : this.settings.seats;
            this.mmogameid = id;
            this.abort = new AbortController();
            this.dead = false;
            const key = 'olg:wordsearch:guid';
            try { this.guid = window.localStorage.getItem(key); } catch {}
            if (!/^[a-f0-9]{32}$/.test(this.guid || '')) {
                this.guid = Array.from(window.crypto.getRandomValues(new Uint8Array(16)), x => x.toString(16).padStart(2, '0')).join('');
                try { window.localStorage.setItem(key, this.guid); } catch {}
            }""")
    text=replace(text,"this.body.classList.add('ws-active');","")
    text=replace(text,"this.stage = add(this.root, 'div', 'ws-stage');",
        "button(header, 'ws-help', t('close'), () => this.wrapper.querySelector('.mmogame-close').click());\n            this.stage = add(this.root, 'div', 'ws-stage');")
    text=replace(text,"document.addEventListener('keydown', event => this.keyDown(event));",
        "this.keyListener = event => this.keyDown(event);\n            document.addEventListener('keydown', this.keyListener);")
    text=replace(text,"await super.gateOpen(id, pin, kind, user);","await this.gateSendStartSessions();")
    text=between(text,"        /** Use the public AJAX endpoint only for PIN admission. */","        panels(parent) {",ADMISSION.replace('pwnUrl','wordsearchUrl').replace('cursor: 0','cursor: 0, first: null')+
        "        handlesEscape() { return this.phase === 'playing' || Boolean(this.help?.open); }\n\n" )
    text=replace(text,"args.avatarids = this.players.map(seat => seat.ids[seat.choice]).join(',');","args.avatarids = this.players.map(seat => seat.ids[seat.choice]);")
    text=replace(text,"if (this.phase === 'failed' || (p && this.phase !== 'playing')) {","""if (this.dead || this.phase === 'failed' || (p && this.phase !== 'playing')) {
                    if (p) { p.pending = false; p.card?.removeAttribute('aria-busy'); }""")
    text=replace(text,"if (p && (this.shared ? this.snapshots[args.seat] : p.board).key !== args.attemptkey) {\n                    return;\n                }",
        """if (p && (this.shared ? this.snapshots[args.seat] : p.board)?.key !== args.attemptkey) {
                    p.pending = false;
                    p.card?.removeAttribute('aria-busy');
                    return;
                }""")
    text=replace(text,"const res = JSON.parse(await this.request('mmogametype_wordsearch_play', args));",
        "const res = await this.request('play', args);\n                if (this.dead) return;\n                if (res.mode !== this.mode || !res.settings || Object.keys(res.settings).some(k => res.settings[k] !== this.settings[k])) throw new Error('settings_changed');")
    text=replace(text,"}).catch(() => this.failed());","}).catch(() => { if (!this.dead) this.failed(); });")
    text=replace(text,"if (this.queue === job && this.phase !== 'failed')","if (!this.dead && this.queue === job && this.phase !== 'failed')")
    text=replace(text,"                const fresh = this.phase !== 'playing' || changed;","""                if (res.boards.length !== this.countAll) {
                    this.notice('loading');
                    this.transmit('open');
                    return;
                }
                const fresh = this.phase !== 'playing' || changed;""")
    text=replace(text,"res.boards.forEach(board => this.paint(this.players[board.seat], board, res.feedback));",
        """res.boards.forEach(board => {
                        const p = this.players[board.seat];
                        if (fresh || p === origin || p.board?.key !== board.key || p.board?.revision !== board.revision) {
                            this.paint(p, board, p === origin ? res.feedback : '');
                        }
                    });""")
    text=replace(text,"if (!this.root.isConnected) {","if (this.dead || !this.root.isConnected) {")
    text=replace(text,"    };\n});","    };\n    window.MMOGAME = window.MMOGAME || {};\n    window.MMOGAME.wordsearch = {MmoGame_WordSearch, modes};\n})(window, document);")
    return text.encode()

def generate(read_source):
    p=php_class(read_source(PUZZLE),'puzzle','MmoGame_WordSearch_Puzzle')
    p=replace(p,r'\invalid_parameter_exception',r'\InvalidArgumentException')
    p=replace(p,'word_bank::normalise','MmoGame_WordSearch_Word_Bank::normalise')
    if p.count('mb_str_split(')!=2:
        raise ValueError('Unknown WordSearch Unicode boundary')
    p=p.replace('mb_str_split(','MmoGame_WordSearch_Unicode::letters(')
    return {
        TYPE+'classes/class-mmogame-wordsearch-word-bank.php':normaliser(read_source(WORD_BANK)),
        TYPE+'classes/class-mmogame-wordsearch-puzzle.php':p.encode(),
        TYPE+'classes/class-mmogame-wordsearch-round-rules.php':php_class(read_source(RULES),'round_rules','MmoGame_WordSearch_Round_Rules').encode(),
        TYPE+'classes/class-mmogame-wordsearch-options.php':options(read_source(PROVIDER)),
        TYPE+'js/mmogame-wordsearch.js':client(read_source(CLIENT),{lang:read_source(path) for lang,path in LANGS.items()}),
        CSS:replace(clean(read_source(CSS)),"body.ws-active {\n    margin: 0;\n    overflow: hidden;\n}\n","").encode()
    }
