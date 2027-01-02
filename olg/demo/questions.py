"""Original, synthetic teaching content; no real learner data."""
from pathlib import Path

# Overlapping letters make a connected Crossword possible; longer words also
# exercise syllable, anagram and word-search games.
WORDS = [
    ("CART", "A small vehicle used to carry things"),
    ("CARE", "Attention given to someone who needs help"),
    ("CARD", "A small piece of stiff paper"),
    ("CAT", "A pet that purrs"),
    ("PLANET", "A large object orbiting a star"),
    ("ORANGE", "A citrus fruit with a bright peel"),
    ("OCEAN", "A very large body of salt water"),
    ("FOREST", "A large area covered with trees"),
    ("RIVER", "Water flowing in a natural channel"),
    ("MOUNTAIN", "A very high natural landform"),
    ("RAINBOW", "Colours seen when sunlight passes through raindrops"),
    ("GARDEN", "A place for growing plants"),
    ("PENCIL", "A tool for writing that can usually be erased"),
    ("TURTLE", "An animal with a protective shell"),
    ("BUTTERFLY", "An insect with large colourful wings"),
    ("FLOWER", "The part of a plant that can produce seeds"),
]
QUIZ = [
    ("Which planet is closest to the Sun?", "Mercury", "Venus", "Earth", "Mars",
     "Venus is the second planet.", "Earth is the third planet.", "Mars is the fourth planet."),
    ("Which animal is a mammal?", "Dolphin", "Shark", "Octopus", "Trout",
     "Sharks are fish.", "Octopuses are molluscs.", "Trout are fish."),
    ("Which gas do plants take in during photosynthesis?", "Carbon dioxide", "Oxygen", "Helium", "Nitrogen",
     "Oxygen is released during photosynthesis.", "Helium is not used in photosynthesis.", "Nitrogen is not the gas used to make sugars in photosynthesis."),
    ("How many sides does a hexagon have?", "Six", "Five", "Seven", "Eight",
     "A pentagon has five sides.", "A heptagon has seven sides.", "An octagon has eight sides."),
    ("What is the largest ocean on Earth?", "Pacific", "Atlantic", "Indian", "Arctic",
     "The Atlantic is the second largest ocean.", "The Indian Ocean is smaller than the Pacific.", "The Arctic is the smallest ocean."),
    ("Which organ pumps blood around the body?", "Heart", "Lung", "Stomach", "Brain",
     "Lungs exchange gases.", "The stomach digests food.", "The brain coordinates the nervous system."),
    ("What do bees collect from flowers to make honey?", "Nectar", "Leaves", "Roots", "Seeds",
     "Leaves produce sugars in plants.", "Roots absorb water.", "Seeds can grow into new plants."),
    ("Which material is attracted to an ordinary magnet?", "Iron", "Wood", "Glass", "Paper",
     "Wood is not magnetic.", "Glass is not attracted to ordinary magnets.", "Paper is not magnetic."),
    ("Which instrument measures temperature?", "Thermometer", "Ruler", "Compass", "Clock",
     "A ruler measures length.", "A compass indicates direction.", "A clock measures time."),
    ("Which is a renewable energy source?", "Sunlight", "Coal", "Petroleum", "Natural gas",
     "Coal is a fossil fuel.", "Petroleum is a fossil fuel.", "Natural gas is a fossil fuel."),
    ("How many minutes are in two hours?", "120", "60", "90", "100",
     "Sixty minutes is one hour.", "Ninety minutes is one and a half hours.", "Two hours equals two times sixty minutes."),
    ("At standard atmospheric pressure, water freezes at what Celsius temperature?", "0", "10", "50", "100",
     "Ten degrees is above its freezing point.", "Fifty degrees is above its freezing point.", "One hundred degrees is the boiling point."),
]

def escape(value):
    return "".join("\\" + char if char in "\\~=#{}:" else char for char in value)

def word_gift():
    return "\n\n".join(f"::Word {n:02d}::{escape(clue)} {{={escape(answer)}}}"
                       for n, (answer, clue) in enumerate(WORDS, 1)) + "\n"

def quiz_gift():
    records = []
    for n, (stem, correct, *rest) in enumerate(QUIZ, 1):
        choices, feedback = rest[:3], rest[3:]
        answers = [f"={escape(correct)}#Correct!"] + [
            f"~{escape(option)}#{escape(reason)}" for option, reason in zip(choices, feedback)
        ]
        records.append(f"::Quiz {n:02d}::[plain]{escape(stem)} {{\n" + "\n".join(answers) + "\n}")
    return "\n\n".join(records) + "\n"

def write_questions(output):
    output = Path(output)
    output.mkdir(parents=True, exist_ok=True)
    words, quiz = word_gift(), quiz_gift()
    for name, data in (("demo-words.gift", words), ("demo-quiz.gift", quiz),
                       ("demo-all.gift", words + "\n" + quiz)):
        (output / name).write_text(data, encoding="utf-8")
    return {"words": len(WORDS), "quiz": len(QUIZ), "path": str(output.resolve())}
