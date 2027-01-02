"""Regression tests for isolated demo actions; browser test is optional."""
import contextlib
import io
import json
import os
from pathlib import Path
import shutil
import subprocess
import struct
import tempfile
import unittest
from unittest.mock import patch
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import threading

import main
from olg.demo import media, questions, runner, scenes, credentials

def result_fixture():
    games = [f"{name}-alone" for name in (
        "anagram", "crossword", "hangman", "pwn", "quiz", "snakes", "syllable", "wordsearch")]
    games += ["quiz-split", "quiz-split-four", "quiz-feedback", "quiz-multiinput",
              "quiz-majority", "quiz-unanimity", "quiz-arguegraph"]
    return {"base_url": "http://localhost/moodle", "course_id": 7, "shortname": "OLG-DEMO-TEST",
            "users": {"student": "demo-learner", "teacher": "demo-teacher"},
            "games": {key: {"cmid": i + 1} for i, key in enumerate(games)}}

class DemoTests(unittest.TestCase):
    def test_questions_without_converter_config(self):
        with tempfile.TemporaryDirectory() as temp, patch.object(main, "CONFIG_PATH", Path(temp) / "missing.json"):
            with contextlib.redirect_stdout(io.StringIO()):
                self.assertEqual(main.main(["--demo-questions", "--demo-output", temp]), 0)
            paths = list(Path(temp).glob("demo-*/questions/*.gift"))
            self.assertEqual(len(paths), 3)
            q = next(p for p in paths if p.name == "demo-quiz.gift").read_text(encoding="utf-8")
            self.assertEqual(q.count("::Quiz "), 12)
            self.assertEqual(q.count("::[plain]"), 12)
            self.assertEqual(q.count("~"), 36)
            self.assertEqual(q.count("#"), 48)
            self.assertEqual(len({word for word, _ in questions.WORDS}), 16)

    def test_gift_reserved_characters(self):
        self.assertEqual(questions.escape("=~#{}:\\"), r"\=\~\#\{\}\:\\")

    def test_provision_requires_disposable(self):
        with tempfile.TemporaryDirectory() as temp, patch.object(main, "CONFIG_PATH", Path(temp) / "missing.json"):
            with patch.object(runner, "provision") as provision:
                with self.assertRaisesRegex(ValueError, "disposable"):
                    main.main(["--demo-setup", "--demo-output", temp])
                provision.assert_not_called()
            self.assertFalse(any(Path(temp).glob("demo-*")))

    def test_provision_stdin_only_and_manifest_no_password(self):
        with tempfile.TemporaryDirectory() as temp:
            path = Path(temp)
            value = "Synthetic-A1!secret"
            stdout = "OLG_DEMO_RESULT=" + json.dumps(result_fixture())
            proc = subprocess.CompletedProcess([], 0, stdout, "")
            with patch.object(runner.subprocess, "run", return_value=proc) as run:
                runner.provision(path, path, 1, "php", value)
            cmd = run.call_args.args[0]
            self.assertNotIn(value, cmd)
            self.assertEqual(json.loads(run.call_args.kwargs["input"])["password"], value)
            self.assertNotIn(value, (path / "demo-manifest.json").read_text(encoding="utf-8"))

    def test_automatic_password_and_local_reuse(self):
        with tempfile.TemporaryDirectory() as temp:
            path = Path(temp)
            value = "Synthetic-A1!generated-local-password"
            result = result_fixture()
            result["users"] = {"student": "olg-demo-student-aabb", "teacher": "olg-demo-editingteacher-aabb"}
            result["generated_password"] = value
            proc = subprocess.CompletedProcess([], 0, "OLG_DEMO_RESULT=" + json.dumps(result), "")
            with patch.object(runner.subprocess, "run", return_value=proc) as run, patch.dict(os.environ, {}, clear=True):
                plan, password = runner.provision(path, path, 1, "php", None)
                self.assertIsNone(json.loads(run.call_args.kwargs["input"])["password"])
                self.assertEqual(password, value)
                manifest = path / "demo-manifest.json"
                self.assertNotIn(value, manifest.read_text(encoding="utf-8"))
                with patch.object(runner.getpass, "getpass") as prompt:
                    self.assertEqual(runner.password_for(True, plan, manifest), value)
                    prompt.assert_not_called()
                with self.assertRaisesRegex(ValueError, "does not match"):
                    credentials.load_generated(path, dict(plan, course_id=8))
                if os.name != "nt":
                    self.assertEqual((path / credentials.FILENAME).stat().st_mode & 0o777, 0o600)

    def test_latest_manifest_selects_newest_generated_local_course(self):
        with tempfile.TemporaryDirectory() as temp, patch.dict(os.environ, {}, clear=True):
            parent = Path(temp)
            result = result_fixture()
            result["users"] = {"student": "olg-demo-student-aabb", "teacher": "olg-demo-editingteacher-aabb"}
            plan = scenes.moodle_manifest(result)
            for i in (1, 2):
                directory = parent / f"demo-20270102-08000{i}-abcdabcd"
                directory.mkdir()
                manifest = directory / "demo-manifest.json"
                runner.write_json(manifest, dict(plan, course_id=i))
                os.utime(manifest, (i, i))
                credentials.save_generated(directory, dict(plan, course_id=i), "Local-Generated!123")
            (parent / "demo-other").mkdir()
            runner.write_json(parent / "demo-other" / "demo-manifest.json", runner.template())
            self.assertEqual(runner.latest_manifest(parent), manifest)
            (manifest.parent / credentials.FILENAME).unlink()
            with self.assertRaisesRegex(ValueError, "no saved generated credential"):
                runner.latest_manifest(parent)

    def test_bad_demo_timeout_is_rejected(self):
        with tempfile.TemporaryDirectory() as temp, patch.object(main, "CONFIG_PATH", Path(temp) / "missing.json"):
            with self.assertRaisesRegex(ValueError, "between 10 and 300"):
                main.main(["--demo-screenshots", "--demo-latest", "--demo-timeout", "9", "--demo-output", temp])

    def test_diagnostics_drop_query_and_external_urls(self):
        from types import SimpleNamespace
        tracker = object.__new__(media.BrowserDiagnostics)
        tracker.base = "http://localhost/moodle"
        resource = tracker.resource(SimpleNamespace(url="http://localhost/moodle/mod/mmogame/assets/avatars/animals/cat.svg?sesskey=PRIVATE", resource_type="image"))
        self.assertEqual(resource, {"resource": "/mod/mmogame/assets/avatars/animals/cat.svg", "type": "image"})
        self.assertIsNone(tracker.resource(SimpleNamespace(url="https://external.test/private", resource_type="document")))
        self.assertEqual(tracker.resource(SimpleNamespace(url="http://localhost/moodle/pluginfile.php/private/name", resource_type="image"))["resource"], "[other local resource]")

    def test_diagnostics_ajax_only_safe_counts(self):
        from types import SimpleNamespace
        response = SimpleNamespace(json=lambda: [{"error": False, "data": {
            "avatars": ["cat.svg", "dog.svg"], "colorpalettes": ["one"],
            "numavatars": [2], "sessionkeys": ["PRIVATE"]}}])
        result = media.BrowserDiagnostics.ajax_summary("mod_mmogame_start_sessions", response)
        self.assertEqual(result, {"method": "mod_mmogame_start_sessions", "service_error": False,
                                  "avatars_returned": 2, "colorpalettes_returned": 1, "avatars_per_seat": [2]})
        self.assertNotIn("PRIVATE", json.dumps(result))

    def test_started_games_do_not_need_teacher_prepare(self):
        result = result_fixture()
        for game in result["games"].values():
            game["started"] = True
        plan = scenes.moodle_manifest(result)
        self.assertTrue(all(not row.get("prepare") for row in plan["scenes"]))

    def test_manifest_built_in_scenes(self):
        plan = scenes.moodle_manifest(result_fixture())
        media.validate_plan(plan)
        ids = {row["id"] for row in plan["scenes"]}
        self.assertTrue({"quiz-split-2", "quiz-split-4", "appearance", "feedback", "multiinput",
                         "anagram", "crossword", "hangman", "pwn", "quiz", "snakes",
                         "syllable", "wordsearch", "quiz-majority", "quiz-unanimity", "arguegraph-teacher"} <= ids)
        split_rows = [r for r in plan["scenes"] if r["id"].startswith("quiz-split-")]
        self.assertNotEqual(split_rows[0]["url"], split_rows[1]["url"])
        self.assertEqual({r["id"] for r in split_rows}, {"quiz-split-2", "quiz-split-4"})
        self.assertTrue(all(step.get("value", 0) <= 4 for r in split_rows
                            for step in r["steps"] if step["action"] == "count"))
        game_ids = {"anagram", "crossword", "hangman", "pwn", "quiz", "snakes", "syllable", "wordsearch"}
        for row in plan["scenes"]:
            if row["id"] in game_ids or row["id"].startswith("quiz-split-"):
                actions = {step["action"] for step in row["steps"]}
                self.assertTrue({"choose-avatar", "choose-palette"} <= actions)

    def test_appearance_scene_stops_at_native_selection_gate(self):
        plan = scenes.moodle_manifest(result_fixture())
        gate = next(row for row in plan["scenes"] if row["id"] == "appearance")
        split = next(row for row in plan["scenes"] if row["id"] == "quiz-split-2")
        self.assertEqual(gate["url"], split["url"])
        self.assertEqual(gate["prepare"], split["prepare"])
        self.assertEqual(gate["ready"], ".mmogame-button-run")
        self.assertEqual(gate["steps"], scenes.split_gate_steps(2, 12))
        self.assertEqual([x["action"] for x in gate["steps"]],
                         ["select", "count", "choose-palette", "choose-avatar", "choose-avatar"])
        self.assertEqual(gate["shots"], [])
        self.assertTrue(all(x.get("selector") != ".mmogame-button-run" for x in gate["steps"]))
        self.assertIs(scenes.with_appearance_scene(plan), plan)

    def test_latest_legacy_plan_can_capture_appearance_without_reprovisioning(self):
        with tempfile.TemporaryDirectory() as temp, patch.object(main, "CONFIG_PATH", Path(temp) / "missing.json"), patch.dict(os.environ, {}, clear=True):
            parent = Path(temp)
            demo = parent / "demo-20270102-080000-aabbccdd"
            demo.mkdir()
            result = result_fixture()
            result["users"] = {"student": "olg-demo-student-aabb", "teacher": "olg-demo-editingteacher-aabb"}
            plan = scenes.moodle_manifest(result)
            plan["scenes"] = [row for row in plan["scenes"] if row["id"] != "appearance"]
            manifest = demo / "demo-manifest.json"
            runner.write_json(manifest, plan)
            original = manifest.read_bytes()
            credentials.save_generated(demo, plan, "Local-Generated!123")
            with patch.object(runner, "preflight"), patch.object(runner, "provision") as provision, patch.object(
                    runner, "capture", return_value={"success": [{"id": "appearance"}], "failed": [], "skipped": []}) as capture:
                status = main.main(["--demo-screenshots", "--demo-latest", "--demo-scene", "appearance", "--demo-output", temp])
            self.assertEqual(status, 0)
            provision.assert_not_called()
            self.assertEqual(capture.call_args.kwargs["scene_ids"], ["appearance"])
            self.assertEqual(capture.call_args.kwargs["password"], "Local-Generated!123")
            upgraded = capture.call_args.args[0]
            self.assertEqual(upgraded["course_id"], plan["course_id"])
            self.assertEqual(upgraded["accounts"], plan["accounts"])
            self.assertIn("appearance", {row["id"] for row in upgraded["scenes"]})
            self.assertEqual(manifest.read_bytes(), original)
            self.assertEqual([row for row in upgraded["scenes"] if row["id"] != "appearance"], plan["scenes"])

    def test_appearance_upgrade_ignores_manifest_without_recognised_split(self):
        plan = runner.template()
        self.assertIs(scenes.with_appearance_scene(plan), plan)

    def test_arguegraph_forced_login_is_optional_not_a_failure(self):
        result = result_fixture()
        result["arguegraph_unavailable"] = "Forced login is enabled."
        plan = scenes.moodle_manifest(result)
        self.assertNotIn("arguegraph-teacher", {row["id"] for row in plan["scenes"]})
        self.assertEqual(plan["skipped"][0]["id"], "arguegraph-teacher")

    def test_site_urls_and_plan_guards(self):
        self.assertEqual(media.site_url("http://localhost/moodle", "/course/view.php?id=1"),
                         "http://localhost/moodle/course/view.php?id=1")
        for path in ["https://example.com", "//example.com", "/../admin", "/%2e%2e/admin", "/bad\\xx", None]:
            with self.subTest(path=path), self.assertRaises(ValueError):
                media.site_url("https://example.org", path)
        for base in ["http://example.org", "https://user:pass@example.org", "https://example.org/?q=1"]:
            plan = scenes.moodle_manifest(result_fixture())
            plan["base_url"] = base
            with self.assertRaises(ValueError):
                media.validate_plan(plan)
        plan = scenes.moodle_manifest(result_fixture())
        plan["scenes"][0]["id"] = "../bad"
        with self.assertRaises(ValueError):
            media.validate_plan(plan)

    def test_manual_requires_visible_browser(self):
        plan = runner.template()
        plan["scenes"][0]["steps"] = [{"action": "manual"}]
        with self.assertRaisesRegex(ValueError, "headed"):
            media.validate_plan(plan)
        media.validate_plan(plan, headed=True)

    def test_demo_cannot_write_into_converter(self):
        with tempfile.TemporaryDirectory() as temp:
            folder = Path(temp)
            args = main.parse_arguments(["--demo-questions", "--demo-output", str(folder / "output")])
            with self.assertRaisesRegex(ValueError, "outside"):
                runner.run_directory(args, {}, folder)

    @unittest.skipUnless(shutil.which("ffmpeg"), "FFmpeg not available")
    def test_ffmpeg_join(self):
        # Plain colour video only as a tool fixture, never as product media.
        with tempfile.TemporaryDirectory() as temp:
            path = Path(temp)
            clips = []
            for color in ("red", "blue"):
                clip = path / (color + ".webm")
                subprocess.run(["ffmpeg", "-hide_banner", "-loglevel", "error", "-f", "lavfi",
                                "-i", f"color=c={color}:s=160x90:r=25", "-t", "6",
                                "-c:v", "libvpx-vp9", str(clip)], check=True, timeout=30)
                clips.append(clip)
            out = media.combine_video("ffmpeg", clips, path, partial=True)
            self.assertEqual(out.name, "demo-partial.mp4")
            self.assertGreater(out.stat().st_size, 1000)

    @unittest.skipUnless(shutil.which("php"), "PHP CLI not available")
    def test_php_helper_lint(self):
        subprocess.run(["php", "-l", str(Path(runner.__file__).with_name("setup_demo.php"))], check=True)

class LocalPage(BaseHTTPRequestHandler):
    def do_GET(self):
        if self.path.startswith("/mod/mmogame/assets/avatars/"):
            if "missing" in self.path:
                self.send_error(404)
                return
            import time
            time.sleep(1.0)
            body = b'<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32"><circle cx="16" cy="16" r="15" fill="blue"/></svg>'
            self.send_response(200)
            self.send_header("Content-Type", "image/svg+xml")
            self.end_headers()
            self.wfile.write(body)
            return
        if self.path == "/mod/mmogame/slow.php":
            body = b"""<!doctype html><html><body>
            <script>setTimeout(() => {
              const img = document.createElement('img'); img.src = 'assets/avatars/cat.svg';
              img.className = 'mmogame-button-avatar'; img.onclick = () => {
                document.getElementById('ready').hidden = false; };
              document.body.prepend(img);
            }, 1200);</script>
            <div id="ready" hidden>Ready for capture</div></body></html>"""
        elif self.path == "/mod/mmogame/broken.php":
            body = b"""<!doctype html><html><body><select class="mmogame-select-split"><option>1</option></select>
              <img class="mmogame-button-avatar" src="assets/avatars/missing.svg?private=SECRET">
              <script>throw new TypeError('SECRET');</script></body></html>"""
        else:
            body = b"""<!doctype html><html><body><h1>Local browser test</h1>
          <button id="start" onclick="document.getElementById('ready').hidden=false">Start</button>
          <div id="ready" hidden>Ready for capture</div></body></html>"""
        self.send_response(200)
        self.send_header("Content-Type", "text/html")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, *_):
        pass

@unittest.skipUnless(os.environ.get("OLG_DEMO_BROWSER_TEST") == "1", "Optional installed Chromium/FFmpeg integration")
class BrowserTest(unittest.TestCase):
    def test_delayed_avatar_and_broken_asset_diagnostics(self):
        server = ThreadingHTTPServer(("127.0.0.1", 0), LocalPage)
        thread = threading.Thread(target=server.serve_forever, daemon=True)
        thread.start()
        self.addCleanup(server.server_close)
        self.addCleanup(server.shutdown)
        plan = {"schema": 1, "platform": "moodle", "synthetic": True,
                "base_url": f"http://127.0.0.1:{server.server_port}", "accounts": {}, "scenes": [
                    {"id": "slow", "label": "Delayed loaded avatar", "url": "/mod/mmogame/slow.php",
                     "ready": "#ready", "steps": [{"action": "choose-avatar", "selector": ".mmogame-button-avatar", "value": 0}]},
                    {"id": "broken", "label": "Broken avatar", "url": "/mod/mmogame/broken.php",
                     "ready": ".mmogame-select-split", "steps": [{"action": "choose-avatar", "selector": ".mmogame-button-avatar", "value": 0}]}
                ]}
        with tempfile.TemporaryDirectory() as tmp:
            out = Path(tmp) / "media"
            report = media.capture(plan, out, timeout=10,
                                   executable=os.environ.get("OLG_DEMO_BROWSER_EXECUTABLE"))
            self.assertEqual([x["id"] for x in report["success"]], ["slow"])
            self.assertEqual(len(report["failed"]), 1)
            failure = report["failed"][0]
            self.assertEqual(failure["id"], "broken")
            self.assertEqual(failure["browser"]["interface"]["avatar_broken"], 1)
            self.assertTrue(any(x.get("status") == 404 and x["resource"].endswith("/missing.svg")
                                for x in failure["browser"]["network_errors"]))
            self.assertIn("TypeError", failure["browser"]["javascript_errors"])
            self.assertNotIn("SECRET", json.dumps(report))
            self.assertFalse((out / "screenshots/broken.png").exists())

    def test_actual_png_webm_mp4_pipeline(self):
        server = ThreadingHTTPServer(("127.0.0.1", 0), LocalPage)
        thread = threading.Thread(target=server.serve_forever, daemon=True)
        thread.start()
        self.addCleanup(server.server_close)
        self.addCleanup(server.shutdown)
        plan = {"schema": 1, "platform": "wordpress", "base_url": f"http://127.0.0.1:{server.server_port}",
                "accounts": {}, "scenes": [
                    {"id": "test", "label": "Synthetic test page", "url": "/", "role": "public",
                     "ready": "#ready", "steps": [{"action": "click", "selector": "#start"}]}
                ]}
        with tempfile.TemporaryDirectory() as tmp:
            out = Path(tmp) / "media"
            report = media.capture(plan, out, screens=True, video=True,
                                   executable=os.environ.get("OLG_DEMO_BROWSER_EXECUTABLE"))
            self.assertEqual(report["failed"], [])
            captured = out / "screenshots/test.png"
            raw = out / "raw-screenshots/test.png"
            self.assertGreater(captured.stat().st_size, 1000)
            self.assertGreater(raw.stat().st_size, 1000)
            self.assertEqual(struct.unpack(">II", captured.read_bytes()[16:24]), (1920, 1152))
            self.assertEqual(struct.unpack(">II", raw.read_bytes()[16:24]), (1920, 1080))
            self.assertGreater((out / "video/test.webm").stat().st_size, 1000)
            self.assertGreater((out / "video/demo.mp4").stat().st_size, 1000)
            self.assertEqual(report["video"], "demo.mp4")
