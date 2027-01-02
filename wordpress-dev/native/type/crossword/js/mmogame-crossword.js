/** Crossword UI: server-locked cells, independent seats, asynchronous and shared rounds. */
(function(window,document){
    'use strict';
    const msg={
      en:{title:'Crossword',player:'Player',seats:'Players',name:'Nickname (optional)',start:'Start / resume',points:'Points',total:'Total',team:'Team points',bonus:'Bonus',opponent:'Opponent',pending:'Waiting for opponent',last:'Last settled duel',across:'Across',down:'Down',check:'Check',reveal:'Reveal',confirm:'Reveal this word without a point?',next:'Next grid',wrong:'Try again.',correct:'Correct!',revealed:'Word revealed.',waiting:'Waiting for partner(s).',done:'Grid complete.',retry:'Retry / synchronise',network:'Connection failed.',game_waiting:'Waiting for teacher to start.',game_unavailable:'Game unavailable.',invalid_session:'Session expired. Start again.',invalid_letters:'Fill every cell first.',locked_letters:'A crossing is already locked.',invalid_word:'Select an open word you own.',stale_attempt:'Grid changed. Synchronise.',no_words:'At least two connected eligible answers are needed.',busy:'Game busy. Try again.',storage_error:'Progress could not be confirmed.',schema_pending:'Database upgrade required.',finish_grid:'Finish the grid first.',invalid_parameter:'Invalid setting.',invalid_attempt:'Invalid attempt.',back:'Delete',clues:'Clues',language:'Letters',rank:'Rank',loading:'Connecting…',help:'Choose a clue or cell, type letters, then check. Locked crossings cannot be overwritten.',shared:'Two players: lowercase / uppercase letters; Enter / Shift+Enter checks. Use on-screen letters for additional seats.'},
      el:{title:'Σταυρόλεξο',player:'Παίκτης',seats:'Παίκτες',name:'Ψευδώνυμο (προαιρετικό)',start:'Έναρξη / συνέχεια',points:'Βαθμοί',total:'Σύνολο',team:'Κοινό σκορ',bonus:'Μπόνους',opponent:'Αντίπαλος',pending:'Αναμονή αντιπάλου',last:'Τελευταία ολοκληρωμένη μονομαχία',across:'Οριζόντια',down:'Κάθετα',check:'Έλεγχος',reveal:'Λύση',confirm:'Να αποκαλυφθεί η λέξη χωρίς βαθμό;',next:'Επόμενο πλέγμα',wrong:'Προσπάθησε ξανά.',correct:'Σωστά!',revealed:'Η λέξη αποκαλύφθηκε.',waiting:'Αναμονή συμπαικτών.',done:'Το πλέγμα ολοκληρώθηκε.',retry:'Επανάληψη / συγχρονισμός',network:'Αποτυχία σύνδεσης.',game_waiting:'Αναμονή έναρξης από τον εκπαιδευτικό.',game_unavailable:'Το παιχνίδι δεν είναι διαθέσιμο.',invalid_session:'Η συνεδρία έληξε. Ξεκίνησε ξανά.',invalid_letters:'Συμπλήρωσε όλα τα κελιά.',locked_letters:'Ένα γράμμα διασταύρωσης κλειδώθηκε.',invalid_word:'Επίλεξε ανοιχτή λέξη της κατεύθυνσής σου.',stale_attempt:'Το πλέγμα άλλαξε. Συγχρονίσου.',no_words:'Χρειάζονται τουλάχιστον δύο κατάλληλες λύσεις που διασταυρώνονται.',busy:'Το παιχνίδι είναι απασχολημένο.',storage_error:'Δεν επιβεβαιώθηκε η αποθήκευση.',schema_pending:'Χρειάζεται αναβάθμιση βάσης.',finish_grid:'Ολοκλήρωσε πρώτα το πλέγμα.',invalid_parameter:'Μη έγκυρη ρύθμιση.',invalid_attempt:'Μη έγκυρη προσπάθεια.',back:'Σβήσιμο',clues:'Ορισμοί',language:'Γράμματα',rank:'Κατάταξη',loading:'Σύνδεση…',help:'Επίλεξε ορισμό ή κελί, γράψε τα γράμματα και πάτησε Έλεγχος. Οι γνωστές διασταυρώσεις κλειδώνουν.',shared:'Δύο παίκτες: πεζά / κεφαλαία γράμματα και Enter / Shift+Enter. Οι υπόλοιποι χρησιμοποιούν τα γράμματα στην οθόνη.'}
    };
    const cache=new Map();
    function load(k){try{return window.localStorage.getItem(k)||cache.get(k)||'';}catch(_){return cache.get(k)||'';}}
    function save(k,v){cache.set(k,v);try{window.localStorage.setItem(k,v);}catch(_){}}
    function guid(){return Array.from(window.crypto.getRandomValues(new Uint8Array(16)),x=>x.toString(16).padStart(2,'0')).join('');}
    function node(tag,cls,text){const n=document.createElement(tag);if(cls)n.className=cls;if(text!==undefined)n.textContent=String(text);return n;}
    function btn(text,fn,cls='olg-cw-control'){const n=node('button',cls,text);n.type='button';n.addEventListener('click',fn);return n;}
    function letter(value){const s=String(value).normalize('NFD').replace(/\p{M}/gu,'').toUpperCase();return /^[A-ZΑ-ΡΣ-Ω]$/u.test(s)?s:'';}
    function coords(e){return Array.from({length:e.length},(_,i)=>(e.x+(e.dir===1?i:0))+':'+(e.y+(e.dir===2?i:0)));}
    function valid(data){
        return data && /^[a-f0-9]{64}$/.test(data.attemptkey||'') && Number.isInteger(data.revision)
            && Array.isArray(data.grid) && data.grid.length>=2&&data.grid.length<=8 && data.grid.every(e=>
                Number.isInteger(e.id)&&e.id>0&&Number.isInteger(e.x)&&e.x>=0&&e.x<15&&Number.isInteger(e.y)&&e.y>=0&&e.y<15&&
                [1,2].includes(e.dir)&&Number.isInteger(e.length)&&e.length>=2&&e.length<=15&&typeof e.clue==='string'&&
                (e.dir===1?e.x:e.y)+e.length<=15) && data.locked&&typeof data.locked==='object';
    }
    function routeKey(event,count,active){
        if(event.ctrlKey||event.metaKey||event.altKey||event.repeat||/^(INPUT|TEXTAREA|SELECT)$/i.test(event.target?.tagName||'')||event.target?.isContentEditable)return null;
        const key=event.key, glyph=letter(key);
        if(glyph){return {seat:count===2?(key===key.toUpperCase()?1:0):active,action:'letter',glyph};}
        if(['Enter','Backspace','ArrowLeft','ArrowRight','ArrowUp','ArrowDown'].includes(key)){
            if(key==='Enter'&&event.target?.tagName==='BUTTON')return null;
            return {seat:count===2?(event.shiftKey||event.code==='NumpadEnter'?1:0):active,action:key};
        }
        return null;
    }
    class Seat{
        constructor(owner,root,index){this.owner=owner;this.root=root;this.index=index;this.t=owner.t;this.mode=owner.mode;this.state=null;this.draft={};this.active=null;this.cursor=0;this.busy=false;this.dead=false;this.error='';this.result='';this.alpha=owner.lang;this.nickname=load(owner.storageKey+':name:'+index);}
        gate(){
            this.root.textContent='';
            const f=node('form','olg-cw-panel'),title=node('h3','',this.owner.players.length>1?this.t.player+' '+(this.index+1):this.t.title);
            const label=node('label','',this.t.name),input=node('input');input.type='text';input.maxLength=50;input.value=this.nickname;label.append(input);
            const b=node('button','olg-cw-control',this.t.start);b.type='submit';f.append(title,label,b);
            f.addEventListener('submit',e=>{e.preventDefault();this.nickname=input.value.trim().slice(0,50);save(this.owner.storageKey+':name:'+this.index,this.nickname);this.send('start');});
            this.root.append(f);
        }
        entry(){return this.state?.grid.find(e=>e.id===this.active&&e.owned&&e.status==='open')||null;}
        choose(id,cell=null){
            if(this.busy||this.dead||this.owner.starting||this.state?.done)return false;
            const e=this.state?.grid.find(x=>x.id===id&&x.owned&&x.status==='open');if(!e)return false;
            this.owner.active=this.index;this.active=id;
            const cells=coords(e);let at=cell===null?-1:cells.indexOf(cell);
            if(at<0)at=cells.findIndex(k=>!this.state.locked[k]&&!this.draft[k]);
            this.cursor=at<0?0:at;this.render();this.focus();return true;
        }
        chooseCell(key){
            const options=this.state?.grid.filter(e=>e.owned&&e.status==='open'&&coords(e).includes(key))||[];
            if(!options.length)return false;
            const current=options.findIndex(e=>e.id===this.active);
            return this.choose(options[(current+1)%options.length].id,key);
        }
        move(step){const e=this.entry();if(!e)return false;const keys=coords(e);this.cursor=(this.cursor+step+keys.length)%keys.length;this.render();this.focus();return true;}
        cycle(step){const es=this.state?.grid.filter(e=>e.owned&&e.status==='open')||[];if(!es.length)return false;const i=es.findIndex(e=>e.id===this.active);return this.choose(es[(i+step+es.length)%es.length].id);}
        type(value){
            const e=this.entry(),glyph=letter(value);if(!e||!glyph||this.busy||this.owner.starting||this.error)return false;
            const keys=coords(e),indexes=Array.from({length:keys.length},(_,i)=>(this.cursor+i)%keys.length);
            const at=indexes.find(i=>!this.state.locked[keys[i]]);if(at===undefined)return false;
            this.draft[keys[at]]=glyph;
            const next=indexes.slice(indexes.indexOf(at)+1).find(i=>!this.state.locked[keys[i]]);
            this.cursor=next===undefined?at:next;this.render();this.focus();return true;
        }
        back(){const e=this.entry();if(!e||this.busy)return false;const keys=coords(e);for(let n=0;n<keys.length;n++){const i=(this.cursor-n+keys.length)%keys.length,k=keys[i];if(!this.state.locked[k]&&this.draft[k]){delete this.draft[k];this.cursor=i;this.render();this.focus();return true;}}return false;}
        submit(){
            const e=this.entry();if(!e||this.busy||this.owner.starting)return false;const values=coords(e).map(k=>this.state.locked[k]||this.draft[k]||'');
            if(values.some(v=>!v)){this.result='invalid_letters';this.render();this.focus();return true;}
            this.send('submit',e.id,values.join(''));return true;
        }
        reveal(){const e=this.entry();if(e&&!this.busy&&!this.owner.starting&&window.confirm(this.t.confirm))this.send('reveal',e.id);}
        async send(action,word=0,answer='',quiet=false){
            if(this.busy||this.dead)return;this.busy=true;
            const args={id:this.owner.id,action,seat:this.index,session:this.owner.mmogameSession||''};
            if(action==='start'){args.guid=this.owner.guid;args.nickname=this.nickname;}
            else Object.assign(args,{sessionkey:this.sessionkey||'',attemptkey:this.state?.attemptkey||'',revision:this.state?.revision||0,word,answer});
            if(!quiet){this.error='';this.result='loading';if(this.state)this.render();else this.root.append(node('p','olg-cw-status',this.t.loading));}
            this.abort=new AbortController();let failure='',changed=true;
            try{
                const r=await window.fetch(this.owner.endpoint,{method:'POST',credentials:'same-origin',signal:this.abort.signal,
                    headers:{'Content-Type':'application/json','X-WP-Nonce':this.owner.wrapper.dataset.nonce||''},body:JSON.stringify(args)});
                if(!r.ok)throw Error('network');const data=(await r.json()).data;
                if(data?.errorcode)throw Error(data.errorcode);if(!valid(data))throw Error('network');
                if(action==='start'){if(!/^[a-f0-9]{64}$/.test(data.sessionkey||''))throw Error('network');this.sessionkey=data.sessionkey;}
                delete data.sessionkey;
                const prev=this.state;
                if(!prev||prev.attemptkey!==data.attemptkey){this.draft={};this.active=null;this.cursor=0;}
                this.state=data;
                for(const k of Object.keys(data.locked))delete this.draft[k];
                if(data.done&&this.mode==='splitrace'&&!data.canNext)this.draft={};
                if(!this.entry()){
                    const first=data.grid.find(e=>e.owned&&e.status==='open');this.active=first?.id??null;this.cursor=0;
                }
                if(action!=='current')this.result=data.result||'';
                changed=!prev||JSON.stringify(prev)!==JSON.stringify(data)||!!this.error;
                this.error='';
            }catch(e){failure=e?.message||'network';}
            finally{this.busy=false;}
            if(this.dead)return;
            if(failure){
                this.error=failure;this.result='';
                if(this.state)this.render();
                else{this.gate();this.root.append(node('p','olg-cw-status',this.t[failure]||this.t.network));}
                return;
            }
            if(!quiet||changed)this.render();if(!quiet)this.focus();
        }
        focus(){this.root.querySelector('.olg-cw-panel')?.focus({preventScroll:true});}
        board(root,shared=null){
            const s=this.state;if(!s)return;
            renderBoard(root,s,shared||[this],key=>{this.chooseCell(key);});
        }
        panel(){
            const s=this.state;this.root.textContent='';
            const panel=node('section','olg-cw-panel');panel.tabIndex=0;
            if(['split','splitrace'].includes(this.mode)){
                panel.dataset.mmogameMultiSeat=String(this.index);
                panel.addEventListener('mmogame-multi-key',e=>{
                    if(this.busy||!this.state)return;
                    if(/^\p{L}$/u.test(e.key))this.type(e.key.toUpperCase());
                    else if(e.key==='Backspace')this.back();
                    else if(e.key==='Enter')this.submit();
                    else if(['ArrowLeft','ArrowRight'].includes(e.key))this.move(e.key==='ArrowLeft'?-1:1);
                    else if(['ArrowUp','ArrowDown'].includes(e.key))this.cycle(e.key==='ArrowUp'?-1:1);
                    else return;
                    e.preventDefault();
                });
            }
            panel.append(node('h3','',this.owner.players.length>1?this.t.player+' '+(this.index+1):this.t.title));
            panel.append(node('p','olg-cw-score',this.t.points+': '+s.points+' · '+this.t.total+': '+s.total+
                (this.mode==='cooperative'?' · '+this.t.team+': '+s.team:'')+(this.mode==='aduel'?' · '+this.t.bonus+': '+s.bonus:'')));
            if(this.mode!=='cooperative'){const board=node('div','olg-cw-board');panel.append(board);this.board(board);}
            const clue=node('div','olg-cw-clues'),entry=this.entry();
            for(const dir of [1,2]){
                const entries=s.grid.filter(e=>e.dir===dir&&e.owned);if(!entries.length)continue;
                const line=node('div','olg-cw-clue-list');line.append(node('strong','',dir===1?this.t.across:this.t.down));
                for(const e of entries){
                    const b=btn(e.number+'. '+(e.id===this.active?e.clue:(e.status==='correct'?'✓ ':e.status==='revealed'?'○ ':'')+e.clue),()=>this.choose(e.id),'olg-cw-clue'+(e.id===this.active?' active':''));
                    b.disabled=this.busy||e.status!=='open'||s.done;b.setAttribute('aria-pressed',String(e.id===this.active));line.append(b);
                }
                clue.append(line);
            }
            panel.append(clue);
            if(entry){
                panel.append(node('p','olg-cw-word',(entry.dir===1?this.t.across:this.t.down)+' '+entry.number+': '+entry.clue));
                const rack=node('div','olg-cw-rack');
                for(const l of (this.alpha==='el'?'ΑΒΓΔΕΖΗΘΙΚΛΜΝΞΟΠΡΣΤΥΦΧΨΩ':'ABCDEFGHIJKLMNOPQRSTUVWXYZ'))rack.append(btn(l,()=>this.type(l),'olg-cw-letter'));
                panel.append(rack);
                const controls=node('div','olg-cw-controls');
                controls.append(btn(this.alpha==='el'?'EN':'ΕΛ',()=>{this.alpha=this.alpha==='el'?'en':'el';this.render();}),btn(this.t.back,()=>this.back()),btn(this.t.check,()=>this.submit()),btn(this.t.reveal,()=>this.reveal()));
                panel.append(controls);
            }
            if(s.done){
                panel.append(node('p','olg-cw-status',s.canNext?this.t.done:this.t.waiting));
                if(s.canNext)panel.append(btn(this.t.next,()=>this.send('next')));
            }
            if(this.mode==='aduel'){panel.append(node('p','olg-cw-status',s.opponent===null?this.t.pending:this.t.opponent+': '+s.opponent));if(s.lastDuel)panel.append(node('p','olg-cw-status',this.t.last+': '+s.lastDuel.mine+' – '+s.lastDuel.other));}
            if(s.ranks?.length){
                const rank=node('ol','olg-cw-ranks');for(const r of s.ranks)rank.append(node('li','',this.t.player+' '+(r.seat+1)+' · '+this.t.points+' '+r.points));panel.append(rank);
            }
            if(this.error||this.result){const status=node('p','olg-cw-status',this.t[this.error||this.result]||this.t.network);status.setAttribute('role','status');panel.append(status);}
            if(this.error)panel.append(btn(this.t.retry,()=>this.send(this.error==='invalid_session'?'start':'current')));
            if(this.busy)panel.querySelectorAll('button').forEach(b=>b.disabled=true);
            this.root.append(panel);
        }
        render(){if(!this.state||this.dead)return;this.panel();if(this.mode==='cooperative')this.owner.renderShared();}
        dispose(){this.dead=true;this.abort?.abort();}
    }
    function renderBoard(root,s,seats,click){
        root.textContent='';
        const map=new Map();
        for(const e of s.grid){coords(e).forEach((key,i)=>{if(!map.has(key))map.set(key,{number:0});if(i===0)map.get(key).number=e.number;});}
        const w=Math.max(...s.grid.map(e=>e.x+(e.dir===1?e.length:1))),h=Math.max(...s.grid.map(e=>e.y+(e.dir===2?e.length:1)));
        const board=node('div','olg-cw-cells');board.style.gridTemplateColumns='repeat('+w+',minmax(0,1fr))';
        for(let y=0;y<h;y++)for(let x=0;x<w;x++){
            const key=x+':'+y,info=map.get(key);
            if(!info){board.append(node('span','olg-cw-blank'));continue;}
            const locked=s.locked[key],drafts=[...new Set(seats.map(p=>p.draft[key]).filter(Boolean))];
            const active=seats.some(p=>{const e=p.entry();return e&&coords(e).includes(key);});
            const b=btn(locked||drafts.join('/')||'',()=>click(key),'olg-cw-cell'+(locked?' locked':'')+(active?' active':''));b.disabled=seats.every(p=>p.busy||p.state?.done);
            if(info.number)b.append(node('small','',info.number));
            b.setAttribute('aria-label',(x+1)+', '+(y+1)+(locked?', '+locked:''));board.append(b);
        }
        root.append(board);
    }
    class MmoGame_Crossword{
        constructor(){this.lang=String(document.documentElement.lang||'').toLowerCase().startsWith('el')?'el':'en';this.t=msg[this.lang];this.players=[];this.active=0;this.dead=false;}
        async gateOpen(id,pin,kinduser){
            if(kinduser!=='guid')throw Error(this.t.game_unavailable);
            this.id=id;this.mode=this.wrapper.dataset.mode;this.endpoint=this.wrapper.dataset.crosswordUrl;
            this.storageKey='olg-crossword:'+this.endpoint+':'+id;this.guid=load(this.storageKey);
            if(!/^[a-f0-9]{32}$/.test(this.guid)){this.guid=guid();save(this.storageKey,this.guid);}
            if(this.mode==='split'){
                this.body.textContent='';const f=node('form','olg-cw-panel'),label=node('label','',this.t.seats),select=node('select');
                for(let i=1;i<=9;i++){const o=node('option','',i);o.value=String(i);select.append(o);}select.value=load(this.storageKey+':count')||'2';label.append(select);
                const b=node('button','olg-cw-control',this.t.start);b.type='submit';f.append(label,b);this.body.append(f);
                f.addEventListener('submit',e=>{e.preventDefault();const n=Number(select.value);if(Number.isInteger(n)&&n>=1&&n<=9){save(this.storageKey+':count',String(n));this.startSeats(n);}});
            }else this.startSeats(this.mode==='cooperative'?2:this.mode==='splitrace'?Math.max(2,Math.min(8,Number(this.wrapper.dataset.crosswordSeats)||2)):1);
        }
        startSeats(n){
            if(this.players.length||this.dead)return;
            this.body.textContent='';this.body.append(node('p','olg-cw-help',n>1?this.t.shared:this.t.help));
            if(this.mode==='cooperative'){this.shared=node('div','olg-cw-shared');this.body.append(this.shared);}
            const grid=node('div','olg-cw-panels'+(n>1?' multi':''));this.body.append(grid);
            for(let i=0;i<n;i++){const r=node('div','olg-cw-seat');grid.append(r);const p=new Seat(this,r,i);this.players.push(p);r.addEventListener('pointerdown',()=>this.active=i);if(!['splitrace','cooperative'].includes(this.mode))p.gate();}
            if(['splitrace','cooperative'].includes(this.mode)){
                const form=node('form','olg-cw-panel'),inputs=[];
                for(const p of this.players){const l=node('label','',this.t.player+' '+(p.index+1)+' · '+this.t.name),input=node('input');input.value=p.nickname;input.maxLength=50;l.append(input);form.append(l);inputs.push(input);}
                const start=node('button','olg-cw-control',this.t.start);start.type='submit';form.append(start);grid.before(form);
                form.addEventListener('submit',async e=>{e.preventDefault();if(this.starting)return;this.starting=true;form.remove();
                    await Promise.all(this.players.map((p,i)=>{p.nickname=inputs[i].value.trim().slice(0,50);save(this.storageKey+':name:'+i,p.nickname);return p.send('start');}));
                    this.starting=false;this.players.forEach(p=>p.render());
                });
            }
            this.keys=e=>{const k=routeKey(e,n,this.active),p=k&&this.players[k.seat];if(!p||!p.state||p.busy)return;let used=false;
                if(k.action==='letter')used=p.type(k.glyph);
                else if(k.action==='Enter')used=p.submit();
                else if(k.action==='Backspace')used=p.back();
                else if(k.action==='ArrowLeft'||k.action==='ArrowRight')used=p.move(k.action==='ArrowLeft'?-1:1);
                else used=p.cycle(k.action==='ArrowUp'?-1:1);
                if(used)e.preventDefault();
            };
            this.body.addEventListener('keydown',this.keys);
            this.timer=window.setInterval(()=>{if(!this.dead)for(const p of this.players){if(p.sessionkey&&!p.busy)p.send('current',0,'',true);}},3500);
        }
        renderShared(){
            if(!this.shared)return;
            const ready=this.players.filter(p=>p.state);if(!ready.length)return;
            const newest=ready.reduce((a,b)=>a.state.gridid>b.state.gridid?a:b),same=ready.filter(p=>p.state.gridid===newest.state.gridid);
            const merged={...newest.state,locked:Object.assign({},...same.map(p=>p.state.locked))};
            renderBoard(this.shared,merged,same,key=>{const preferred=this.players[this.active];if(preferred?.chooseCell(key))return;for(const p of same)if(p.chooseCell(key))return;});
        }
        dispose(){this.dead=true;if(this.timer)window.clearInterval(this.timer);if(this.keys)this.body.removeEventListener('keydown',this.keys);this.players.forEach(p=>p.dispose());}
    }
    window.MMOGAME=window.MMOGAME||{};
    window.MMOGAME.crossword={MmoGame_Crossword,Seat,coords,letter,valid,routeKey};
})(window,document);
