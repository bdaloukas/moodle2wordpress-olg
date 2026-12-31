"""Reviewed, explicit conversion of Moodle's platform-neutral crossword grid."""
from __future__ import annotations

SOURCE = "type/crossword/classes/local/grid.php"
TARGET = "type/crossword/classes/class-mmogame-crossword-grid.php"

def convert_grid(data: bytes) -> bytes:
    text=data.decode("utf-8-sig").replace("\r\n","\n")
    rules=[
        ("namespace mmogametype_crossword\\local;", "defined( 'ABSPATH' ) || exit;"),
        ("final class grid {", "final class MmoGame_Crossword_Grid {"),
        ("word_bank::SIZE", "MmoGame_Crossword_Bank::SIZE"),
        ("mb_str_split($word, 1, 'UTF-8')","MmoGame_Crossword_Bank::letters($word)"),
        ("mb_str_split($words[$first], 1, 'UTF-8')","MmoGame_Crossword_Bank::letters($words[$first])"),
    ]
    for old,new in rules:
        if old not in text: raise ValueError(f"Unknown Crossword grid source structure: {old}")
        text=text.replace(old,new)
    return text.encode("utf-8")
