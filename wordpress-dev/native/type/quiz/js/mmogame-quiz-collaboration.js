/** Shared-station Quiz transport and classroom display for WordPress. */
(function(window,document){
    'use strict';
    const modes=['majority','unanimity','arguegraph'];
    const language=(document.documentElement.lang||'en').split('-')[0];
    const dictionaries=window.MMOGAME.quizCollaborationLanguage||{};
    const words={
        en:{close:'Close',join:'Join classroom',code:'Classroom code',players:'Players',station:'Station',waiting:'Waiting for the teacher',
            not_configured:'The teacher has not configured this period yet.',schema_unavailable:'Quiz collaboration database upgrade incomplete.',secure_transport_required:'Use HTTPS to join this classroom.',rate_limited:'Too many requests. Please wait before retrying.',invalid_parameter:'Invalid request.',enrollment:'Enrollment closed, full, or incorrect code.',
            invalid_session:'Session expired. Reload the page.',disabled:'Game disabled.',stale:'The question changed. Please try again.',storage_error:'Server unavailable. Retry.',
            busy:'Station busy. Retry.',retry:'Retry',enrolling:'Waiting for all stations to join.',initial:'Individual answers',matched:'New seating plan',
            relocated:'Wait for the teacher to start discussion.',collaborative:'Discussion',collaborative_complete:'Completed',voting:'Voting',complete:'Completed',
            aborted:'Session aborted; no final score.',left:'Left player',right:'Right player',player:'Player',answered:'Answered',question:'Question',
            submitted:'Answer saved',discussion:'Discuss and change your choice until agreement.',threshold:'Votes required',correct:'Correct',wrong:'Incorrect',
            unresolved:'Unresolved — not scored',next:'Next question',score:'Score',destination:'Right player: move to station',incoming:'Incoming right player from station',
            stay:'Left player: stay here',initialchoice:'Initial choice',previouschoice:'Previous ballot',additional:'Additional practice',repeat:'Repeat question',
            votes:'Ballot',agree:'Agreement',finished:'Waiting for other stations',final:'Final results',initialscore:'Initial correct',finalscore:'Final correct',
            practice:'Practice score',none:'Not answered',closed:'Session complete',phase2score:'Group result',newperiod:'A new period has started. Join with its new code.'},
        el:{close:'Κλείσιμο',join:'Εγγραφή στην τάξη',code:'Κωδικός τάξης',players:'Παίκτες',station:'Σταθμός',waiting:'Αναμονή εκπαιδευτικού',
            not_configured:'Ο εκπαιδευτικός δεν έχει ρυθμίσει ακόμη αυτή τη συνεδρία.',schema_unavailable:'Η αναβάθμιση της βάσης Quiz δεν ολοκληρώθηκε.',secure_transport_required:'Χρησιμοποιήστε HTTPS για συμμετοχή στην τάξη.',rate_limited:'Πολλά αιτήματα. Περιμένετε πριν δοκιμάσετε ξανά.',invalid_parameter:'Μη έγκυρο αίτημα.',enrollment:'Η εγγραφή έκλεισε, οι θέσεις γέμισαν ή ο κωδικός είναι λάθος.',
            invalid_session:'Η συνεδρία έληξε. Ανανεώστε τη σελίδα.',disabled:'Το παιχνίδι είναι ανενεργό.',stale:'Η ερώτηση άλλαξε. Δοκιμάστε ξανά.',storage_error:'Ο διακομιστής δεν είναι διαθέσιμος. Δοκιμάστε ξανά.',
            busy:'Ο σταθμός είναι απασχολημένος. Δοκιμάστε ξανά.',retry:'Επανάληψη',enrolling:'Αναμονή εγγραφής όλων των σταθμών.',initial:'Ατομικές απαντήσεις',matched:'Νέες θέσεις',
            relocated:'Περιμένετε να αρχίσει η συζήτηση.',collaborative:'Συζήτηση',collaborative_complete:'Ολοκληρώθηκε',voting:'Ψηφοφορία',complete:'Ολοκληρώθηκε',
            aborted:'Η συνεδρία ακυρώθηκε· δεν υπολογίζεται τελική βαθμολογία.',left:'Αριστερός παίκτης',right:'Δεξιός παίκτης',player:'Παίκτης',answered:'Απαντήθηκαν',question:'Ερώτηση',
            submitted:'Η απάντηση καταχωρίστηκε',discussion:'Συζητήστε και αλλάξτε επιλογή μέχρι να συμφωνήσετε.',threshold:'Απαιτούμενες ψήφοι',correct:'Σωστό',wrong:'Λάθος',
            unresolved:'Χωρίς συμφωνία — δεν βαθμολογείται',next:'Επόμενη ερώτηση',score:'Βαθμολογία',destination:'Δεξιός παίκτης: πήγαινε στον σταθμό',incoming:'Νέος δεξιός παίκτης από τον σταθμό',
            stay:'Αριστερός παίκτης: μείνε εδώ',initialchoice:'Αρχική επιλογή',previouschoice:'Προηγούμενη ψηφοφορία',additional:'Πρόσθετη εξάσκηση',repeat:'Επαναληπτική ερώτηση',
            votes:'Ψηφοφορία',agree:'Συμφωνία',finished:'Αναμονή των υπόλοιπων σταθμών',final:'Τελικά αποτελέσματα',initialscore:'Αρχικά σωστές',finalscore:'Τελικά σωστές',
            practice:'Βαθμολογία εξάσκησης',none:'Δεν απαντήθηκε',closed:'Η συνεδρία ολοκληρώθηκε',phase2score:'Ομαδικό αποτέλεσμα',newperiod:'Ξεκίνησε νέα συνεδρία. Εγγραφείτε με τον νέο κωδικό.'}
    };
    const t=k=>dictionaries[language]?.[k]||words[language]?.[k]||dictionaries.en?.[k]||words.en[k]||k;
    const add=(parent,tag,cls='',value='')=>{const el=document.createElement(tag);el.className=cls;if(value!=='')el.textContent=String(value);parent.append(el);return el;};
    const button=(p,label,click,cls='olg-qc-button')=>{const b=add(p,'button',cls,label);b.type='button';b.addEventListener('click',click);return b;};
    const name=i=>i===0?t('left'):i===1?t('right'):t('player')+' '+(i+1);
    const option=(q,id)=>q?.options?.find(o=>o.id===id)?.text||t('none');
    const ordinal=(options,i)=>i===null||i===undefined?t('none'):options[i-1]||t('none');
    class MmoGame_Quiz_Collaboration {
        async gateOpen(id) {
            this.id=id;this.mode=this.wrapper.dataset.mode;if(!modes.includes(this.mode))throw Error('Invalid collaboration mode');
            this.abort=new AbortController();this.dead=false;this.busy=false;this.queue=[];this.pending=new Set();this.cursors=[0,0,0,0];this.pads=new Map();
            this.period=0;this.blockedUntil=0;this.view=null;this.notice='';this.size=2;
            this.storage='olg:quiz-collab:'+id;this.secret=this.getSecret();
            this.root=add(this.body,'main','olg-qc');this.keyListener=e=>this.keyDown(e);
            document.addEventListener('keydown',this.keyListener);
            this.login(t('waiting'));await this.sync();
            if(navigator.getGamepads&&!this.dead)this.watchPads();
        }
        getSecret() {
            let secret;try{secret=window.localStorage.getItem(this.storage);}catch{}
            if(!/^[a-f0-9]{64}$/.test(secret||''))secret=this.newSecret();
            return secret;
        }
        newSecret() {
            const secret=Array.from(window.crypto.getRandomValues(new Uint8Array(32)),v=>v.toString(16).padStart(2,'0')).join('');
            try{window.localStorage.setItem(this.storage,secret);}catch{}return secret;
        }
        handlesEscape(){return false;}
        dispose(){this.dead=true;this.abort.abort();clearTimeout(this.timer);if(this.frame!==undefined)window.cancelAnimationFrame?.(this.frame);document.removeEventListener('keydown',this.keyListener);}
        async request(body){
            const r=await window.fetch(this.wrapper.dataset.quizCollaborationUrl,{method:'POST',credentials:'same-origin',signal:this.abort.signal,
                headers:{'Content-Type':'application/json','X-WP-Nonce':this.wrapper.dataset.nonce||''},
                body:JSON.stringify({id:this.id,session:this.mmogameSession||this.wrapper.dataset.session,secret:this.secret,period:this.period,...body})});
            if(!r.ok&&![403,413,429].includes(r.status))throw Error('network');return (await r.json()).data;
        }
        header(){
            this.root.replaceChildren();
            const top=add(this.root,'header','olg-qc-heading');add(top,'h2','',t('collaborationmode_'+this.mode));button(top,t('close'),()=>this.wrapper.querySelector('.mmogame-close')?.click());
            return add(this.root,'section','olg-qc-content');
        }
        login(message=''){
            if(this.dead)return;
            const prev=this.code?.value||'';this.view=null;
            const main=this.header();
            if(message)add(main,'p','olg-qc-notice',message).setAttribute('role','status');
            const form=add(main,'form','olg-qc-login');const label=add(form,'label','',t('code'));
            this.code=add(label,'input');this.code.type='text';this.code.autocomplete='off';this.code.maxLength=12;this.code.value=prev;this.code.required=true;
            if(this.mode!=='arguegraph'){
                const l=add(form,'label','',t('players'));const sel=add(l,'select');
                [2,3,4].forEach(n=>{const o=add(sel,'option','',n);o.value=String(n);});sel.value=String(this.size);sel.addEventListener('change',()=>this.size=Number(sel.value));
            }
            const join=add(form,'button','olg-qc-button',t('join'));join.type='submit';
            form.addEventListener('submit',e=>{e.preventDefault();this.join();});
            button(main,t('retry'),()=>this.sync());
        }
        async join(){
            if(this.busy||this.dead)return;const code=this.code.value.trim().toLowerCase();
            await this.send({action:'join',code,size:this.size});
            if(this.view)this.code=null;
        }
        async sync(){if(this.busy||this.dead||this.queue.length)return;await this.send({action:'sync'});}
        schedule(){clearTimeout(this.timer);if(!this.dead&&(this.view||this.blockedUntil>Date.now())){
            const delay=Math.max(this.blockedUntil-Date.now(),this.view&&['complete','collaborative_complete','aborted'].includes(this.view.phase)?8000:4000);
            this.timer=setTimeout(()=>this.queue.length?this.drain():this.sync(),delay);
        }}
        async send(body){
            if(this.dead||this.busy||this.blockedUntil>Date.now())return;this.busy=true;clearTimeout(this.timer);
            try {
                const res=await this.request(body);if(this.dead)return;
                if(!res)throw Error('network');
                if(res.errorcode==='rate_limited')this.blockedUntil=Date.now()+1000*Math.max(1,Math.min(60,Number(res.retryafter)||60));
                if(res.errorcode==='period_changed'){
                    this.queue=[];this.pending.clear();this.period=res.period;this.secret=this.newSecret();this.login(t('newperiod'));return;
                }
                if(Number.isInteger(res.period))this.period=res.period;
                if(res.view){
                    const old=this.view;this.view=res.view;this.notice=res.errorcode?t(res.errorcode):'';
                    if(!old||old.phase!==this.view.phase||old.rev!==this.view.rev||JSON.stringify(old)!==JSON.stringify(this.view)||res.errorcode)this.render();
                } else if(res.errorcode){
                    if(res.errorcode==='join_required'&&body.action==='sync'){this.secret=this.newSecret();this.login('');}
                    else if(this.view){this.notice=t(res.errorcode);this.render();}
                    else this.login(t(res.errorcode));
                }
            }catch(e){if(!this.dead){if(this.view){this.notice=t('storage_error');this.render();}else this.login(t('storage_error'));}}
            finally {this.busy=false;if(body.action==='vote'){this.pending.delete(body.seat);if(this.view)this.render();}if(!this.dead){if(this.queue.length&&this.blockedUntil<=Date.now())this.drain();else this.schedule();}}
        }
        current(seat){
            const v=this.view;if(!v)return null;
            if(v.phase==='initial'){const q=v.slots?.[seat]?.question;return q?{q,attempt:0,active:true}:null;}
            if(v.phase==='collaborative'&&v.phase2?.question)return {q:v.phase2.question,attempt:v.phase2.attempt,active:!v.phase2.submitted[seat]};
            if(v.phase==='voting'&&v.round)return {q:v.round,attempt:v.round.attempt,active:v.round.phase==='discussion'||(v.round.phase==='initial'&&!v.round.submitted[seat])};
            return null;
        }
        vote(seat,id){
            const slot=this.current(seat);
            if(!slot?.active||this.pending.has(seat)||!slot.q.options.some(o=>o.id===id))return;
            this.pending.add(seat);
            this.queue.push({action:'vote',phase:this.view.phase,seat,entry:slot.q.entryid,attempt:slot.attempt,answer:id});
            this.render();this.drain();
        }
        async drain(){
            if(this.busy||this.dead)return;
            if(this.blockedUntil>Date.now()){this.schedule();return;}
            const event=this.queue.shift();if(!event)return;
            const slot=this.current(event.seat);
            if(this.view?.phase!==event.phase||!slot?.active||slot.q.entryid!==event.entry||slot.attempt!==event.attempt){this.pending.delete(event.seat);this.render();this.drain();return;}
            await this.send({...event,rev:this.view.rev});
        }
        next(){
            const v=this.view;
            if(!this.busy&&v?.phase==='voting'&&['agreed','closed'].includes(v.round?.phase)){
                this.send({action:'next',phase:v.phase,rev:v.rev,seat:0,entry:v.round.entryid,attempt:v.round.attempt,answer:0});
            }
        }
        render(){
            if(this.dead||!this.view)return;
            const v=this.view,main=this.header();
            const top=add(main,'div','olg-qc-status');add(top,'strong','',t('station')+' '+v.station+' · '+t(v.phase));
            if(this.notice)add(main,'p','olg-qc-notice',this.notice).setAttribute('role','status');
            if(v.phase==='enrolling'){add(main,'p','',t('enrolling')+' '+v.enrolled+'/'+v.limit);return;}
            if(v.phase==='aborted'){add(main,'p','',t('aborted'));return;}
            if(v.phase==='matched'||v.phase==='relocated'){
                add(main,'h3','',t('stay'));
                add(main,'h3','olg-qc-destination',t('destination')+' '+v.destination);
                add(main,'p','',t('incoming')+' '+v.incoming);
                add(main,'p','',t('relocated'));return;
            }
            if(v.phase==='initial'){
                const grid=add(main,'div','olg-qc-grid');
                v.slots.forEach(p=>{
                    const panel=this.panel(grid,p.seat);
                    add(panel,'p','olg-qc-progress',t('answered')+' '+p.answered+'/'+v.questions);
                    if(p.question)this.question(panel,p.question,p.seat,true);
                    else add(panel,'p','',t('finished'));
                });return;
            }
            if(v.phase==='collaborative'||v.phase==='collaborative_complete'){
                if(v.phase==='collaborative_complete'){this.final(main,v.final);return;}
                const p=v.phase2;
                if(p.practicefeedback){
                    const f=p.practicefeedback,box=add(main,'section','olg-qc-feedback');add(box,'strong','',f.text);
                    f.correct.forEach((ok,i)=>{add(box,'p',ok?'olg-qc-good':'olg-qc-bad',name(i)+': '+t(ok?'correct':'wrong')+(f.specificfeedback?.[i]?' — '+f.specificfeedback[i]:''));});
                }
                if(!p.question){add(main,'p','',t('finished'));return;}
                add(main,'p','olg-qc-progress',(p.question.practice?t(p.question.retry?'repeat':'additional'):t('collaborative'))+' · '+t('votes')+' '+(p.discussionattempt||p.attempt));
                add(main,'h3','olg-qc-question',p.question.text);
                const grid=add(main,'div','olg-qc-grid');
                for(let i=0;i<2;i++){
                    const panel=this.panel(grid,i);
                    if(p.initialchoices?.length)add(panel,'p','',t('initialchoice')+': '+option(p.question,p.initialchoices[i]));
                    if(p.previouschoices?.length)add(panel,'p','',t('previouschoice')+': '+option(p.question,p.previouschoices[i]));
                    this.question(panel,p.question,i,false,!p.submitted[i]);
                }
                return;
            }
            if(v.phase==='voting'||v.phase==='complete'){
                add(main,'p','olg-qc-progress',t('score')+' '+v.score+'/'+v.scored+' · '+t('answered')+' '+v.completed+'/'+v.questions);
                const r=v.round;if(!r){add(main,'p','',t(v.phase==='complete'?'closed':'finished'));return;}
                add(main,'h3','olg-qc-question',r.text);
                if(r.phase==='agreed'||r.phase==='closed'){
                    if(r.graded){
                        add(main,'h3',r.groupscore?'olg-qc-good':'olg-qc-bad',t(r.groupscore?'correct':'wrong')+' · '+option(r,r.correctanswerid));
                        const grid=add(main,'div','olg-qc-grid');
                        r.slotscores.forEach(p=>{const panel=this.panel(grid,p.slot);
                            add(panel,'p','',t('initialscore')+': '+t(p.initialcorrect?'correct':'wrong')+(p.initialfeedback?' — '+p.initialfeedback:''));
                            add(panel,'p','',t('finalscore')+': '+t(p.finalcorrect?'correct':'wrong')+(p.currentfeedback?' — '+p.currentfeedback:''));
                        });
                    }else add(main,'p','',t('unresolved'));
                    button(main,t('next'),()=>this.next());return;
                }
                add(main,'p','',t('threshold')+' '+r.threshold+(r.phase==='discussion'?' · '+t('discussion'):''));
                const grid=add(main,'div','olg-qc-grid');
                for(let i=0;i<v.size;i++){
                    const panel=this.panel(grid,i);
                    if(r.current)add(panel,'p','',t('previouschoice')+': '+option(r,r.current[i]));
                    this.question(panel,r,i,false,r.phase==='discussion'||!r.submitted[i]);
                }
            }
        }
        panel(parent,i){const panel=add(parent,'section','olg-qc-panel seat-'+i);panel.dataset.mmogameMultiSeat=String(i);add(panel,'h3','',name(i));return panel;}
        question(panel,q,seat,show=true,active=true){
            if(show)add(panel,'h3','olg-qc-question',q.text);
            if(!active||this.pending.has(seat)){add(panel,'p','olg-qc-notice',t('submitted'));return;}
            const choices=add(panel,'div','olg-qc-options');
            q.options.forEach((o,i)=>{
                const b=button(choices,(i+1)+'. '+o.text,()=>this.vote(seat,o.id),'olg-qc-choice');b.dataset.mmogameMultiOption=String(i+1);
                if(this.cursors[seat]===i)b.classList?.add('olg-qc-cursor');
            });
        }
        final(main,result){
            if(!result){add(main,'p','',t('closed'));return;}
            add(main,'h3','',t('final'));const grid=add(main,'div','olg-qc-grid');
            result.players.forEach((p,i)=>{
                const box=this.panel(grid,i);add(box,'p','',p.player);
                add(box,'p','',t('initialscore')+' '+p.initialcorrect+'/'+(p.initialanswered??result.questions));
                add(box,'p','',t('finalscore')+' '+p.finalcorrect+'/'+p.finalanswered);
                if(p.unresolved)add(box,'p','',t('unresolved')+': '+p.unresolved);
            });
            add(main,'p','',t('phase2score')+' '+result.groupcorrect+'/'+result.groupanswered);
            if(result.practice)add(main,'p','',t('practice')+' '+result.practice.correct+'/'+result.practice.answered);
            for(const item of result.items){
                const box=add(main,'article','olg-qc-feedback');add(box,'strong','',item.text);
                add(box,'p','',t('initialchoice')+': '+item.initial_choices.map(c=>ordinal(item.options,c)).join(' / '));
                add(box,'p','',t('finalscore')+': '+ordinal(item.options,item.final_choice));
                add(box,'p','olg-qc-good',t('correct')+': '+ordinal(item.options,item.correct_choice));
                (item.specificfeedback||[]).forEach(f=>add(box,'p','',f.text));
            }
            for(const item of result.practice?.items||[]){
                const box=add(main,'article','olg-qc-feedback');add(box,'strong','',t('additional')+' · '+item.text);
                add(box,'p','',ordinal(item.options,item.choice)+' · '+t('correct')+': '+ordinal(item.options,item.correct_choice));
                (item.specificfeedback||[]).forEach(f=>add(box,'p','',f.text));
            }
        }
        keyDown(e){
            if(this.dead||!this.view||e.repeat||e.ctrlKey||e.altKey||e.metaKey||e.isComposing||['INPUT','SELECT','TEXTAREA'].includes(e.target?.tagName))return;
            let seat,index;const digit=/^(Digit|Numpad)([1-9])$/.exec(e.code);
            if(digit){seat=digit[1]==='Numpad'?1:0;index=Number(digit[2])-1;}
            else if(/^Key[A-I]$/.test(e.code)&&typeof e.key==='string'&&e.key.length===1){seat=e.key===e.key.toUpperCase()&&e.key!==e.key.toLowerCase()?1:0;index=e.code.charCodeAt(3)-65;}
            else if(e.code==='Enter'&&this.view.round?.phase==='agreed'){e.preventDefault();this.next();return;}
            else return;
            const slot=this.current(seat);
            if(slot?.active&&seat<this.view.size&&slot.q.options[index]){e.preventDefault();this.vote(seat,slot.q.options[index].id);}
        }
        watchPads(){
            if(this.dead)return;
            try{
                Array.from(navigator.getGamepads()||[]).filter(Boolean).forEach((pad,i)=>{
                    const old=this.pads.get(pad.index)||[];const pressed=pad.buttons.map(b=>b.pressed),slot=this.current(i);
                    if(slot?.active&&i<this.view.size){
                        const n=slot.q.options.length;
                        if((pressed[14]&&!old[14])||(pressed[12]&&!old[12])){this.cursors[i]=(this.cursors[i]+n-1)%n;this.render();}
                        if((pressed[15]&&!old[15])||(pressed[13]&&!old[13])){this.cursors[i]=(this.cursors[i]+1)%n;this.render();}
                        if(pressed[0]&&!old[0])this.vote(i,slot.q.options[this.cursors[i]%n].id);
                    }
                    if(pressed[9]&&!old[9])this.next();
                    this.pads.set(pad.index,pressed);
                });
            }catch{}
            this.frame=window.requestAnimationFrame(()=>this.watchPads());
        }
    }
    window.MMOGAME.quizCollaboration={modes,MmoGame_Quiz_Collaboration};
})(window,document);
