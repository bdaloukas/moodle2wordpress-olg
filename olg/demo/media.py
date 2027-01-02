"""Browser-driven capture of real, synthetic demo pages (optional Playwright)."""
from __future__ import annotations

import base64
import html
import json
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
from .questions import QUIZ
from urllib.parse import urlsplit, unquote, parse_qs

SLUG = re.compile(r"[a-z0-9][a-z0-9-]{0,79}\Z")
SIZE = {"width": 1920, "height": 1080}
DEFAULT_TIMEOUT = 120
CAPTION_HEIGHT = 72
CAPTION_SIZE = {"width": SIZE["width"], "height": SIZE["height"] + CAPTION_HEIGHT}
ACTIONS = {"wait", "click", "fill", "select", "count", "start", "pause", "manual", "wrong-answer", "open-details", "close-details", "choose-avatar", "choose-palette", "choose-option", "full-screen", "hangman-single"}
LOGIN = {
    "moodle": ("/login/index.php", "#username", "#password", "#loginbtn"),
    "wordpress": ("/wp-login.php", "#user_login", "#user_pass", "#wp-submit"),
}

def require(condition, message):
    if not condition:
        raise ValueError(message)

def origin(url):
    p = urlsplit(url)
    return p.scheme.lower(), p.hostname, p.port or (443 if p.scheme == "https" else 80)

def site_url(base, path):
    require(isinstance(path, str), "Scene URL must be a string.")
    p = urlsplit(path)
    require(path.startswith("/") and not path.startswith("//") and not p.scheme
            and not p.netloc and "\\" not in path and not any(x in (".", "..") for x in unquote(p.path).split("/"))
            and not any(ord(ch) < 32 for ch in path), "Use site-relative URLs (no traversal or external destinations).")
    return base.rstrip("/") + path

def wordpress_generated(plan):
    """Recognize only private generated loopback WordPress manifests."""
    if not isinstance(plan,dict) or plan.get("platform")!="wordpress" or plan.get("synthetic") is not True:
        return False
    if urlsplit(plan.get("base_url","")).hostname not in ("localhost","127.0.0.1","::1") or plan.get("accounts"):
        return False
    if not re.fullmatch(r"[a-f0-9]{12}",str(plan.get("demo_token",""))): return False
    pages=plan.get("pages")
    if not isinstance(pages,dict) or not pages:return False
    if not all(isinstance(v,dict) and type(v.get("page_id")) is int and v["page_id"]>0
               and type(v.get("game_id")) is int and v["game_id"]>0 for v in pages.values()):
        return False
    return all(isinstance(row,dict) and row.get("role")=="public" and row.get("id") in pages and
               row.get("url")==f"/?page_id={pages[row['id']]['page_id']}" for row in plan.get("scenes",[]))

def wordpress_station_state(plan,row):
    entry=plan.get("wordpress_stations",{}).get(row["id"])
    if entry is None:return None
    require(wordpress_generated(plan),"Station setup is restricted to generated loopback WordPress demos.")
    require(row["role"]=="public" and row["id"] in {"quiz-majority","quiz-unanimity","quiz-arguegraph"}
            and isinstance(entry,dict) and entry.get("id")==plan["pages"][row["id"]]["game_id"]
            and re.fullmatch(r"[a-f0-9]{64}",str(entry.get("secret",""))),"Invalid synthetic station binding.")
    u=urlsplit(plan["base_url"])
    return {"cookies":[],"origins":[{"origin":f"{u.scheme}://{u.netloc}","localStorage":[
        {"name":f"olg:quiz-collab:{entry['id']}","value":entry["secret"]}]}]}

def validate_plan(plan, headed=False):
    require(isinstance(plan, dict) and plan.get("schema") == 1 and plan.get("platform") in LOGIN,
            "Expected schema 1 with platform moodle or wordpress.")
    base = plan.get("base_url", "")
    require(isinstance(base, str), "base_url must be a URL.")
    p = urlsplit(base)
    require(p.scheme in ("https", "http") and p.hostname and not p.username and not p.password
            and not p.query and not p.fragment, "base_url must be a site root without credentials, query or fragment.")
    require(p.scheme == "https" or p.hostname in ("localhost", "127.0.0.1", "::1"),
            "Non-loopback demo sites must use HTTPS.")
    accounts = plan.get("accounts", {})
    require(isinstance(accounts, dict) and set(accounts) <= {"student", "teacher"}
            and all(isinstance(v, str) and v.strip() for v in accounts.values()),
            "Use only synthetic account usernames (student / teacher); omit accounts for public pages.")
    require(not ("password" in plan or "credentials" in plan), "Passwords must not appear in the manifest.")
    def steps(values):
        require(isinstance(values, list) and len(values) <= 100, "Invalid scene steps.")
        for a in values:
            require(isinstance(a, dict) and a.get("action") in ACTIONS, "Unsupported scene action.")
            kind = a["action"]
            if kind in {"wait", "click", "select", "fill", "count", "open-details", "close-details", "choose-avatar", "choose-palette", "choose-option", "full-screen", "hangman-single"}:
                require(isinstance(a.get("selector"), str) and a["selector"].strip(), "Missing selector.")
            if kind in {"fill", "select"}:
                require(isinstance(a.get("value"), str), "Select/fill require a text value.")
            if kind == "count":
                require(type(a.get("value")) is int and 1 <= a["value"] <= 1000, "Invalid expected element count.")
            if kind == "start":
                require(isinstance(a.get("selectors"), list) and bool(a["selectors"]) and
                        all(isinstance(x, str) for x in a["selectors"]), "Missing start selectors.")
            if kind in {"choose-avatar", "choose-palette", "choose-option"}:
                require(type(a.get("value")) is int and 0 <= a["value"] <= 1000, "Invalid appearance choice offset.")
            if kind == "pause":
                require(type(a.get("ms")) is int and 0 <= a["ms"] <= 10000, "Pause must be 0–10000 ms.")
            if kind == "manual":
                require(headed, "Manual hardware scenes require --demo-headed.")
            require(set(a) <= {"action", "selector", "value", "selectors", "ms"}, "Unknown scene action property.")
    rows = plan.get("scenes")
    require(isinstance(rows, list) and 1 <= len(rows) <= 100, "Expected 1–100 scenes.")
    ids = set()
    for row in rows:
        require(isinstance(row, dict) and isinstance(row.get("id"), str) and SLUG.fullmatch(row["id"])
                and row["id"] not in ids, "Each scene needs a unique safe ID.")
        ids.add(row["id"])
        require(isinstance(row.get("label"), str) and row["label"].strip(), "Missing scene label.")
        site_url(base, row.get("url", ""))
        require(row.get("role", "public") in {"public", *accounts}, "Missing synthetic account for scene role.")
        require(isinstance(row.get("ready"), str) and row["ready"].strip(), "Every scene needs a real ready selector.")
        steps(row.get("steps", []))
        steps(row.get("shots", []))
        prepare = row.get("prepare", [])
        require(isinstance(prepare, list) and len(prepare) <= 10, "Invalid prepare scenes.")
        for pre in prepare:
            require(isinstance(pre, dict) and pre.get("role", "public") in {"public", *accounts},
                    "Missing account for scene preparation.")
            site_url(base, pre.get("url", ""))
            steps(pre.get("steps", []))
    if plan.get("wordpress_stations"):
        require(isinstance(plan["wordpress_stations"],dict) and wordpress_generated(plan),"Invalid generated WordPress stations.")
        require(set(plan["wordpress_stations"])<=ids,"Unknown station scene.")
        for row in rows: wordpress_station_state(plan,row)
    return plan

def get_playwright():
    try:
        from playwright.sync_api import sync_playwright
    except ImportError as exc:
        raise RuntimeError("Install the optional browser tools: python -m pip install playwright; python -m playwright install chromium") from exc
    return sync_playwright

def launch(pw, headed, executable=None):
    try:
        return pw.chromium.launch(headless=not headed, **({"executable_path": executable} if executable else {}))
    except Exception as exc:
        raise RuntimeError("Chromium could not start. Run: python -m playwright install chromium (or specify --demo-browser-executable).") from exc

def preflight(headed=False, executable=None, video=False, ffmpeg="ffmpeg"):
    if video and not shutil.which(ffmpeg):
        raise ValueError("FFmpeg is needed for the combined MP4; install it or specify --demo-ffmpeg.")
    with get_playwright()() as pw:
        browser = launch(pw, headed, executable)
        try:
            if video:
                # The Playwright recorder also has its own FFmpeg dependency.
                # Probe it BEFORE creating any new course in Moodle.
                with tempfile.TemporaryDirectory() as folder:
                    ctx = browser.new_context(viewport={"width": 320, "height": 180},
                                              record_video_dir=folder)
                    try:
                        page = ctx.new_page()
                        page.set_content("<p>Recorder preflight</p>")
                        page.wait_for_timeout(600)
                    except Exception as exc:
                        raise RuntimeError("Browser recording unavailable. Run: python -m playwright install ffmpeg") from exc
                    finally:
                        ctx.close()
        finally:
            browser.close()

def navigate(page, base, path, *, wait_until="domcontentloaded"):
    page.goto(site_url(base, path), wait_until=wait_until)
    require(origin(page.url) == origin(base), "Unexpected external navigation; stopped.")

def credentials_context(browser, base, platform, username, password, timeout_ms=DEFAULT_TIMEOUT * 1000):
    # The login context is never recorded and no storage_state file is written.
    ctx = safe_context(browser, base, timeout_ms=timeout_ms)
    try:
        page = ctx.new_page()
        path, user, secret, submit = LOGIN[platform]
        navigate(page, base, path)
        action_url = page.locator(secret).evaluate("(el) => el.form?.action || location.href")
        require(origin(action_url) == origin(base), "Login form points to another site.")
        page.locator(user).fill(username)
        page.locator(secret).fill(password)
        page.locator(submit).click()
        page.wait_for_load_state("domcontentloaded")
        require(origin(page.url) == origin(base), "Login redirected to another site.")
        if page.locator(secret).is_visible():
            raise ValueError("Demo login failed. Check your synthetic username and password.")
        return ctx.storage_state()
    finally:
        ctx.close()

def choose_appearance(page, a, appearance):
    """Select real visible controls, favoring previously unused avatars and distinct colors."""
    kind, selector, offset = a["action"], a["selector"], a["value"]
    choices = page.locator(selector)
    choices.first.wait_for(state="visible")
    if kind == "choose-option":
        control = choices.first
        available = control.locator("option").evaluate_all("""options => options
            .filter(o => !o.disabled && o.value !== '0').map(o => ({value:o.value, label:o.textContent.trim()}))""")
        require(bool(available), "No available appearance option.")
        category = "avatar" if selector.endswith("-avatar") else "palette"
        seen = appearance.setdefault("option_" + category, set())
        order = available[offset % len(available):] + available[:offset % len(available)]
        choice = next((o for o in order if o["value"] not in seen), order[0])
        control.select_option(choice["value"])
        seen.add(choice["value"])
        return
    if kind == "choose-avatar":
        # A visible image element is not necessarily a loaded avatar.
        page.wait_for_function("""selector => Array.from(document.querySelectorAll(selector)).some(el => {
            const img = el.matches('img') ? el : el.querySelector('img');
            return !el.disabled && el.getClientRects().length &&
                getComputedStyle(el).visibility !== 'hidden' && img && img.complete && img.naturalWidth > 0;
        })""", arg=selector)
    data = choices.evaluate_all("""elements => elements.map((el, i) => {
        if (el.disabled || !el.getClientRects().length || getComputedStyle(el).visibility === 'hidden') return null;
        const img = el.matches('img') ? el : el.querySelector('img');
        const src = img && img.getAttribute('src');
        const avatar = src && img.complete && img.naturalWidth > 0 ? src.split('/').pop().split('?')[0] : null;
        const canvas = el.matches('canvas') ? el : el.querySelector('canvas');
        let colors = [];
        if (canvas && canvas.width && canvas.height) {
            const ctx = canvas.getContext('2d');
            if (ctx) {
                for (let j = 0; j < 5; j++) colors.push(Array.from(ctx.getImageData(
                    Math.floor((j + .5) * canvas.width / 5), Math.floor(canvas.height / 2), 1, 1).data).slice(0, 3));
            }
        } else {
            for (const swatch of el.querySelectorAll('span')) {
                const c = getComputedStyle(swatch).backgroundColor.match(/[0-9.]+/g);
                if (c && c.length >= 3) colors.push(c.slice(0, 3).map(Number));
            }
        }
        return {i, avatar, colors};
    }).filter(Boolean)""")
    if kind == "choose-avatar":
        data = [d for d in data if d["avatar"]]
        require(bool(data), "No available avatar image.")
        seen = appearance.setdefault("avatars", set())
        order = data[offset % len(data):] + data[:offset % len(data)]
        choice = next((d for d in order if d["avatar"] not in seen), order[0])
        choices.nth(choice["i"]).click()
        seen.add(choice["avatar"])
    else:
        data = [d for d in data if d["colors"]]
        require(bool(data), "No available color palette.")
        order = data[offset % len(data):] + data[:offset % len(data)]
        used = appearance.setdefault("palette_colors", [])
        keys = appearance.setdefault("palette_keys", set())
        def key(d):
            return tuple(sorted(tuple(c) for c in d["colors"]))
        def distance(d):
            rgb = d["colors"][0]
            return min((sum((a - b) ** 2 for a, b in zip(rgb, previous))
                        for previous in used), default=0)
        unused = [d for d in order if key(d) not in keys] or order
        choice = max(unused, key=distance)
        choices.nth(choice["i"]).click()
        keys.add(key(choice))
        used.append(choice["colors"][0])


def perform_step(page, a, base, headed, appearance, timeout_ms=DEFAULT_TIMEOUT * 1000):
    kind = a["action"]
    locator = page.locator(a["selector"]).first if "selector" in a else None
    if kind == "wait":
        locator.wait_for(state="visible")
    elif kind == "click":
        if a["selector"] == ".mmogame-launch":
            # The WordPress shortcode button is rendered before the footer
            # scripts attach their handlers on DOMContentLoaded. A visible
            # button alone is not evidence that the game is ready to launch.
            page.wait_for_load_state("domcontentloaded", timeout=timeout_ms)
            locator.click()
            # Verify the native click actually opened the overlay before we
            # attempt to select avatars, fill a nickname or inspect gameplay.
            page.locator(".mmogame-overlay.is-open[aria-hidden='false']").first.wait_for(
                state="visible", timeout=timeout_ms)
        else:
            locator.click()
    elif kind == "hangman-single":
        # The native first mode button is "one player" in every locale. Older
        # schemas skip the mode selector and already expose the nickname gate.
        # Wait for either actual entry path, never guess based on text.
        nickname = page.locator(".olg-hangman-gate input").first
        page.locator(a["selector"] + ", .olg-hangman-gate input").first.wait_for(
            state="visible", timeout=timeout_ms)
        if not nickname.is_visible():
            locator.click()
    elif kind == "fill":
        locator.fill(a["value"])
    elif kind == "select":
        locator.wait_for(state="visible")
        if locator.input_value() != a["value"]:
            locator.select_option(a["value"])
    elif kind == "count":
        from playwright.sync_api import expect
        expect(page.locator(a["selector"])).to_have_count(a["value"], timeout=timeout_ms)
    elif kind == "start":
        # Never advance a legacy active game to its next phase on retry.
        if page.locator("#prevstate").count() and page.locator("#prevstate").first.is_visible():
            return
        for selection in a["selectors"]:
            candidate = page.locator(selection).first
            if candidate.is_visible():
                if candidate.get_attribute("type") == "hidden":
                    candidate.locator("..").locator("button, input[type=submit]").first.click()
                else:
                    candidate.click()
                page.wait_for_load_state("domcontentloaded")
                break
        else:
            raise ValueError("No recognized teacher start control was visible.")
    elif kind in {"open-details", "close-details"}:
        locator.wait_for(state="visible")
        if (locator.get_attribute("open") is None) == (kind == "open-details"):
            locator.locator("summary").click()
    elif kind in {"choose-avatar", "choose-palette", "choose-option"}:
        choose_appearance(page, a, appearance)
    elif kind == "full-screen":
        # Request the application's own fullscreen mode, not a visual rewrite.
        locator.wait_for(state="visible")
        if locator.is_enabled() and not page.evaluate("Boolean(document.fullscreenElement)"):
            locator.click()
            try:
                page.wait_for_function("Boolean(document.fullscreenElement)", timeout=3000)
            except Exception:
                pass  # Some browser/platform combinations prohibit fullscreen.
        if not page.evaluate("Boolean(document.fullscreenElement)"):
            # Fall back to the real page, scrolled to show the question and answers.
            page.locator(".mmogame-collab-game-panel").first.evaluate(
                "(el) => el.parentElement.scrollIntoView({block:'center', inline:'nearest'})")
    elif kind == "wrong-answer":
        # Use only a known synthetic stem and its known distractor, not
        # arbitrary answers on someone else's real quiz.
        panel = page.locator("[data-mmogame-multi-seat]").first
        question = panel.locator(".mmogame-quiz-split-definition")
        question.wait_for(state="visible")
        stem = " ".join(question.inner_text().split()).casefold()
        for item in QUIZ:
            if item[0].casefold() in stem:
                label = panel.locator('label[class^="mmogame-quiz-split-label"]')
                for i in range(label.count()):
                    candidate = label.nth(i)
                    answer = re.sub(r"^\s*\d+[.)]\s*", "", candidate.inner_text()).strip()
                    if answer.casefold() in {v.casefold() for v in item[2:5]}:
                        candidate.click()
                        break
                else:
                    raise ValueError("A known distractor was not present.")
                break
        else:
            raise ValueError("Question is not in the supplied synthetic quiz bank.")
    elif kind == "pause":
        page.wait_for_timeout(a["ms"])
    elif kind == "manual":
        require(headed, "Manual scene needs a visible browser.")
        input("Complete the real hardware assignment in the browser, then press Enter here: ")
    require(origin(page.url) == origin(base), "Unexpected external navigation; stopped.")

class StepError(RuntimeError):
    def __init__(self, step, action, error, selector=None, expected=None, observed=None):
        self.detail = {"step": step, "action": action, "error": error}
        if selector:
            self.detail["selector"] = selector[:180]
        if expected is not None:
            self.detail["expected_count"] = expected
        if observed is not None:
            self.detail["observed_count"] = observed
        super().__init__(f"Step {step}: {action} ({error})")


def perform(page, steps, base, headed, appearance=None, timeout_ms=DEFAULT_TIMEOUT * 1000):
    if appearance is None:
        appearance = {}
    for index, a in enumerate(steps, 1):
        try:
            perform_step(page, a, base, headed, appearance, timeout_ms)
        except Exception as exc:
            observed = None
            if a["action"] == "count":
                try:
                    observed = page.locator(a["selector"]).count()
                except Exception:
                    pass
            raise StepError(index, a["action"], type(exc).__name__, a.get("selector"),
                            a.get("value") if a["action"] == "count" else None, observed) from exc


def diagnostic_allowed(plan):
    return ((plan.get("synthetic") is True and plan.get("platform") == "moodle"
            and urlsplit(plan["base_url"]).hostname in ("localhost", "127.0.0.1", "::1"))
            or wordpress_generated(plan))


# Inspect only local synthetic game traffic. No raw console messages, query
# strings, response bodies, credentials or user content are retained.
class BrowserDiagnostics:
    def __init__(self, page, base):
        self.base = base
        self.pending = {}
        self.errors = []
        self.js_errors = []
        self.console_errors = 0
        self.ajax = {}
        self.ajax_finished = []
        page.on("request", self.request)
        page.on("requestfinished", self.finished)
        page.on("requestfailed", self.failed)
        page.on("response", self.response)
        page.on("pageerror", self.page_error)
        page.on("console", self.console_message)

    def resource(self, req):
        try:
            if origin(req.url) != origin(self.base):
                return None
            path = urlsplit(req.url).path
            # Only known Moodle endpoints and native plugin assets; no user
            # uploaded file URLs, account names, tokens or arbitrary paths.
            match = re.search(r"/(mod/mmogame/(?:assets/[A-Za-z0-9_./%-]+|[A-Za-z0-9_-]+\.php)|lib/(?:ajax/service(?:-nologin)?|requirejs|javascript|javascript-static)\.php|theme/(?:styles|image|javascript)\.php)$", path)
            if match:
                return {"resource": "/" + match.group(1)[:200], "type": req.resource_type}
            match = re.search(r"/(wp-content/plugins/octopus-learning-games/(?:generated/|shared/|js/|css/|type/)[A-Za-z0-9_./%-]+\.(?:js|css|svg|png|jpe?g|gif|webp|woff2?|mp3))$", path)
            if match:
                return {"resource": "/" + match.group(1)[:200], "type": req.resource_type}
            # Support pretty and query-string WordPress REST routes, without
            # recording request parameters or arbitrary URLs.
            route = parse_qs(urlsplit(req.url).query).get("rest_route", [""])[0]
            match = re.fullmatch(r"/octopus-learning-games/v1/(ajax|anagram|anagram-shared|crossword|hangman|pwn|snakes|syllable|wordsearch|quiz-collaboration)/?", route)
            if not match:
                match = re.search(r"/octopus-learning-games/v1/(ajax|anagram|anagram-shared|crossword|hangman|pwn|snakes|syllable|wordsearch|quiz-collaboration)/?$", path)
            if match:
                return {"resource": "/octopus-learning-games/v1/" + match.group(1), "type": req.resource_type}
            return {"resource": "[other local resource]", "type": req.resource_type}
        except (ValueError, AttributeError):
            return None

    def request(self, req):
        info = self.resource(req)
        if info and len(self.pending) < 2000:
            self.pending[req] = info

    def finished(self, req):
        self.pending.pop(req, None)
        value = self.ajax.pop(req, None)
        if value and len(self.ajax_finished) < 20:
            self.ajax_finished.append(value)

    def failed(self, req):
        self.ajax.pop(req, None)
        info = self.pending.pop(req, None) or self.resource(req)
        if info and len(self.errors) < 30:
            reason = req.failure or ""
            self.errors.append(dict(info, failure=reason if re.fullmatch(r"net::ERR_[A-Z0-9_]+", reason) else "request_failed"))

    def response(self, response):
        req = response.request
        # Moodle web-service failures can be HTTP 200. For these three exact
        # synthetic game services, derive only status and appearance counts.
        if self.resource(req) and urlsplit(req.url).path.endswith("/lib/ajax/service.php"):
            method = parse_qs(urlsplit(req.url).query).get("info", [""])[0]
            if method in {"mod_mmogame_start_sessions", "mod_mmogame_collaboration_start", "mod_mmogame_collaboration_refresh"} and response.status == 200 and len(self.ajax) < 20:
                self.ajax[req] = (method, response)
        info = self.resource(req)
        if info and info["resource"].startswith("/octopus-learning-games/v1/") and response.status == 200 and len(self.ajax) < 20:
            method = info["resource"]
            try:
                payload = req.post_data_json
                if isinstance(payload, dict):
                    candidate = payload.get("methodname") if method.endswith("/ajax") else payload.get("action")
                    if candidate in {"mmogame_start_sessions", "mmogame_quiz_get_attempts_split", "mmogame_quiz_get_attempt",
                                     "mmogame_quiz_send_answers_split", "mmogame_quiz_set_answer",
                                     "start", "admit", "open", "current", "sync", "join"}:
                        method += ":" + candidate
            except (TypeError, ValueError, AttributeError):
                pass
            self.ajax[req] = (method, response)
        if response.status >= 400 and len(self.errors) < 30:
            if info:
                self.errors.append(dict(info, status=response.status))

    def page_error(self, error):
        if len(self.js_errors) < 15:
            name = getattr(error, "name", "")
            self.js_errors.append(name if name in {"TypeError", "ReferenceError", "SyntaxError", "RangeError", "Error", "URIError", "EvalError"} else "JavaScriptError")

    def console_message(self, message):
        if message.type == "error":
            self.console_errors += 1

    @staticmethod
    def ajax_summary(method, response):
        try:
            rows = response.json()
            if method.startswith("/octopus-learning-games/v1/"):
                data = rows.get("data") if isinstance(rows, dict) else None
                if not isinstance(data, dict):
                    return {"method": method, "error": "unexpected_response"}
                code = data.get("errorcode")
                summary = {"method": method, "service_error": bool(code)}
                if isinstance(code, str) and code in {
                        "invalid_parameter", "invalid_session", "invalid_sessionkey", "invalid_game",
                        "invalid_avatarids", "no_user", "no_words", "game_unavailable", "game_waiting",
                        "schema_pending", "storage_error", "busy", "invalid_attempt", "empty",
                        "not_joined", "unauthorized", "rate_limit", "network"}:
                    summary["errorcode"] = code
                for key in ("avatars", "colorpalettes", "attemptkeys", "sessionkeys"):
                    if isinstance(data.get(key), list):
                        summary[key + "_returned"] = len(data[key])
                if type(data.get("state")) is int and 0 <= data["state"] <= 100:
                    summary["state"] = data["state"]
                return summary
            if not isinstance(rows, list) or not rows or not isinstance(rows[0], dict):
                return {"method": method, "error": "unexpected_response"}
            first = rows[0]
            summary = {"method": method, "service_error": first.get("error") is True}
            data = first.get("data")
            if method == "mod_mmogame_start_sessions" and isinstance(data, dict):
                for key in ("avatars", "colorpalettes"):
                    if isinstance(data.get(key), list):
                        summary[key + "_returned"] = len(data[key])
                counts = data.get("numavatars")
                if isinstance(counts, list) and len(counts) <= 9 and all(type(n) is int and 0 <= n <= 10000 for n in counts):
                    summary["avatars_per_seat"] = counts
            return summary
        except Exception:
            return {"method": method, "error": "unreadable_response"}

    def snapshot(self, page):
        result = {"network_errors": list(self.errors), "javascript_errors": list(self.js_errors),
                  "console_error_count": self.console_errors, "pending_count": len(self.pending), "pending": list(self.pending.values())[:20],
                  "game_services": [self.ajax_summary(method, response) for method, response in self.ajax_finished]}
        # Best-effort compact DOM inspection with a short locator timeout.
        try:
            if page and origin(page.url) == origin(self.base) and "/mod/mmogame/" in urlsplit(page.url).path:
                result["interface"] = page.locator("body").evaluate("""body => {
                    const split = body.querySelector('.mmogame-select-split');
                    const avatars = Array.from(body.querySelectorAll('img.mmogame-button-avatar, img.mmogame-avatar, img[src*="assets/avatars/"]'));
                    const run = body.querySelector('.mmogame-button-run');
                    return {
                        split_selector_present: !!split,
                        selected_seats: split && /^[0-9]+$/.test(split.value) ? Number(split.value) : null,
                        avatar_elements: avatars.length,
                        avatar_loaded: avatars.filter(i => i.complete && i.naturalWidth > 0).length,
                        avatar_broken: avatars.filter(i => i.complete && i.naturalWidth === 0).length,
                        start_control_present: !!run,
                        document_ready_state: document.readyState
                    };
                }""", timeout=2500)
            elif page and origin(page.url) == origin(self.base):
                result["interface"] = page.locator("body").evaluate("""body => {
                    const wrapper = body.querySelector('.mmogame-wrapper');
                    const root = wrapper?.querySelector('.mmogame-root');
                    const overlay = wrapper?.querySelector('.mmogame-overlay');
                    const gate = root?.querySelector('.mmogame-select-split');
                    return {
                        shortcode_present: !!wrapper,
                        launch_present: !!wrapper?.querySelector('.mmogame-launch'),
                        overlay_open: !!overlay?.classList.contains('is-open'),
                        root_children: root?.childElementCount ?? 0,
                        game_error_present: !!root?.querySelector('.mmogame-error'),
                        split_selector_present: !!gate,
                        selected_seats: gate && /^[0-9]+$/.test(gate.value) ? Number(gate.value) : null,
                        nickname_fields: root?.querySelectorAll('form input[type="text"], form input:not([type])').length ?? 0,
                        gameplay_seats: root?.querySelectorAll('[data-mmogame-multi-seat]').length ?? 0,
                        toolbar_present: !!body.querySelector('.mmogame-multi-toolbar'),
                        document_ready_state: document.readyState
                    };
                }""", timeout=2500)
        except Exception:
            pass
        return result


def wait_for_game_images(page):
    # Confirm that visible real game avatar artwork and start-button artwork
    # are loaded before treating the rendered game as promotional media.
    page.wait_for_function("""() => Array.from(document.querySelectorAll(
        'img[src*="assets/avatars/"], img.mmogame-avatar, img.mmogame-button-avatar, img.mmogame-button-run'
    )).filter(img => img.getClientRects().length && getComputedStyle(img).visibility !== 'hidden'
        && getComputedStyle(img).display !== 'none').every(img => img.complete && img.naturalWidth > 0)""")


def wordpress_diagnostic_target(plan, page, scene):
    """Check a local synthetic page's actual game and title before saving pixels."""
    if not wordpress_generated(plan) or scene not in plan["pages"]:
        return False
    expected = plan["pages"][scene]
    if origin(page.url) != origin(plan["base_url"]):
        return False
    url = urlsplit(page.url)
    # WordPress may redirect the plain page-ID URL to the generated slug
    # when pretty permalinks are enabled.
    canonical_path = urlsplit(plan["base_url"]).path.rstrip("/") + "/olg-demo-" + plan["demo_token"] + "-" + scene
    if (parse_qs(url.query).get("page_id") != [str(expected["page_id"])]
            and url.path.rstrip("/") != canonical_path):
        return False
    if page.locator(LOGIN["wordpress"][2]).is_visible():
        return False
    wrapper = page.locator(".mmogame-wrapper")
    if wrapper.count() != 1 or wrapper.first.get_attribute("data-id", timeout=2000) != str(expected["game_id"]):
        return False
    # The shortcode ID alone does not establish that the current page is a
    # synthetic demo. Require the exact generated title token as well.
    label = "OLG Demo " + plan["demo_token"] + " " + scene
    return label in page.title()


def diagnostic_image(plan, page, output, scene, stage):
    # Save only local synthetic game pages, never login or arbitrary pages.
    if not page or not diagnostic_allowed(plan):
        return None
    try:
        base = plan["base_url"]
        path = urlsplit(page.url).path
        if plan["platform"] == "wordpress":
            if not wordpress_diagnostic_target(plan, page, scene):
                return None
        elif (origin(page.url) != origin(base)
                or "/mod/mmogame/" not in path
                or page.locator(LOGIN["moodle"][2]).is_visible()):
            return None
        folder = output / "diagnostics"
        folder.mkdir(exist_ok=True)
        target = folder / f"{scene}-{stage}.png"
        page.screenshot(path=str(target), animations="disabled", timeout=10000)
        return str(target.relative_to(output)).replace("\\", "/")
    except Exception:
        return None


def write_report(output, report):
    path = output / "report.json"
    temp = output / "report.json.tmp"
    temp.write_text(json.dumps(report, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    temp.replace(path)

def caption_png(page, raw, label, destination):
    """Append a caption below a real screenshot without changing game pixels."""
    data = base64.b64encode(raw).decode("ascii")
    caption = html.escape(label)
    page.set_content(f"""<!doctype html><html lang="en"><head><meta charset="utf-8">
    <style>
    * {{ box-sizing: border-box; }}
    body {{ margin: 0; width: {SIZE['width']}px; background: #fff; }}
    img {{ display: block; width: {SIZE['width']}px; height: {SIZE['height']}px; }}
    footer {{ height: {CAPTION_HEIGHT}px; padding: 8px 40px; background: #172b3b;
              color: #fff; border-top: 2px solid #6c91a5; display: flex;
              align-items: center; justify-content: center; text-align: center;
              font: 600 30px/1.2 Arial, sans-serif; }}
    footer span {{ max-width: 100%; overflow-wrap: anywhere; }}
    </style></head><body><img alt="" src="data:image/png;base64,{data}">
    <footer><span>{caption}</span></footer></body></html>""")
    page.locator("img").evaluate("(el) => el.decode()")
    page.evaluate("document.fonts.ready")
    fits = page.locator("footer span").evaluate("""el => {
        let size = 30;
        while (el.offsetHeight > 54 && size > 16) el.style.fontSize = (--size) + 'px';
        return el.offsetHeight <= 54;
    }""")
    require(fits, "Caption is too long to fit below the screenshot.")
    page.screenshot(path=str(destination), animations="disabled")
    
def safe_context(browser, base, state=None, video_dir=None, timeout_ms=DEFAULT_TIMEOUT * 1000):
    opts = {"viewport": SIZE, "locale": "en-US", "device_scale_factor": 1}
    if state:
        opts["storage_state"] = state
    if video_dir:
        opts.update(record_video_dir=str(video_dir), record_video_size=SIZE)
    ctx = browser.new_context(**opts)
    ctx.set_default_timeout(timeout_ms)
    ctx.set_default_navigation_timeout(timeout_ms)
    # Block cross-site top-level navigations; assets/subresources may be hosted
    # externally by the user's theme. No credentials sent to another document.
    def route_handler(route):
        req = route.request
        if req.is_navigation_request() and origin(req.url) != origin(base):
            route.abort()
        else:
            route.continue_()
    scheme, host, port = origin(base)
    authority = f"[{host}]" if ":" in host else host
    default_port = 443 if scheme == "https" else 80
    port_pattern = rf"(?::{port})?" if port == default_port else rf":{port}"
    same_origin = rf"{re.escape(scheme)}://{re.escape(authority)}{port_pattern}(?=[/?#]|$)"
    # The driver can skip the route callback for same-origin URLs. It still
    # applies the original protection to all other origin navigations.
    ctx.route(re.compile(rf"^(?!{same_origin})", re.I), route_handler)
    return ctx

def combine_video(ffmpeg, clips, output, partial=False):
    """Make a short, silent MP4 from real recorded browser clips."""
    trimmed = []
    for index, clip in enumerate(clips, 1):
        segment = output / f"part-{index:02}.mp4"
        cmd = [ffmpeg, "-hide_banner", "-loglevel", "error", "-y", "-sseof", "-5", "-i", str(clip),
               "-t", "5", "-an", "-vf", "scale=1280:720:flags=lanczos,setsar=1,fps=25",
               "-c:v", "libx264", "-pix_fmt", "yuv420p", "-movflags", "+faststart", str(segment)]
        subprocess.run(cmd, check=True, timeout=180)
        trimmed.append(segment)
    video = output / ("demo-partial.mp4" if partial else "demo.mp4")
    listing = output / "concat.txt"
    listing.write_text("".join(f"file '{path.name}'\n" for path in trimmed), encoding="utf-8")
    subprocess.run([ffmpeg, "-hide_banner", "-loglevel", "error", "-y", "-f", "concat",
                    "-safe", "1", "-i", str(listing), "-c", "copy", "-movflags", "+faststart", str(video)],
                   check=True, timeout=180)
    return video

def capture(plan, output, *, password=None, screens=True, video=False, headed=False,
            executable=None, ffmpeg="ffmpeg", scene_ids=(), timeout=DEFAULT_TIMEOUT):
    require(type(timeout) is int and 10 <= timeout <= 300, "Demo timeout must be 10–300 seconds.")
    timeout_ms = timeout * 1000
    validate_plan(plan, headed)
    rows = [r for r in plan["scenes"] if not scene_ids or r["id"] in scene_ids]
    require(bool(rows) and set(scene_ids) <= {r["id"] for r in rows}, "Unknown demo scene ID.")
    base = plan["base_url"].rstrip("/")
    roles = {r.get("role", "public") for r in rows} | {
        p.get("role", "public") for r in rows for p in r.get("prepare", [])}
    require(roles == {"public"} or bool(password), "Supply a local synthetic account password.")
    output = Path(output).resolve()
    output.mkdir(parents=True, exist_ok=False)
    images, raw_images, videos = output / "screenshots", output / "raw-screenshots", output / "video"
    if screens:
        images.mkdir()
        raw_images.mkdir()
    if video:
        videos.mkdir()
    report = {"platform": plan["platform"], "viewport": SIZE,
              "captioned_size": CAPTION_SIZE if screens else None, "timeout_seconds": timeout, "success": [], "failed": [],
              "skipped": plan.get("skipped", []),
              "video": None, "notes": "Real browser output; no simulated native input or student records."}
    clips = []
    appearance = {}
    write_report(output, report)
    with get_playwright()() as pw:
        browser = launch(pw, headed, executable)
        try:
            caption_context = browser.new_context(viewport=CAPTION_SIZE, device_scale_factor=1) if screens else None
            caption_page = caption_context.new_page() if caption_context else None
            states = {"public": None}
            for role in sorted(roles - {"public"}):
                states[role] = credentials_context(browser, base, plan["platform"], plan["accounts"][role], password, timeout_ms)
            for index, row in enumerate(rows, 1):
                name = row["id"]
                print(f"[{index}/{len(rows)}] Capturing: {name}", flush=True)
                stage = "prepare"
                clip = None
                valid_png = False
                context = None
                page = None
                diagnostic = None
                details = None
                tracker = None
                tempvideo = videos / ("raw-" + name) if video else None
                try:
                    for pre in row.get("prepare", []):
                        ctx = safe_context(browser, base, states[pre.get("role", "public")], timeout_ms=timeout_ms)
                        p = None
                        try:
                            p = ctx.new_page()
                            tracker = BrowserDiagnostics(p, base) if diagnostic_allowed(plan) else None
                            navigate(p, base, pre["url"])
                            perform(p, pre.get("steps", []), base, headed, appearance, timeout_ms)
                        except Exception:
                            diagnostic = diagnostic_image(plan, p, output, name, stage)
                            details = tracker.snapshot(p) if tracker else None
                            raise
                        finally:
                            ctx.close()
                    if tempvideo:
                        tempvideo.mkdir()
                    stage = "browser-context"
                    state = wordpress_station_state(plan,row) if plan["platform"]=="wordpress" else None
                    context = safe_context(browser, base, state or states[row.get("role", "public")], tempvideo, timeout_ms)
                    page = context.new_page()
                    tracker = BrowserDiagnostics(page, base) if diagnostic_allowed(plan) else None
                    stage = "navigation"
                    recorded = page.video if video else None
                    navigate(page, base, row["url"], wait_until="commit")
                    stage = "game-entry"
                    perform(page, row.get("steps", []), base, headed, appearance, timeout_ms)
                    stage = "ready-selector"
                    page.locator(row["ready"]).first.wait_for(state="visible")
                    require(origin(page.url) == origin(base) and not page.locator(LOGIN[plan["platform"]][2]).is_visible(),
                            "Login screen or external page cannot be captured.")
                    stage = "appearance-ready"
                    if diagnostic_allowed(plan):
                        wait_for_game_images(page)
                    page.wait_for_function("document.fonts.status === 'loaded'")
                    page.wait_for_timeout(600)
                    png = images / f"{name}.png"
                    if screens:
                        stage = "screenshot"
                        raw = page.screenshot(path=str(raw_images / f"{name}.png"), animations="disabled")
                        stage = "caption"
                        caption_png(caption_page, raw, row["label"], png)
                        valid_png = True
                    if video:
                        stage = "video-actions"
                        page.wait_for_timeout(2500)
                        perform(page, row.get("shots", []), base, headed, appearance, timeout_ms)
                        page.wait_for_timeout(4500)
                    stage = "finalize"
                    context.close()
                    context = None
                    if recorded:
                        clip = videos / f"{name}.webm"
                        recorded.save_as(str(clip))
                        clips.append(clip)
                    report["success"].append({"id": name, "label": row["label"],
                                              "screenshot": f"screenshots/{name}.png" if screens else None,
                                              "raw_screenshot": f"raw-screenshots/{name}.png" if screens else None,
                                              "clip": f"video/{name}.webm" if video else None})
                    print("  OK", flush=True)
                except Exception as exc:
                    # Never log page contents, credentials or cookies; diagnostics are
                    # limited to local synthetic game pages and kept separate.
                    if valid_png:
                        report["success"].append({"id": name, "label": row["label"],
                                                  "screenshot": f"screenshots/{name}.png",
                                                  "raw_screenshot": f"raw-screenshots/{name}.png", "clip": None})
                    elif screens and (images / f"{name}.png").exists():
                        (images / f"{name}.png").unlink()
                    failure = {"id": name, "stage": stage, "error": type(exc).__name__}
                    if isinstance(exc, StepError):
                        failure.update(exc.detail)
                    diagnostic = diagnostic or diagnostic_image(plan, page, output, name, stage)
                    if diagnostic:
                        failure["diagnostic"] = diagnostic
                    if details is None and tracker is not None:
                        details = tracker.snapshot(page)
                    if details:
                        failure["browser"] = details
                    report["failed"].append(failure)
                    detail = str(exc) if isinstance(exc, StepError) else type(exc).__name__
                    print("  FAILED:", stage, detail, "(see report.json and diagnostics)", flush=True)
                finally:
                    if context:
                        context.close()
                    if tempvideo:
                        shutil.rmtree(tempvideo, ignore_errors=True)
                    write_report(output, report)
        finally:
            browser.close()
    if video and clips:
        try:
            report["video"] = combine_video(ffmpeg, clips, videos, bool(report["failed"])).name
        except (OSError, subprocess.SubprocessError) as exc:
            report["failed"].append({"id": "combined-video", "error": type(exc).__name__})
    if screens:
        items = [row for row in report["success"] if row["screenshot"]]
        (output / "captions.txt").write_text(
            "".join(f'{i}. {item["label"]} ({item["screenshot"]})\n' for i, item in enumerate(items, 1)),
            encoding="utf-8")
        if plan["platform"] == "wordpress" and items:
            assets = output / "wordpress-assets"
            assets.mkdir()
            for i, item in enumerate(items, 1):
                shutil.copyfile(output / item["screenshot"], assets / f"screenshot-{i}.png")
            (assets / "readme-screenshots.txt").write_text(
                "== Screenshots ==\n" + "".join(f'{i}. {item["label"]}\n' for i, item in enumerate(items, 1)),
                encoding="utf-8")
    write_report(output, report)
    return report
