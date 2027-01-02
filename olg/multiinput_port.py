"""Reviewed WordPress adapter of Moodle's independent-device controller.

Generated from the authored Moodle implementation. The browser bridge is
optional; no device data is collected by WordPress or its REST endpoints.
"""
import json
import re

CLIENT = "amd/src/multiinput.js"
STYLE = "styles.css"
LANGS = {lang: f"lang/{lang}/mmogame.php" for lang in ("en", "el")}
SOURCES = {CLIENT, STYLE, *LANGS.values()}
VERSION = "1.5.0"
DOWNLOAD = ("https://github.com/bdaloukas/moodle2wordpress-olg/releases/download/"
            "multiinput-" + VERSION + "/mmoGame_MultiInput_Windows_" + VERSION + ".zip")

# Only modes whose native WordPress layout has distinct, fully owned panels.
MODES = {
    "quiz": ["split", "majority", "unanimity", "arguegraph"],
    "anagram": ["split"], "crossword": ["split", "splitrace"],
    "pwn": ["split"], "snakes": ["split"],
    "syllable": ["split"], "wordsearch": ["split"],
}

def replace(s, old, new):
    if s.count(old) != 1:
        raise ValueError(f"MultiInput adapter anchor changed: {old[:120]}")
    return s.replace(old, new, 1)

def convert_client(data, labels):
    s = data.decode("utf-8-sig")
    s = replace(s, "define([], function() {", "(() => {")
    s = replace(s, "    const seatSelector", """    const modes = """ + json.dumps(MODES) + """;
    function activeWrapper(doc) {
        const open = Array.from(doc.querySelectorAll('.mmogame-overlay.is-open'));
        if (open.length !== 1) return null;
        const w = open[0].closest('.mmogame-wrapper');
        return w && modes[w.dataset.type]?.includes(w.dataset.mode) &&
            open[0].querySelector('.mmogame-root') ? w : null;
    }
    function activeRoot(doc) {
        return activeWrapper(doc)?.querySelector('.mmogame-overlay.is-open .mmogame-root') || null;
    }
    function stationPath(doc) {
        try {
            const url = new URL(activeWrapper(doc)?.dataset.pluginUrl, location.href);
            return url.origin === location.origin && /\\/octopus-learning-games\\/$/.test(url.pathname)
                ? url.pathname : '';
        } catch (_) { return ''; }
    }
    const seatSelector""")
    s = replace(s, "Array.from(doc.querySelectorAll(seatSelector))",
                "Array.from(activeRoot(doc)?.querySelectorAll(seatSelector) || [])")
    s = replace(s, "        if (Array.isArray(labels)) {\n            labels = Object.fromEntries(labels.map(label => [label, M.util.get_string('multiinput_' + label, 'mod_mmogame')]));\n        }\n", "")
    s = replace(s, "doc.documentElement.dataset.mmogameMultiInput = '1';",
                "doc.documentElement.dataset.mmogameMultiInputPlatform = 'wordpress';")
    # Use a closure-local guard; the activation marker itself is removed on close.
    s = replace(s, "if (doc.documentElement.dataset.mmogameMultiInput) {", "if (doc.documentElement.dataset.olgMultiInputInitialized) {")
    s = replace(s, "doc.documentElement.dataset.mmogameMultiInputPlatform = 'wordpress';",
                "doc.documentElement.dataset.olgMultiInputInitialized = '1';\n        doc.documentElement.dataset.mmogameMultiInputPlatform = 'wordpress';")
    start=s.index("        let download;"); end=s.index("        const validVersion", start)
    s=s[:start]+"        const download = "+json.dumps(DOWNLOAD)+";\n"+s[end:]
    start=s.index("        const basePath ="); end=s.index("        const text =",start)
    s=s[:start]+"""        const assignmentKey = seats => 'olg.multiinput.assignment.v1:' + stationPath(doc) + ':' + seats;
"""+s[end:]
    s=replace(s,"if (enabled() || !bridge) {","if (enabled() || !bridge || !activeRoot(doc) || !stationPath(doc)) {")
    s=replace(s,"        function receive(event) {","        function receive(event) {\n            if (!activeRoot(doc)) return;")
    # Some browsers release pointer lock before delivering Escape to the
    # shortcode's close handler. Keep this brief release gesture local.
    s=replace(s,"        let phase = 'idle';","        let phase = 'idle';\n        let releasedAt = -Infinity;")
    s=replace(s,"            phase = 'idle';\n            nativeReady = false;", "            phase = 'idle';\n            releasedAt = performance.now();\n            nativeReady = false;")
    s=replace(s,"if (enabled() && event.isTrusted && event.key === 'Escape') {",
                "if (event.isTrusted && event.key === 'Escape' && (enabled() || performance.now() - releasedAt < 500)) {")
    s=replace(s,"        doc.addEventListener('mmogame-multi-event', receive);","""        let previousRoot = null;
        function syncOverlay() {
            const root = activeRoot(doc);
            if (root !== previousRoot) {
                stop();
                if (ui) ui.open = false;
                previousRoot = root;
            }
            if (root && stationPath(doc)) {
                doc.documentElement.dataset.mmogameMultiInput = '1';
                if (ui && ui.hidden) ui.hidden = false;
            } else {
                delete doc.documentElement.dataset.mmogameMultiInput;
                if (ui && !ui.hidden) ui.hidden = true;
            }
        }
        doc.addEventListener('mmogame-multi-event', receive);""")
    s=replace(s,"        // Some legacy players rebuild", "        syncOverlay();\n        // Some legacy players rebuild")
    s=replace(s,"new MutationObserver(() => {\n            if ((bridge || download)", """new MutationObserver(() => {
            if ((bridge || download)""")
    s=replace(s,"        }).observe(doc.body, {childList: true, subtree: true});",
              """            syncOverlay();
        }).observe(doc.body, {childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'aria-hidden']});""")
    # Marking datasets is not observed. Avoid browser download attr on a cross-origin release URL.
    s=replace(s,"                link.download = '';", "                link.target = '_blank';\n                link.rel = 'noopener noreferrer';")
    s=replace(s,"    return {init, panels};\n});",
              """    const labels = """+json.dumps(labels,ensure_ascii=False)+""";
    function boot() {
        if (!document.body || !document.querySelector('.mmogame-wrapper')) return;
        init(labels[document.documentElement.lang.toLowerCase().startsWith('el') ? 'el' : 'en'],
            {version: """+json.dumps(VERSION)+"""} );
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot, {once:true});
    else boot();
})();""")
    return s.encode()

def generate(read_source):
    labels={}
    for lang,path in LANGS.items():
        src=read_source(path).decode('utf-8-sig')
        labels[lang]={k:v.replace("\\'", "'") for k,v in re.findall(
            r"\$string\['multiinput_([^']+)'\] = '((?:\\.|[^'\\])*)';",src)}
        if not {"title","restore","start","notactivated","mouseinfo"} <= labels[lang].keys():
            raise ValueError("Incomplete MultiInput language")
        # No installer embedded in the WordPress package.
        for key in ("unknown","updateavailable"):
            labels[lang][key]=labels[lang][key].replace("bundled version","available version")
    css=read_source(STYLE).decode('utf-8-sig').split("/* Optional local multi-input download and capture controls. */")
    if len(css)!=2:
        raise ValueError("MultiInput CSS anchor changed")
    style="/* Derived from Moodle MultiInput, GPL v3 or later. */\n"+css[1]
    style+="\n.mmogame-multi-toolbar[hidden] { display: none !important; }\n"
    return {"js/mmogame-multiinput.js":convert_client(read_source(CLIENT),labels),
            "css/mmogame-multiinput.css":style.encode()}

def mark_seats(result):
    """Add explicit seat ownership and native per-seat key routing.
    No marker is added to a shared team board. Anchors must be reviewed.
    """
    def patch(rel, pairs):
        s=result[rel].decode("utf-8-sig")
        for old,new in pairs:
            s=replace(s,old,new)
        result[rel]=s.encode()
    # Moodle operates on the whole document, whereas WordPress embeds the game
    # inside a fixed overlay. Preserve the WordPress page and control toolbar.
    for rel, expected in (("js/mmogameui.js",1),("js/mmogamesplit.js",2)):
        data=result[rel].decode("utf-8-sig")
        data,n=re.subn(r"document\.body\.textContent = '';\n\s*this\.body\s*= document\.getElementsByTagName\( \"body\" \)\[0\];",
                     "this.body.textContent = '';",data)
        if n!=expected: raise ValueError(f"Unexpected legacy overlay reset: {rel}")
        result[rel]=data.encode()
    result["js/mmogamesplit.js"]=replace(result["js/mmogamesplit.js"].decode(),"i <= 8; i++","i <= 9; i++").encode()
    patch("type/quiz/js/mmogametypequizsplit.js",[
        ("const ishorizontal = this.split.width >= this.split.height;\n\t\t\t\tsp.player",
         "sp.parent.dataset.mmogameMultiSeat = String(split);\n                const ishorizontal = this.split.width >= this.split.height;\n\t\t\t\tsp.player"),
        ("sp.aItemRadio[i] = item;", "item.dataset.mmogameMultiOption = String(i + 1);\n                sp.aItemRadio[i] = item;"),
        ("sp.definition.setAttribute( 'role', 'status' );", "sp.definition.setAttribute( 'data-olg-specificfeedback', '1' );\n                sp.definition.setAttribute( 'role', 'status' );"),
        ("sp.buttonNext.title = wp.i18n.", "sp.buttonNext.dataset.mmogameMultiEnter = '1';\n                        sp.buttonNext.title = wp.i18n.")])
    patch("type/quiz/js/mmogame-quiz-collaboration.js",[
        ("add(parent,'section','olg-qc-panel seat-'+i);", "add(parent,'section','olg-qc-panel seat-'+i);panel.dataset.mmogameMultiSeat=String(i);"),
        ("'olg-qc-choice');", "'olg-qc-choice');b.dataset.mmogameMultiOption=String(i+1);")])
    patch("type/anagram/js/mmogame-anagram.js",[
        ("const s=this.state,panel=this.panel(),bar=el('div','olg-anagram-bar');",
         """const s=this.state,panel=this.panel(),bar=el('div','olg-anagram-bar');
            if(this.mode==='split'){panel.dataset.mmogameMultiSeat=String(this.index);
                panel.addEventListener('mmogame-multi-key',e=>{
                    if(e.key==='Backspace'){this.undo();e.preventDefault();}
                    else if(/^[\\p{L}]$/u.test(e.key)){const i=this.ids.find(i=>!this.selection.includes(i)&&glyph(s.letters[i]).toUpperCase()===e.key.toUpperCase());if(i!==undefined){this.choose(i);e.preventDefault();}}
                });
            }"""),
        ("b.disabled=this.selection.includes(i);","b.disabled=this.selection.includes(i);if(j<9)b.dataset.mmogameMultiOption=String(j+1);")])
    patch("type/crossword/js/mmogame-crossword.js",[
        ("const panel=node('section','olg-cw-panel');panel.tabIndex=0;",
         """const panel=node('section','olg-cw-panel');panel.tabIndex=0;
            if(['split','splitrace'].includes(this.mode)){
                panel.dataset.mmogameMultiSeat=String(this.index);
                panel.addEventListener('mmogame-multi-key',e=>{
                    if(this.busy||!this.state)return;
                    if(/^\\p{L}$/u.test(e.key))this.type(e.key.toUpperCase());
                    else if(e.key==='Backspace')this.back();
                    else if(e.key==='Enter')this.submit();
                    else if(['ArrowLeft','ArrowRight'].includes(e.key))this.move(e.key==='ArrowLeft'?-1:1);
                    else if(['ArrowUp','ArrowDown'].includes(e.key))this.cycle(e.key==='ArrowUp'?-1:1);
                    else return;
                    e.preventDefault();
                });
            }""")])
