"""Generate the portable Anagram rules and UI vocabulary from reviewed Moodle source."""
import json
import re
from .pwn_port import clean, replace, strings

TYPE = 'type/anagram/'
LOCAL = TYPE+'classes/local/'
PUZZLE = LOCAL+'puzzle.php'
DEALT = LOCAL+'dealt_word.php'
VOTING = LOCAL+'voting_word.php'
PROVIDER = LOCAL+'provider.php'
SHARED = LOCAL+'shared_word.php'
COOP = LOCAL+'mmogametype_anagram_splitcoop.php'
RELAY = LOCAL+'mmogametype_anagram_splitrelay.php'
RACE = LOCAL+'mmogametype_anagram_splitrace.php'
TEAMRACE = LOCAL+'mmogametype_anagram_splitteamrace.php'
MAJORITY = LOCAL+'mmogametype_anagram_majority.php'
UNANIMITY = LOCAL+'mmogametype_anagram_unanimity.php'
LANG = {lang:TYPE+f'lang/{lang}/mmogametype_anagram.php' for lang in ('el','en')}
SOURCES = {PUZZLE,DEALT,VOTING,PROVIDER,SHARED,COOP,RELAY,RACE,TEAMRACE,MAJORITY,UNANIMITY,*LANG.values()}

def method(data,name):
    text=clean(data)
    # The reviewed methods are indented four spaces; nested braces remain intact.
    matches=re.findall(r'(?ms)^    (?:private|protected|public) (?:static )?function '+name+r'\(.*?^    }',text)
    if len(matches)!=1:
        raise ValueError(f'Unrecognized Anagram method: {name}')
    return matches[0]

def puzzle(data):
    text=replace(clean(data),r'namespace mmogametype_anagram\local;', "defined( 'ABSPATH' ) || exit;")
    text=replace(text,'final class puzzle {','final class MmoGame_Anagram_Shared_Puzzle {')
    text=replace(text,r'\Normalizer::normalize($answer, \Normalizer::FORM_C)','MmoGame_Anagram_Rules::normalize($answer)')
    text=replace(text,'mb_strlen($word)','MmoGame_Syllable_Unicode::length($word)')
    text=replace(text,"mb_convert_case($word, MB_CASE_FOLD, 'UTF-8')","MmoGame_Anagram_Rules::fold($word)")
    text=replace(text,r'\invalid_parameter_exception',r'\InvalidArgumentException')
    return text.encode()

def modes(read):
    provider=clean(read(PROVIDER))
    parsed=re.search(r"private const TEAM_MODES = \[([^\]]+)\];",provider)
    if not parsed:
        raise ValueError('Anagram mode registry changed')
    names=['splitrace',*re.findall(r"'([a-z]+)'",parsed[1])]
    if set(names)!={'splitrace','splitcoop','splitrelay','unanimity','majority','splitteamrace'}:
        raise ValueError('Anagram shared modes changed')
    if 'array_fill_keys(self::SHARED_MODES, 8)' not in provider:
        raise ValueError('Anagram seat limits changed')
    bounds=[]
    for name in names:
        minimum=4 if name=='splitteamrace' else 2
        if name=='splitteamrace' and 'protected const MIN_PLAYERS = 4;' not in clean(read(TEAMRACE)):
            raise ValueError('Anagram team-race minimum changed')
        if 'protected const MIN_PLAYERS = 2;' not in clean(read(SHARED)):
            raise ValueError('Anagram station minimum changed')
        bounds.append(f"'{name}'=>[{minimum},8]")
    return ','.join(bounds)

def rules(read):
    members=method(read(DEALT),'members')
    members=replace(members,'protected function members(int $size, int $side)','public static function members(int $size, int $side, int $sides)')
    members=replace(members,'static::SIDES','$sides')
    owners=method(read(DEALT),'owners')
    owners=replace(owners,'protected function owners(stdClass $board, int $side = 0)','public static function owners(stdClass $board, int $side, int $sides)')
    owners=replace(owners,'$this->members($board->size, $side)','self::members($board->size, $side, $sides)')
    action=method(read(DEALT),'apply_action').replace('protected function','public static function').replace(r'\invalid_parameter_exception',r'\InvalidArgumentException')
    voting=method(read(VOTING),'resolve_votes')
    voting=replace(voting,'private function resolve_votes(array $rows): void {\n        $board = $rows[0]->board;\n        $word = $this->words[$rows[0]->queryid];',
        'public static function resolve_votes(stdClass $board, array $answers, string $mode): void {')
    voting=replace(voting,'$word->usecase ? $answer : puzzle::fold($answer)','MmoGame_Anagram_Shared_Puzzle::fold($answer)')
    voting=replace(voting,'$this->threshold()','self::threshold($mode,$board->size)')
    voting=replace(voting,'$this->size','$board->size')
    voting=replace(voting,"            foreach ($rows as $row) {\n                $row->attemptkey = self::createkey();\n                $this->db->update_record(self::get_table_attempts(), ['id' => $row->id, 'attemptkey' => $row->attemptkey]);\n            }\n",'')
    voting=replace(voting,'$this->matches($word, $board->answer)','MmoGame_Anagram_Shared_Puzzle::matches($answers,false,$board->answer)')
    voting=voting.replace('puzzle::assemble','MmoGame_Anagram_Shared_Puzzle::assemble')
    # PHP array_count_values converts digit-only string keys into integers. A puzzle
    # requires a letter, but use an explicit string cast for strict lookup anyway.
    voting=replace(voting,'array_search($winner, $choices, true)','array_search((string)$winner, $choices, true)')
    score=method(read(TEAMRACE),'score_word')
    score=replace(score,'private function score_word(stdClass $first): bool {\n        $board = $first->board;','public static function score_word(stdClass $board, array $answers): bool {')
    score=replace(score,'$this->matches($this->words[$first->queryid], $team->answer)','MmoGame_Anagram_Shared_Puzzle::matches($answers,false,$team->answer)')
    score=score.replace('puzzle::assemble','MmoGame_Anagram_Shared_Puzzle::assemble')
    thresholds=[]
    for name,rel in [('majority',MAJORITY),('unanimity',UNANIMITY)]:
        expression=re.search(r'return ([^;]+);',method(read(rel),'threshold'))[1].replace('$this->size','$size')
        if expression not in ('intdiv($size, 2) + 1','$size'):
            raise ValueError('Anagram voting threshold changed')
        thresholds.append(f"'{name}' => {expression}")
    # Anchor the adapter's batch ordering and relay wrap to the live source,
    # including the essential coop retry/consensus rules.
    for rel,anchor in [(RACE,'$row->grade = $row->iscorrect ? ($row->board->batch === $earliest ? 2 : 1) : 0;'),
            (RELAY,'$board->seat = ($seat + 1) % $this->size;'),
            (RELAY,'$closed = $correct || $board->done === $this->size;'),
            (COOP,'$closed = count($board->votes) === $this->size || count($board->order) === count($owners);'),
            (COOP,'$board->mistakes++;'),
            (TEAMRACE,'$batch = $board->revision + 1;')]:
        if anchor not in clean(read(rel)):
            raise ValueError('Anagram round invariant changed: '+rel)
    return ("""<?php
/** Portable rules extracted from the reviewed live Moodle Anagram source.
 * WordPress owns storage, identities, request validation and case policy.
 */
defined( 'ABSPATH' ) || exit;
final class MmoGame_Anagram_Shared_Rules {
    public const MODES = ["""+modes(read)+"""];
    public static function threshold(string $mode,int $size): int {
        return match ($mode) { """+', '.join(thresholds)+""", default => throw new InvalidArgumentException('Unknown vote mode') };
    }
"""+'\n\n'.join([members,owners,action,voting,score])+"""
}
""").encode()

def generate(read):
    vocabulary={lang:strings(read(path)) for lang,path in LANG.items()}
    return {
        TYPE+'classes/class-mmogame-anagram-shared-puzzle.php':puzzle(read(PUZZLE)),
        TYPE+'classes/class-mmogame-anagram-shared-rules.php':rules(read),
        TYPE+'js/mmogame-anagram-shared-language.js':('window.MMOGAME = window.MMOGAME || {};\nwindow.MMOGAME.anagramSharedLanguage = '+json.dumps(vocabulary,ensure_ascii=False,sort_keys=True)+';\n').encode()
    }
