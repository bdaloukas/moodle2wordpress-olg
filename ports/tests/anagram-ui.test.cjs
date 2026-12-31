const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const crypto=require('node:crypto').webcrypto;
const root=path.resolve(process.argv[2]||path.join(__dirname,'../files'));
class Elem {
 constructor(tag){this.tagName=tag.toUpperCase();this.children=[];this.className='';this._text='';this.handlers={};this.disabled=false;this.attrs={};this.dataset={};}
 set textContent(t){this._text=String(t);this.children=[];}get textContent(){return this._text+this.children.map(c=>c.textContent).join('');}
 append(...c){this.children.push(...c);}
 focus(){this.focused=true;}setAttribute(k,v){this.attrs[k]=String(v);}
 addEventListener(name,fn){this.handlers[name]=fn;}removeEventListener(name){delete this.handlers[name];}
 querySelectorAll(s){const sel=s.split(',');const match=(n,k)=>k.startsWith('.')?n.className.split(' ').includes(k.slice(1)):n.tagName===k.toUpperCase();
  const out=[];for(const c of this.children){if(sel.some(k=>match(c,k)))out.push(c);out.push(...c.querySelectorAll(s));}return out;}
 querySelector(s){return this.querySelectorAll(s)[0]||null;}
}
const storage=new Map(),doc={documentElement:{lang:'el'},createElement:tag=>new Elem(tag)};
let state={attemptkey:'a'.repeat(64),revision:0,letters:['Τ','Α','Τ'],clue:'Clue',hint:'Hint',done:false,result:'open',retry:false,position:1,wordcount:1,total:0,mastered:0,roundpoints:0};
let req=[],fail=false,deferred=null;
const window={crypto,MMOGAME:{},localStorage:{getItem:k=>storage.get(k),setItem:(k,v)=>storage.set(k,v)},fetch:async(url,init)=>{
 const args=JSON.parse(init.body);req.push(args);
 if(deferred)await deferred;
 if(fail){fail=false;throw Error('network');}
 return {ok:true,json:async()=>({data:{...state,...args.action==='start'?{sessionkey:(args.seat?'d':'c').repeat(64)}:{}}})};
}};
vm.runInNewContext(fs.readFileSync(path.join(root,'type/anagram/js/mmogame-anagram.js'),'utf8'),{window,document:doc,Uint8Array,Map,AbortController,Math});
const api=window.MMOGAME.anagram;
function game(mode='alone'){const c=new api.MmoGame_Anagram();c.wrapper={dataset:{mode,anagramUrl:'/anagram',nonce:'nonce'}};c.body=new Elem('root');c.mmogameSession='s'.repeat(32);return c;}
(async()=>{
 assert.equal(api.glyph(' '),'␣');
 assert.equal(api.digitKey({code:'Digit3'}).seat,0);
 assert.equal(api.digitKey({code:'Numpad2'}).seat,1);
 assert.equal(api.digitKey({code:'Digit1',target:{tagName:'INPUT'}}),null);
 const c=game();await c.gateOpen(3,0,'guid');const seat=c.players[0];await seat.send('start');
 assert.equal(req[0].guid,c.guid);assert.equal(req[0].seat,0);assert.equal(seat.sessionkey,'c'.repeat(64));
 assert.equal(seat.root.querySelectorAll('.olg-anagram-rack')[0].querySelectorAll('button').length,3);
 assert.ok(seat.choose(0));assert.ok(!seat.choose(0));assert.ok(seat.choose(2));assert.ok(seat.undo());
 assert.equal(seat.selection.join(','),'0');
 // Final tile triggers submission as indices, never a trusted answer string.
 state={...state,revision:1,retry:true,letters:['Α','Τ','Τ']};
 seat.choose(1);seat.choose(2);
 await new Promise(resolve=>setImmediate(resolve));
 assert.deepEqual(req.at(-1).order,[0,1,2]);assert.equal(req.at(-1).revision,0);assert.ok(!('answer'in req.at(-1)));
 assert.equal(seat.state.revision,1);assert.equal(seat.selection.length,0);
 // Retry a failed skip with the same revision and attempt.
 fail=true;await seat.send('skip');assert.ok(seat.failed);
 const retry=seat.root.querySelector('.olg-anagram-status').querySelector('button');
 state={...state,done:true,result:'skipped',solution:'ΤΑΤ',submitted:'',revision:2};
 await retry.handlers.click();assert.equal(req.at(-1).action,'skip');assert.equal(req.at(-1).revision,1);
 assert.match(seat.root.querySelector('.olg-anagram-result').textContent,/ΤΑΤ/);
 state={...state,done:false,result:'open',revision:0,attemptkey:'b'.repeat(64),letters:['C','T','A']};
 await seat.send('next');assert.equal(req.at(-1).attemptkey,'a'.repeat(64));assert.equal(seat.state.attemptkey,'b'.repeat(64));
 const split=game('split');await split.gateOpen(3,0,'guid');split.startSeats(9);
 assert.equal(split.players.length,9);assert.equal(split.guid,c.guid);
 await split.players[0].send('start');await split.players[1].send('start');
 assert.notEqual(split.players[0].sessionkey,split.players[1].sessionkey);
 split.body.handlers.keydown({code:'Digit1',preventDefault(){}});
 split.body.handlers.keydown({code:'Numpad2',preventDefault(){}});
 assert.equal(split.players[0].selection.join(','),'0');assert.equal(split.players[1].selection.join(','),'1');
 const nine=split.players[8];await nine.send('start');assert.equal(req.at(-1).seat,8);
 let release;deferred=new Promise(r=>release=r);
 const wait=nine.send('current');const count=req.length;await nine.send('skip');assert.equal(req.length,count);
 split.dispose();nine.root.textContent='closed';release();await wait;assert.equal(nine.root.textContent,'closed');
 assert.equal(split.body.handlers.keydown,undefined);
 console.log('PASS: Anagram UI mocks (duplicate tiles, order, revision, retry, nine seats, keyboard, disposal)');
})().catch(err=>{console.error(err);process.exitCode=1;});
