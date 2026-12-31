const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(process.argv[2] || path.join(__dirname,'../files'));

class Element {
    constructor(tag='DIV') {
        this.tagName=tag.toUpperCase(); this.children=[]; this.dataset={}; this.attrs={}; this.isConnected=true;
        this.classList={add(){},remove(){},toggle(){}};this.style={setProperty(){}};
    }
    append(...children){this.children.push(...children);}
    prepend(...children){this.children.unshift(...children);}
    replaceChildren(...children){this.children=children;}
    setAttribute(k,v){this.attrs[k]=v;}
    removeAttribute(k){delete this.attrs[k];}
    addEventListener(){}
    querySelector(){return null;}
    contains(){return false;}
}
const calls=[];
const doc={
    documentElement:{lang:'el-GR'},hidden:false,
    createElement:tag=>new Element(tag),createElementNS:(_,tag)=>new Element(tag),
    addEventListener(){},removeEventListener(){},
};
const window={
    MMOGAME:{pluginUrl:'http://localhost/plugin/'},localStorage:{getItem(){return 'a'.repeat(32)},setItem(){}},
    crypto:{getRandomValues:a=>a.fill(1)},requestAnimationFrame(){},
    fetch:async(url,request)=>{
        const args=JSON.parse(request.body);calls.push({url,args,headers:request.headers});
        return {ok:true,json:async()=>({data:args.action==='admit'?
            {mode:'split',settings:{seats:2},sessionkeys:['a'.repeat(64),'b'.repeat(64)],avatars:[{id:1,path:'animals/dog.svg'}]}:
            {state:1,period:1,boards:[],mode:'split',settings:{seats:2},feedback:'',grades:[0,0],ranks:[1,1]}})};
    }
};
const context={window,document:doc,navigator:{},performance:{now:()=>1},AbortController,clearTimeout,setTimeout:()=>0};
vm.createContext(context);
vm.runInContext(fs.readFileSync(path.join(root,'generated/type/wordsearch/js/mmogame-wordsearch.js'),'utf8'),context);
const {MmoGame_WordSearch,modes}=window.MMOGAME.wordsearch;
assert.equal(Object.keys(modes).length,7);
(async()=>{
    const game=new MmoGame_WordSearch();
    game.wrapper={dataset:{mode:'split',wordsearchSettings:'{"seats":2}',wordsearchUrl:'/wordsearch',nonce:'test'}};
    game.body=new Element();game.mmogameSession='s'.repeat(32);
    await game.gateOpen(1,0,'guid','',null);
    assert.equal(game.phase,'lobby');
    assert.equal(game.countAll,2);
    assert.equal(calls[0].args.action,'admit');
    assert.equal(calls[0].args.session,'s'.repeat(32));
    assert.equal(calls[0].args.guid,'a'.repeat(32));
    assert.equal(calls[0].args.count,2);
    assert.equal(calls[0].headers['X-WP-Nonce'],'test');
    let received;
    game.receive=(data,action)=>{received=action;};
    game.start();await game.queue;
    assert.equal(received,'open');
    assert.deepEqual(calls[1].args.sessionkeys,['a'.repeat(64),'b'.repeat(64)]);
    assert.deepEqual(calls[1].args.avatarids,[1,1]);
    const player=game.players[0];
    game.phase='playing';player.card=new Element();player.board={key:'c'.repeat(64),revision:5};
    game.transmit('select',player,{first:7,last:27});await game.queue;
    assert.equal(calls[2].args.action,'select');
    assert.equal(calls[2].args.attemptkey,'c'.repeat(64));
    assert.equal(calls[2].args.revision,5);
    assert.equal(calls[2].args.first,7);
    assert.equal(calls[2].args.last,27);
    assert.equal(calls[2].args.seat,0);
    assert.equal(calls[2].args.score,undefined);
    // Select first and last cells through the actual input method.
    let transmitted;
    game.transmit=(action,p,args)=>{transmitted={action,args};};
    game.move=()=>{};game.say=()=>{};
    player.board={size:8,complete:false};player.first=null;player.confirm=null;
    game.select(player,0);game.select(player,18);
    assert.deepEqual(JSON.parse(JSON.stringify(transmitted)),{action:'select',args:{first:0,last:18}});
    let cancelled=false;
    game.command=(p,cmd)=>{cancelled=p===player && cmd===0;};
    assert.equal(game.handlesEscape(),true);
    game.keyDown({code:'Escape',preventDefault(){}});
    assert.equal(cancelled,true);
    game.dispose();
    assert.equal(game.dead,true);
    assert.equal(game.abort.signal.aborted,true);

    const other=new MmoGame_WordSearch();
    other.mode='split';other.phase='playing';other.period=1;other.countAll=2;
    other.players=[{i:0,board:{key:'a',revision:0},points:new Element(),rank:new Element()},{i:1,board:{key:'b',revision:0},points:new Element(),rank:new Element()}];
    let rendered=[];other.paint=(p,board)=>{rendered.push(p.i);p.board=board;};
    other.receive({period:1,state:1,grades:[0,0],ranks:[1,1],boards:[
        {seat:0,revision:1,key:'a',step:1,locked:true},
        {seat:1,revision:0,key:'b',step:1}],feedback:''},'sync');
    assert.deepEqual(rendered,[0]);
    const race=new MmoGame_WordSearch();
    race.mode='splitrace';race.phase='playing';race.period=1;race.countAll=2;race.race=true;race.shared=false;
    race.players=[{i:0,board:{key:'a',revision:1},updates:'1',points:new Element(),rank:new Element()},
        {i:1,board:{key:'b',revision:1},updates:'1',points:new Element(),rank:new Element()}];
    race.match={done:false};
    race.paint=(p,board)=>{rendered.push(p.i);p.board=board;};
    race.raceSummary=()=>{};
    rendered=[];
    race.receive({period:1,state:1,grades:[1,1],ranks:[1,1],boards:[
        {seat:0,revision:1,key:'a',complete:true,clues:[{word:'ΜΑΜΑ',start:0,end:3}]},
        {seat:1,revision:2,key:'b',complete:true,clues:[{word:'ΜΑΜΑ',start:0,end:3}]}],
        round:{done:true,groups:[{members:[0],won:1,place:1,finish:1},{members:[1],won:1,place:2,finish:2}]},
        feedback:''},'sync');
    assert.deepEqual(rendered,[0,1]);
    const boot=fs.readFileSync(path.join(root,'js/mmogame-bootstrap.js'),'utf8');
    assert.ok(boot.includes("Object.hasOwn(wordsearch.modes"));
    assert.ok(boot.includes("!game?.handlesEscape?.()"));
    console.log('PASS: WordSearch 7 mode registration, REST admission, seat transport, revisions, sync and disposal');
})().catch(err=>{console.error(err);process.exitCode=1;});
