"""Public demo actions, isolated from the converter build and release workflows."""
from __future__ import annotations

import getpass
import json
import os
from pathlib import Path
import secrets
import subprocess
import sys
from datetime import datetime, timezone

from .questions import write_questions, WORDS, QUIZ
from .scenes import moodle_manifest, with_appearance_scene, wordpress_manifest, with_wordpress_hangman_scene
from .media import capture, validate_plan, preflight, DEFAULT_TIMEOUT
from . import credentials

DEMO_ACTIONS = ("demo_questions", "demo_setup", "demo_screenshots", "demo_video", "demo_all", "demo_template")

def is_demo(args):
    return any(getattr(args, name, False) for name in DEMO_ACTIONS)

def add_arguments(parser, actions):
    for flag, help_text in (
        ("questions", "Generate synthetic GIFT question banks"),
        ("setup", "Provision a fresh demonstration course on a disposable local Moodle"),
        ("screenshots", "Capture real screenshots from a demo manifest"),
        ("video", "Record real browser clips and combine into an MP4"),
        ("all", "Generate questions, provision a demo course, capture PNGs and MP4"),
        ("template", "Write an editable WordPress capture manifest example"),
    ):
        actions.add_argument("--demo-" + flag, action="store_true", help=help_text)
    parser.add_argument("--demo-output", type=Path, help="Parent for private demo runs (default: sibling olg-demo-output)")
    parser.add_argument("--demo-platform", choices=("moodle","wordpress"), default="moodle", help="Platform to provision or reuse (default: moodle)")
    parser.add_argument("--demo-root", type=Path, help="Local installation: Moodle config.php or WordPress wp-load.php / wp-config.php")
    parser.add_argument("--demo-category", type=int, default=1, help="Existing Moodle course category ID (default: 1)")
    parser.add_argument("--demo-disposable", action="store_true", help="Explicit consent to create synthetic course and accounts on disposable loopback Moodle")
    parser.add_argument("--demo-manifest", type=Path, help="Manifest from --demo-setup or a custom capture plan")
    parser.add_argument("--demo-latest", action="store_true", help="Reuse the latest generated local Moodle demo in the output parent")
    parser.add_argument("--demo-timeout", type=int, default=DEFAULT_TIMEOUT, help="Browser navigation/action timeout in seconds (10–300; default: %(default)s)")
    parser.add_argument("--demo-scene", action="append", default=[], help="Capture only this scene ID (repeatable)")
    parser.add_argument("--demo-headed", action="store_true", help="Show the Chromium window (required for manual hardware scenes)")
    parser.add_argument("--demo-browser-executable", help="Optional installed Chromium executable path")
    parser.add_argument("--demo-ffmpeg", default="ffmpeg", help="FFmpeg executable for MP4 (default: ffmpeg)")

def write_json(path, value):
    path.write_text(json.dumps(value, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")

def resolve_moodle_root(explicit, source):
    if explicit is not None:
        root = explicit.resolve()
        if (root / "config.php").is_file():
            return root
        raise ValueError("--demo-root must contain Moodle config.php.")
    if source:
        p = Path(source).resolve()
        for candidate in (p, *p.parents):
            if (candidate / "config.php").is_file() and (
                    (candidate / "lib" / "moodlelib.php").is_file()
                    or (candidate / "public" / "lib" / "moodlelib.php").is_file()):
                return candidate
    raise ValueError("Provide --demo-root pointing to your disposable local Moodle installation.")

def run_directory(args, config, project, moodle_root=None):
    parent = (args.demo_output or (project.parent / "olg-demo-output")).resolve()
    for path in (project, config.get("source"), config.get("target"), args.demo_root, moodle_root):
        if path:
            protected = Path(path).resolve()
            if parent == protected or parent.is_relative_to(protected):
                raise ValueError("Keep demo output outside converter and plugin/Moodle source directories.")
    parent.mkdir(parents=True, exist_ok=True)
    name = datetime.now(timezone.utc).strftime("demo-%Y%m%d-%H%M%S-") + secrets.token_hex(4)
    output = parent / name
    output.mkdir()
    return output

def latest_manifest(parent, platform="moodle"):
    """Reuse only a locally generated synthetic Moodle plan, never arbitrary plans."""
    paths = []
    for path in Path(parent).glob("demo-*/demo-manifest.json"):
        if (path.is_symlink() or path.parent.is_symlink() or not path.is_file()
                or not path.resolve().is_relative_to(Path(parent).resolve())):
            continue
        try:
            plan = json.loads(path.read_text(encoding="utf-8-sig"))
            validate_plan(plan, headed=True)
            if plan.get("platform")==platform and (credentials._generated_demo(plan) or generated_wordpress(plan)):
                paths.append(path)
        except (OSError, ValueError, KeyError, TypeError):
            continue
    if not paths:
        raise ValueError("No previous generated local demo for this platform found; pass --demo-manifest or create one with --demo-setup.")
    newest = max(paths, key=lambda path: (path.stat().st_mtime_ns, path.parent.name))
    # Do not silently capture an older course or ask for an unknown password.
    if platform=="moodle" and not (newest.parent / credentials.FILENAME).is_file() and not os.environ.get("OLG_DEMO_PASSWORD"):
        raise ValueError("The latest demo has no saved generated credential; use --demo-manifest with its password or create a fresh demo.")
    return newest

def password_for(required=True, plan=None, manifest=None):
    if not required:
        return None
    password = os.environ.get("OLG_DEMO_PASSWORD")
    if password is None and plan and manifest:
        password = credentials.load_generated(manifest.parent, plan)
    if password is None:
        if not sys.stdin.isatty():
            raise ValueError("Set OLG_DEMO_PASSWORD locally or run interactively for a synthetic account password.")
        password = getpass.getpass("Synthetic demo account password (not saved): ")
    if len(password) < 12:
        raise ValueError("Use a synthetic password of at least 12 characters.")
    return password

def provision(root, output, category, php, password):
    if category <= 0:
        raise ValueError("--demo-category must be a positive existing category ID.")
    qdir = output / "questions"
    write_questions(qdir)
    request = {
        "disposable": True, "root": str(root), "category": category,
        "token": secrets.token_hex(6), "password": password,
        "gift": {key: str(qdir / f"demo-{key}.gift") for key in ("words", "quiz", "all")},
    }
    script = Path(__file__).with_name("setup_demo.php")
    # Pass credentials through stdin, not command line / config / output files.
    try:
        result = subprocess.run([php, str(script)], input=json.dumps(request), encoding="utf-8",
                                errors="replace", capture_output=True, timeout=300)
    except subprocess.TimeoutExpired as exc:
        raise RuntimeError("Demo setup timed out; inspect the local Moodle site before running again.") from exc
    # The helper reports only progress and controlled errors. Never print raw PHP
    # stdout (it could include a config warning or a local path).
    if result.returncode:
        # Keep the new course ID if the controlled helper reported one.
        for line in result.stderr.splitlines():
            if line.startswith("Created demonstration course: "):
                print(line)
            if line.startswith("Demo setup stopped: "):
                print(line.replace(password, "[redacted]") if password else line, file=sys.stderr)
        raise ValueError("Demo provisioning failed; inspect the disposable course if one was created. No automatic deletion.")
    lines = [line for line in result.stdout.splitlines() if line.startswith("OLG_DEMO_RESULT=")]
    if len(lines) != 1:
        raise ValueError("The Moodle helper did not return a valid result. Inspect the disposable Moodle site.")
    result = json.loads(lines[0].split("=", 1)[1])
    generated = result.pop("generated_password", None)
    if password is None:
        if not isinstance(generated, str) or len(generated) < 12:
            raise RuntimeError("The local setup did not return its generated synthetic account credential.")
        password = generated
    plan = moodle_manifest(result)
    validate_plan(plan)
    write_json(output / "demo-manifest.json", plan)
    if generated:
        try:
            credentials.save_generated(output, plan, generated)
        except (OSError, ValueError):
            print("Warning: generated credential could not be saved privately; current capture can continue.", file=sys.stderr)
    print("New demo course:", plan["course_id"], flush=True)
    return plan, password

def resolve_wordpress_root(explicit):
    if explicit is None:
        raise ValueError("Provide --demo-root pointing to your disposable local WordPress installation.")
    root=explicit.resolve()
    if not (root/"wp-load.php").is_file() or not (root/"wp-config.php").is_file():
        raise ValueError("--demo-root must contain wp-load.php and wp-config.php.")
    return root

def generated_wordpress(plan):
    from .media import wordpress_generated
    return wordpress_generated(plan)

def provision_wordpress(root, output, php):
    write_questions(output/"questions")
    req={"disposable":True,"root":str(root),"token":secrets.token_hex(6),"words":WORDS,"quiz":QUIZ}
    script=Path(__file__).with_name("setup_wordpress.php")
    try:
        proc=subprocess.run([php,str(script)],input=json.dumps(req),encoding="utf-8",errors="replace",
                            capture_output=True,timeout=300)
    except subprocess.TimeoutExpired as exc:
        raise RuntimeError("WordPress demo setup timed out; inspect the local site before retrying.") from exc
    for line in proc.stderr.splitlines():
        if line.startswith(("Created demonstration page: ","Demo setup stopped: ")):
            print(line,flush=True)
    lines=[line for line in proc.stdout.splitlines() if line.startswith("OLG_DEMO_RESULT=")]
    if proc.returncode or len(lines)!=1:
        raise ValueError("WordPress demo provisioning failed. No automatic deletion; inspect new local pages.")
    plan=wordpress_manifest(json.loads(lines[0].split("=",1)[1]))
    validate_plan(plan)
    # This file contains local, synthetic station credentials only. Never publish it or
    # include it in the gallery/ZIP. No WordPress account password is created or used.
    path=output/"demo-manifest.json"
    fd=os.open(path,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600)
    with os.fdopen(fd,"w",encoding="utf-8") as f: json.dump(plan,f,ensure_ascii=False,indent=2)
    return plan

def template():
    return {
        "schema": 1, "platform": "wordpress", "base_url": "http://localhost/wordpress",
        "accounts": {}, "scenes": [
            {"id": "wordpress-demo", "label": "WordPress educational game",
             "url": "/?page_id=REPLACE_WITH_DEMO_PAGE_ID", "role": "public",
             "steps": [], "ready": "REPLACE_WITH_ACTUAL_GAME_SELECTOR", "shots": []}
        ],
    }

def run(args, config, project):
    setup = args.demo_setup or args.demo_all
    browser = args.demo_screenshots or args.demo_video or args.demo_all
    video = args.demo_video or args.demo_all
    if setup and not args.demo_disposable:
        raise ValueError("Demo provisioning requires --demo-disposable; only use a disposable loopback installation.")
    if args.demo_all and args.demo_scene:
        raise ValueError("Create the demo first with --demo-setup, then select scene IDs using capture actions.")
    if not 10 <= args.demo_timeout <= 300:
        raise ValueError("--demo-timeout must be between 10 and 300 seconds.")
    if args.demo_latest:
        if setup or not browser or args.demo_manifest:
            raise ValueError("--demo-latest requires a capture action without --demo-manifest or provisioning.")
        args.demo_manifest = latest_manifest((args.demo_output or (project.parent / "olg-demo-output")).resolve(), args.demo_platform)
        print("Reusing demo manifest:", args.demo_manifest, flush=True)
    if setup and args.demo_manifest:
        raise ValueError("Provisioning creates its own manifest; do not provide --demo-manifest.")
    if browser and not setup and not args.demo_manifest:
        raise ValueError("Provide --demo-manifest from --demo-setup, or use --demo-all on a disposable installation.")
    if args.demo_manifest and not browser:
        raise ValueError("--demo-manifest requires a capture action.")
    if args.demo_scene and not browser:
        raise ValueError("--demo-scene requires a capture action.")
    root = (resolve_wordpress_root(args.demo_root) if args.demo_platform=="wordpress" else resolve_moodle_root(args.demo_root, config.get("source"))) if setup else None
    plan = None if setup else (json.loads(args.demo_manifest.read_text(encoding="utf-8-sig"))
                               if browser else None)
    if plan:
        validate_plan(plan, args.demo_headed)
        if credentials._generated_demo(plan):
            # Upgrade only generated local plans in memory. Keep the saved
            # manifest and its private credential untouched.
            plan = with_appearance_scene(plan)
            validate_plan(plan, args.demo_headed)
        elif generated_wordpress(plan):
            # Repair the known old Hangman gate without modifying saved data.
            plan = with_wordpress_hangman_scene(plan)
            validate_plan(plan, args.demo_headed)
        ids = {r["id"] for r in plan["scenes"]}
        if not set(args.demo_scene) <= ids:
            raise ValueError("Unknown demo scene ID.")
    if browser:
        preflight(args.demo_headed, args.demo_browser_executable, video, args.demo_ffmpeg)
    # For newly generated Moodle demos, let Moodle create a policy-valid
    # random credential. No interactive input is needed.
    password = os.environ.get("OLG_DEMO_PASSWORD") if setup else password_for(bool(plan and plan.get("accounts")), plan, args.demo_manifest)
    output = run_directory(args, config, project, root)
    print("Demo output:", output, flush=True)
    if args.demo_template:
        write_json(output / "wordpress-manifest.example.json", template())
        return 0
    if args.demo_questions:
        print(json.dumps(write_questions(output / "questions"), ensure_ascii=False))
        return 0
    if setup:
        if args.demo_platform=="wordpress":
            plan, password = provision_wordpress(root, output, config["php"]), None
        else:
            plan, password = provision(root, output, args.demo_category, config["php"], password)
    if browser:
        for omitted in plan.get("skipped", []):
            print(f'Skipped optional scene: {omitted["id"]} — {omitted["reason"]}', flush=True)
        report = capture(plan, output / "media", password=password,
                         screens=args.demo_screenshots or args.demo_all, video=video,
                         headed=args.demo_headed, executable=args.demo_browser_executable,
                         ffmpeg=args.demo_ffmpeg, scene_ids=args.demo_scene, timeout=args.demo_timeout)
        print(f'Capture finished: {len(report["success"])} scene(s) with media, {len(report["failed"])} failure(s), {len(report["skipped"])} skipped optional scene(s).')
        print("Report:", output / "media" / "report.json")
        return int(bool(report["failed"]))
    return 0
