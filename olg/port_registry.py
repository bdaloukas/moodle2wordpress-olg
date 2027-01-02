"""One registry for the reviewed live-source generators and supported modes."""
from dataclasses import dataclass
from typing import Callable

from . import (anagram_shared_port, crossword_port, pwn_port,
               quiz_collaboration_port, multiinput_port, snakes_port, syllable_port, wordsearch_port)

SUPPORTED = {
    "anagram": ["alone", "aduel", "split", "splitrace", "splitcoop", "splitrelay",
                "majority", "unanimity", "splitteamrace"],
    "crossword": ["alone", "aduel", "split", "splitrace", "cooperative"],
    "hangman": ["alone", "aduel", "split", "step"],
    "pwn": ["aduel", "alone", "classchallenge", "cooperative", "majority", "marathon", "puzzle",
            "split", "splitcoop", "splitrace", "splitrelay", "splitsurvival", "splitteamrace",
            "sprint", "step", "unanimity"],
    "quiz": ["alone", "aduel", "split", "arguegraph", "majority", "unanimity"],
    "snakes": ["alone", "aduel", "split", "splitrace", "cooperative", "splitrelay", "splitteamrace"],
    "syllable": ["alone", "aduel", "split", "splitrace", "cooperative", "splitrelay", "splitteamrace"],
    "wordsearch": ["alone", "aduel", "split", "splitrace", "cooperative", "splitrelay", "splitteamrace"],
}

@dataclass(frozen=True)
class Port:
    label: str
    sources: frozenset[str]
    generate: Callable
    note: str


PORTS_REGISTRY = (
    Port("MultiInput", frozenset(multiinput_port.SOURCES), multiinput_port.generate,
         "Independent local input generated from Moodle with WordPress overlay scoping."),
    Port("Crossword", frozenset({crossword_port.SOURCE}),
         lambda read: {crossword_port.TARGET: crossword_port.convert_grid(read(crossword_port.SOURCE))},
         "Crossword grid generated from the live Moodle source."),
    Port("PWN", frozenset(pwn_port.SOURCES), pwn_port.generate,
         "PWN engine, option constants, UI/CSS and translations generated from live Moodle source."),
    Port("Snakes", frozenset(snakes_port.SOURCES), snakes_port.generate,
         "Snakes board, round rules, options, UI/CSS, translations and board artwork generated from live Moodle source."),
    Port("Syllable", frozenset(syllable_port.SOURCES), syllable_port.generate,
         "Syllable segmenter, puzzle, round rules, options, UI/CSS and translations generated from live Moodle source."),
    Port("WordSearch", frozenset(wordsearch_port.SOURCES), wordsearch_port.generate,
         "WordSearch word normaliser, puzzle, round rules, options, UI/CSS and translations generated from live Moodle source."),
    Port("Anagram shared", frozenset(anagram_shared_port.SOURCES), anagram_shared_port.generate,
         "Anagram shared puzzle, ownership, vote, team scoring, mode bounds and translations generated from live Moodle source."),
    Port("Quiz collaboration", frozenset(quiz_collaboration_port.SOURCES), quiz_collaboration_port.generate,
         "Quiz collaboration voting, snapshots, matching, roster, discussion, adaptive practice, scoring and translations generated from live Moodle source."),
)
GENERATOR_SOURCES = frozenset().union(*(p.sources for p in PORTS_REGISTRY))
