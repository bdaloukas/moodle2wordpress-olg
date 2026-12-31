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
            {mode:'majority',settings:{sum:9,height:10,seats:2},sessionkeys:['a'.repeat(64),'b'.repeat(64)],avatars:[{id:1,path:'animals/dog.svg'}]}:
            {state:1,period:1,tables:[],mode:'majority',settings:{sum:9,height:10,seats:2},feedback:'',grades:[0,0],ranks:[1,1]}})};
    }
};
const context={window,document:doc,navigator:{},performance:{now:()=>1},AbortController,clearTimeout,setTimeout:()=>0};
vm.createContext(context);
vm.runInContext(fs.readFileSync(path.join(root,'generated/type/pwn/js/mmogame-pwn.js'),'utf8'),context);
const {MmoGame_Pwn,modes}=window.MMOGAME.pwn;
assert.equal(Object.keys(modes).length,16);
(async()=>{
    const game=new MmoGame_Pwn();
    game.wrapper={dataset:{mode:'majority',pwnSettings:'{"sum":9,"height":10,"seats":2}',pwnUrl:'/pwn',nonce:'test'}};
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
    game.phase='playing';player.board={key:'c'.repeat(64),revision:5};
    game.transmit('drop',player,{column:3});await game.queue;
    assert.equal(calls[2].args.action,'drop');
    assert.equal(calls[2].args.attemptkey,'c'.repeat(64));
    assert.equal(calls[2].args.revision,5);
    assert.equal(calls[2].args.column,3);
    assert.equal(calls[2].args.seat,0);
    assert.equal(calls[2].args.score,undefined);
    game.dispose();
    assert.equal(game.dead,true);
    assert.equal(game.abort.signal.aborted,true);

    // Check independent keyboard routing and revision-preserving sync.
    const other=new MmoGame_Pwn();
    other.mode='split';other.phase='playing';other.help={open:false};
    other.players=[{i:0,cursor:4,task:{}},{i:1,cursor:5,task:{}}];
    let choice;other.aim=(p,col)=>choice=[p.i,col];
    const event=code=>({code,target:{tagName:'DIV'},preventDefault(){}});
    other.keyDown(event('KeyA'));assert.deepEqual(choice,[0,3]);
    other.keyDown(event('ArrowRight'));assert.deepEqual(choice,[1,6]);
    other.tables=new Map([[0,{users:[{seat:0,revision:0,key:'a'}]}],[1,{users:[{seat:1,revision:0,key:'b'}]}]]);
    other.period=1;other.countAll=2;
    other.duelbox=new Element();
    let installed=[];other.install=table=>installed.push(table.leader);
    other.receive({period:1,state:1,grades:[0,0],ranks:[1,1],tables:[
        {leader:0,users:[{seat:0,revision:1,key:'a'}]},
        {leader:1,users:[{seat:1,revision:0,key:'b'}]}],feedback:'placed'},'sync');
    assert.deepEqual(installed,[0]);
    const boot=fs.readFileSync(path.join(root,'js/mmogame-bootstrap.js'),'utf8');
    assert.ok(boot.includes("Object.hasOwn(pwn.modes"));
    console.log('PASS: PWN 16 mode registration, REST admission, seat transport, revisions, keyboard, sync and disposal');
})().catch(err=>{console.error(err);process.exitCode=1;});
