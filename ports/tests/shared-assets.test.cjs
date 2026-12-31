'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(process.argv[2]);
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const exists = file => assert.ok(fs.statSync(path.join(root, file)).isFile(), file);
assert.ok(!fs.existsSync(path.join(root, 'generated-files.json')));
assert.deepEqual(JSON.parse(read('generated/layout.json')), {schema: 4});
const avatarConsumers = [
    'db/install-seed.php', 'admin/mmogame-admin-grades.php', 'generated/js/mmogameui.js',
    'generated/js/mmogamesplit.js', 'generated/type/quiz/js/mmogametypequiz.js',
    'generated/type/quiz/js/mmogametypequizaduel.js', 'generated/type/quiz/js/mmogametypequizsplit.js',
    'type/anagram/js/mmogame-anagram-shared.js', 'generated/type/pwn/js/mmogame-pwn.js',
    'generated/type/snakes/js/mmogame-snakes.js', 'generated/type/syllable/js/mmogame-syllable.js',
    'generated/type/wordsearch/js/mmogame-wordsearch.js'
];
for (const file of avatarConsumers) {
    assert.ok(read(file).includes('shared/assets/avatars'), `Missing shared avatar URL: ${file}`);
}
let total = 0;
for (const dir of ['animals', 'cartoon', 'people']) {
    const folder = path.join(root, 'shared/assets/avatars', dir);
    const avatars = fs.readdirSync(folder).filter(n => n.endsWith('.svg'));
    assert.ok(avatars.length > 0);
    total += avatars.length;
}
assert.ok(total >= 67);
for (const name of ['home','save','help','highscore','start','refresh','sound-on','next','sound-off','submit']) {
    exists(`shared/assets/${name}.svg`);
}
const quiz = read('generated/type/quiz/js/mmogametypequiz.js');
for (const name of ['yes1','no1']) {
    exists(`shared/assets/${name}.mp3`);
    assert.ok(quiz.includes(`new Audio( window.MMOGAME.pluginUrl + 'shared/assets/${name}.mp3' )`));
}
const aduel = read('generated/type/quiz/js/mmogametypequizaduel.js');
const split = read('generated/type/quiz/js/mmogametypequizsplit.js');
for (const name of ['cutred','skip','wizard','idea']) {
    exists(`shared/type/quiz/assets/${name}.svg`);
    assert.ok((aduel+split).includes(`shared/type/quiz/assets/${name}.svg`));
}
for (const n of [1,2]) {
    exists(`shared/type/quiz/assets/aduel/example${n}.png`);
    assert.ok(aduel.includes(`shared/type/quiz/assets/aduel/example${n}.png`));
}
const licenses = read('licenses/assets.txt');
assert.ok(licenses.includes('shared/assets/avatars/animals/octopus.svg'));
assert.ok(licenses.includes('shared/type/quiz/assets/cutred.svg'));
console.log('PASS: shared asset ownership, avatar consumers, Quiz help/sounds and attribution paths');
