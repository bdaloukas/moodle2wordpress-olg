/** All-mode bootstrap/administration contract, using actual scripts and a minimal DOM. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const matrix = require('./mode-matrix.json');
const root = path.resolve(process.argv[2] || path.join(__dirname,'../files'));
const read = rel => fs.readFileSync(path.join(root,rel),'utf8');

class Element {
    constructor() {
        this.style = {};
        this.dataset = {};
        this.listeners = new Map();
        this.attributes = {};
        this.children = [];
        this.textContent = '';
        this.classList = new Set();
        this.classList.remove = this.classList.delete.bind(this.classList);
    }
    addEventListener(event, callback) { this.listeners.set(event,callback); }
    removeEventListener(event) { this.listeners.delete(event); }
    setAttribute(name,value) { this.attributes[name]=value; }
    appendChild(child) {this.children.push(child);return child;}
    querySelector(selector) {return this.selectors?.[selector] || null;}
    trigger(event) {const cb=this.listeners.get(event); assert.ok(cb,event); cb({preventDefault(){}});}
}
const wrappers=[];
let id=0;
function wrapper(type,mode,expected) {
    const w=new Element();
    w.dataset={id:String(++id),type,mode,session:'session-'+id,kinduser:'guid',nonce:'test',pluginUrl:'/plugin/'};
    w.selectors=Object.fromEntries(['launch','overlay','root','close'].map(k=>['.mmogame-'+k,new Element()]));
    w.expected=expected;
    return w;
}
const requested=[];
const document={
    documentElement:{lang:'el-GR'}, readyState:'complete',
    getElementsByTagName:()=>[new Element()], createElement:()=>new Element(),
    querySelectorAll: selector => selector==='.mmogame-wrapper'?wrappers:[],
    addEventListener(){},removeEventListener(){},
};
const window={MMOGAME:{},innerWidth:1000,innerHeight:800,location:{href:'https://test.invalid/'},document};
const context=vm.createContext({window,document,wp:{i18n:{__:text=>text}},console,
    getComputedStyle:()=>({fontSize:'16px'}),setTimeout,clearTimeout,AbortController});
const run=rel=>vm.runInContext(read(rel),context,{filename:rel});
const php=read('octopus-learning-games.php');
const enqueue=php.slice(php.indexOf('function mmogame_enqueue_assets()'),php.indexOf('function mmogame_enqueue_assets_if_needed()'));
const scripts=Array.from(enqueue.matchAll(/mmogame_enqueue_script_if_exists\(\s*'[^']+'\s*,\s*'([^']+\.js)'/g), m=>m[1]);
assert.ok(scripts.length>15,'Read real frontend enqueue sequence');
assert.equal(scripts.at(-1),'js/mmogame-bootstrap.js');
scripts.slice(0,-1).forEach(run);
const g=window.MMOGAME;
const expectClass=(type,mode)=>{
    if(type==='quiz') {
        return ['arguegraph','majority','unanimity'].includes(mode)?g.quizCollaboration.MmoGame_Quiz_Collaboration:
            ({alone:g.quiz.MmoGame_Quiz_Alone,aduel:g.quiz.MmoGame_Quiz_Aduel,split:g.quiz.MmoGame_Quiz_Split})[mode];
    }
    if(type==='anagram') return ['alone','aduel','split'].includes(mode)?g.anagram.MmoGame_Anagram:g.anagramShared.MmoGame_Anagram_Shared;
    return ({
        hangman:g.hangman.MmoGame_Hangman_Modes, crossword:g.crossword.MmoGame_Crossword,
        pwn:g.pwn.MmoGame_Pwn, snakes:g.snakes.MmoGame_Snakes, syllable:g.syllable.MmoGame_Syllable,
        wordsearch:g.wordsearch.MmoGame_WordSearch,
    })[type];
};
for(const [type,modes] of Object.entries(matrix)) {
    for(const mode of modes) {
        const cls=expectClass(type,mode);
        assert.equal(typeof cls,'function',type+'/'+mode);
        wrappers.push(wrapper(type,mode,cls));
    }
}
const classes=new Set(wrappers.map(w=>w.expected));
const closed=[];
for(const cls of classes) {
    // Constructor + bootstrap run normally; intercept game entry to avoid network/gameplay.
    cls.prototype.gateOpen=function(id,pin,kinduser) {
        requested.push({game:this,id,pin,kinduser});
    };
    cls.prototype.dispose=function(){closed.push(this);};
}
const count=wrappers.length;
wrappers.push(wrapper('quiz','not-a-mode',null),wrapper('future','alone',null));
run(scripts.at(-1));
for(const w of wrappers) {
    const launch=w.querySelector('.mmogame-launch'), close=w.querySelector('.mmogame-close');
    const overlay=w.querySelector('.mmogame-overlay'), before=requested.length;
    launch.trigger('click');
    assert.equal(overlay.attributes['aria-hidden'],'false');
    if(w.expected) {
        assert.equal(requested.length,before+1,w.dataset.type+'/'+w.dataset.mode);
        const item=requested.at(-1);
        assert.equal(item.game.constructor,w.expected);
        assert.equal(item.id,Number(w.dataset.id));
        assert.equal(item.kinduser,'guid');
        assert.equal(item.game.mmogameSession,w.dataset.session);
        assert.equal(item.game.wrapper,w);
        launch.trigger('click');
        assert.equal(requested.length,before+1,'Duplicate launch prevented');
        close.trigger('click');
        assert.equal(closed.at(-1),item.game);
    } else {
        assert.equal(requested.length,before);
        assert.match(w.querySelector('.mmogame-root').children.at(-1).textContent,/class not found/);
        close.trigger('click');
    }
    assert.equal(overlay.attributes['aria-hidden'],'true');
}
assert.equal(count,61);assert.equal(requested.length,61);assert.equal(closed.length,61);

// Administration mode filtering across all game types. PHP provides the data
// attributes at runtime; these mocks verify the actual filtering JS contract.
const type=new Element(),mode=new Element(),selection=new Element();
const quizNote=new Element();
type.value='quiz';mode.value='alone';
mode.options=[...new Set(Object.values(matrix).flat())].map(value=>({value,disabled:false}));
const seatMap=modes=>JSON.stringify(Object.fromEntries(modes.map(m=>[m,[1,9]])));
mode.dataset={
    hangmanModes:'1',
    quizCollabModes:JSON.stringify(matrix.quiz.filter(m=>!['alone','aduel','split'].includes(m))),
    anagramModes:JSON.stringify(matrix.anagram.filter(m=>!['alone','aduel','split'].includes(m))),
    wordsearchModes:seatMap(matrix.wordsearch),syllableModes:seatMap(matrix.syllable),
    snakesModes:seatMap(matrix.snakes),pwnModes:seatMap(matrix.pwn),
};
const elements={mmogame_type:type,mmogame_mode:mode,mmogame_selection:selection,mmogame_quiz_collaboration_note:quizNote};
let domReady;
const adminDoc={getElementById:name=>elements[name]||null,querySelectorAll:()=>[],
    addEventListener:(event,fn)=>{if(event==='DOMContentLoaded')domReady=fn;}};
vm.runInNewContext(read('js/admin-question-bank.js'),{document:adminDoc,window},{filename:'admin-question-bank.js'});
domReady();
function enabled(){return mode.options.filter(x=>!x.disabled).map(x=>x.value).sort();}
for(const [game,modes] of Object.entries(matrix)){
    type.value=game;type.trigger('change');
    assert.deepEqual(enabled(),[...modes].sort(),game);
    for(const variant of modes){
        mode.value=variant;mode.trigger('change');assert.equal(mode.value,variant,game+'/'+variant);
        assert.equal(quizNote.hidden,!(game==='quiz'&&['arguegraph','majority','unanimity'].includes(variant)));
        if(game==='quiz') assert.equal(selection.disabled,['majority','unanimity'].includes(variant));
    }
}
type.value='quiz';mode.value='arguegraph';mode.dataset.quizCollabModes='[]';type.trigger('change');
assert.deepEqual(enabled(),['aduel','alone','split']);assert.equal(mode.value,'alone');
type.value='anagram';mode.value='majority';mode.dataset.anagramModes='[]';type.trigger('change');
assert.deepEqual(enabled(),['aduel','alone','split']);assert.equal(mode.value,'alone');
type.value='hangman';mode.value='step';mode.dataset.hangmanModes='0';type.trigger('change');
assert.deepEqual(enabled(),['alone']);assert.equal(mode.value,'alone');
console.log('PASS: all 61 actual client constructors, shortcode bootstrap routing, launch/close/session binding, invalid modes and administration filtering (DOM mocks)');
