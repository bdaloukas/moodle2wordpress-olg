"""Public identity: preserve WordPress version unless explicitly requested."""
import re

PLUGIN_NAME = "Octopus Learning Games"
PLUGIN_SLUG = "octopus-learning-games"
TEXT_DOMAIN = PLUGIN_SLUG
SHORTCODE = "octopus_learning_games"
REST_NAMESPACE = f"{PLUGIN_SLUG}/v1"


def plugin_version(text: str) -> str | None:
    match = re.search(r"^\s*\*?\s*Version:\s*([^\s]+)", text, re.M | re.I)
    return match[1] if match else None


def update_version(text: str, version: str, *, readme: bool = False) -> str:
    if not re.fullmatch(r"[0-9]+(?:\.[0-9]+){1,3}(?:[-+][A-Za-z0-9.-]+)?", version):
        raise ValueError("Invalid WordPress version")
    if readme:
        return re.sub(r"^(Stable tag:\s*)[^\r\n]+", lambda m: m[1]+version, text, count=1, flags=re.M)
    text = re.sub(r"(^\s*\*?\s*Version:\s*)[^\r\n]+", lambda m: m[1]+version, text, count=1, flags=re.M | re.I)
    return re.sub(r"(define\(\s*['\"]MMOGAME_VERSION['\"]\s*,\s*['\"])[^'\"]+(['\"]\s*\);)",
                  lambda m: m[1]+version+m[2], text, count=1)
