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
const window={crypto,MMOGAME:{},localStorage:{getItem:k=>storage.get(k),setItem:(k,v)=>storage.set(k,v)},fetch:async(url,init)=>{
  const args=JSON.parse(init.body);requests.push(args);
  if(deferred){await deferred;}
  if(fail){fail=false;throw Error('network');}
  return {ok:true,json:async()=>({data:{...state,...args.action==='start'?{sessionkey:userKey}:{}}})};
}};
vm.runInNewContext(fs.readFileSync(path.join(root,'type/hangman/js/mmogame-hangman.js'),'utf8'),{window,document:doc,Uint8Array,Map,AbortController});
const C=window.MMOGAME.hangman.MmoGame_Hangman_Alone;
function game(){const g=new C();g.body=new Elem('root');g.wrapper={dataset:{hangmanUrl:'/api',nonce:'nonce'}};g.mmogameSession=session;return g;}
(async()=>{
  assert.equal(window.MMOGAME.hangman.fold('ά'),'Α');
  const g=game(); await g.gateOpen(3,0,'guid');
  assert.match(g.guid,/^[a-f0-9]{32}$/);
  assert.ok(g.body.querySelector('.olg-hangman-gate'));
  g.nickname='Test'; await g.send('start');
  assert.equal(requests[0].guid,g.guid);assert.equal(requests[0].session,session);
  assert.equal(g.sessionkey,userKey);assert.ok(!('sessionkey'in g.state));
  assert.equal(g.body.querySelectorAll('.olg-hangman-key').length,24);
  state={...state,used:'Α',word:'Α___Α'};
  await g.send('guess','Α');
  assert.equal(requests[1].attemptkey,key);assert.equal(requests[1].sessionkey,userKey);
  assert.ok(g.body.querySelectorAll('.olg-hangman-key').find(n=>n.textContent==='Α').disabled);
  assert.equal(g.body.querySelector('.olg-hangman-word').textContent,'Α _ _ _ Α');
  // Retry after a failed network request must keep the original action and key.
  fail=true; await g.send('guess','Β');
  assert.match(g.body.querySelector('.olg-hangman-status').textContent,/Αποτυχία/);
  const retry=g.body.querySelector('.olg-hangman-status').querySelector('button');
  state={...state,used:'ΑΒ',errors:1};
  await retry.handlers.click();
  assert.equal(requests.at(-1).attemptkey,key);assert.equal(requests.at(-1).letter,'Β');
  assert.equal(g.state.errors,1);
  state={...state,done:true,won:true,points:5,total:5,word:'Αθήνα'};
  await g.send('current');
  assert.equal(g.body.querySelectorAll('.olg-hangman-key').length,0);
  assert.match(g.body.querySelector('.olg-hangman-result').textContent,/5/);
  state={...state,attemptkey:nextKey,lang:'en',word:'___',done:false,won:false,used:'',errors:0,points:0};
  await g.send('next');
  assert.equal(requests.at(-1).attemptkey,key);
  assert.equal(g.body.querySelectorAll('.olg-hangman-key').length,26);
  const reopened=game();await reopened.gateOpen(3,0,'guid');assert.equal(reopened.guid,g.guid);
  let resolve; deferred=new Promise(r=>resolve=r);
  const pending=g.send('current');const count=requests.length;
  await g.send('guess','C'); assert.equal(requests.length,count,'busy prevents parallel requests');
  g.dispose();g.body.textContent='closed';resolve();await pending;
  assert.equal(g.body.textContent,'closed','closed game ignores late reply');
  console.log('PASS: Hangman DOM/REST mocks (gate, Greek/English, retries, score, next, identity, busy, close)');
})().catch(err=>{console.error(err);process.exitCode=1;});
