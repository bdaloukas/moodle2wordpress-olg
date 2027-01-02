/** Unicode Anagram tiles, independent seats and asynchronous duels. @package OctopusLearningGames */
(function (window, document) {
    'use strict';
    const messages = {
        en: {
            title:'Anagram', name:'Nickname (optional)', start:'Start / resume', seats:'Number of players', player:'Player',
            clue:'Clue', hint:'Hint', points:'Points', mastered:'Mastered', round:'Round', word:'Word', tiles:'Available letters',
            answer:'Your answer', undo:'Undo', shuffle:'Shuffle', skip:'Skip', next:'Next word', newround:'Next round',
            correct:'Correct!', wrong:'Try the same word again.', failedword:'Incorrect.', skipped:'Skipped.',
            solution:'Solution', opponent:'Opponent', pending:'Awaiting opponent', bonus:'Bonus', loading:'Connecting…',
            invalid_tiles:'Invalid tile order. Synchronise and retry.', finish_word:'Finish or skip this word first.', invalid_attempt:'Invalid attempt. Reopen the game.', retry:'Retry', network:'Connection failed. Retry.', busy:'Game busy. Retry.', no_words:'No eligible short-answer questions.',
            game_waiting:'Waiting for the teacher to start.', game_unavailable:'Game unavailable.', invalid_session:'Session expired. Start again.',
            stale_attempt:'The word changed. Synchronise.', schema_pending:'Database upgrade required.',
            storage_error:'Progress could not be confirmed. Retry.', help:'Pick the letters in order. Backspace undoes the last tile.',
            sharedhelp:'Keys 1–9 select tiles for player 1; numeric keypad 1–9 selects tiles for player 2. Other seats use on-screen tiles.',
        },
        el: {
            title:'Αναγραμματισμός', name:'Ψευδώνυμο (προαιρετικό)', start:'Έναρξη / συνέχεια', seats:'Αριθμός παικτών', player:'Παίκτης',
            clue:'Εκφώνηση', hint:'Βοήθεια', points:'Βαθμοί', mastered:'Κατακτημένες λέξεις', round:'Γύρος', word:'Λέξη', tiles:'Διαθέσιμα γράμματα',
            answer:'Η απάντησή σου', undo:'Αναίρεση', shuffle:'Ανακάτεμα', skip:'Παράλειψη', next:'Επόμενη λέξη', newround:'Επόμενος γύρος',
            correct:'Σωστά!', wrong:'Προσπάθησε ξανά στην ίδια λέξη.', failedword:'Λάθος.', skipped:'Παράλειψη.',
            solution:'Λύση', opponent:'Αντίπαλος', pending:'Αναμονή αντιπάλου', bonus:'Μπόνους', loading:'Σύνδεση…',
            invalid_tiles:'Μη έγκυρη σειρά γραμμάτων. Συγχρονίσου ξανά.', finish_word:'Ολοκλήρωσε ή παράλειψε πρώτα τη λέξη.', invalid_attempt:'Μη έγκυρη προσπάθεια. Άνοιξε ξανά το παιχνίδι.', retry:'Επανάληψη', network:'Αποτυχία σύνδεσης. Προσπάθησε ξανά.', busy:'Το παιχνίδι είναι απασχολημένο.', no_words:'Δεν βρέθηκαν κατάλληλες ερωτήσεις σύντομης απάντησης.',
            game_waiting:'Περιμένουμε να ξεκινήσει το παιχνίδι από τον εκπαιδευτικό.', game_unavailable:'Το παιχνίδι δεν είναι διαθέσιμο.',
            invalid_session:'Η συνεδρία έληξε. Ξεκίνησε ξανά.', stale_attempt:'Η λέξη άλλαξε. Συγχρονίσου ξανά.', schema_pending:'Χρειάζεται αναβάθμιση βάσης.',
            storage_error:'Δεν επιβεβαιώθηκε η αποθήκευση. Προσπάθησε ξανά.', help:'Επίλεξε τα γράμματα με τη σειρά. Το Backspace αναιρεί το τελευταίο γράμμα.',
            sharedhelp:'Τα πλήκτρα 1–9 επιλέγουν γράμματα για τον παίκτη 1 και το αριθμητικό πληκτρολόγιο για τον παίκτη 2. Οι υπόλοιπες θέσεις χρησιμοποιούν τα κουμπιά στην οθόνη.',
        },
    };
    const storage = new Map();
    function load(k) { try { return window.localStorage.getItem(k) || storage.get(k) || ''; } catch (_) { return storage.get(k) || ''; } }
    function save(k,v) { storage.set(k,v); try { window.localStorage.setItem(k,v); } catch (_) {} }
    function guid() { return Array.from(window.crypto.getRandomValues(new Uint8Array(16)), x => x.toString(16).padStart(2,'0')).join(''); }
    function el(tag, cls, value) { const n=document.createElement(tag); if (cls) n.className=cls; if (value!==undefined) n.textContent=String(value); return n; }
    function button(label, fn, cls='olg-anagram-button') { const b=el('button',cls,label); b.type='button'; b.addEventListener('click',fn); return b; }
    function glyph(tile) { return tile === ' ' ? '␣' : tile; }
    /** Map top-row digits to seat 0, keypad digits to seat 1. Never intercept form entry. */
    function digitKey(event) {
        const target=event.target;
        if (event.ctrlKey || event.altKey || event.metaKey || event.repeat ||
            (target && (/^(INPUT|TEXTAREA|SELECT)$/i.test(target.tagName) || target.isContentEditable))) return null;
        const match=/^(Digit|Numpad)([1-9])$/.exec(event.code || '');
        if (!match) return null;
        return {seat:match[1]==='Numpad'?1:0,index:Number(match[2])-1};
    }
    function mixedIndices(length) {
        const ids=Array.from({length},(_,i)=>i);
        for(let i=ids.length-1;i>0;--i){const j=Math.floor(Math.random()*(i+1));[ids[i],ids[j]]=[ids[j],ids[i]];}
        return ids;
    }
    class Seat {
        constructor(owner,root,index) {
            this.owner=owner;this.root=root;this.index=index;this.t=owner.t;this.mode=owner.mode;
            this.state=null;this.selection=[];this.ids=[];this.busy=false;this.failed=false;this.destroyed=false;
            this.nameKey=owner.storageKey+':nickname:'+index;this.nickname=load(this.nameKey);
        }
        panel() {
            this.root.textContent='';
            const panel=el('section','olg-anagram-panel');panel.tabIndex=0;
            panel.append(el('h2','olg-anagram-title',this.mode==='split'?this.t.player+' '+(this.index+1):this.t.title));
            this.root.append(panel);this.panelNode=panel;return panel;
        }
        gate() {
            const panel=this.panel(), form=el('form','olg-anagram-gate'),label=el('label','',this.t.name),input=el('input');
            input.value=this.nickname;input.maxLength=50;input.type='text';input.autocomplete='off';label.append(input);
            const submit=el('button','olg-anagram-button',this.t.start);submit.type='submit';form.append(label,submit);
            form.addEventListener('submit',event=>{event.preventDefault();this.nickname=input.value.trim().slice(0,50);save(this.nameKey,this.nickname);this.send('start');});
            panel.append(form);
        }
        status(message) {
            let item=this.panelNode.querySelector('.olg-anagram-status');
            if(!item){item=el('div','olg-anagram-status');item.setAttribute('role','status');this.panelNode.append(item);}
            item.textContent=message;return item;
        }
        async send(action, order=[]) {
            if(this.busy||this.destroyed)return;
            this.busy=true;this.failed=false;
            const args={id:this.owner.id,action,seat:this.index,session:this.owner.mmogameSession||''};
            if(action==='start'){args.guid=this.owner.guid;args.nickname=this.nickname;}
            else {args.sessionkey=this.sessionkey||'';args.attemptkey=this.state?.attemptkey||'';args.revision=this.state?.revision||0;args.order=order.slice();}
            this.panelNode.querySelectorAll('button,input').forEach(b=>{b.disabled=true;});
            this.status(this.t.loading);
            this.abort=new AbortController();let failure;
            try {
                const response=await window.fetch(this.owner.endpoint,{
                    method:'POST',credentials:'same-origin',signal:this.abort.signal,
                    headers:{'Content-Type':'application/json','X-WP-Nonce':this.owner.wrapper.dataset.nonce||''},body:JSON.stringify(args)
                });
                if(!response.ok)throw Error('network');
                const data=(await response.json()).data;
                if(!data||data.errorcode)throw Error(data?.errorcode||'network');
                if(!/^[a-f0-9]{64}$/.test(data.attemptkey||'')||!Array.isArray(data.letters)||!data.letters.length||
                  data.letters.length>100||!data.letters.every(x=>typeof x==='string')||!Number.isInteger(data.revision))throw Error('network');
                if(action==='start'){
                    if(!/^[a-f0-9]{64}$/.test(data.sessionkey||''))throw Error('network');
                    this.sessionkey=data.sessionkey;
                }
                delete data.sessionkey;
                this.state=data;this.selection=[];this.ids=data.letters.map((_,i)=>i);this.hintVisible=false;
            } catch(error) { failure=error?.message||'network'; }
            finally { this.busy=false; }
            if(this.destroyed)return;
            if(failure){
                this.failed=true;
                const status=this.status(this.t[failure]||this.t.network);
                const retry=button(this.t.retry,()=>this.send(failure==='invalid_session'?'start':['stale_attempt','invalid_tiles','finish_word','invalid_attempt'].includes(failure)?'current':action,order));
                status.append(retry);retry.focus();return;
            }
            this.render();
            this.panelNode.focus();
        }
        available() { return this.ids.filter(i=>!this.selection.includes(i)); }
        choose(index) {
            if(this.destroyed||this.busy||this.failed||!this.state||this.state.done||!this.available().includes(index))return false;
            this.selection.push(index);
            if(this.selection.length===this.state.letters.length){this.send('submit',this.selection.slice());}
            else {this.render();this.panelNode.focus();}
            return true;
        }
        unchoose(index) {
            if(this.busy||this.failed||!this.state||this.state.done)return false;
            const at=this.selection.indexOf(index);
            if(at<0)return false;
            this.selection.splice(at,1);this.render();this.panelNode.focus();return true;
        }
        undo(){return this.selection.length?this.unchoose(this.selection.at(-1)):false;}
        render() {
            const s=this.state,panel=this.panel(),bar=el('div','olg-anagram-bar');
            if(this.mode==='split'){panel.dataset.mmogameMultiSeat=String(this.index);
                panel.addEventListener('mmogame-multi-key',e=>{
                    if(e.key==='Backspace'){this.undo();e.preventDefault();}
                    else if(/^[\p{L}]$/u.test(e.key)){const i=this.ids.find(i=>!this.selection.includes(i)&&glyph(s.letters[i]).toUpperCase()===e.key.toUpperCase());if(i!==undefined){this.choose(i);e.preventDefault();}}
                });
            }
            for(const [label,value] of [[this.t.points,s.total],[this.t.mastered,s.mastered],[this.t.word,s.position+'/'+s.wordcount]]){
                const item=el('div','olg-anagram-stat',label+': ');item.append(el('strong','',value));bar.append(item);
            }
            panel.append(bar);
            if(this.mode==='aduel'||this.mode==='split')panel.append(el('p','olg-anagram-round',this.t.round+' · '+this.t.points+': '+s.roundpoints));
            panel.append(el('p','olg-anagram-clue',s.clue));
            if(s.hint){
                panel.append(button(this.t.hint,()=>{this.hintVisible=!this.hintVisible;this.render();},'olg-anagram-secondary'));
                if(this.hintVisible)panel.append(el('p','olg-anagram-hint',s.hint));
            }
            if(s.done){
                const result=el('div','olg-anagram-result',s.result==='correct'?this.t.correct:s.result==='skipped'?this.t.skipped:this.t.failedword);
                result.setAttribute('role','status');
                if(s.submitted)result.append(el('p','',this.t.answer+': '+s.submitted));
                result.append(el('p','',this.t.solution+': '+s.solution));
                result.append(el('p','',this.t.points+': '+s.points));
                if(this.mode==='aduel')result.append(el('p','',s.opponent===null?this.t.pending:this.t.opponent+': '+s.opponent+' · '+this.t.bonus+': '+s.bonus));
                result.append(button(s.position===s.wordcount&&this.mode!=='alone'?this.t.newround:this.t.next,()=>this.send('next')));
                panel.append(result);return;
            }
            if(s.retry)panel.append(el('p','olg-anagram-retry',this.t.wrong));
            const chosen=el('div','olg-anagram-chosen');chosen.setAttribute('aria-label',this.t.answer);
            for(const i of this.selection)chosen.append(button(glyph(s.letters[i]),()=>this.unchoose(i),'olg-anagram-tile chosen'));
            for(let i=this.selection.length;i<s.letters.length;++i)chosen.append(el('span','olg-anagram-empty','·'));
            panel.append(chosen);
            const rack=el('div','olg-anagram-rack');rack.setAttribute('aria-label',this.t.tiles);
            this.ids.forEach((i,j)=>{
                const b=button(glyph(s.letters[i]),()=>this.choose(i),'olg-anagram-tile');
                b.disabled=this.selection.includes(i);if(j<9)b.dataset.mmogameMultiOption=String(j+1);
                if(j<9&&this.index<2){const n=el('small','olg-anagram-digit',j+1);b.append(n);}
                b.setAttribute('aria-label',glyph(s.letters[i]));rack.append(b);
            });
            panel.append(rack);
            const controls=el('div','olg-anagram-controls');
            const undo=button(this.t.undo,()=>this.undo(),'olg-anagram-secondary');undo.disabled=!this.selection.length;
            controls.append(undo,button(this.t.shuffle,()=>{this.ids=mixedIndices(s.letters.length);this.render();this.panelNode.focus();},'olg-anagram-secondary'),
                button(this.t.skip,()=>this.send('skip'),'olg-anagram-secondary'));
            panel.append(controls);
            panel.addEventListener('keydown',event=>{
                if(event.key==='Backspace'&&!event.ctrlKey&&!event.altKey&&!event.metaKey&&this.undo())event.preventDefault();
                if(event.key==='ArrowRight'||event.key==='ArrowLeft'){
                    const available=Array.from(panel.querySelectorAll('.olg-anagram-tile')).filter(b=>!b.disabled);
                    if(!available.length)return;
                    const current=available.indexOf(document.activeElement);
                    const next=current<0?(event.key==='ArrowRight'?0:available.length-1):(current+(event.key==='ArrowRight'?1:-1)+available.length)%available.length;
                    available[next].focus();event.preventDefault();
                }
            });
        }
        dispose(){this.destroyed=true;if(this.abort)this.abort.abort();}
    }
    class MmoGame_Anagram {
        constructor(){
            this.t=messages[String(document.documentElement.lang||'').toLowerCase().startsWith('el')?'el':'en'];
            this.players=[];this.destroyed=false;
        }
        async gateOpen(id,pin,kinduser) {
            if(kinduser!=='guid')throw Error(this.t.game_unavailable);
            this.id=id;this.mode=this.wrapper.dataset.mode||'alone';this.endpoint=this.wrapper.dataset.anagramUrl;
            this.storageKey='olg-anagram:'+this.endpoint+':'+id;this.guid=load(this.storageKey);
            if(!/^[a-f0-9]{32}$/.test(this.guid)){this.guid=guid();save(this.storageKey,this.guid);}
            if(this.mode!=='split'){this.startSeats(1);return;}
            this.body.textContent='';
            const panel=el('section','olg-anagram-panel');panel.append(el('h2','olg-anagram-title',this.t.title));
            const form=el('form','olg-anagram-gate'),label=el('label','',this.t.seats),select=el('select');
            for(let i=1;i<=9;i++){const o=el('option','',i);o.value=String(i);select.append(o);}
            select.value=load(this.storageKey+':count')||'2';label.append(select);
            const go=el('button','olg-anagram-button',this.t.start);go.type='submit';
            form.append(label,go);panel.append(form);this.body.append(panel);
            form.addEventListener('submit',event=>{event.preventDefault();const count=Number(select.value);if(Number.isInteger(count)&&count>=1&&count<=9){save(this.storageKey+':count',String(count));this.startSeats(count);}});
        }
        startSeats(count) {
            if(this.destroyed||this.players.length||count<1||count>9)return;
            this.body.textContent='';
            this.body.append(el('p','olg-anagram-help',this.mode==='split'&&count>1?this.t.sharedhelp:this.t.help));
            const grid=el('div','olg-anagram-grid'+(count>1?' multi':''));this.body.append(grid);
            for(let i=0;i<count;i++){
                const root=el('div','olg-anagram-seat');grid.append(root);
                const player=new Seat(this,root,i);this.players.push(player);player.gate();
            }
            this.keyboard=event=>{
                const key=digitKey(event);const seat=key&&this.players[key.seat];
                if(seat&&seat.choose(seat.ids[key.index]))event.preventDefault();
            };
            this.body.addEventListener('keydown',this.keyboard);
        }
        dispose(){
            this.destroyed=true;
            if(this.keyboard)this.body.removeEventListener('keydown',this.keyboard);
            this.players.forEach(p=>p.dispose());
        }
    }
    window.MMOGAME=window.MMOGAME||{};
    window.MMOGAME.anagram={ MmoGame_Anagram, Seat, digitKey, glyph };
})(window,document);
