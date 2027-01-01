"""Generate Moodle's pure collaboration engine with explicit WordPress boundaries."""
import json,re
from .pwn_port import clean, replace, strings
from .anagram_shared_port import method

MODE='classes/local/mode/'
SELECT='classes/local/selection/'
PURE=['mmogame_collaborative_round','mmogame_collaborative_question','mmogame_arguegraph_matching',
      'mmogame_arguegraph_roster','mmogame_arguegraph_phase2','mmogame_arguegraph_practice','mmogame_arguegraph_scoring']
PROVIDER='type/quiz/classes/local/provider.php'
STORE=MODE+'mmogame_collaborative_store.php'
LANG={l:f'lang/{l}/mmogame.php' for l in ('en','el')}
SELECTION=['mmogame_selection','mmogame_selection_heuristic','mmogame_selection_irt']
SOURCES={*(MODE+x+'.php' for x in PURE),*(SELECT+x+'.php' for x in SELECTION),PROVIDER,STORE,MODE+'mmogame_collaborative_bank.php',*LANG.values()}
DEST='type/quiz/classes/collaboration/'
def transplant(read,name):
    text=replace(clean(read(MODE+name+'.php')),r'namespace mod_mmogame\local\mode;',
                 "namespace OLG\\Collaboration;\ndefined('ABSPATH') || exit;")
    if name=='mmogame_arguegraph_practice':
        text=replace(text,"mt_rand(0, PHP_INT_MAX)",r"\wp_rand(0, PHP_INT_MAX)")
        for cls in SELECTION:
            text=replace(text,f'use mod_mmogame\\local\\selection\\{cls};','')
    # Feedback is frozen with the bank snapshot rather than re-reading mutable bank records.
    old=r"\mod_mmogame\local\qbank\specific_feedback::for_answer($q['questionid'], $id)"
    if name in ('mmogame_collaborative_question','mmogame_arguegraph_phase2','mmogame_arguegraph_scoring'):
        count=text.count(old)
        if count!=(2 if name=='mmogame_arguegraph_scoring' else 1):
            raise ValueError(f'Unrecognized feedback boundary in {name}')
        text=text.replace(old,"mmogame_collaborative_question::feedback($q, $id)")
    if name=='mmogame_collaborative_question':
        text=replace(text,"strip_tags($text)",r"\wp_strip_all_tags($text)")
        text=replace(text,"    private static function plain(string $text): string {","    public static function plain(string $text): string {")
        text=replace(text,"if ($text === '' || strlen($text) > 16000)","if ($text === '' || strlen($text) > 16000 || preg_match('//u', $text) !== 1)")
        text=text.rstrip().removesuffix('}')+'''    /** WordPress snapshots also retain optional plain-text feedback. */
    public static function feedback(array $question, int $answer): string {
        return $question['feedback'][$answer] ?? '';
    }
}
'''
    return text.encode()
def generate(read):
    provider=clean(read(PROVIDER))
    for anchor in ["foreach (['majority', 'unanimity', 'arguegraph'] as $name)", "singlechoiceonly: true","alwaysincludedescendants: true"]:
        if anchor not in provider: raise ValueError('Quiz production registry changed')
    if 'MMOGAME_COLLABORATION_' + 'DEV' in provider or re.search(r'defined\s*\(.*?COLLABORATION',provider):
        raise ValueError('Quiz production registry cannot depend on a development switch')
    store=clean(read(STORE))
    for anchor in ["$state['initial'][$actor][$entryid] = $answerid;", "mmogame_arguegraph_roster::match(", "$state['phase'] = 'matched';"]:
        if anchor not in store: raise ValueError('Quiz phase-one storage contract changed')
    out={DEST+x+'.php':transplant(read,x) for x in PURE}
    for cls in SELECTION:
        src=read(SELECT+cls+'.php')
        names=['rank_rows'] if cls==SELECTION[0] else ['repeat_delay'] if cls==SELECTION[1] else ['rasch_probability','rasch_step','repeat_delay']
        cont=''
        if cls!=SELECTION[0]:
            rank=re.search(r'(?ms)^    public const RANK_ORDER = \[.*?\];',clean(src))
            if not rank: raise ValueError('Selection ranking changed')
            cont=rank[0]+'\n'
        out[DEST+cls+'.php']=("<?php\n/** Extracted from Moodle mmoGame, GPL v3 or later (Vasilis Daloukas). */\nnamespace OLG\\Collaboration;\ndefined('ABSPATH') || exit;\nfinal class "+cls+" {\n"+cont+'\n'.join(method(src,n) for n in names)+"\n}\n").encode()
    vocabulary={lang:{k:v for k,v in strings(read(rel)).items() if k.startswith(('collaboration','arguegraph'))} for lang,rel in LANG.items()}
    out['type/quiz/js/mmogame-quiz-collaboration-language.js']=('window.MMOGAME = window.MMOGAME || {};\nwindow.MMOGAME.quizCollaborationLanguage = '+json.dumps(vocabulary,ensure_ascii=False,sort_keys=True)+';\n').encode()
    return out
