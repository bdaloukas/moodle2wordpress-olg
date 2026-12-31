/** Hangman seat renderer and mode controller for WordPress. @package OctopusLearningGames */
(function (window, document) {
    'use strict';
    const EN = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    const EL = 'ΑΒΓΔΕΖΗΘΙΚΛΜΝΞΟΠΡΣΤΥΦΧΨΩ';
    const strings = {
        en: {
            title: 'Hangman', name: 'Nickname (optional)', start: 'Start / resume', clue: 'Clue',
            errors: 'Incorrect letters', points: 'Points', round: 'Round', solved: 'Solved!', lost: 'The word was:',
            next: 'Next word', retry: 'Try again', loading: 'Connecting…', help: 'Choose a letter on screen or use the keyboard.',
            word: 'Word', earned: 'Points for this word',
            one: 'One player', two: 'Two players', left: 'Left player', right: 'Right player',
            duel: 'Duel', opponent: 'Opponent points', bonus: 'Duel bonus', pending: 'Awaiting opponent',
            newduel: 'Next duel', teacher: 'Waiting for the teacher', revealed: 'Word revealed',
            finished: 'Wait for the teacher to reveal the word.',
            four_words_required: 'ADuel needs at least four distinct eligible words.',
            sharedhelp: 'Lowercase: left player. Uppercase: right player. Enter / Shift+Enter: next word.',
            game_waiting: 'Waiting for the teacher to start the game.',
            no_words: 'No eligible short-answer questions in the selected category.',
            game_unavailable: 'This game is unavailable.',
            schema_pending: 'Ask the administrator to complete the database upgrade.',
            stale_attempt: 'The word has changed in another tab or round. Resynchronise.',
            invalid_session: 'Session expired. Reload the page if restarting does not work.',
            busy: 'The game is busy. Please try again.',
            storage_error: 'Your progress could not be confirmed. Please retry.',
            network: 'Connection failed. Please retry.',
        },
        el: {
            title: 'Κρεμάλα', name: 'Ψευδώνυμο (προαιρετικό)', start: 'Έναρξη / συνέχεια', clue: 'Υπόδειξη',
            errors: 'Λάθος γράμματα', points: 'Πόντοι', round: 'Γύρος', solved: 'Μπράβο! Βρήκες τη λέξη!',
            lost: 'Η λέξη ήταν:', next: 'Επόμενη λέξη', retry: 'Δοκίμασε ξανά', loading: 'Σύνδεση…',
            help: 'Διάλεξε ένα γράμμα στην οθόνη ή χρησιμοποίησε το πληκτρολόγιο.',
            word: 'Λέξη', earned: 'Πόντοι για αυτή τη λέξη',
            one: 'Ένας παίκτης', two: 'Δύο παίκτες', left: 'Αριστερός παίκτης', right: 'Δεξιός παίκτης',
            duel: 'Μονομαχία', opponent: 'Πόντοι αντιπάλου', bonus: 'Μπόνους μονομαχίας', pending: 'Αναμονή αντιπάλου',
            newduel: 'Επόμενη μονομαχία', teacher: 'Αναμονή εκπαιδευτικού', revealed: 'Αποκάλυψη λέξης',
            finished: 'Περίμενε την αποκάλυψη της λέξης από τον εκπαιδευτικό.',
            four_words_required: 'Το ADuel απαιτεί τουλάχιστον τέσσερις διαφορετικές κατάλληλες λέξεις.',
            sharedhelp: 'Πεζά: αριστερός παίκτης. Κεφαλαία: δεξιός. Enter / Shift+Enter: επόμενη λέξη.',
            game_waiting: 'Περιμένουμε να ξεκινήσει το παιχνίδι από τον εκπαιδευτικό.',
            no_words: 'Δεν βρέθηκαν κατάλληλες ερωτήσεις σύντομης απάντησης στην κατηγορία.',
            game_unavailable: 'Το παιχνίδι δεν είναι διαθέσιμο.',
            schema_pending: 'Χρειάζεται αναβάθμιση βάσης δεδομένων από τον διαχειριστή.',
            stale_attempt: 'Η λέξη άλλαξε σε άλλη καρτέλα ή γύρο. Συγχρονίσου ξανά.',
            invalid_session: 'Η συνεδρία έληξε. Ανανέωσε τη σελίδα αν δεν λειτουργεί η επανέναρξη.',
            busy: 'Το παιχνίδι είναι απασχολημένο. Προσπάθησε ξανά.',
            storage_error: 'Δεν επιβεβαιώθηκε η αποθήκευση. Προσπάθησε ξανά.',
            network: 'Αποτυχία σύνδεσης. Προσπάθησε ξανά.',
        },
    };
    const memory = new Map();
    function load(key) {
        try {
            return window.localStorage.getItem(key) || memory.get(key) || '';
        } catch (_) {
            return memory.get(key) || '';
        }
    }
    function save(key, val) {
        memory.set(key, val);
        try { window.localStorage.setItem(key, val); } catch (_) { /* Session-only fallback. */ }
    }
    function guid() {
        return Array.from(window.crypto.getRandomValues(new Uint8Array(16)), x => x.toString(16).padStart(2, '0')).join('');
    }
    function fold(input) {
        return input.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase();
    }
    function element(tag, cls, value) {
        const node = document.createElement(tag);
        if (cls) { node.className = cls; }
        if (value !== undefined) { node.textContent = value; }
        return node;
    }
    function draw(canvas, errors) {
        const ctx = canvas.getContext('2d');
        if (!ctx) { return; }
        ctx.lineWidth = 5;
        ctx.lineCap = 'round';
        ctx.strokeStyle = '#334155';
        const line = (x1,y1,x2,y2) => { ctx.beginPath(); ctx.moveTo(x1,y1); ctx.lineTo(x2,y2); ctx.stroke(); };
        line(12,169,116,169); line(36,169,36,13); line(36,13,135,13); line(135,13,135,37);
        ctx.strokeStyle = '#b45309';
        if (errors >= 1) { ctx.beginPath(); ctx.arc(135,53,16,0,Math.PI*2); ctx.stroke(); }
        if (errors >= 2) { line(135,69,135,116); }
        if (errors >= 3) { line(135,82,112,101); }
        if (errors >= 4) { line(135,82,158,101); }
        if (errors >= 5) { line(135,116,115,146); }
        if (errors >= 6) { line(135,116,155,146); }
    }

    class MmoGame_Hangman_Alone {
        constructor() {
            this.t = strings[String(document.documentElement.lang || '').toLowerCase().startsWith('el') ? 'el' : 'en'];
            this.destroyed = false;
            this.busy = false;
            this.seat = 0; this.mode = 'alone'; this.shared = false;
        }
        async gateOpen(id, pin, kinduser) {
            if (kinduser !== 'guid') { throw new Error(this.t.game_unavailable); }
            this.id = id;
            this.endpoint = this.wrapper.dataset.hangmanUrl;
            this.storageKey = 'olg-hangman:' + this.endpoint + ':' + id;
            this.guid = load(this.storageKey);
            if (!/^[a-f0-9]{32}$/.test(this.guid)) {
                this.guid = guid();
                save(this.storageKey, this.guid);
            }
            this.nicknameKey = this.storageKey + ':nickname' + (this.seat ? ':1' : '');
            this.nickname = load(this.nicknameKey);
            this.renderGate();
        }
        panel() {
            this.body.textContent = '';
            const panel = element('section', 'olg-hangman');
            panel.tabIndex = 0;
            panel.append(element('h2', 'olg-hangman-title', this.shared ? (this.seat ? this.t.right : this.t.left) : this.t.title));
            this.body.append(panel);
            this.panelNode = panel;
            return panel;
        }
        renderGate() {
            const panel = this.panel();
            const form = element('form', 'olg-hangman-gate');
            const label = element('label', '', this.t.name);
            const input = element('input');
            input.type = 'text'; input.maxLength = 50; input.value = this.nickname || ''; input.autocomplete = 'off';
            label.append(input);
            const go = element('button', 'olg-hangman-primary', this.t.start);
            go.type = 'submit';
            form.append(label, go);
            form.addEventListener('submit', event => {
                event.preventDefault();
                this.nickname = input.value.trim().slice(0, 50);
                save(this.nicknameKey, this.nickname);
                this.send('start');
            });
            panel.append(form);
            input.focus();
        }
        status(message) {
            let item = this.panelNode.querySelector('.olg-hangman-status');
            if (!item) {
                item = element('div', 'olg-hangman-status');
                item.setAttribute('role','status');
                this.panelNode.append(item);
            }
            item.textContent = message;
            return item;
        }
        poll() {
            if (this.mode !== 'step' || this.destroyed || this.failed) { return; }
            window.clearTimeout(this.timer);
            this.timer = window.setTimeout(() => {
                if (this.busy) { this.poll(); } else { this.send('current', '', true); }
            }, 2500);
        }
        async send(action, letter = '', silent = false) {
            if (this.busy || this.destroyed) { return; }
            this.busy = true;
            if (this.timer) { window.clearTimeout(this.timer); }
            this.failed = false;
            const key = this.state ? (this.state.attemptkey || '') : '';
            const previous = this.state;
            const args = { id: this.id, action, session: this.mmogameSession || '', seat: this.seat };
            if (action === 'start') {
                args.guid = this.guid;
                args.nickname = this.nickname || '';
            } else {
                args.sessionkey = this.sessionkey || '';
                args.attemptkey = key;
                args.letter = letter;
            }
            if (!silent) {
                this.panelNode.querySelectorAll('button,input').forEach(button => { button.disabled = true; });
                this.status(this.t.loading);
            }
            this.abort = new AbortController();
            let failure;
            try {
                const response = await window.fetch(this.endpoint, {
                    method:'POST', credentials:'same-origin', signal:this.abort.signal,
                    headers:{ 'Content-Type':'application/json', 'X-WP-Nonce':this.wrapper.dataset.nonce || '' },
                    body:JSON.stringify(args)
                });
                if (!response.ok) { throw new Error('network'); }
                const data = (await response.json()).data;
                if (!data || data.errorcode) { throw new Error(data && data.errorcode || 'network'); }
                const waiting = this.mode === 'step' && data.stepstate === 'waiting';
                const late = this.mode === 'step' && data.stepstate === 'reveal' && data.attemptkey === '';
                if (!waiting && ((!late && !/^[a-f0-9]{64}$/.test(data.attemptkey || '')) || typeof data.word !== 'string'
                    || !['en','el'].includes(data.lang) || typeof data.used !== 'string')) { throw new Error('network'); }
                if (action === 'start') {
                    if (!/^[a-f0-9]{64}$/.test(data.sessionkey || '')) { throw new Error('network'); }
                    this.sessionkey = data.sessionkey;
                }
                delete data.sessionkey;
                this.state = data;
            } catch (error) {
                failure = error && error.message || 'network';
            } finally {
                this.busy = false;
            }
            if (this.destroyed) { return; }
            if (failure) {
                this.failed = true;
                const status = this.status(this.t[failure] || this.t.network);
                const retry = element('button', 'olg-hangman-primary', this.t.retry);
                retry.type = 'button';
                retry.addEventListener('click', () => this.send(
                    failure === 'invalid_session' ? 'start' : failure === 'stale_attempt' ? 'current' : action, letter
                ));
                status.append(retry); retry.focus();
                return;
            }
            if (!silent || JSON.stringify(previous) !== JSON.stringify(this.state)) { this.render(); }
            this.poll();
        }
        render() {
            const state = this.state;
            const panel = this.panel();
            if (state.stepstate === 'waiting') {
                this.status(this.t.game_waiting);
                return;
            }
            const bar = element('div','olg-hangman-bar');
            for (const [label,value] of [[this.t.round,state.stepround || state.round],[this.t.points,state.total],[this.t.errors,state.errors + '/6']]) {
                const item = element('div','olg-hangman-stat',label + ': ');
                item.append(element('strong','',value)); bar.append(item);
            }
            panel.append(bar);
            if (this.mode === 'aduel') {
                panel.append(element('p','olg-hangman-duel',this.t.duel + ': ' + state.position + '/' + state.duellength + ' · ' + this.t.points + ': ' + state.duelpoints));
            }
            const content = element('div','olg-hangman-content');
            const canvas = element('canvas','olg-hangman-drawing');
            canvas.width = 190; canvas.height = 180; canvas.setAttribute('aria-hidden','true');
            draw(canvas, state.errors); content.append(canvas);
            const prompt = element('div','olg-hangman-prompt');
            prompt.append(element('div','olg-hangman-clue-label',this.t.clue));
            prompt.append(element('p','olg-hangman-clue',state.clue));
            const word = element('div','olg-hangman-word',state.done ? state.word : Array.from(state.word).join(' '));
            word.setAttribute('aria-label', this.t.word + ': ' + state.word);
            word.setAttribute('aria-live','polite');
            prompt.append(word); content.append(prompt); panel.append(content);
            if (state.done) {
                const stepFinished = this.mode === 'step' && state.stepstate === 'finished';
                const result = element('div','olg-hangman-result',state.won ? this.t.solved : stepFinished ? this.t.finished : this.t.lost + ' ' + state.word);
                result.setAttribute('role','status');
                result.append(element('p','',this.t.earned + ': ' + state.points));
                if (this.mode === 'step') {
                    if (state.stepstate === 'reveal') { result.append(element('p','',this.t.revealed + ' · ' + this.t.teacher)); }
                    else if (state.won) { result.append(element('p','',this.t.finished)); }
                    panel.append(result); return;
                }
                if (this.mode === 'aduel') {
                    result.append(element('p','', state.opponentscore === null ? this.t.pending : this.t.opponent + ': ' + state.opponentscore + ' · ' + this.t.bonus + ': ' + state.bonus));
                }
                const next = element('button','olg-hangman-primary',this.mode === 'aduel' && state.position === state.duellength ? this.t.newduel : this.t.next);
                next.type = 'button'; next.addEventListener('click', () => this.send('next'));
                result.append(next); panel.append(result); if (this.shared) { panel.focus(); } else { next.focus(); } return;
            }
            if (!this.shared) { panel.append(element('p','olg-hangman-help',this.t.help)); }
            const keys = element('div','olg-hangman-keys');
            const alphabet = state.lang === 'el' ? EL : EN;
            for (const letter of alphabet) {
                const btn = element('button','olg-hangman-key',letter);
                btn.type = 'button';
                btn.disabled = state.used.includes(letter);
                btn.setAttribute('aria-pressed', btn.disabled ? 'true' : 'false');
                btn.addEventListener('click', () => this.send('guess',letter));
                keys.append(btn);
            }
            panel.append(keys);
            if (!this.shared) { panel.addEventListener('keydown', event => {
                if (this.busy || this.failed || event.ctrlKey || event.altKey || event.metaKey || event.repeat) { return; }
                const letter = fold(event.key);
                if (Array.from(letter).length === 1 && alphabet.includes(letter) && !state.used.includes(letter)) {
                    event.preventDefault();
                    this.send('guess',letter);
                }
            });
            } 
            panel.focus();
        }
        dispose() {
            this.destroyed = true;
            if (this.timer) { window.clearTimeout(this.timer); }
            if (this.abort) { this.abort.abort(); }
        }
    }
    /** Return the requested seat and action without stealing form input or shortcuts. */
    function splitKey(event) {
        const target = event.target;
        const tag = String(target && target.tagName || '').toUpperCase();
        if (event.ctrlKey || event.altKey || event.metaKey || event.repeat ||
            /^(INPUT|TEXTAREA|SELECT)$/.test(tag) || (target && target.isContentEditable) ||
            (tag === 'BUTTON' && event.key === 'Enter')) { return null; }
        if (event.key === 'Enter') { return { seat: event.shiftKey || event.code === 'NumpadEnter' ? 1 : 0, action: 'next' }; }
        const letter = fold(event.key);
        if (Array.from(letter).length !== 1 || !/[A-ZΑ-Ω]/u.test(letter)) { return null; }
        return { seat: event.key === event.key.toUpperCase() ? 1 : 0, action: 'guess', letter };
    }
    class MmoGame_Hangman_Modes {
        constructor() { this.seats = []; this.destroyed = false; }
        async gateOpen(id, pin, kinduser) {
            if (kinduser !== 'guid') { throw new Error('Invalid player type'); }
            this.id = id; this.pin = pin; this.kinduser = kinduser;
            this.mode = this.wrapper.dataset.mode || 'alone';
            this.t = strings[String(document.documentElement.lang || '').toLowerCase().startsWith('el') ? 'el' : 'en'];
            if (this.mode === 'alone' && this.wrapper.dataset.hangmanModes === '0') { return this.startSeats(1); }
            if (this.mode === 'split' || this.mode === 'step') { return this.startSeats(this.mode === 'split' ? 2 : 1); }
            this.body.textContent = '';
            const panel = element('section','olg-hangman');
            panel.append(element('h2','olg-hangman-title',this.t.title));
            for (const [count,label] of [[1,this.t.one],[2,this.t.two]]) {
                const b = element('button','olg-hangman-primary',label); b.type='button';
                b.addEventListener('click', () => this.startSeats(count)); panel.append(b);
            }
            this.body.append(panel);
        }
        async startSeats(count) {
            if (this.destroyed || this.seats.length) { return; }
            this.body.textContent = '';
            if (count === 2) { this.body.append(element('p','olg-hangman-help',this.t.sharedhelp)); }
            const grid = element('div','olg-hangman-seats' + (count === 2 ? ' is-split' : ''));
            this.body.append(grid);
            for (let i=0; i<count; i++) {
                const seat = new MmoGame_Hangman_Alone();
                seat.seat=i; seat.shared=count===2; seat.mode=this.mode;
                seat.wrapper=this.wrapper; seat.mmogameSession=this.mmogameSession;
                seat.body=element('div','olg-hangman-seat'); grid.append(seat.body);
                this.seats.push(seat);
                await seat.gateOpen(this.id,this.pin,this.kinduser);
                if (this.destroyed) { seat.dispose(); return; }
            }
            if (count === 2 && !this.destroyed) {
                this.keyHandler = event => {
                    const key = splitKey(event);
                    const seat = key && this.seats[key.seat];
                    if (!seat || seat.failed || seat.busy || !seat.state) { return; }
                    const state = seat.state;
                    if (key.action === 'next' && state.done) { event.preventDefault(); seat.send('next'); }
                    else if (key.action === 'guess' && !state.done && (state.lang === 'el' ? EL : EN).includes(key.letter) && !state.used.includes(key.letter)) {
                        event.preventDefault(); seat.send('guess',key.letter);
                    }
                };
                this.body.addEventListener('keydown',this.keyHandler);
            }
        }
        dispose() {
            this.destroyed = true;
            if (this.keyHandler) { this.body.removeEventListener('keydown',this.keyHandler); }
            this.seats.forEach(seat => seat.dispose());
        }
    }
    window.MMOGAME = window.MMOGAME || {};
    window.MMOGAME.hangman = { MmoGame_Hangman_Alone, MmoGame_Hangman_Modes, fold, splitKey };
})(window, document);
