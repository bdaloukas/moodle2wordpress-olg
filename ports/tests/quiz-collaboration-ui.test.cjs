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
const q=(id)=>({entryid:id,text:'Ερώτηση',options:[{id:id*10+1,text:'Α'},{id:id*10+2,text:'Β'}]});
let period=1,rev=0,joined=false,slots=[{seat:0,answered:0,question:q(1)},{seat:1,answered:0,question:q(1)}];
let pendingReply,limited=false;
const view=()=>({mode:'arguegraph',phase:'initial',station:1,rev,size:2,questions:2,slots:JSON.parse(JSON.stringify(slots))});
const window={MMOGAME:{},localStorage:{getItem(){return 'a'.repeat(64)},setItem(){}},
    crypto:{getRandomValues:a=>a.fill(2)},
    fetch:async(url,request)=>{
        const args=JSON.parse(request.body);calls.push({url,args,headers:request.headers});
        let data;
        if(limited){limited=false;return {ok:false,status:429,json:async()=>({data:{errorcode:'rate_limited',retryafter:30}})};}
        if(args.period&&args.period!==period)data={errorcode:'period_changed',period};
        else if(args.action==='join'){joined=true;data={period,view:view()};}
        else if(!joined)data={errorcode:'join_required',period};
        else if(args.action==='vote'){
            assert.equal(args.rev,rev);
            assert.equal(args.entry,slots[args.seat].question.entryid);
            if(args.seat===0 && pendingReply)await pendingReply;
            rev++;slots[args.seat]={seat:args.seat,answered:1,question:q(2)};
            data={period,view:view()};
        }else data={period,view:view()};
        return {ok:true,json:async()=>({data})};
    }};
let timer;const context={window,document:doc,navigator:{},AbortController,clearTimeout(){},setTimeout:f=>{timer=f;return 1;}};
vm.createContext(context);
for(const name of ['mmogame-quiz-collaboration-language.js','mmogame-quiz-collaboration.js'])vm.runInContext(fs.readFileSync(path.join(root,name==='mmogame-quiz-collaboration-language.js'?'generated/type/quiz/js':'type/quiz/js',name),'utf8'),context);
const {modes,MmoGame_Quiz_Collaboration}=window.MMOGAME.quizCollaboration;
assert.equal(modes.length,3);
(async()=>{
    const game=new MmoGame_Quiz_Collaboration();
    game.wrapper={dataset:{mode:'arguegraph',quizCollaborationUrl:'/quiz-collaboration',nonce:'test'}};
    game.body=new Element();game.mmogameSession='s'.repeat(32);
    await game.gateOpen(4);
    assert.equal(game.view,null);
    game.code.value='abcdef123456';await game.join();
    assert.equal(game.view.phase,'initial');assert.equal(calls[1].args.code,'abcdef123456');
    assert.equal(calls[1].args.size,2);assert.equal(calls[1].args.session,'s'.repeat(32));
    let release;pendingReply=new Promise(r=>release=r);
    game.vote(0,11);game.vote(1,12);game.vote(0,12);
    assert.equal(game.queue.length,1); // second seat queued, duplicate first locked
    release();await new Promise(r=>setImmediate(r));await new Promise(r=>setImmediate(r));
    assert.deepEqual(calls.filter(c=>c.args.action==='vote').map(c=>[c.args.seat,c.args.rev,c.args.answer]),[[0,0,11],[1,1,12]]);
    assert.equal(game.view.slots[0].answered,1);assert.equal(game.view.slots[1].answered,1);
    assert.equal(game.pending.size,0);
    limited=true;await game.sync();assert.ok(game.blockedUntil>Date.now());const count=calls.length;await game.sync();assert.equal(calls.length,count);game.blockedUntil=0;
    period=2;timer();await new Promise(r=>setImmediate(r));assert.equal(game.view,null);assert.equal(game.period,2);
    game.dispose();assert.equal(game.abort.signal.aborted,true);
    const boot=fs.readFileSync(path.join(root,'js/mmogame-bootstrap.js'),'utf8');
    assert.ok(boot.includes('collaborative?.modes.includes'));
    console.log('PASS: Quiz collaboration UI registry, join credential, serialized simultaneous seat requests, revision refresh, new period and disposal');
})().catch(err=>{console.error(err);process.exit(1);});
