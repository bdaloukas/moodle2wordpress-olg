"""WordPress list-key compatibility at the final publication boundary.

The PHP native function is available from PHP 8.1, but Plugin Check also
classifies it as a WordPress 6.5 function. Keep the 6.2 floor and use a
plugin-owned, strict key check instead. Moodle sources are not modified.
"""
from pathlib import PurePosixPath

HELPER_PATH = "classes/local/mmogame-list.php"
GENERATED_CALL_COUNTS = {'generated/type/quiz/classes/collaboration/mmogame_arguegraph_matching.php': 2,
 'generated/type/quiz/classes/collaboration/mmogame_arguegraph_practice.php': 3,
 'generated/type/quiz/classes/collaboration/mmogame_arguegraph_roster.php': 3,
 'generated/type/quiz/classes/collaboration/mmogame_arguegraph_scoring.php': 1,
 'generated/type/syllable/classes/class-mmogame-syllable-puzzle.php': 1}
NATIVE_CALL_COUNTS = {'type/anagram/classes/class-mmogame-anagram-shared-engine.php': 2,
 'type/anagram/classes/class-mmogame-anagram-shared-rest.php': 1,
 'type/anagram/classes/class-mmogame-anagram-shared-service.php': 3,
 'type/pwn/classes/class-mmogame-pwn-rest.php': 1,
 'type/pwn/classes/class-mmogame-pwn-service.php': 2,
 'type/snakes/classes/class-mmogame-snakes-rest.php': 1,
 'type/snakes/classes/class-mmogame-snakes-service.php': 2,
 'type/syllable/classes/class-mmogame-syllable-rest.php': 2,
 'type/syllable/classes/class-mmogame-syllable-service.php': 3,
 'type/wordsearch/classes/class-mmogame-wordsearch-rest.php': 1,
 'type/wordsearch/classes/class-mmogame-wordsearch-service.php': 2}

OLD_CALL = b"array_is_list("
NEW_CALL = rb"\mmogame_has_list_keys("


def dependency_line(path):
    depth = len(PurePosixPath(path).parts) - 1
    return (f"require_once dirname(__DIR__, {depth}) . '/{HELPER_PATH}';\n").encode()


def adapt(data, path, count):
    """Replace only the reviewed call sites; explicitly load the native helper."""
    if data.count(OLD_CALL) != count:
        raise ValueError(f"Unreviewed list-key call sites: {path}")
    guards = (b"defined('ABSPATH') || exit;\n", b"defined( 'ABSPATH' ) || exit;\n")
    matches = [guard for guard in guards if data.count(guard) == 1]
    if len(matches) != 1:
        raise ValueError(f"Unreviewed list-key dependency boundary: {path}")
    guard = matches[0]
    return data.replace(OLD_CALL, NEW_CALL).replace(guard, guard + dependency_line(path), 1)


def apply_generated(result):
    """Adapt generated output only; native files remain WordPress-owned."""
    paths = GENERATED_CALL_COUNTS.keys() & result.keys()
    if paths and HELPER_PATH not in result:
        raise ValueError(f"Missing native list-key helper template: {HELPER_PATH}")
    for path in sorted(paths):
        result[path] = adapt(result[path], path, GENERATED_CALL_COUNTS[path])
    return result
