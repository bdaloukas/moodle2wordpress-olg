"""Generate capture plans from Moodle activities created by setup_demo.php."""
from urllib.parse import urlencode

def action(kind, selector=None, **options):
    return {"action": kind, **({"selector": selector} if selector else {}), **options}

def wait(selector):
    return action("wait", selector)

def click(selector):
    return action("click", selector)

def scene(name, label, url, ready, steps=(), *, role="student", prepare=(), shots=()):
    return {"id": name, "label": label, "url": url, "role": role, "ready": ready,
            "steps": list(steps), "prepare": list(prepare), "shots": list(shots)}

def split_gate_steps(count, offset):
    """Select the native shared palette and a different avatar for each seat."""
    return [action("select", ".mmogame-select-split", value=str(count)),
            action("count", "#mmogame-legacy-root .mmogame-area > .mmogame-split", value=count),
            action("choose-palette", ".mmogame_color", value=offset),
            *[action("choose-avatar", f"#mmogame-legacy-root .mmogame-area > .mmogame-split:nth-child({i}) .mmogame-button-avatar",
                     value=offset + i) for i in range(1, count + 1)]]


def with_appearance_scene(plan):
    """Add the new pre-game image to a compatible generated plan, without
    changing its course, account binding, other scenes or persisted manifest.
    The caller only invokes this on generated Moodle demo plans.
    """
    rows = plan["scenes"]
    if any(row["id"] == "appearance" for row in rows):
        return plan
    source = next((row for row in rows if row["id"] == "quiz-split-2"
                   and row.get("role") == "student"
                   and row.get("url", "").startswith("/mod/mmogame/view.php?id=")
                   and action("select", ".mmogame-select-split", value="2") in row.get("steps", [])), None)
    if source is None:
        return plan
    # Deliberately stop at the selection gate. Never click the start image
    # or initiate a round simply to capture the appearance interface.
    appearance = scene("appearance",
                       "Personalization – Choose a shared color palette and individual avatars before play",
                       source["url"], ".mmogame-button-run",
                       split_gate_steps(2, 12), prepare=source.get("prepare", []))
    insert_at = next((i + 1 for i, row in enumerate(rows) if row["id"] == "quiz-split-4"),
                     rows.index(source) + 1)
    return dict(plan, scenes=[*rows[:insert_at], appearance, *rows[insert_at:]])


def moodle_manifest(result):
    base = result["base_url"].rstrip("/")
    games = result["games"]
    def url(key):
        return "/mod/mmogame/view.php?" + urlencode({"id": games[key]["cmid"]})
    def teacher_prepare(key, selectors):
        return [{"url": url(key), "role": "teacher", "steps": [action("start", selectors=selectors)]}]
    # State 1 is active for legacy teaching controls. Other games expose a
    # standard Moodle form whose action is the native game's state1 command.
    def starter(key):
        if games[key].get("started") is True:
            return []
        game = key.split("-")[0]
        if game in ("quiz", "anagram"):
            return teacher_prepare(key, ["#nextstate"])
        if game == "hangman":
            return teacher_prepare(key, ['form[action*="hangmanaction=start"] button',
                                         'form:has(input[name="hangmanaction"][value="start"]) button',
                                         'button:has-text("Start game")'])
        return teacher_prepare(key, ['form:has(input[name$="action"][value="state1"]) button',
                                    'form[action*="state1"] button',
                                    'button:has-text("Start game")', 'button:text-is("Start")'])
    rows = []
    items = [
        ("anagram", ".an-start", ".an-clue", ".an-bank .an-tile"),
        ("crossword", ".cw-start", ".cw-grid .cw-cell", None),
        ("pwn", ".pwn-start", ".pwn-drop", ".pwn-drop"),
        ("snakes", ".snk-start", ".snk-answer", ".snk-answer"),
        ("syllable", ".syl-start", ".syl-tray", ".syl-tile"),
        ("wordsearch", ".ws-start", ".ws-grid .ws-cell", None),
    ]
    titles = {
        "anagram": "Anagram – Rearrange letters to find the word",
        "crossword": "Crossword – Solve connected vocabulary clues",
        "pwn": "PWN – Practice mental addition with falling numbers",
        "snakes": "Snakes and Ladders – Answer questions and move along the board",
        "syllable": "Syllable – Arrange syllables to form words",
        "wordsearch": "WordSearch – Find hidden words in the grid",
    }
    gate_appearance = {
        "anagram": (".an-palette", ".an-choice"),
        "crossword": (".cw-swatch", ".cw-choice"),
        "pwn": (".pwn-palettes button", ".pwn-choices button"),
        "snakes": (".snk-palettes button", ".snk-choices button"),
        "syllable": (".syl-palettes button", ".syl-choices button"),
        "wordsearch": (".ws-palettes button", ".ws-choices button"),
    }
    def looks(palette, avatar, offset):
        return [action("choose-palette", palette, value=offset),
                action("choose-avatar", avatar, value=offset)]
    for offset, (game, start, ready, play) in enumerate(items, 3):
        key = game + "-alone"
        rows.append(scene(game, titles[game], url(key), ready, [*looks(*gate_appearance[game], offset), click(start)],
                          prepare=starter(key),
                          shots=[click(play)] if play else []))
    rows.append(scene("hangman", "Hangman – Guess the hidden word", url("hangman-alone"), ".hm-word",
                      [click(".hm-intro .hm-primary"), *looks(".hm-swatch", ".hm-avatars .hm-avatar", 9),
                       click(".hm-setup > button.hm-primary")],
                      prepare=starter("hangman-alone")))
    gate = [wait(".mmogame-gate-name"), action("fill", ".mmogame-gate-name", value="Demo"),
            *looks(".mmogame-color", ".mmogame-avatar", 11),
            click(".mmogame-button-gate-submit")]
    rows.append(scene("quiz", "Quiz – Individual practice with immediate feedback", url("quiz-alone"), "#mmogame_quiz_input0",
                      gate, prepare=starter("quiz-alone")))
    def split_steps(count, offset):
        return [*split_gate_steps(count, offset), click(".mmogame-button-run"),
                action("count", "[data-mmogame-multi-seat]", value=count)]
    for count, key in [(2, "quiz-split"), (4, "quiz-split-four")]:
        rows.append(scene(f"quiz-split-{count}", f"Quiz Split – {count} students practicing independently on one screen", url(key),
                          "[data-mmogame-multi-seat] [data-mmogame-multi-option]",
                          split_steps(count, count), prepare=starter(key)))
    rows.append(scene("feedback", "Quiz Split – Explanatory feedback tailored to each incorrect answer", url("quiz-feedback"),
                      ".mmogame-quiz-specificfeedback",
                      [*split_steps(2, 8), action("wrong-answer")], prepare=starter("quiz-feedback")))
    rows.append(scene("multiinput", "MultiInput – Independent input device setup for shared-screen practice", url("quiz-multiinput"),
                      ".mmogame-multi-toolbar[open] .mmogame-multi-setup",
                      [*split_steps(2, 6), action("open-details", ".mmogame-multi-toolbar")],
                      prepare=starter("quiz-multiinput")))
    for mode in ("majority", "unanimity"):
        key = "quiz-" + mode
        count = 3 if mode == "majority" else 2
        rows.append(scene(key, f"Quiz {mode.title()} – {count} students sharing a screen", url(key),
                          ".mmogame-collab-game-panel .mmogame-collab-answer",
                          [action("select", 'select[aria-label="Number of players"]', value=str(count)),
                           click("text=Start / resume"),
                           action("count", ".mmogame-collab-game-panel", value=count),
                           action("open-details", ".mmogame-voting-profiles"),
                           *[action("choose-option", f"#mmogame-collaboration-dev-profile-{i}-{kind}",
                                    value=i + (5 if mode == "majority" else 10))
                             for i in range(count) for kind in ("avatar", "palette")],
                           action("close-details", ".mmogame-voting-profiles"),
                           action("full-screen", ".mmogame-collab-fullscreen")],
                          shots=[click(".mmogame-collab-game-panel:first-child .mmogame-collab-answer")]))
    rows.append(scene("teacher", "Teacher management – Configure and monitor game sessions", url("quiz-split"), "#nextstate, #prevstate", role="teacher"))
    # ArgueGraph needs a teacher to open a live stage and participants to register.
    # This intentionally captures the real management screen, not fabricated voting.
    skipped = []
    if result.get("arguegraph_unavailable"):
        skipped.append({"id": "arguegraph-teacher", "reason": result["arguegraph_unavailable"]})
    else:
        rows.append(scene("arguegraph-teacher", "ArgueGraph – Teacher controls for classroom discussion", url("quiz-arguegraph"),
                          "#arg-stations, #arg-recover-station", role="teacher"))
    # The Marketplace lead images make the differentiating benefit visible.
    priority = {"quiz-split-2": 0, "quiz-split-4": 1, "multiinput": 2, "feedback": 3}
    rows.sort(key=lambda row: priority.get(row["id"], 4))
    return with_appearance_scene({"schema": 1, "platform": "moodle", "base_url": base, "course_id": result["course_id"], "synthetic": True,
                                  "accounts": result["users"], "scenes": rows, "skipped": skipped})

# Hangman has a native single/two-player choice when its modes schema is ready.
# An older compatible schema can proceed directly to the nickname form.
WP_HANGMAN_SINGLE = action("hangman-single", ".mmogame-root > .olg-hangman > button.olg-hangman-primary")


def with_wordpress_hangman_scene(plan):
    """Update only a generated local plan's known obsolete Hangman entry."""
    old = [click(".mmogame-launch"), action("fill", ".olg-hangman-gate input", value="Demo"),
           click(".olg-hangman-gate button[type=submit]")]
    return dict(plan, scenes=[
        dict(row, steps=[old[0], WP_HANGMAN_SINGLE, *old[1:]])
        if row.get("id") == "hangman" and row.get("steps") == old else row
        for row in plan["scenes"]])


def wordpress_manifest(result):
    """Native WordPress shortcode pages; different selectors from Moodle."""
    pages = result["pages"]
    rows = []
    launch = [click(".mmogame-launch")]
    def url(key):
        return "/?" + urlencode({"page_id": pages[key]["page_id"]})
    def add(key, title, ready, steps=(), shots=()):
        if key in pages:
            rows.append(scene(key, title, url(key), ready, [*launch, *steps], role="public", shots=shots))
    def looks(palette, avatar, offset):
        return [action("choose-palette", palette, value=offset), action("choose-avatar", avatar, value=offset)]
    def split(count, offset, play=True):
        base = [action("select", ".mmogame-select-split", value=str(count)),
                action("count", ".mmogame-root .mmogame-area > .mmogame-split", value=count),
                action("choose-palette", ".mmogame_color", value=offset),
                *[action("choose-avatar", f".mmogame-root .mmogame-area > .mmogame-split:nth-child({i}) .mmogame-button-avatar",
                         value=offset+i) for i in range(1,count+1)]]
        return [*base, click(".mmogame-button-run"), action("count","[data-mmogame-multi-seat]",value=count)] if play else base
    ready="[data-mmogame-multi-seat] [data-mmogame-multi-option]"
    add("quiz-split-2","Quiz Split – Two learners practising independently on one screen",ready,split(2,2))
    add("quiz-split-4","Quiz Split – Four learners practising independently on one screen",ready,split(4,4))
    add("appearance","Personalization – Select the shared color palette and individual avatars",
        ".mmogame-button-run",split(2,12,False))
    add("multiinput","MultiInput for Windows – Assign devices or load the last local assignment",
        ".mmogame-multi-toolbar[open] .mmogame-multi-setup",[*split(2,6),
        action("open-details",".mmogame-multi-toolbar")])
    add("feedback","Quiz Split – Answer-specific explanatory feedback",
        "[data-olg-specificfeedback]",[ *split(2,8), action("wrong-answer")])
    add("quiz","Quiz – Individual practice","#mmogame_quiz_input0",
        [action("fill",".mmogame-gate-name",value="Demo"),
         *looks(".mmogame-color",".mmogame-avatar",11),click(".mmogame-button-gate-submit")])
    add("anagram","Anagram – Rearrange letters to find the word",".olg-anagram-rack .olg-anagram-tile",
        [action("fill",".olg-anagram-gate input",value="Demo"),click(".olg-anagram-gate button[type=submit]")])
    add("crossword","Crossword – Solve connected vocabulary clues",".olg-cw-cells .olg-cw-cell",
        [action("fill",".olg-cw-seat form input",value="Demo"),click(".olg-cw-seat form button[type=submit]")])
    add("hangman","Hangman – Guess the hidden word",".olg-hangman-word",
        [WP_HANGMAN_SINGLE,action("fill",".olg-hangman-gate input",value="Demo"),click(".olg-hangman-gate button[type=submit]")])
    for offset,(key,prefix,title,ready_selector) in enumerate((
        ("pwn","pwn","PWN – Practice mental addition with falling numbers",".pwn-drop"),
        ("snakes","snk","Snakes and Ladders – Answer questions and progress on the board",".snk-answer"),
        ("syllable","syl","Syllable – Arrange syllables to form words",".syl-tray"),
        ("wordsearch","ws","WordSearch – Find hidden words in the grid",".ws-cell"),
    ),3):
        add(key,title,ready_selector,[*looks(f".{prefix}-palettes button",f".{prefix}-choices button",offset),click(f".{prefix}-start")])
    for mode,count in (("majority",3),("unanimity",2),("arguegraph",2)):
        key=f"quiz-{mode}"
        add(key,f"Quiz {'ArgueGraph' if mode=='arguegraph' else mode.title()} – Individual votes in a shared-screen classroom",
            ".olg-qc-panel .olg-qc-choice",[action("count",".olg-qc-panel",value=count)])
    return {"schema":1,"platform":"wordpress","synthetic":True,"base_url":result["base_url"],
            "demo_token":result["token"],"accounts":{},"pages":pages,"scenes":rows,
            "wordpress_stations":result.get("stations",{}),"skipped":result.get("skipped",[])}
