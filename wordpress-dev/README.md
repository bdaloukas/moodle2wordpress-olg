# WordPress development files

This directory contains two current, intentionally separate groups.

| Folder | Purpose |
| --- | --- |
| `native/` | 54 reviewed native WordPress files collected from the prior release and OLG 1.11.1 reference. Plugin-relative paths; no generated/shared paths. |
| `tests/` | Native PHPUnit integration tests and guarded release runner, excluded from distributable plugin ZIPs. |

The native snapshot replaces the earlier overlapping release-specific
folders. Its files match the current arranged reference, including native
translation inputs and frontend paths. It is a **selective native snapshot**,
not a complete installable plugin. The canonical clean-build templates are
in `../ports/files/`.

## Use the native snapshot

The 1.11.1 reference retains the reviewed 1.11.0 corrections; the prior 1.10.5 release does not contain the new collaboration security changes.
If you are working with a different development tree, examine a diff and
merge any necessary native changes individually. Do not blindly overwrite
local native edits, translations, release metadata or a newer plugin.
Stop active games and back up the plugin and database before changing it.
No ordinary Python sync installs these files automatically.

For a missing or outdated list-key compatibility helper or caller, compare
the relevant paths in `native/` with the development plugin. Resolve the
dependency in the WordPress-owned code, then run `main.py --apply`.
The original PHP compatibility floor is 8.1 and the WordPress floor is 6.2.

## Install native tests

Use [tests/wordpress/README.md](tests/wordpress/README.md) to configure the
separate test environment and explicitly install the development tests.
Do not install them on a public production site. The native source code,
test files and their license notices are preserved.

For 1.12.2, install the full generated ZIP rather than only the native snapshot: MultiInput also requires generated browser scripts.
