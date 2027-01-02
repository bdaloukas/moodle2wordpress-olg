const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const plugin = process.argv[2] || path.join(__dirname, '../files');
const window = {MMOGAME: {MmoGame: class {}, quiz: {}}};
const context = {window, document: {createElement:()=>({})}, wp: {i18n: {__: t => t}}, console, setTimeout, clearTimeout, AbortController};
vm.runInNewContext(fs.readFileSync(path.join(plugin,'generated/js/mmogamesplit.js'),'utf8'), context);
vm.runInNewContext(fs.readFileSync(path.join(plugin,'generated/type/quiz/js/mmogametypequizsplit.js'),'utf8'), context);
const Split = window.MMOGAME.quiz.MmoGame_Quiz_Split;
function fixture() {
  const instance = new Split();
  const element = {style:{}, setAttribute(){}, textContent:''};
  const item = {attemptkey:'attempt1', answer:4, timestart:100, timeanswer:110, tools:0};
  const sp = {position:0, attempts:[item], server:[item], definition:element, isWaitingContinue:true};
  instance.sessionkeys = ['session1','session2'];
  instance.splits=[sp];
  return {instance,sp,item,element};
}
(async()=>{
  let n=0;
  // The actual gate <select> gives a string, even when its options are numeric.
  // Exercise the real change listener and the real attempt readiness check.
  for (const count of [2, 4, 9]) {
    const instance = new Split();
    const nodes = {};
    let ran = 0;
    instance.countAll=1; instance.body={textContent:''}; instance.padding=1; instance.iconSize=10;
    instance.getContrastingColor=()=>''; instance.computeSizes=()=>{};
    instance.getMinIconSize=()=>1; instance.createScreen=()=>{ran++;};
    instance.createDivMessageStart=()=>{throw new Error('Unexpected waiting screen with valid attempts');};
    instance.showError=(_where,error)=>{throw error;};
    instance.gateSendStartSessions=()=>{};
    instance.createDOMElement=(_tag,opts)=>{
      const node={appendChild(){},addEventListener(name,fn){this[name]=fn;}};
      nodes[opts.classnames]=node; return node;
    };
    instance.gateCreateSidebar();
    const select=nodes['mmogame-select-split'];
    select.value=String(count); select.change();
    assert.equal(instance.countAll,count,'Seat count must remain a number after a UI selection');
    assert.equal(instance.countX*instance.countY,count);
    instance.sessionkeys=Array.from({length:count},(_,i)=>'session'+i);
    instance.info={avatars:['avatar.svg']};
    instance.gategetavatar=()=>0;
    instance.splits=Array.from({length:count},(_,i)=>({avatarid:i+1,avatarpos:0}));
    instance.callExternal=async(method,args)=>{
      assert.equal(method,'mmogame_quiz_get_attempts_split');
      assert.equal(args.sessionkeys,instance.sessionkeys.join(','));
      return {state:1,statetime:0,attemptkeys:instance.sessionkeys.map((_,i)=>'attempt'+i),countqueries:1};
    };
    await instance.callGetAttemptsSplit();
    assert.equal(ran,1,'Valid attempts should open gameplay immediately'); n++;
  }
  {
    const instance=new Split();
    instance.countAll=2;
    instance.info={avatars:['a.svg','b.svg'],numavatars:[1,1]};
    instance.sessionkeys=['session1','session2'];
    instance.splits=[{avatarid:1,avatarpos:0},{avatarid:2,avatarpos:0}];
    const gateInfo=instance.info;
    let waiting=0, started=0, calls=0;
    instance.computeSizes=()=>{};instance.getMinIconSize=()=>1;
    instance.createScreen=()=>{started++;};
    instance.createDivMessageStart=()=>{waiting++;};
    instance.showError=(_where,error)=>{throw error;};
    instance.callExternal=async()=>{
      calls++;
      return calls===1 ? {state:0,attemptkeys:[]} : {state:1,attemptkeys:['a','b'],statetime:0};
    };
    const previousTimer=context.setTimeout;
    let retry;
    try {
      context.setTimeout=(fn,_delay)=>{retry=fn;};
      await instance.callGetAttemptsSplit();
      assert.equal(waiting,1);
      assert.equal(instance.info,gateInfo,'Waiting must preserve gate data for retries');
      assert.equal(typeof retry,'function');
      await instance.callGetAttemptsSplit();
      assert.equal(started,1);
      assert.equal(calls,2); n++;
    } finally { context.setTimeout=previousTimer; }
  }
  {
    const {instance,sp,element} = fixture();
    instance.callExternal=async (method,params)=>{
      assert.equal(method,'mmogame_quiz_send_answers_split');
      assert.equal(params.feedbackonly,1); assert.equal(params.sessionkeys,'session1'); assert.equal(params.answers,'4');
      return {feedbacksaved:1,savedattemptkeys:['attempt1'],specificfeedback:'<example> ελληνικά'};
    };
    await instance.requestSpecificFeedback(sp);
    assert.equal(element.textContent,'<example> ελληνικά'); assert.equal(sp.server.length,0); assert.equal(sp.feedbackPending,false);n++;
  }
  {
    const {instance,sp,element} = fixture();
    instance.callExternal=async()=>{throw new Error('network');};
    await instance.requestSpecificFeedback(sp);
    assert.equal(sp.server.length,1); assert.equal(element.textContent,'js_feedback_unavailable'); assert.equal(sp.feedbackPending,false);n++;
  }
  {
    const {instance,sp} = fixture();
    instance.callExternal=async()=>({feedbacksaved:1,savedattemptkeys:['other'],specificfeedback:'wrong seat'});
    await instance.requestSpecificFeedback(sp);
    assert.equal(sp.server.length,1); assert.equal(sp.definition.textContent,'js_feedback_unavailable');n++;
  }
  {
    const {instance,sp,element} = fixture();
    let release;
    instance.callExternal=()=>new Promise(resolve=>{release=resolve;});
    const pending=instance.requestSpecificFeedback(sp);
    instance.continueAnswer(0); assert.equal(sp.attempts.length,1);
    sp.attempts=[{attemptkey:'new'}];
    release({feedbacksaved:1,savedattemptkeys:['attempt1'],specificfeedback:'old feedback'});
    await pending; assert.equal(element.textContent,'');assert.equal(sp.server.length,0);n++;
  }
  {
    const {instance,sp} = fixture();
    sp.server=[]; sp.attempts=[];
    instance.showCursor=()=>{}; instance.copySplitData=()=>{}; instance.updateGrade=()=>{}; instance.updatePercent=()=>{}; instance.showNextQuestion=()=>{};
    instance.callExternal=async(method,args)=> {
      assert.equal(method,'mmogame_quiz_get_attempts_split');assert.equal(args.sessionkeys,'session1');
      return {state:1,attemptkeys:['new'],feedbackenabled:1};
    };
    await instance.askNextQuestions(sp);assert.equal(sp.sendingBatch,false);n++;
  }
  {
    const {instance,sp} = fixture();
    const item=sp.server[0]; const other={...item,attemptkey:'attempt2'};
    sp.server=[item,other];
    const args=instance.makeSubmission(sp,sp.server,false);
    assert.equal(args.sessionkeys,'session1,session1');assert.equal(args.attemptkeys,'attempt1,attempt2');assert.equal(args.feedbackonly,0);n++;
  }
  console.log('PASS: '+n+' mock JavaScript cases');
})().catch(err=>{console.error(err);process.exit(1);});
