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
const doc={documentElement:{lang:'el-GR'},createElement:tag=>new Element(tag),addEventListener(){},removeEventListener(){}};
const key=c=>c.repeat(64);
const board={mode:'splitrace',number:1,size:2,revision:0,closed:false,clue:'Φρούτο',hint:'',letters:['Ο','Λ','Μ','Η'],result:'',solution:'',done:0,key:key('c'),players:[0,1].map(i=>({seat:i,active:true,tileids:[0,1,2,3],key:key(i?'e':'d')}))};
const res={mode:'splitrace',state:1,period:1,board,scores:[0,0],ranks:[1,1],teamscores:[0,0],feedback:''};
const window={MMOGAME:{},localStorage:{getItem(){return 'a'.repeat(32)},setItem(){}},crypto:{getRandomValues:a=>a.fill(1)},fetch:async(url,request)=>{
    const args=JSON.parse(request.body);calls.push({url,args,headers:request.headers});
    return {ok:true,json:async()=>({data:args.action==='admit'?{mode:'splitrace',sessionkeys:[key('a'),key('b')],avatars:[{id:1,path:'animals/dog.svg'}]}:res})};
}};
let timer;
const context={window,document:doc,navigator:{},AbortController,clearTimeout(){},setTimeout:f=>{timer=f;return 1;}};
vm.createContext(context);
for(const name of ['mmogame-anagram-shared-language.js','mmogame-anagram-shared.js']) vm.runInContext(fs.readFileSync(path.join(root,name==='mmogame-anagram-shared-language.js'?'generated/type/anagram/js':'type/anagram/js',name),'utf8'),context);
const {MmoGame_Anagram_Shared,modes}=window.MMOGAME.anagramShared;
assert.equal(Object.keys(modes).length,6);
assert.equal(modes.splitteamrace[0],4);
(async()=>{
    const game=new MmoGame_Anagram_Shared();
    game.wrapper={dataset:{mode:'splitrace',anagramSharedUrl:'/anagram-shared',nonce:'test'}};
    game.body=new Element();game.mmogameSession='s'.repeat(32);
    await game.gateOpen(4);
    assert.equal(game.phase,'lobby');
    await game.admit();
    assert.equal(game.phase,'avatars');
    assert.equal(calls[0].args.guid,'a'.repeat(32));
    assert.equal(calls[0].args.session,'s'.repeat(32));
    assert.equal(calls[0].args.count,2);
    await game.open();
    assert.equal(game.phase,'playing');
    assert.deepEqual(calls[1].args.sessionkeys,[key('a'),key('b')]);
    assert.deepEqual(calls[1].args.avatarids,[1,1]);
    for(const i of [2,3,1,0])game.pick(0,i);
    for(const i of [2,3,1,0])game.pick(1,i);
    assert.equal(game.pending.length,2);
    game.flush();
    await new Promise(resolve=>setImmediate(resolve));
    const batch=calls[2].args;
    assert.equal(batch.action,'submit');
    assert.equal(batch.roundkey,key('c'));
    assert.equal(batch.revision,0);
    assert.deepEqual(batch.events.map(e=>e.key),[key('d'),key('e')]);
    assert.deepEqual(batch.events.map(e=>e.order),[[2,3,1,0],[2,3,1,0]]);
    game.pick(0,2);game.receive(res);
    assert.equal(game.drafts[0][0],2);
    game.receive({...res,period:2,board:null});game.schedule();
    timer();
    await new Promise(resolve=>setImmediate(resolve));
    assert.equal(calls.at(-1).args.action,'open');
    game.dispose();
    assert.equal(game.abort.signal.aborted,true);
    const boot=fs.readFileSync(path.join(root,'js/mmogame-bootstrap.js'),'utf8');
    assert.ok(boot.includes('Object.hasOwn(sharedAnagram.modes'));
    console.log('PASS: Anagram shared UI registration, admission, batch transport, draft preservation, period reopen and cleanup');
})().catch(err=>{console.error(err);process.exit(1);});
