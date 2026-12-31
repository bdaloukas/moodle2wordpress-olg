/** Isolated DOM/REST mock tests, runnable with Node without a real browser. */
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const crypto=require('node:crypto').webcrypto;
const root=path.resolve(process.argv[2]||path.join(__dirname,'../files'));
class Elem {
  constructor(tag){this.tagName=tag;this.children=[];this.className='';this._text='';this.handlers={};this.disabled=false;this.attrs={};this.dataset={};}
  set textContent(t){this._text=String(t);this.children=[];} get textContent(){return this._text+this.children.map(c=>c.textContent).join('');}
  append(...children){this.children.push(...children);}
  focus(){this.focused=true;}
  setAttribute(k,v){this.attrs[k]=String(v);}
  addEventListener(name,fn){this.handlers[name]=fn;}
  removeEventListener(name){delete this.handlers[name];}
  querySelectorAll(selector){
    const sel=selector.split(',');
    const match=(n,s)=>s.startsWith('.')?n.className.split(' ').includes(s.slice(1)):n.tagName===s;
    const out=[]; for (const n of this.children){if(sel.some(s=>match(n,s)))out.push(n);out.push(...n.querySelectorAll(selector));}
    return out;
  }
  querySelector(s){return this.querySelectorAll(s)[0]||null;}
  getContext(){return {beginPath(){},moveTo(){},lineTo(){},stroke(){},arc(){}};}
}
const storage=new Map();
const doc={documentElement:{lang:'el'},createElement:tag=>new Elem(tag)};
const session='s'.repeat(32),userKey='c'.repeat(64),key='a'.repeat(64),nextKey='b'.repeat(64);
let requests=[], fail=false, state={attemptkey:key,lang:'el',clue:'Clue',word:'_____',used:'',errors:0,done:false,won:false,points:0,total:0,round:1};
let deferred=null;
let timers = [];
const window={setTimeout:fn=>{timers.push(fn);return timers.length;},clearTimeout:id=>{timers[id-1]=null;},crypto,MMOGAME:{},localStorage:{getItem:k=>storage.get(k),setItem:(k,v)=>storage.set(k,v)},fetch:async(url,init)=>{
  const args=JSON.parse(init.body);requests.push(args);
  if(deferred){await deferred;}
  if(fail){fail=false;throw Error('network');}
  return {ok:true,json:async()=>({data:{...state,...args.action==='start'?{sessionkey:args.seat?'d'.repeat(64):userKey}:{}}})};
}};
vm.runInNewContext(fs.readFileSync(path.join(root,'type/hangman/js/mmogame-hangman.js'),'utf8'),{window,document:doc,Uint8Array,Map,AbortController});
const C=window.MMOGAME.hangman.MmoGame_Hangman_Alone;
function game(){const g=new C();g.body=new Elem('root');g.wrapper={dataset:{hangmanUrl:'/api',nonce:'nonce'}};g.mmogameSession=session;return g;}

const modeAPI=window.MMOGAME.hangman;
(async()=>{
  assert.equal(modeAPI.splitKey({key:'α'}).seat,0);
  assert.equal(modeAPI.splitKey({key:'Ά'}).seat,1);
  assert.equal(modeAPI.splitKey({key:'Ά'}).letter,'Α');
  assert.equal(modeAPI.splitKey({key:'Enter',shiftKey:true}).seat,1);
  assert.equal(modeAPI.splitKey({key:'Enter',code:'NumpadEnter'}).seat,1);
  assert.equal(modeAPI.splitKey({key:'a',target:{tagName:'INPUT'}}),null);
  assert.equal(modeAPI.splitKey({key:'a',ctrlKey:true}),null);
  const c=new modeAPI.MmoGame_Hangman_Modes();
  c.wrapper={dataset:{mode:'split',hangmanUrl:'/api'}};
  c.body=new Elem('root');c.mmogameSession=session;
  await c.gateOpen(3,0,'guid');
  assert.equal(c.seats.length,2);
  assert.equal(c.seats[0].guid,c.seats[1].guid);
  assert.notEqual(c.seats[0].nicknameKey,c.seats[1].nicknameKey);
  await c.seats[0].send('start');await c.seats[1].send('start');
  assert.equal(requests.at(-2).seat,0); assert.equal(requests.at(-1).seat,1);
  assert.notEqual(c.seats[0].sessionkey,c.seats[1].sessionkey);
  c.body.handlers.keydown({key:'α',preventDefault(){}});
  assert.equal(requests.at(-1).seat,0);
  c.body.handlers.keydown({key:'Β',preventDefault(){}});
  assert.equal(requests.at(-1).seat,1);
  c.dispose();assert.equal(c.body.handlers.keydown,undefined);
  const step=game();step.mode='step';await step.gateOpen(4,0,'guid');
  state={stepstate:'waiting',stepround:0,total:0,round:1};
  await step.send('start');
  assert.equal(step.state.stepstate,'waiting');
  assert.ok(timers.some(Boolean));
  state={stepstate:'guessing',stepround:1,attemptkey:key,lang:'en',word:'___',clue:'Clue',used:'',errors:0,done:false,won:false,points:0,total:0};
  await step.send('current','',true);
  assert.equal(step.body.querySelectorAll('.olg-hangman-key').length,26);
  state={...state,stepstate:'finished',done:true,errors:6,word:'___'};
  await step.send('current','',true);
  assert.ok(!step.body.querySelector('.olg-hangman-result').querySelector('button'));
  state={...state,stepstate:'reveal',word:'CAT'};
  await step.send('current','',true);
  assert.ok(step.body.querySelector('.olg-hangman-result').textContent.includes('CAT'));
  step.dispose();assert.ok(!timers.some(Boolean));
  console.log('PASS: Hangman mode UI mocks (two seats, keyboard routing, polling and reveal)');
})().catch(err=>{console.error(err);process.exitCode=1;});
