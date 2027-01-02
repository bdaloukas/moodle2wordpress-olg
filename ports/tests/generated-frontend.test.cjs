'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(process.argv[2]);
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const exists = file => assert.ok(fs.statSync(path.join(root, file)).isFile(), file);
assert.ok(!fs.existsSync(path.join(root, 'generated-files.json')));
assert.deepEqual(JSON.parse(read('generated/layout.json')), {schema: 4});
const php = read('octopus-learning-games.php');
const enqueue = php.slice(php.indexOf('function mmogame_enqueue_assets()'), php.indexOf('function mmogame_enqueue_assets_if_needed()'));
const scripts = new Map(Array.from(enqueue.matchAll(/mmogame_enqueue_script_if_exists\(\s*'([^']+)'\s*,\s*'([^']+\.js)'/g), m => [m[1], m[2]]));
assert.equal([...scripts].filter(([,p])=>p.startsWith('generated/')).length,15);
for (const [,file] of scripts) exists(file);
assert.equal(scripts.get('mmogame-bootstrap'),'js/mmogame-bootstrap.js');
assert.equal(scripts.get('mmogame-hangman'),'type/hangman/js/mmogame-hangman.js');
assert.equal(scripts.get('mmogame-quiz-collaboration'),'type/quiz/js/mmogame-quiz-collaboration.js');
const styles = [...new Set([...enqueue.matchAll(/MMOGAME_URL\s*\.\s*'(generated\/[^']+\.css)'/g)].map(m=>m[1]))];
assert.equal(styles.length,5);
for (const file of styles) { exists(file); assert.ok(enqueue.includes(`MMOGAME_DIR . '${file}'`)); }
for (const locale of ['el','en_US']) {
    const base = `generated/languages/octopus-learning-games-${locale}-`;
    for (const handle of ['mmogame-base','mmogame-ui','mmogame-split','mmogame-quiz','mmogame-quiz-alone','mmogame-quiz-aduel','mmogame-quiz-split']) {
        assert.ok(Object.keys(JSON.parse(read(base+handle+'.json')).locale_data).length>0);
        assert.ok(scripts.get(handle).startsWith('generated/'));
        if (handle==='mmogame-base') continue;
        const source = scripts.get(handle);
        const hash = crypto.createHash('md5').update(source).digest('hex');
        const value = JSON.parse(read(base+hash+'.json'));
        assert.equal(value.source,source);
        assert.ok(Object.keys(value.locale_data).length>0);
    }
}
assert.ok(php.includes("plugin_dir_path( __FILE__ ) . 'generated/languages'"));
console.log('PASS: generated frontend enqueue, native scripts, CSS URLs and both locale catalog naming schemes');
