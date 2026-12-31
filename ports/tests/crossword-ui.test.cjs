const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const root=path.resolve(process.argv[2]||path.join(__dirname,'../files'));
const context={window:{},document:{documentElement:{lang:'el'}}};
vm.createContext(context);
vm.runInContext(fs.readFileSync(path.join(root,'type/crossword/js/mmogame-crossword.js'),'utf8'),context);
const cw=context.window.MMOGAME.crossword;
assert.equal(cw.letter('ά'),'Α');assert.equal(cw.letter('ς'),'Σ');assert.equal(cw.letter('a'),'A');assert.equal(cw.letter('A1'),'');
assert.deepEqual(Array.from(cw.coords({x:1,y:3,dir:2,length:3})),['1:3','1:4','1:5']);
assert.equal(cw.routeKey({key:'α'},2,0).seat,0);assert.equal(cw.routeKey({key:'Α'},2,0).seat,1);
assert.equal(cw.routeKey({key:'Enter',shiftKey:true},2,0).seat,1);
assert.equal(cw.routeKey({key:'a',target:{tagName:'INPUT'}},2,0),null);
const base={attemptkey:'a'.repeat(64),revision:0,locked:{},grid:[
 {id:1,x:0,y:0,dir:1,length:3,clue:'Clue',number:1,owned:true,status:'open'},
 {id:2,x:1,y:0,dir:2,length:3,clue:'Another clue',number:2,owned:true,status:'open'}]};
assert.equal(cw.valid(base),true);assert.equal(cw.valid({...base,grid:[{...base.grid[0],x:14},base.grid[1]]}),false);
const bootstrap=fs.readFileSync(path.join(root,'js/mmogame-bootstrap.js'),'utf8');
for(const mode of ['alone','aduel','split','splitrace','cooperative'])assert.ok(bootstrap.includes('crossword'+mode+': crossword.MmoGame_Crossword'));
const owner={mode:'alone',t:{},lang:'en',storageKey:'x',active:0,players:[]};
const seat=new cw.Seat(owner,{},0);seat.state=base;seat.active=1;seat.render=()=>{};seat.focus=()=>{};
seat.state.locked={'1:0':'A'};
assert.ok(seat.type('C'));assert.ok(seat.type('T'));assert.equal(seat.draft['1:0'],undefined);
let call;seat.send=(...x)=>{call=x;};assert.ok(seat.submit());assert.deepEqual(call,['submit',1,'CAT']);
console.log('PASS: Crossword UI contracts, Greek keyboard, seat routing, locked crossings, five mode registrations');
