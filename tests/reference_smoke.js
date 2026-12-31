// Test ONLY trusted, generated JavaScript. No browser DOM or gameplay testing.
// Usage: node tests/reference_smoke.js <review-folder>/files
const fs = require('fs');
const vm = require('vm');
const path = require('path');
const assert = require('assert');
const root = process.argv[2];
if (!root) throw new Error('Review files directory required');
const window = { wp: { i18n: { __: s => s } } };
const context = vm.createContext({
    window, document: {}, console,
    fetch: () => { throw new Error('Unexpected request during module load'); },
});
for (const rel of [
    'js/mmogame.js', 'js/mmogameui.js', 'js/mmogamesplit.js',
    'type/quiz/js/mmogametypequiz.js', 'type/quiz/js/mmogametypequizalone.js',
    'type/quiz/js/mmogametypequizaduel.js', 'type/quiz/js/mmogametypequizsplit.js',
]) {
    vm.runInContext(fs.readFileSync(path.join(root, rel), 'utf8'), context, { filename: rel });
    console.log('PASS', rel);
}
const m = window.MMOGAME, q = m.quiz;
assert.strictEqual(Object.getPrototypeOf(q.MmoGame_Quiz_Alone.prototype), q.MmoGame_Quiz.prototype);
assert.strictEqual(Object.getPrototypeOf(q.MmoGame_Quiz_Aduel.prototype), q.MmoGame_Quiz.prototype);
assert.strictEqual(Object.getPrototypeOf(q.MmoGame_Quiz_Split.prototype), m.MmoGameSplit.prototype);
console.log('PASS inheritance and exports');
(async () => {
    const game = Object.create(q.MmoGame_Quiz_Split.prototype);
    game.sessionkeys = ['session-key'];
    game.createSpecificFeedbackPanel = (_, message) => ({ message });
    const row = { attemptkey: 'a1', answer: 42, timestart: 1, timeanswer: 2, tools: 0 };
    const seat = () => ({ server: [row], attempts: [{attemptkey:'a1'}], position: 0, isWaitingContinue: true });
    let sp = seat();
    game.callExternal = async (method, args) => {
        assert.strictEqual(method, 'mmogame_quiz_send_answers_split');
        assert.strictEqual(args.feedbackonly, true);
        assert.strictEqual(args.attemptkeys, 'a1');
        sp.server.push({attemptkey:'a2'}); // Record queued while REST is pending.
        return {feedbacksaved:true, specificfeedback:'Explanation'};
    };
    await game.requestSpecificFeedback(sp);
    assert.deepStrictEqual(sp.server.map(r=>r.attemptkey), ['a2']);
    assert.strictEqual(sp.specificFeedbackPanel.message, 'Explanation');
    assert.strictEqual(sp.feedbackPending, false);
    sp = seat();
    game.callExternal = async () => { throw new Error('test network error'); };
    await game.requestSpecificFeedback(sp);
    assert.strictEqual(sp.server.length, 1);
    assert.strictEqual(sp.feedbackPending, false);
    assert.strictEqual(sp.specificFeedbackPanel.message, 'js_feedback_unavailable');
    sp = seat();
    game.callExternal = async () => {
        sp.attempts[0].attemptkey = 'a2'; // Seat advanced before response.
        return { feedbacksaved:true, specificfeedback:'Late response' };
    };
    await game.requestSpecificFeedback(sp);
    assert.strictEqual(sp.feedbackPending, false);
    assert.strictEqual(sp.specificFeedbackPanel, undefined);
    console.log('PASS mocked QuizSplit feedback: success, retry, and stale seat');
})().catch(err => { console.error(err); process.exitCode = 1; });
