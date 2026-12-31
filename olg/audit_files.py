"""Static checks. Warnings are not evidence of a complete security audit."""
from __future__ import annotations

from pathlib import Path
import re
import shutil
import subprocess
import xml.etree.ElementTree as ET

SVG_NS = "http://www.w3.org/2000/svg"
XML_NS_ALLOWED = {SVG_NS, "http://www.w3.org/1999/xlink", "http://www.w3.org/XML/1998/namespace"}


def run_lint(path: Path, executable: str | None, flag: str) -> tuple[str, str]:
    if not executable or not shutil.which(executable):
        return "missing", f"Lint tool not available: {executable or '(not configured)'}"
    try:
        proc = subprocess.run([executable, flag, str(path)], capture_output=True,
                              text=True, errors="replace", timeout=30)
    except (OSError, subprocess.TimeoutExpired) as exc:
        return "error", str(exc)
    if proc.returncode:
        return "error", (proc.stderr or proc.stdout).strip()
    return "pass", ""


def audit_asset(path: Path) -> list[str]:
    data = path.read_bytes()
    suffix = path.suffix.lower()
    if suffix == ".png":
        return [] if data.startswith(b"\x89PNG\r\n\x1a\n") else ["Invalid PNG signature"]
    if suffix == ".mp3":
        return [] if data.startswith(b"ID3") or (len(data) > 1 and data[0] == 255 and data[1] & 224 == 224) else ["Invalid MP3 signature"]
    if suffix != ".svg":
        return ["Unsupported asset type"]
    issues = []
    if re.search(rb"<!\s*(?:doctype|entity)\b", data, re.I):
        return ["SVG contains a DTD/entity"]
    try:
        root = ET.fromstring(data)
    except ET.ParseError as exc:
        return [f"Invalid SVG: {exc}"]
    if root.tag not in {f"{{{SVG_NS}}}svg", "svg"}:
        issues.append("SVG root not recognized")
    for node in root.iter():
        tag = node.tag.split("}")[-1].lower()
        if tag in {"script", "foreignobject", "iframe", "object", "embed", "style", "animate", "set", "animatetransform"}:
            issues.append("SVG element requires review: " + tag)
        for attr, value in node.attrib.items():
            short = attr.split("}")[-1].lower()
            val = value.strip()
            if short.startswith("on"):
                issues.append("SVG inline event handler")
            if short in {"href", "src"} and not val.startswith("#"):
                issues.append("SVG non-local resource")
            if "javascript:" in val.lower() or re.search(r"url\(\s*['\"]?(?!#)", val, re.I):
                # Allow common local fragment refs even with surrounding quotes.
                for url in re.findall(r"url\(\s*([^)]*)\)", val, re.I):
                    if not url.strip().strip("'\"").startswith("#"):
                        issues.append("SVG non-local url()")
                if "javascript:" in val.lower():
                    issues.append("SVG javascript URL")
    return list(dict.fromkeys(issues))


def inspect(path: Path, php: str = "php", node: str = "node") -> tuple[str, list[str]]:
    if path.suffix.lower() in {".svg", ".png", ".mp3"}:
        warnings = audit_asset(path)
        return ("error" if warnings else "pass"), warnings
    if path.suffix.lower() not in {".php", ".js"}:
        return "not-applicable", []
    text = path.read_text(encoding="utf-8", errors="replace")
    state, message = run_lint(path, php if path.suffix == ".php" else node,
                              "-l" if path.suffix == ".php" else "--check")
    issues = [message] if message else []
    patterns = (
        (r"\b(?:eval\s*\(|new\s+Function\s*\(|document\.write\s*\()", "Dynamic JS execution / document.write"),
        (r"\.innerHTML\s*=", "Review HTML sanitization"),
        (r"\bM\.util\b|\bM\.cfg\b|core/ajax|\bAjax\.call\b", "Unconverted Moodle JS dependency"),
    ) if path.suffix == ".js" else (
        (r"\$_(?:GET|POST|REQUEST|COOKIE|FILES)\b", "Review input sanitization"),
        (r"\b(?:echo|print)\s+\$", "Review output escaping"),
        (r"\$wpdb->(?:query|get_results|get_row|get_var)\s*\(", "Review SQL preparation"),
    )
    for regex, warning in patterns:
        if re.search(regex, text):
            issues.append(warning)
    return state, list(dict.fromkeys(issues))


def audit_svg_js_php(root_dir, php="php", node="node"):
    result = {}
    root = Path(root_dir)
    for path in sorted(root.rglob("*")):
        if path.is_file() and not path.is_symlink() and path.suffix.lower() in {".svg", ".js", ".php"}:
            state, warnings = inspect(path, php, node)
            if warnings:
                result[path.relative_to(root).as_posix()] = warnings
    return result
