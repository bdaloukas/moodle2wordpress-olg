#!/usr/bin/env python3
"""Synchronize Moodle mmoGame with WordPress Octopus Learning Games (OLG)."""
from __future__ import annotations

import argparse
import json
import os
from pathlib import Path
import sys
import subprocess

from olg.bridge_config import DEFAULTS
from olg.source_sync import Sync, restore, VERSION
from olg.ownership import require_layout, kind
from olg.bridge_common import snapshot, safe_path
from olg.build_package import build_package, package_workspace
from olg.release_audit import audit_package
from olg.svn_release import run_release
from olg.svn_readme import run_readme
from olg.github_release import run_github, github_status
from olg.demo import runner as demo

PROJECT_ROOT = Path(__file__).resolve().parent
CONFIG_PATH = PROJECT_ROOT / "config.json"
OPTION_NAMES = ("source", "target", "output", "php", "node")
SVN_OPTION_NAMES = ("svn", "svn_username", "svn_work_dir")
GITHUB_OPTION_NAMES = ("git", "gh", "github_repo", "github_branch", "github_work_dir")


def parse_arguments(argv=None):
    """Expose the single supported entry point for synchronization."""
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--version", action="version", version=VERSION)
    action = parser.add_mutually_exclusive_group()
    action.add_argument(
        "--check", action="store_true",
        help="Plan and test without changing WordPress (default)",
    )
    action.add_argument(
        "--apply", action="store_true",
        help="Plan, test, back up and apply in one run",
    )
    action.add_argument("--inventory", action="store_true", help="List installed files by ownership")
    action.add_argument("--ownership", metavar="PATH", help="Show ownership of one installed plugin-relative file")
    action.add_argument("--build", action="store_true", help="Build and validate a full ZIP from the official 1.0.3 release, without installing")
    action.add_argument("--package", action="store_true", help="Package the current migrated WordPress workspace, including local native edits")
    action.add_argument("--wp-tests", action="store_true", help="Run the installed native WordPress release gate (Windows; explicit disposable DB opt-in required)")
    action.add_argument("--svn-preview", nargs="?", const="", metavar="ZIP", help="Preview SVN release; omit ZIP to create a checked package from the workspace")
    action.add_argument("--publish", nargs="?", const="", metavar="ZIP", help="Publish via SVN after preview and exact interactive confirmation; omit ZIP to package workspace")
    action.add_argument("--readme-preview", nargs="?", const="", metavar="FILE", help="Preview only readme.txt changes for the active published SVN release")
    action.add_argument("--readme-publish", nargs="?", const="", metavar="FILE", help="Publish only readme.txt changes after a matching preview and interactive confirmation")
    action.add_argument("--github-preview", nargs="?", const="", metavar="ZIP",
                        help="Preview publishing the complete converter snapshot to GitHub; omit ZIP to use this project")
    action.add_argument("--github-publish", nargs="?", const="", metavar="ZIP",
                        help="Test and publish the reviewed converter snapshot after interactive confirmation")
    action.add_argument("--github-status", action="store_true",
                        help="Inspect GitHub Actions for the configured branch's exact current commit")
    action.add_argument("--verify-package", type=Path, metavar="ZIP", help="Audit a distributable ZIP without configuration or installation")
    action.add_argument(
        "--restore", type=Path, metavar="BACKUP",
        help="Restore a completed file-only backup",
    )
    action.add_argument("--multiinput-package", action="store_true", help="Build a separate Windows MultiInput source and installer ZIP")
    demo.add_arguments(parser, action)
    parser.add_argument(
        "--config", type=Path,
        help="Configuration file (default: config.json next to main.py)",
    )
    for name in OPTION_NAMES:
        parser.add_argument("--" + name)
    for name in SVN_OPTION_NAMES + GITHUB_OPTION_NAMES:
        parser.add_argument("--" + name.replace("_", "-"))
    parser.add_argument("--github-message", help="Commit message for a GitHub preview/publication")
    parser.add_argument("--github-plan", metavar="SHA256",
                        help="Require a previously reviewed GitHub plan digest before publishing")
    parser.add_argument("--readme-plan", metavar="SHA256", help="Required preview digest for --readme-publish")
    args = parser.parse_args(argv)
    if args.github_message is not None and args.github_preview is None and args.github_publish is None:
        parser.error("--github-message requires --github-preview or --github-publish")
    if args.github_plan is not None and args.github_publish is None:
        parser.error("--github-plan requires --github-publish")
    if args.readme_plan is not None and args.readme_publish is None:
        parser.error("--readme-plan requires --readme-publish")
    if args.readme_publish is not None and not args.readme_plan:
        parser.error("--readme-publish requires --readme-plan from --readme-preview")
    return args


def load_config(args):
    """Merge defaults, JSON configuration and explicit command-line overrides."""
    config = DEFAULTS.copy()
    config.update(dict.fromkeys(SVN_OPTION_NAMES + GITHUB_OPTION_NAMES))
    config_path = args.config if args.config is not None else CONFIG_PATH
    if args.config is not None or config_path.exists():
        value = json.loads(config_path.read_text(encoding="utf-8-sig"))
        if not isinstance(value, dict):
            raise ValueError("config.json must contain a JSON object.")
        unknown = set(value) - set(config)
        if unknown:
            raise ValueError(f"Unknown config keys: {sorted(unknown)}")
        config.update(value)
    for name in OPTION_NAMES + SVN_OPTION_NAMES + GITHUB_OPTION_NAMES:
        value = getattr(args, name)
        if value is not None:
            config[name] = value
    explicit_zip = bool(args.svn_preview or args.publish)
    github_action = args.github_preview is not None or args.github_publish is not None or args.github_status
    readme_action = args.readme_preview is not None or args.readme_publish is not None
    required = () if explicit_zip or github_action or readme_action or demo.is_demo(args) else (("source", "output") if args.build else
        (("target",) if args.inventory or args.ownership is not None or args.wp_tests else ("source", "target", "output")))
    for name in SVN_OPTION_NAMES + GITHUB_OPTION_NAMES:
        if config[name] is not None and (not isinstance(config[name], str) or not config[name].strip()):
            raise ValueError(f"Configuration option {name!r} must be a nonempty string or null.")
    for name in required:
        if not isinstance(config[name], str) or not config[name].strip():
            raise ValueError(f"Provide {name} in config.json or command arguments.")
    for name in ("php", "node"):
        if not config[name]:
            config[name] = DEFAULTS[name]
        if not isinstance(config[name], str):
            raise ValueError(f"Configuration option {name!r} must be a command or path.")
    return config


def run_native_tests(config):
    """Delegate to the existing guarded WAMP runner without changing credentials or flags."""
    if os.name != "nt":
        raise ValueError("--wp-tests requires the Windows release test runner.")
    for name in ("OLG_RUN_WP_TESTS", "OLG_RUN_WP_UPGRADE_TESTS"):
        if os.environ.get(name) != "1":
            raise ValueError(f"Set {name}=1 explicitly for the disposable test database.")
    target = Path(config["target"]).resolve()
    require_layout(target)
    runner = target / "tests" / "wordpress" / "run-release-tests.cmd"
    if not runner.is_file():
        raise ValueError("Install wordpress-dev/tests into the development plugin first; native release runner not found.")
    return subprocess.run(["cmd.exe", "/d", "/c", r"tests\wordpress\run-release-tests.cmd"], cwd=target, check=False).returncode


def main(argv=None):
    args = parse_arguments(argv)
    if args.multiinput_package:
        from olg.multiinput_companion import package
        print(package(PROJECT_ROOT, args.output or PROJECT_ROOT.parent / "olg-multiinput-release"))
        return 0
    if args.restore:
        print(json.dumps(restore(args.restore), ensure_ascii=False))
        return 0

    if args.verify_package is not None:
        summary = audit_package(args.verify_package)
        print(json.dumps(summary, ensure_ascii=False, indent=2))
        print("BLOCKED: package audit failed." if summary["blockers"] else "PACKAGE AUDIT COMPLETE; no files changed.")
        return int(bool(summary["blockers"]))

    # Refuse noninteractive publishing before any build or SVN action.
    if args.publish is not None and not (sys.stdin.isatty() and sys.stdout.isatty() and sys.stderr.isatty()):
        print("BLOCKED: --publish requires an interactive terminal.", file=sys.stderr)
        return 2
    if args.github_publish is not None and not (sys.stdin.isatty() and sys.stdout.isatty() and sys.stderr.isatty()):
        print("BLOCKED: --github-publish requires an interactive terminal.", file=sys.stderr)
        return 2
    if args.readme_publish is not None and not (sys.stdin.isatty() and sys.stdout.isatty() and sys.stderr.isatty()):
        print("BLOCKED: --readme-publish requires an interactive terminal.", file=sys.stderr)
        return 2
    config = load_config(args)
    if demo.is_demo(args):
        return demo.run(args, config, PROJECT_ROOT)
    if args.readme_preview is not None or args.readme_publish is not None:
        requested = args.readme_publish if args.readme_publish is not None else args.readme_preview
        return run_readme(Path(requested) if requested else PROJECT_ROOT / "ports" / "files" / "readme.txt",
                          publish=args.readme_publish is not None,
                          svn_executable=config.get("svn"), username=config.get("svn_username"),
                          work_dir=config.get("svn_work_dir"), expected_plan=args.readme_plan)
    if args.github_status:
        return github_status(source_root=PROJECT_ROOT, git_executable=config.get("git"),
                             gh_executable=config.get("gh"), repo=config.get("github_repo"),
                             branch=config.get("github_branch"))
    if args.github_preview is not None or args.github_publish is not None:
        requested = args.github_publish if args.github_publish is not None else args.github_preview
        return run_github(Path(requested) if requested else None, publish=args.github_publish is not None,
                          source_root=PROJECT_ROOT, git_executable=config.get("git"), repo=config.get("github_repo"),
                          branch=config.get("github_branch"), work_dir=config.get("github_work_dir"),
                          message=args.github_message, expected_plan=args.github_plan)
    if args.wp_tests:
        return run_native_tests(config)
    if args.svn_preview is not None or args.publish is not None:
        requested = args.publish if args.publish is not None else args.svn_preview
        if requested:
            package = Path(requested)
        else:
            summary = package_workspace(*(config[name] for name in OPTION_NAMES))
            print(json.dumps(summary, ensure_ascii=False, indent=2))
            if summary["blockers"]:
                print("BLOCKED: package not created; SVN not contacted.", file=sys.stderr)
                return 1
            package = Path(summary["package"])
        return run_release(package, publish=args.publish is not None,
            svn_executable=config.get("svn"), username=config.get("svn_username"),
            work_dir=config.get("svn_work_dir"))
    if args.inventory or args.ownership is not None:
        target = Path(config["target"]).resolve()
        require_layout(target)
        if args.ownership is not None:
            rel = args.ownership.replace("\\","/")
            if not safe_path(target,rel).is_file():
                raise ValueError(f"No installed plugin file: {rel}")
            owner = kind(rel)
            print(json.dumps({"path":rel,"ownership":owner,"editable":owner=="wordpress",
                              "origin":rel.removeprefix("shared/") if owner=="shared" else None},ensure_ascii=False,indent=2))
        else:
            groups = {}
            for rel in sorted(snapshot(target)):
                groups.setdefault(kind(rel),[]).append(rel)
            print(json.dumps({"counts":{k:len(v) for k,v in groups.items()},"files":groups},ensure_ascii=False,indent=2))
        return 0
    if args.build or args.package:
        summary = (build_package(config["source"],config["output"],config["php"],config["node"]) if args.build
                   else package_workspace(*(config[name] for name in OPTION_NAMES)))
        print(json.dumps(summary,ensure_ascii=False,indent=2))
        print("BLOCKED: package not created" if summary["blockers"] else "BUILD COMPLETE; no live plugin files changed.")
        return int(bool(summary["blockers"]))
    sync = Sync(*(config[name] for name in OPTION_NAMES))
    sync.build().check()
    summary = sync.report()
    if args.apply and not sync.blockers:
        try:
            backup = sync.apply()
        except (OSError, ValueError, RuntimeError) as exc:
            sync.blockers.append(f"Deployment failed: {exc}")
            recovery = sync.run / "backup"
            summary = sync.report(backup=recovery if (recovery / "manifest.json").is_file() else None)
            print(json.dumps(summary, ensure_ascii=False, indent=2))
            print("APPLY FAILED: read REPORT.md and any recovery instructions; do not assume completion.",
                  file=sys.stderr)
            return 1
        summary = sync.report(applied=True, backup=backup)

    print(json.dumps(summary, ensure_ascii=False, indent=2))
    if sync.blockers:
        print("BLOCKED: No plugin files changed.", file=sys.stderr)
        return 1
    print("APPLIED" if args.apply else "CHECK COMPLETE; no plugin files changed.")
    return 0


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except (OSError, ValueError, RuntimeError) as exc:
        print(f"ERROR: {exc}", file=sys.stderr)
        raise SystemExit(1)
