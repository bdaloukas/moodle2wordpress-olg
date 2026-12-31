/** WordPress station adapter for the six shared Anagram modes. */
(function(window, document) {
    'use strict';
    const modes={splitrace:[2,8],splitcoop:[2,8],splitrelay:[2,8],majority:[2,8],unanimity:[2,8],splitteamrace:[4,8]};
    const helps={splitrace:'racehelp',splitcoop:'coophelp',splitrelay:'relayhelp',majority:'majorityhelp',unanimity:'unanimityhelp',splitteamrace:'teamracehelp'};
    const langs=window.MMOGAME.anagramSharedLanguage;
    const lang=(document.documentElement.lang || 'en').toLowerCase().split('-')[0];
    const extra={en:{close:'Close',stale:'The board changed. Try again.',invalid_parameter:'Move rejected. Try again.',busy:'Station busy. Try again.',empty:'No eligible words for this group.',locked:'Waiting for the other players',roster:'Finish the current word before changing players.',roundwait:'Finish this word first.'},
        el:{close:'Κλείσιμο',stale:'Ο γύρος άλλαξε. Δοκίμασε ξανά.',invalid_parameter:'Η κίνηση απορρίφθηκε. Δοκίμασε ξανά.',busy:'Ο σταθμός είναι απασχολημένος. Δοκίμασε ξανά.',empty:'Δεν υπάρχουν κατάλληλες λέξεις για αυτή την ομάδα.',locked:'Αναμονή των υπόλοιπων παικτών',roster:'Ολοκλήρωσε τη λέξη πριν αλλάξεις αριθμό παικτών.',roundwait:'Ολοκλήρωσε πρώτα τη λέξη.'}};
    const t=k=>(langs[lang]||langs.en)[k]||(extra[lang]||extra.en)[k]||langs.en[k]||extra.en[k]||k;
    const add=(parent,tag,cls='',value='')=>{
        const el=document.createElement(tag);el.className=cls;
        if(value!=='') el.textContent=String(value);
        parent.append(el);return el;
    };
    const btn=(parent,label,click,cls='olg-anagram-secondary')=>{
        const el=add(parent,'button',cls,label);el.type='button';el.addEventListener('click',click);return el;
    };
    const label=seat=>t('player')+' '+(seat+1);
    const glyph=letter=>letter===' '?'␣':letter;
    const palette=['#17736b','#6941a5','#af5239','#225a96','#a03970','#526d22','#8e5b16','#475569'];

    class MmoGame_Anagram_Shared {
        async gateOpen(id) {
            this.id=id;this.mode=this.wrapper.dataset.mode;
            if(!Object.hasOwn(modes,this.mode)) throw new Error('Invalid shared Anagram mode');
            this.abort=new AbortController();this.dead=false;this.busy=false;this.pending=[];this.pendingSeats=new Set();
            this.phase='lobby';this.count=modes[this.mode][0];this.focus=0;this.drafts=[];this.cursors=[];this.avatarids=[];
            const storage='olg:anagram:shared:guid';
            try {this.guid=window.localStorage.getItem(storage);} catch {}
            if(!/^[a-f0-9]{32}$/.test(this.guid||'')) {
                this.guid=Array.from(window.crypto.getRandomValues(new Uint8Array(16)),x=>x.toString(16).padStart(2,'0')).join('');
                try {window.localStorage.setItem(storage,this.guid);} catch {}
            }
            this.root=add(this.body,'main','olg-anagram-shared');
            this.keyListener=e=>this.keyDown(e);
            document.addEventListener('keydown',this.keyListener);
            this.pads=new Map();
            this.lobby();
            if(navigator.getGamepads) this.watchPads();
        }
        handlesEscape() {return this.phase==='playing' || this.phase==='result';}
        dispose() {
            this.dead=true;this.abort.abort();clearTimeout(this.timer);clearTimeout(this.batchTimer);
            if(this.frame!==undefined && window.cancelAnimationFrame) window.cancelAnimationFrame(this.frame);
            document.removeEventListener('keydown',this.keyListener);
        }
        async request(args) {
            const response=await window.fetch(this.wrapper.dataset.anagramSharedUrl,{
                method:'POST',credentials:'same-origin',signal:this.abort.signal,
                headers:{'Content-Type':'application/json','X-WP-Nonce':this.wrapper.dataset.nonce||''},
                body:JSON.stringify({id:this.id,...args})
            });
            if(!response.ok) throw new Error('network');
            const value=(await response.json()).data;
            if(!value) throw new Error('network');
            return value;
        }
        header() {
            this.root.replaceChildren();
            const top=add(this.root,'header','olg-as-header');
            add(top,'h2','',t('mode_'+this.mode));
            btn(top,t('close'),()=>this.wrapper.querySelector('.mmogame-close').click());
            return add(this.root,'div','olg-as-content');
        }
        lobby(message='') {
            clearTimeout(this.timer);this.phase='lobby';this.board=null;this.res=null;this.keys=null;
            const main=this.header();
            add(main,'p','olg-as-help',t(helps[this.mode]));
            if(message) add(main,'p','olg-as-status',message).setAttribute('role','status');
            const choices=add(main,'div','olg-as-choices');
            add(choices,'strong','',t('players'));
            for(let n=modes[this.mode][0];n<=modes[this.mode][1];n++) {
                const b=btn(choices,n,()=>{this.count=n;this.lobby(message);});
                b.setAttribute('aria-pressed',String(n===this.count));
            }
            btn(main,t('start'),()=>this.admit(), 'olg-anagram-button');
        }
        async admit() {
            if(this.busy||this.dead) return;
            this.busy=true;
            try {
                const res=await this.request({action:'admit',session:this.mmogameSession,guid:this.guid,count:this.count});
                if(this.dead) return;
                if(res.errorcode||res.mode!==this.mode||!Array.isArray(res.sessionkeys)||res.sessionkeys.length!==this.count||
                   !res.sessionkeys.every(x=>/^[a-f0-9]{64}$/.test(x))||!Array.isArray(res.avatars)) throw new Error(res.errorcode||'network');
                this.keys=res.sessionkeys;this.avatars=res.avatars;
                this.avatarids=Array.from({length:this.count},(_,i)=>this.avatars.length?this.avatars[i%this.avatars.length].id:0);
                this.phase='avatars';this.avatarLobby();
            } catch(e) {if(!this.dead) this.failure();}
            finally {this.busy=false;}
        }
        avatarLobby() {
            const main=this.header();const grid=add(main,'div','olg-as-grid');
            for(let i=0;i<this.count;i++) {
                const panel=add(grid,'section','olg-as-card');panel.style.setProperty('--seat',palette[i]);
                add(panel,'h3','',label(i));const rack=add(panel,'div','olg-as-avatars');
                for(const a of this.avatars) {
                    const b=btn(rack,'',()=>{this.avatarids[i]=a.id;this.avatarLobby();});
                    b.setAttribute('aria-label',label(i)+' · '+a.id);b.setAttribute('aria-pressed',String(this.avatarids[i]===a.id));
                    const image=add(b,'img');image.alt='';image.src=(this.wrapper.dataset.pluginUrl||'')+'assets/avatars/'+a.path;
                }
            }
            const controls=add(main,'div','olg-as-choices');
            btn(controls,t('back'),()=>this.lobby());btn(controls,t('start'),()=>this.open(),'olg-anagram-button');
        }
        open() {return this.send('open',this.avatarids.every(x=>x>0)?{avatarids:this.avatarids}:{});}
        schedule() {
            clearTimeout(this.timer);
            if(!this.dead && !['lobby','avatars','error'].includes(this.phase)) this.timer=setTimeout(()=>this.res?.state===1 && !this.board ? this.open() : this.send('sync'),5000);
        }
        async send(action,data={},origins=[]) {
            if(this.dead||this.busy) return;
            clearTimeout(this.timer);this.busy=true;
            try {
                const res=await this.request({action,sessionkeys:this.keys,...data});
                if(this.dead) return;
                if(res.errorcode) {
                    if(['invalid_parameter','busy','invalid_attempt'].includes(res.errorcode) && this.board) {
                        this.notice=res.errorcode;origins.forEach(i=>{this.drafts[i]=[];});this.pendingSeats.clear();
                        this.render();return;
                    }
                    throw new Error(res.errorcode);
                }
                if(res.mode!==this.mode) throw new Error('settings_changed');
                this.receive(res,origins);
            } catch {if(!this.dead) this.failure();}
            finally {this.busy=false;this.pendingSeats.clear();this.schedule();}
        }
        receive(res,origins=[]) {
            if(res.required) {this.count=res.required;this.lobby(t('roster'));return;}
            const prev=this.board,board=res.board,periodChanged=this.res?.period!==res.period;
            const changed=periodChanged||prev?.key!==board?.key||prev?.ballot!==board?.ballot||prev?.turn!==board?.turn;
            this.res=res;this.board=board;
            this.notice=res.feedback||'';
            if(changed) {
                this.drafts=Array.from({length:this.count},()=>[]);
                this.cursors=Array(this.count).fill(0);
            } else if(board) {
                for(const p of board.players) {
                    if(!p.active || origins.includes(p.seat)) this.drafts[p.seat]=[];
                }
            }
            if(res.state!==1) {this.phase='waiting';this.render();return;}
            if(!board) {
                this.phase='waiting';this.render();
                return;
            }
            this.phase=board.closed?'result':'playing';
            // Keep the non-submitting players' local drafts across polls and other seats' moves.
            this.pendingSeats.clear();this.render();
        }
        failure() {
            clearTimeout(this.timer);this.phase='error';
            const main=this.header();add(main,'p','olg-as-status',t('error'));
            btn(main,t('reload'),()=>window.location.reload(),'olg-anagram-button');
        }
        scoreHeader(main) {
            const scores=add(main,'div','olg-as-scores');
            if(this.mode==='splitrace') {
                (this.res.scores||[]).forEach((score,i)=>add(scores,'span','',label(i)+' · '+t('points')+' '+score+' · '+t('rank')+' '+this.res.ranks[i]));
            } else {
                const name=this.mode==='splitteamrace'?['teamracea','teamraceb']:['coopscore'];
                name.forEach((key,i)=>add(scores,'span','',t(key)+' · '+(this.res.teamscores[i]||0)));
            }
        }
        render() {
            if(this.dead) return;
            const main=this.header();
            if(!this.res) return;
            this.scoreHeader(main);
            const board=this.board;
            if(this.res.state!==1||!board) {
                const message=this.res.state===1?(this.notice==='emptybank'?t('empty'):t('checking')):t('state'+this.res.state);
                add(main,'p','olg-as-status',message).setAttribute('role','status');
                if(this.res.state===1) {
                    const bar=add(main,'div','olg-as-choices');
                    btn(bar,t('back'),()=>this.lobby());btn(bar,t('retry'),()=>this.open());
                }
                return;
            }
            add(main,'p','olg-as-word',t('word')+' '+board.number+(board.ballot?' · '+t('voteballot')+' '+board.ballot:''));
            add(main,'div','olg-as-clue',board.clue);
            if(board.hint) {const hint=add(main,'details','olg-as-hint');add(hint,'summary','',t('hint'));add(hint,'p','',board.hint);}
            if(this.notice) add(main,'p','olg-as-status',t(this.notice)).setAttribute('role','status');
            if(board.closed) {this.result(main);return;}
            if(board.teams) this.dealtView(main);
            else this.independentView(main);
        }
        chips(parent,order,click=null) {
            const row=add(parent,'div','olg-as-chips');
            order.forEach((i,j)=>{
                if(click) btn(row,glyph(this.board.letters[i]),()=>click(j),'olg-anagram-tile chosen');
                else add(row,'span','olg-anagram-tile chosen',glyph(this.board.letters[i]));
            });
            return row;
        }
        rack(panel,p,used,choose) {
            const rack=add(panel,'div','olg-as-rack');
            p.tileids.forEach((id,index)=>{
                const b=btn(rack,glyph(this.board.letters[id]),()=>{this.focus=p.seat;choose(id);},'olg-anagram-tile');
                if(index<9) add(b,'small','olg-anagram-digit',index+1);
                b.disabled=!p.active||used.includes(id)||this.pendingSeats.has(p.seat);
                if(index===this.cursors[p.seat] && this.focus===p.seat) b.classList.add('olg-as-cursor');
            });
        }
        card(parent,p) {
            const panel=add(parent,'section','olg-as-card');panel.style.setProperty('--seat',palette[p.seat]);
            panel.dataset.seat=p.seat;
            panel.addEventListener('pointerdown',()=>{this.focus=p.seat;});
            const title=add(panel,'h3','olg-as-player-title',label(p.seat));
            const avatar=this.avatars?.find(a=>a.id===this.avatarids[p.seat]);
            if(avatar) {const image=add(title,'img');image.alt='';image.src=(this.wrapper.dataset.pluginUrl||'')+'assets/avatars/'+avatar.path;}
            return panel;
        }
        dealtView(main) {
            const grid=add(main,'div','olg-as-teams');
            this.board.teams.forEach((team,i)=>{
                const box=add(grid,'section','olg-as-team');
                add(box,'h3','',this.mode==='splitteamrace'?t(i===0?'teamracea':'teamraceb'):t('coopanswer'));
                if(team.finished) {add(box,'p','olg-as-status',t('teamracelocked'));return;}
                this.chips(box,team.order);
                add(box,'p','olg-as-status',t('coopvotes')+' '+team.votes.length+'/'+team.seats.length+(team.mistakes?' · '+t('coopretry'):''));
                const racks=add(box,'div','olg-as-grid');
                team.seats.forEach(seat=>{
                    const p=this.board.players[seat],card=this.card(racks,p);
                    this.rack(card,p,team.order,id=>this.move(seat,'pick',id));
                    const controls=add(card,'div','olg-as-choices');
                    const undo=btn(controls,t('coopundo'),()=>this.move(seat,'undo'));
                    undo.disabled=!team.order.some(id=>p.tileids.includes(id))||this.pendingSeats.has(seat);
                    btn(controls,t(team.votes.includes(seat)?'coopunvote':'coopvote'),()=>this.move(seat,team.votes.includes(seat)?'unvote':'vote')).disabled=this.pendingSeats.has(seat);
                });
            });
        }
        independentView(main) {
            const b=this.board;
            if(b.mode==='splitrelay') {
                add(main,'p','olg-as-status',label(b.turn)+' · '+t('relayturn')+' ('+(b.done+1)+'/'+b.size+')'+
                    (b.last==='missed'?' · '+t('relaymiss'):b.last==='passed'?' · '+t('relaypassed'):''));
            } else {
                add(main,'p','olg-as-status',t('answered')+' '+b.done+'/'+b.size+(b.threshold?' · '+t('majorityneed')+' '+b.threshold:''));
            }
            if(b.proposals?.length) {
                add(main,'p','olg-as-status',t(b.mode==='majority'?'majoritydiscuss':'votediscuss'));
                const proposals=add(main,'div','olg-as-scores');
                b.proposals.forEach((p,i)=>add(proposals,'span','',label(i)+' · '+(p.word||t('relaypass'))));
            }
            const grid=add(main,'div','olg-as-grid');
            b.players.forEach(p=>{
                const card=this.card(grid,p);
                if(!p.active || this.pendingSeats.has(p.seat)) {
                    add(card,'p','olg-as-status',t(p.result||(b.mode==='splitrelay'?'relaynext':'locked')));return;
                }
                const draft=this.drafts[p.seat]||[];
                this.chips(card,draft,j=>{draft.splice(j,1);this.render();});
                this.rack(card,p,draft,id=>this.pick(p.seat,id));
                const controls=add(card,'div','olg-as-choices');
                btn(controls,t('coopundo'),()=>this.undo(p.seat)).disabled=!draft.length;
                btn(controls,t(b.mode==='splitrelay'?'relaypass':'skip'),()=>this.pass(p.seat));
                if(b.proposals?.[p.seat]) btn(controls,t('votekeep'),()=>this.submit(p.seat,b.proposals[p.seat].order,b.proposals[p.seat].order.length===0));
            });
        }
        result(main) {
            const b=this.board;
            add(main,'div','olg-as-result',t('skipped')+' · '+b.solution);
            if(b.mode==='splitrace') {
                const cards=add(main,'div','olg-as-scores');
                b.players.forEach(p=>add(cards,'span','',label(p.seat)+' · '+t(p.result)+' · '+(p.answer||t('relaypass'))));
            } else if(b.mode==='splitteamrace') {
                const cards=add(main,'div','olg-as-scores');
                b.teams.forEach((team,i)=>add(cards,'span','',t(i===0?'teamracea':'teamraceb')+' · '+t(team.result)+' · '+(team.answer||t('relaypass'))));
            } else {
                add(main,'p','olg-as-status',t(b.result)+(b.answer?' · '+b.answer:'')+(b.support?' · '+b.support+'/'+b.size:''));
            }
            const controls=add(main,'div','olg-as-choices');
            btn(controls,t('back'),()=>this.lobby());
            btn(controls,t('next'),()=>this.next(),'olg-anagram-button');
        }
        next() {
            if(this.board?.closed) this.send('next',{roundkey:this.board.key,revision:this.board.revision});
        }
        active(seat) {return this.phase==='playing' && !this.busy && this.board?.players[seat]?.active && !this.pendingSeats.has(seat);}
        pick(seat,id) {
            if(!this.active(seat)) return;
            if(this.board.teams) {this.move(seat,'pick',id);return;}
            const draft=this.drafts[seat];
            if(!this.board.players[seat].tileids.includes(id)||draft.includes(id)) return;
            draft.push(id);
            if(draft.length===this.board.letters.length) this.submit(seat,draft,false);
            else this.render();
        }
        undo(seat) {
            if(!this.active(seat)) return;
            if(this.board.teams) {this.move(seat,'undo');return;}
            this.drafts[seat].pop();this.render();
        }
        pass(seat) {
            if(!this.active(seat)) return;
            if(this.board.teams) {
                const team=this.board.teams.find(g=>g.seats.includes(seat));
                this.move(seat,team.votes.includes(seat)?'unvote':'vote');
            } else this.submit(seat,[],true);
        }
        move(seat,op,tile=-1) {this.enqueue('move',{seat,op,tile});}
        submit(seat,order,skip) {this.enqueue('submit',{seat,order:order.slice(),skip});}
        enqueue(action,event) {
            if(!this.active(event.seat)) return;
            const b=this.board;
            if(!this.pending.length) {
                this.batch={action,roundkey:b.key,revision:b.revision};
                this.batchTimer=setTimeout(()=>this.flush(),35);
                clearTimeout(this.timer);
            }
            if(this.batch.action!==action||this.batch.roundkey!==b.key) return;
            this.pending.push({...event,key:b.players[event.seat].key});
            this.pendingSeats.add(event.seat);this.render();
        }
        flush() {
            if(!this.pending.length||this.dead) return;
            const events=this.pending.splice(0);const {action,roundkey,revision}=this.batch;
            this.send(action,{roundkey,revision,events},events.map(e=>e.seat));
        }
        selectionSeat() {
            return this.mode==='splitrelay'&&this.board?this.board.turn:Math.min(this.focus,this.count-1);
        }
        command(seat,cmd) {
            if(this.phase==='result'&&cmd==='pick') {this.next();return;}
            if(!this.active(seat)) return;
            const p=this.board.players[seat];
            if(cmd==='undo') this.undo(seat);
            else if(cmd==='pass') this.pass(seat);
            else if(cmd==='pick') this.pick(seat,p.tileids[this.cursors[seat]||0]);
            else if(cmd==='keep'&&this.board.proposals?.[seat]) {
                const order=this.board.proposals[seat].order;this.submit(seat,order,!order.length);
            } else if(typeof cmd==='number') {
                const i=cmd;
                if(p.tileids[i]!==undefined) {this.cursors[seat]=i;this.pick(seat,p.tileids[i]);}
            } else if(cmd==='left'||cmd==='right') {
                this.focus=seat;this.cursors[seat]=(this.cursors[seat]+(cmd==='right'?1:-1)+p.tileids.length)%p.tileids.length;
                this.render();
            }
        }
        keyDown(e) {
            if(this.dead||e.ctrlKey||e.altKey||e.metaKey||e.isComposing||!['playing','result'].includes(this.phase)) return;
            let seat=this.selectionSeat(),cmd;
            const digit=/^(Digit|Numpad)([0-9])$/.exec(e.code);
            if(digit) {seat=this.mode==='splitrelay'?this.selectionSeat():digit[1]==='Numpad'&&this.count>1?1:0;cmd=digit[2]==='0'?'undo':Number(digit[2])-1;}
            else if(e.code==='Enter'||e.code==='NumpadEnter') {if(e.code==='NumpadEnter'&&this.mode!=='splitrelay'&&this.count>1)seat=1;cmd='pick';}
            else if(e.code==='Backspace') cmd='undo';
            else if(e.code==='Escape') cmd=this.mode==='splitrelay'?'pass':'undo';
            else if(e.code==='ArrowLeft'||e.code==='ArrowUp') cmd='left';
            else if(e.code==='ArrowRight'||e.code==='ArrowDown') cmd='right';
            else if(e.key?.length===1 && !e.repeat && this.active(seat)) {
                const b=this.board,p=b.players[seat];
                const used=b.teams?b.teams.find(team=>team.seats.includes(seat)).order:this.drafts[seat];
                const fold=letter=>letter.normalize('NFC').toUpperCase();
                const plain=letter=>fold(letter).normalize('NFD').replace(/\p{M}/gu,'');
                const available=p.tileids.filter(i=>!used.includes(i));
                const id=available.find(i=>fold(b.letters[i])===fold(e.key))??
                    available.find(i=>plain(b.letters[i])===plain(e.key));
                if(id!==undefined) {e.preventDefault();this.pick(seat,id);}
                return;
            } else return;
            if(e.code==='Enter'&&e.target?.tagName==='BUTTON'&&e.target.matches?.(':focus-visible')) return;
            e.preventDefault();if(!e.repeat||cmd==='left'||cmd==='right') this.command(seat,cmd);
        }
        watchPads() {
            if(this.dead) return;
            try {
                const pads=Array.from(navigator.getGamepads()||[]).filter(Boolean);
                const controls=[[0,'pick'],[1,'undo'],[2,'keep'],[3,'pass'],[14,'left'],[15,'right']];
                pads.forEach((pad,i)=>{
                    if(i>=this.count) return;
                    const last=this.pads.get(pad.index)||[];
                    controls.forEach(([index,cmd])=>{if(pad.buttons[index]?.pressed&&!last[index]) this.command(i,cmd);});
                    if(pad.buttons[9]?.pressed&&!last[9]) {
                        if(this.phase==='result') this.next();
                        else if(this.phase==='avatars') this.open();
                        else if(this.phase==='lobby') this.admit();
                    }
                    const axis=pad.axes[0]||0,vertical=pad.axes[1]||0;
                    if(Math.abs(axis)>.6&&!last.axis) this.command(i,axis>0?'right':'left');
                    if(Math.abs(vertical)>.6&&!last.vertical) this.command(i,vertical>0?'right':'left');
                    const pressed=pad.buttons.map(x=>x.pressed);pressed.axis=Math.abs(axis)>.6;pressed.vertical=Math.abs(vertical)>.6;
                    this.pads.set(pad.index,pressed);
                });
                for(const index of this.pads.keys()) if(!pads.some(p=>p.index===index)) this.pads.delete(index);
            } catch {}
            this.frame=window.requestAnimationFrame(()=>this.watchPads());
        }
    }
    window.MMOGAME.anagramShared={MmoGame_Anagram_Shared,modes};
})(window,document);
