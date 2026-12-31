/**
 * Question bank helper function.
 *
 * @package OctopusLearningGames
 */

(function () {
	'use strict';

	document.addEventListener(
		'DOMContentLoaded',
		function () {
			const type = document.getElementById('mmogame_type');
			const mode = document.getElementById('mmogame_mode');
			const selection = document.getElementById('mmogame_selection');
			const note = document.getElementById('mmogame_hangman_note');
			const anagramNote = document.getElementById('mmogame_anagram_note');
			const crosswordNote = document.getElementById('mmogame_crossword_note');
			const raceSeats = document.getElementById('mmogame_crossword_race_seats');
            const wordsearchNote = document.getElementById('mmogame_wordsearch_note');
            const syllableNote = document.getElementById('mmogame_syllable_note');
            const snakesNote = document.getElementById('mmogame_snakes_note');
            const pwnNote = document.getElementById('mmogame_pwn_note');
            const qbank = document.getElementById('mmogame_qbank');
            const qbankControls = ['mmogame_qbank','mmogame_qbankparams','mmogame_subcategories','mmogame_striptags','mmogame_specificfeedback'];
            const update = () => {
                if (!type || !mode) return;
                const isQuiz = type.value === 'quiz';
                const quizCollab = JSON.parse(mode.dataset.quizCollabModes || '[]');
                const quizNote=document.getElementById('mmogame_quiz_collaboration_note');
                const isHangman = type.value === 'hangman';
                const isAnagram = type.value === 'anagram';
                const isCrossword = type.value === 'crossword';
                const isWordSearch = type.value === 'wordsearch';
                const wordsearchModes = JSON.parse(mode.dataset.wordsearchModes || '{}');
                const isSyllable = type.value === 'syllable';
                const syllableModes = JSON.parse(mode.dataset.syllableModes || '{}');
                const isSnakes = type.value === 'snakes';
                const snakesModes = JSON.parse(mode.dataset.snakesModes || '{}');
                const isPwn = type.value === 'pwn';
                const pwnModes = JSON.parse(mode.dataset.pwnModes || '{}');
                const common = ['alone','aduel','split'];
                const allowed = isWordSearch ? Object.keys(wordsearchModes) : isSyllable ? Object.keys(syllableModes) : isSnakes ? Object.keys(snakesModes) : isPwn ? Object.keys(pwnModes) : isCrossword ? [...common,'splitrace','cooperative'] :
                    isAnagram ? [...common,...JSON.parse(mode.dataset.anagramModes || '[]')] :
                    isHangman ? (mode.dataset.hangmanModes === '1' ? [...common,'step'] : ['alone']) : isQuiz ? [...common,...quizCollab] : common;
                Array.from(mode.options).forEach(option => { option.disabled = !allowed.includes(option.value); });
                if (!allowed.includes(mode.value)) mode.value = 'alone';
                if (quizNote) quizNote.hidden = !isQuiz || !quizCollab.includes(mode.value);
                if (selection) {
                    const votingQuiz=isQuiz && ['majority','unanimity'].includes(mode.value);
                    if (votingQuiz || isHangman || isAnagram || isCrossword || isPwn || isSnakes || isSyllable || isWordSearch) selection.value = 'heuristic';
                    selection.disabled = votingQuiz || isHangman || isAnagram || isCrossword || isPwn || isSnakes || isSyllable || isWordSearch;
                }
                if (qbank) qbank.value = isPwn ? '' : 'WordPress';
                qbankControls.forEach(id => {
                    const el = document.getElementById(id);
                    if (el) { el.disabled = isPwn || ((isSyllable || isWordSearch) && id === 'mmogame_specificfeedback'); if (el.closest('tr')) el.closest('tr').hidden = isPwn; }
                });
                if (note) note.hidden = !isHangman;
                if (anagramNote) anagramNote.hidden = !isAnagram;
                if (crosswordNote) crosswordNote.hidden = !isCrossword;
                if (raceSeats) raceSeats.hidden = mode.value !== 'splitrace';
                if (wordsearchNote) {
                    wordsearchNote.hidden = !isWordSearch;
                    wordsearchNote.querySelectorAll('select').forEach(el => { el.disabled = !isWordSearch; });
                    if (isWordSearch) {
                        const seats = document.getElementById('mmogame_wordsearch_seats');
                        const [min,max] = wordsearchModes[mode.value];
                        Array.from(seats.options).forEach(o => { o.disabled = Number(o.value)<min || Number(o.value)>max; });
                        if (Number(seats.value)<min || Number(seats.value)>max) seats.value = Math.max(min,Math.min(2,max));
                        const words = document.getElementById('mmogame_wordsearch_words');
                        const needed = ['cooperative','splitrelay'].includes(mode.value)?Number(seats.value):
                            mode.value==='splitteamrace'?Math.ceil(Number(seats.value)/2):1;
                        Array.from(words.options).forEach(o => { o.disabled = Number(o.value)<needed; });
                        if (Number(words.value)<needed) words.value=needed;
                    }
                }
                if (syllableNote) {
                    syllableNote.hidden = !isSyllable;
                    syllableNote.querySelectorAll('select').forEach(el => { el.disabled = !isSyllable; });
                    if (isSyllable) {
                        const seats = document.getElementById('mmogame_syllable_seats');
                        const [min,max] = syllableModes[mode.value];
                        Array.from(seats.options).forEach(o => { o.disabled = Number(o.value)<min || Number(o.value)>max; });
                        if (Number(seats.value)<min || Number(seats.value)>max) seats.value = Math.max(min,Math.min(2,max));
                        const words = document.getElementById('mmogame_syllable_words');
                        const needed = ['cooperative','splitrelay'].includes(mode.value)?Number(seats.value):
                            mode.value==='splitteamrace'?Math.ceil(Number(seats.value)/2):1;
                        Array.from(words.options).forEach(o => { o.disabled = Number(o.value)<needed; });
                        if (Number(words.value)<needed) words.value=needed;
                    }
                }
                if (snakesNote) {
                    snakesNote.hidden = !isSnakes;
                    snakesNote.querySelectorAll('input,select').forEach(el => { el.disabled = !isSnakes; });
                    if (isSnakes) {
                        const seats = document.getElementById('mmogame_snakes_seats');
                        const [min,max] = snakesModes[mode.value];
                        Array.from(seats.options).forEach(o => { o.disabled = Number(o.value)<min || Number(o.value)>max; });
                        if (Number(seats.value)<min || Number(seats.value)>max) seats.value = Math.max(min,Math.min(2,max));
                        const custom = document.getElementById('mmogame_snakes_board').value === '0';
                        snakesNote.querySelectorAll('[data-snakes-field]').forEach(el => {
                            el.hidden = ['cols','rows','links','insets','picture'].includes(el.dataset.snakesField) && !custom;
                        });
                    }
                }
                if (pwnNote) {
                    pwnNote.hidden = !isPwn;
                    pwnNote.querySelectorAll('select').forEach(el => { el.disabled = !isPwn; });
                    if (isPwn) {
                        const seats = document.getElementById('mmogame_pwn_seats');
                        const [min,max] = pwnModes[mode.value];
                        Array.from(seats.options).forEach(o => { o.disabled = Number(o.value)<min || Number(o.value)>max; });
                        if (Number(seats.value)<min || Number(seats.value)>max) seats.value = Math.max(min,Math.min(2,max));
                        const manual = ['step','puzzle','majority','unanimity'].includes(mode.value);
                        const target = ['cooperative','splitcoop','splitrelay','splitrace','splitteamrace','sprint'].includes(mode.value);
                        const visibility = {speed:!manual,goal:target,limit:!['puzzle','splitsurvival','marathon'].includes(mode.value),
                            dual:max>1,layout:['split','splitrace','cooperative','splitsurvival'].includes(mode.value),seats:max>1};
                        pwnNote.querySelectorAll('[data-pwn-field]').forEach(el => { el.hidden = visibility[el.dataset.pwnField] === false; });
                    }
                }
            };
			document.getElementById('mmogame_snakes_board')?.addEventListener('change',update);
            document.getElementById('mmogame_syllable_seats')?.addEventListener('change',update);
            document.getElementById('mmogame_wordsearch_seats')?.addEventListener('change',update);
            if (type) { type.addEventListener('change', update); if(mode) mode.addEventListener('change',update); update(); }
			document.querySelectorAll( '.mmogame-inline-delete-form[data-confirm]' ).forEach(
				function (form) {
					form.addEventListener(
						'submit',
						function (event) {
							if ( ! window.confirm( form.dataset.confirm ) ) {
								event.preventDefault();
							}
						}
					);
				}
			);

			document.querySelectorAll( '.mmogame-auto-submit-select' ).forEach(
				function (select) {
					select.addEventListener(
						'change',
						function () {
							if (select.form) {
								select.form.submit();
							}
						}
					);
				}
			);
		}
	);
}());