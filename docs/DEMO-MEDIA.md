# Demonstration and promotion tools

Available in converter 3.47.3. All commands are exposed by the existing
`main.py`; they do not call the Moodle-to-WordPress synchronizer, increment
plugin versions, change the WordPress plugin files, or publish anything.

## Safety and preparation

- Use a **disposable local Moodle installation** with Octopus Learning Games
  installed (the scenario selectors are based on Moodle plugin 2027010205).
  The provisioning CLI rejects non-loopback site URLs and database hosts and requires an explicit
  `--demo-disposable` flag. Do not run against production, even if it is
  accessible through localhost.
- The script creates a fresh visible **OLG-DEMO-… course**, two fictional users
  (Demo Learner and Demo Teacher), question banks and activities in the
  chosen course category. Each run creates a new course; no overwrite or
  deletion of existing courses is attempted. If Moodle stops part-way, the
  new course may be incomplete. Inspect it using the printed course ID; remove
  it and the two fictional accounts manually when no longer needed.
- The existing local converter configuration is read, so its `source` may
  identify the Moodle installation automatically and its `php` setting can
  supply the PHP CLI executable. A bare source ZIP is not a running Moodle
  site. `--demo-root` overrides the inferred server path.
- Review all images and recordings before publication. Do not point capture
  at real learner/teacher profiles, private question banks, or real classes.
  A screenshot of even a synthetic teacher screen can expose a local URL,
  course identifier or access PIN. Do not publish an active access PIN.
- Newly provisioned Moodle demos automatically receive a unique random
  password (at least 32 characters) that passes the installed Moodle password
  policy. No prompt is needed. The generated password is saved only in
  `private-demo-accounts.bin` next to the manifest for later capture: Windows
  encrypts it with CurrentUser DPAPI; on POSIX it is a local file with mode
  0600. Keep this file private, never upload it, and delete it when no further
  captures are needed. Neither the manifest nor media contains a password or
  browser session cookies. Existing/custom account plans still need the
  local `OLG_DEMO_PASSWORD` environment variable or an interactive password.
  The environment variable also optionally overrides automatic generation.
  Standard local login forms are supported, not external SSO/MFA.

## 1. Generate questions only

```bat
python main.py --demo-questions
```

This produces three UTF-8 GIFT files: `demo-words.gift` (16 original clues and
short answers), `demo-quiz.gift` (12 science/maths questions with four options
and response-specific explanations), and `demo-all.gift` (28 total). Import
the appropriate file in Moodle or WordPress as needed. Plain words are
eligible for multiple word games; Syllable will filter/segment eligible words.

## 2. Install optional media prerequisites once

```bat
python -m pip install playwright
python -m playwright install chromium
python -m playwright install ffmpeg
```

Install FFmpeg separately and ensure `ffmpeg -version` works from the
terminal if you want MP4 video (no FFmpeg required for screenshots alone).
Alternatively use `--demo-ffmpeg C:\path\to\ffmpeg.exe`. The usual converter,
package and publication commands still require only their existing tools;
Playwright is imported solely for demo capture.

## 3. One command for everything (Moodle)

From the converter directory, with an existing valid `config.json`:

```bat
python main.py --demo-all --demo-disposable
```

If the existing source is not part of a runnable local Moodle, supply the
installation and PHP CLI explicitly:

```bat
python main.py --demo-all --demo-disposable --demo-root C:\wamp64\www\moodle --php C:\wamp64\bin\php\YOUR_PHP_VERSION\php.exe
```

Replace the example paths with your actual WAMP paths. Optionally add
`--demo-category 2` to choose another existing course category (default 1).
Browser and FFmpeg prerequisites are checked before provisioning.

Output goes in a unique sibling `olg-demo-output\demo-YYYYMMDD-HHMMSS-…`
directory (not inside the converter or either plugin). Choose a different
private parent via `--demo-output`.

The provisioner selects the question-bank context appropriate to Moodle 4.5
or 5.x (Moodle 5.x uses new course shared question-bank activities). It imports
original GIFT content through Moodle's import API, not direct question-table
inserts. The captured UI is the real installed plugin, not mockups:
- each of the eight independent games;
- two and four individual Quiz Split seats in separate activities;
- a dedicated pre-game appearance screenshot showing the shared palette and
  individual avatar choices for two pupils, without starting gameplay;
- different real in-game palettes and avatars, chosen from the installed
  game's actual interface, preferring previously unused choices and visibly
  distinct palette colors where the installed catalog provides them;
- the optional MultiInput toolbar, and a synthetic incorrect answer's
  explanatory feedback;
- three-player Majority and two-player Unanimity voting, teacher management and initial ArgueGraph
  management (not a fabricated multi-station ArgueGraph session). ArgueGraph
  is skipped with an explicit reason when the installed site's forced-login
  or proxy policy prevents its GUID access; global settings are not changed.

`media/raw-screenshots/*.png` contains original 1920×1080 browser captures.
`media/screenshots/*.png` contains the same real gameplay images with a
72-pixel English caption strip appended below (1920×1152), covering none
of the interface. Each image's caption describes the demonstrated game or
feature, and the original remains available for other layouts.
`media/video/*.webm` are individual browser recordings; the combined
`media/video/demo.mp4` is a silent 1280×720 sequence of real recordings,
five seconds per successful clip. Failed scenes produce a nonzero exit
status and are named in `media/report.json`; a video assembled from only
successful scenes is named `demo-partial.mp4`. `captions.txt` lists the
successful screenshots in promotion order. A valid PNG is retained even
when a later video action for that scene fails. Check the report before
choosing the images or publishing; no upload is performed automatically.
The report is updated after each scene, including failure stages and failed
step details. Local synthetic game pages that fail can leave a diagnostic
PNG in `media/diagnostics/`; those are not promotional screenshots and must
not be published. Successful screenshots appear as each scene completes.

## 4. Reuse an existing demo / capture a subset

For a slow local Moodle or an incomplete/blank game, first retry one scene
using the previously created synthetic course. This does not create another
course or user, and the saved local account credential is reused.

```bat
python main.py --demo-screenshots --demo-latest --demo-scene quiz-split-2 --demo-headed
```

If it succeeds, capture all screenshots using:

```bat
python main.py --demo-screenshots --demo-latest
```

To generate only the new palette and avatar selection screenshot, without
rerunning the other scenes:

```bat
python main.py --demo-screenshots --demo-latest --demo-scene appearance
```

The `appearance.png` image shows the actual two-player Quiz Split selection
screen, with a palette and different avatars selected. The screenshot is
taken before the start button is pressed. Compatible earlier generated local
Moodle manifests are extended in memory, leaving their saved files and
credentials unchanged.

`--demo-latest` searches the usual output parent (or a supplied
`--demo-output`) for the newest generated local Moodle manifest. It requires
the corresponding protected credential (or a locally set password override);
it never silently creates another course. Previously played collaborative
sessions can have their own restart/resume restrictions: if they cannot be
resumed, keep the earlier images or use a new disposable demo course.
The browser navigation and action
timeouts default to 120 seconds; use `--demo-timeout 180` for particularly
slow servers (allowed range 10–300 seconds). No video recorder is needed for
these screenshot-only commands. If a failure persists, inspect
`media/report.json`: the `browser` field includes local HTTP/resource
failures, pending requests, JavaScript error types, console-error counts,
and avatar/interface counters when the renderer is responsive. For named
native game services it records only the service's error flag and avatar or
palette counts, not the actual response body. It omits HTTP query strings,
raw error messages and account credentials.
Review and share only the synthetic diagnostic report/images, never the
private credential file.


```bat
python main.py --demo-setup --demo-disposable
python main.py --demo-screenshots --demo-manifest C:\path\to\demo-manifest.json
python main.py --demo-video --demo-manifest C:\path\to\demo-manifest.json
python main.py --demo-screenshots --demo-manifest C:\path\to\demo-manifest.json --demo-scene quiz-split-2 --demo-scene quiz-split-4
```

The first command prints the folder containing the manifest. The later
commands use that manifest and automatically recover the generated credential
on the same Windows account/computer (or in the same private POSIX directory).
Capture can
advance gameplay in the synthetic course; for a pristine round, create a
new disposable demo. The video and screenshot actions are separate so
that FFmpeg is optional. Add `--demo-headed` to observe the browser.
`--demo-browser-executable` can select an installed Chromium executable.

## 5. WordPress captures

```bat
python main.py --demo-template
```

This writes `wordpress-manifest.example.json`. Copy it outside the
project, set the actual **disposable WordPress site's** root URL, optionally
set synthetic user names, and replace the example page ID and selector. Add
a scene for every game page you want to capture. Existing WordPress game
pages are required: this version does **not** automatically provision
WordPress activities. Import the generated GIFT files in the WordPress
question bank and create your demo sessions first.

```bat
python main.py --demo-screenshots --demo-manifest C:\path\to\wordpress-demo.json
python main.py --demo-video --demo-manifest C:\path\to\wordpress-demo.json
```

For WordPress screenshots, the output also includes a staging
`wordpress-assets/` folder containing numbered `screenshot-N.png` files
and a matching readme Screenshots section. These are for review, not
automatic SVN publication.

### Manifest scene syntax

```json
{
  "schema": 1,
  "platform": "wordpress",
  "base_url": "http://localhost/wordpress",
  "accounts": {},
  "scenes": [
    {
      "id": "quiz-demo",
      "label": "Quiz on a shared screen",
      "role": "public",
      "url": "/?page_id=123",
      "steps": [
        {"action": "click", "selector": "#replace-with-real-start-button"},
        {"action": "wait", "selector": "#replace-with-real-game-marker"}
      ],
      "ready": "#replace-with-real-game-marker",
      "shots": []
    }
  ]
}
```

Each `url` is relative to the configured site root (including its subdirectory
if present); no external document navigation is permitted. `ready` is a
real, visible semantic/UI selector, not merely `body`: capture is blocked
when it does not appear. `role` is public, student or teacher; nonpublic
roles require a username in `accounts`. The `steps` are performed before
the screenshot; `shots` are additional actions only in video. Supported
actions are click, wait, fill, select, count, pause (milliseconds), open-details,
close-details and manual. The built-in Moodle scenes also use a guarded start,
a synthetic-question-only wrong-answer action, and choose-avatar, choose-palette
and choose-option actions to select genuine available appearance controls.
Collaborative captures use the native fullscreen control where supported.
If a site provides few choices, available options may be reused. The optional prepare array
allows separate role/page steps before capture, with the same site boundary.

## 6. MultiInput hardware demonstration

Automatic captures show the genuine optional setup/download interface and
real independent seats. They cannot demonstrate two physical mice or
keyboards, because Playwright does not provide the Windows native raw-input
hardware transport and its fresh Chromium context does not inherit your
extension installation. No fake pointers or synthesized native events
are inserted.

For an authentic image/clip of independently moving cursors, use an actual
Windows computer with Chrome/Edge, the installed OLG MultiInput companion
and two physical devices. Complete assignment, move both cursors, and
capture that real window with your ordinary Windows screenshot/recording
tool; after Esc you can capture the restore action as well. A custom headed
scene can pause for manual interaction on the test browser, but that still
does not install the native companion. Do not claim hardware support from
the automated images alone.

## Validation boundary

The converter's regression suite covers routing, GIFT content, manifest
validation, path guards and credential handling. The optional browser
integration smoke test can be enabled on a machine with Chromium and
FFmpeg:

```bat
set OLG_DEMO_BROWSER_TEST=1
python -m unittest discover -s tests -p test_demo.py -v
```

It exercises local screenshot/WebM/MP4 output on a small synthetic test page
(not a gameplay test). The PHP lint test runs when PHP CLI is available.
The provisioning flow and real game captures are tested on a disposable
Moodle installation; consult the release validation record for the tested
versions and limitations. Always inspect the files generated on your site
before publication.
