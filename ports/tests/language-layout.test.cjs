'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(process.argv[2]);
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const exists = file => fs.existsSync(path.join(root,file));
const prefix = 'octopus-learning-games';
assert.deepEqual(JSON.parse(read('generated/layout.json')), {schema:4});
assert.ok(!exists('generated-files.json'));
const php = read('octopus-learning-games.php');
assert.ok(php.includes('Domain Path: /generated/languages'));
assert.ok(php.includes("dirname( plugin_basename( __FILE__ ) ) . '/generated/languages'"));
assert.ok(php.includes("MMOGAME_DIR . 'generated/languages/octopus-learning-games-en_US-'"));
assert.ok(php.includes("plugin_dir_path( __FILE__ ) . 'generated/languages'"));
function mo(file) {
    const data=fs.readFileSync(path.join(root,file));
    assert.equal(data.readUInt32LE(0),0x950412de);
    const count=data.readUInt32LE(8), ids=data.readUInt32LE(12), values=data.readUInt32LE(16);
    const result=new Map();
    const string=(table,i)=>{
        const len=data.readUInt32LE(table+8*i), offset=data.readUInt32LE(table+8*i+4);
        return data.toString('utf8',offset,offset+len);
    };
    for(let i=0;i<count;i++) result.set(string(ids,i),string(values,i));
    return result;
}
for(const locale of ['el','en_US']){
    const base=prefix+'-'+locale;
    const native=read('languages/'+base+'.po');
    const complete=read('generated/languages/'+base+'.po');
    assert.ok(!native.includes('msgid "js_code"'));
    assert.ok(complete.includes('msgid "js_code"'));
    const messages=mo('generated/languages/'+base+'.mo');
    assert.ok(messages.get('js_code'));
    assert.ok(!exists('languages/'+base+'.mo'));
    for(const f of fs.readdirSync(path.join(root,'generated/languages'))){
        if(!f.startsWith(base+'-')||!f.endsWith('.json'))continue;
        assert.ok(!exists('languages/'+f));
        const jed=JSON.parse(read('generated/languages/'+f));
        for(const catalog of Object.values(jed.locale_data)){
            for(const [key,value] of Object.entries(catalog)){
                if(key)assert.deepEqual(value,[messages.get(key)||key]);
            }
        }
    }
}
assert.ok(!read('languages/'+prefix+'.pot').includes('msgid "js_code"'));
assert.ok(read('generated/languages/'+prefix+'.pot').includes('msgid "js_feedback_unavailable"'));
console.log('PASS: native PO ownership, generated MO/Jed agreement, translation paths and registry retirement');
