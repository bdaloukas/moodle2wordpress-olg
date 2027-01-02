"""Author-approved WordPress-only publication adaptations.

The Moodle source, original source snapshots and raw image bytes stay unchanged.
Only the reviewed, author-attributed code below is relicensed. New files or
different copyright notices require explicit review rather than blanket edits.
"""
import re

from .list_compat import apply_generated

ARTWORK_RENAMES = {
    f"shared/type/snakes/pix/fidaki{suffix}.jpg": f"shared/type/snakes/pix/snakes{suffix}.jpg"
    for suffix in ("", "2", "3", "4")
}
SNAKES_CLIENT = "generated/type/snakes/js/mmogame-snakes.js"
OLD_URL = b"'shared/type/snakes/pix/fidaki'"
NEW_URL = b"'shared/type/snakes/pix/snakes'"

# Exact canonical fingerprint of the reviewed pre-3.41.0 generated PWN adapter.
# Enables the security-only transition from a clean 1.10.5 release ZIP even
# when the previous external synchronization state is missing.
REVIEWED_PREVIOUS_GENERATED = {
    # Exact Quiz Split files from WordPress 1.12.0.
    "generated/type/quiz/js/mmogametypequizsplit.js": "77911c49b47dc6e5e3b5c634110cedc7ab7cf915962beb021c637ef00d443849",
    "generated/js/mmogamesplit.js": "2d74abcd4edebf60a224250d631c09aa3f17488e5614e2e6aa810e6c07713a71",
    'generated/type/quiz/js/mmogame-quiz-collaboration-language.js': 'f33714fa78031f7a4dce2b8d01bd802955184b3d7868a52acb431eb9947b4c4f',

    "generated/type/quiz/classes/collaboration/mmogame_arguegraph_practice.php": "db7dabd5418d68e36271fcd1ec70dae299d127e8929e9d1e374ca2bd082cec44",
    "generated/type/quiz/classes/collaboration/mmogame_collaborative_question.php": "67f69410d9349d3842993386f973e4ef03d6b52bb236419d2a3fe68f29698889",
    "generated/type/wordsearch/classes/class-mmogame-wordsearch-word-bank.php": "5e90f429d9fc3cb807b12980ec8c2630a11bfaae808435ed5291e0563f18633f",
    "generated/type/pwn/classes/class-mmogame-pwn-options.php": "25e438880b492804874f949eadbb076c3cdc4b1583d177e2ffcf201480e2eb36",
}

# Exact final generated files from converter 3.43.0.
REVIEWED_LIST_COMPAT_GENERATED = {'generated/type/quiz/classes/collaboration/mmogame_arguegraph_matching.php': 'a4e8d00bcfddab08b88e26e19573cfcf95d9e93d77335fc414121986f23578c1',
 'generated/type/quiz/classes/collaboration/mmogame_arguegraph_practice.php': '0cbebd2e80fbaa348799ee05549c52f399bb6747fd5fe9e8c043bce43fa54f65',
 'generated/type/quiz/classes/collaboration/mmogame_arguegraph_roster.php': '981e4b8342f2855d029b104a3e11b5c9dbc88da1da8396626df3f9d52c22f1f7',
 'generated/type/quiz/classes/collaboration/mmogame_arguegraph_scoring.php': 'c52378cb10fe1d755ecce5b49263020323070570c3b66a766ce1ea18f142e3df',
 'generated/type/syllable/classes/class-mmogame-syllable-puzzle.php': '92a1f609bf68849144246603edf95230fff1d37c1c802b530c1e57b25b9b466c'}

RELICENSED = frozenset({
    'generated/type/anagram/classes/class-mmogame-anagram-shared-puzzle.php',
    'generated/type/crossword/classes/class-mmogame-crossword-grid.php',
    'generated/type/pwn/classes/class-mmogame-pwn-engine.php',
    'generated/type/pwn/js/mmogame-pwn.js',
    'generated/type/quiz/classes/collaboration/mmogame_arguegraph_matching.php',
    'generated/type/quiz/classes/collaboration/mmogame_arguegraph_phase2.php',
    'generated/type/quiz/classes/collaboration/mmogame_arguegraph_practice.php',
    'generated/type/quiz/classes/collaboration/mmogame_arguegraph_roster.php',
    'generated/type/quiz/classes/collaboration/mmogame_arguegraph_scoring.php',
    'generated/type/quiz/classes/collaboration/mmogame_collaborative_question.php',
    'generated/type/quiz/classes/collaboration/mmogame_collaborative_round.php',
    'generated/type/quiz/classes/collaboration/mmogame_selection.php',
    'generated/type/quiz/classes/collaboration/mmogame_selection_heuristic.php',
    'generated/type/quiz/classes/collaboration/mmogame_selection_irt.php',
    'generated/type/snakes/classes/class-mmogame-snakes-board.php',
    'generated/type/snakes/classes/class-mmogame-snakes-round-rules.php',
    'generated/type/snakes/js/board.js',
    'generated/type/snakes/js/mmogame-snakes.js',
    'generated/type/syllable/classes/class-mmogame-syllable-puzzle.php',
    'generated/type/syllable/classes/class-mmogame-syllable-round-rules.php',
    'generated/type/syllable/classes/class-mmogame-syllable-segmenter.php',
    'generated/type/syllable/js/mmogame-syllable.js',
    'generated/type/wordsearch/classes/class-mmogame-wordsearch-puzzle.php',
    'generated/type/wordsearch/classes/class-mmogame-wordsearch-round-rules.php',
    'generated/type/wordsearch/classes/class-mmogame-wordsearch-word-bank.php',
    'generated/type/wordsearch/js/mmogame-wordsearch.js',
})

SHORT_OLD = b"/** Extracted from Moodle mmoGame, GPL v3 or later (Vasilis Daloukas). */"
SHORT_NEW = SHORT_OLD.replace(b"GPL v3 or later", b"GPL v2 or later")
LICENSE_OLD = b"@license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later"
LICENSE_NEW = b"@license https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU GPL v2 or later"


def relicense(path, data):
    """Adapt only the copyright holder's explicitly reviewed license notices."""
    if path not in RELICENSED:
        return data
    # Match the existing header only, not runtime strings or general mentions.
    if data.count(SHORT_OLD) == 1 and path.endswith((
            "/mmogame_selection.php", "/mmogame_selection_heuristic.php", "/mmogame_selection_irt.php")):
        return data.replace(SHORT_OLD, SHORT_NEW, 1)
    authors = re.findall(rb"(?im)^\s*\*\s*@copyright\s+([^\r\n]+)", data)
    if len(authors) != 1 or not re.fullmatch(rb"[0-9]+(?: onwards)? Vasilis Daloukas", authors[0].strip()):
        raise ValueError(f"Unreviewed copyright notice: {path}")
    replacements = (
        (b"// This file is part of Moodle - http://moodle.org/",
         b"// Adapted from Moodle mmoGame for Octopus Learning Games."),
        (b"// Moodle is free software:", b"// Octopus Learning Games is free software:"),
        (b"either version 3 of the License", b"either version 2 of the License"),
        (b"// Moodle is distributed", b"// Octopus Learning Games is distributed"),
        (b"// along with Moodle.", b"// along with Octopus Learning Games."),
        (LICENSE_OLD, LICENSE_NEW),
    )
    for old, new in replacements:
        if data.count(old) != 1 or data.find(old) > 4096:
            raise ValueError(f"Unreviewed license header: {path}")
        data = data.replace(old, new, 1)
    return data


def apply_publication(result, relocated):
    """Transform a reviewed pre-publication layout without altering its inputs."""
    result = dict(result)
    relocated = dict(relocated)
    for path in sorted(RELICENSED & result.keys()):
        result[path] = relicense(path, result[path])

    moved = False
    for old, new in ARTWORK_RENAMES.items():
        if old not in result:
            continue
        if new in result:
            raise ValueError(f"Snakes artwork destination collision: {new}")
        result[new] = result.pop(old)
        for source, target in list(relocated.items()):
            if target == old:
                relocated[source] = new
        moved = True
    if moved:
        if SNAKES_CLIENT not in result or result[SNAKES_CLIENT].count(OLD_URL) != 1:
            raise ValueError("Unexpected Snakes client artwork URL")
        result[SNAKES_CLIENT] = result[SNAKES_CLIENT].replace(OLD_URL, NEW_URL, 1)
    return apply_generated(result), relocated
