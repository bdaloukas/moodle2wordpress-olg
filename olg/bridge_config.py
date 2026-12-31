"""Explicit compatibility rules for the WordPress integration."""
from pathlib import Path

SLUG = "octopus-learning-games"
DOMAIN = SLUG
# WordPress declares these exact script handles in its bootstrap.
JS_HANDLES = {
    "js/mmogame.js": "mmogame-base",
    "js/mmogameui.js": "mmogame-ui",
    "js/mmogamesplit.js": "mmogame-split",
    "type/quiz/js/mmogametypequiz.js": "mmogame-quiz",
    "type/quiz/js/mmogametypequizalone.js": "mmogame-quiz-alone",
    "type/quiz/js/mmogametypequizaduel.js": "mmogame-quiz-aduel",
    "type/quiz/js/mmogametypequizsplit.js": "mmogame-quiz-split",
}
JS_MAP = {
    dest.replace("/js/", "/amd/src/") if dest.startswith("type/") else dest.replace("js/", "amd/src/", 1): dest
    for dest in JS_HANDLES
}

# These files have WordPress equivalents. Other source files are inventoried,
# not flattened into PHP's global namespace or silently registered in WordPress.
PHP_MAP = {
    "classes/local/mmogame.php": "classes/local/class-mmogame.php",
    "classes/local/database/mmogame_database.php": "classes/local/database/class-mmogame-database.php",
    "classes/local/qbank/mmogame_qbank.php": "classes/local/qbank/class-mmogame-qbank.php",
    "classes/local/mode/mmogame_mode_aduel.php": "classes/local/mode/class-mmogame-mode-aduel.php",
    **{f"classes/local/selection/mmogame_selection{suffix}.php":
       f"classes/local/selection/class-mmogame-selection{suffix.replace('_', '-')}.php"
       for suffix in ("", "_heuristic", "_irt")},
    **{f"classes/external/{name}.php": f"classes/external/class-mmogame-{name.replace('_', '-')}.php"
       for name in ("start_session", "start_sessions")},
    **{f"type/quiz/classes/local/mmogametype_quiz{suffix}.php":
       f"type/quiz/classes/local/class-mmogame-quiz{suffix.replace('_', '-')}.php"
       for suffix in ("", "_alone", "_aduel", "_split")},
    **{f"type/quiz/classes/external/{name}.php":
       f"type/quiz/classes/external/class-mmogame-quiz-{name.replace('_', '-')}.php"
       for name in ("get_attempt", "get_attempts_split", "get_highscore", "send_answers_split", "set_answer")},
}

ASSET_EXTENSIONS = {".svg", ".png", ".mp3"}
# Require explicit paths on every platform; never assume a local installation.
DEFAULTS = {
    "source": None,
    "target": None,
    "output": None,
    "php": "php",
    "node": "node",
}


def wordpress_main(target: Path) -> Path:
    for name in (f"{SLUG}.php", "mmogame.php"):
        path = target / name
        if path.is_file() and not path.is_symlink():
            return path
    raise FileNotFoundError(f"No WordPress plugin entry point in {target}")
