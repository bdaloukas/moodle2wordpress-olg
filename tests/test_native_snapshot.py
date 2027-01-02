"""The manually installable native snapshot must contain current reviewed bytes."""
import json
import unittest

from olg.bridge_config import JS_MAP
from olg.crossword_port import TARGET
from olg.ownership import arrange, kind
from olg.port_registry import PORTS_REGISTRY
from olg.source_sync import PORTS, asset

# The complete union of the seven native update groups. This checks only
# the manual snapshot, not WordPress ownership (which remains folder-based).
EXPECTED = {
    'css/mmogame-wp.css',
    'type/anagram/js/mmogame-anagram.js',
    'type/crossword/js/mmogame-crossword.js',
    'db/install.php',
    'type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-rest.php',
    'type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-security.php',
    'type/quiz/db/install-rate.php',
    'type/quiz/js/mmogame-quiz-collaboration.js',
    'uninstall.php',

    'admin/class-mmogame-gift-exporter.php',
    'admin/class-mmogame-gift-importer.php',
    'admin/includes/class-mmogame-admin-history.php',
    'admin/includes/class-mmogame-admin-learning-analytics.php',
    'admin/includes/class-mmogame-admin-question-bank-actions-controller.php',
    'admin/includes/class-mmogame-admin-question-bank-base-controller.php',
    'admin/includes/class-mmogame-admin-question-bank-pages-controller.php',
    'admin/includes/class-mmogame-admin-question-bank-tables-controller.php',
    'admin/includes/class-mmogame-admin-question-editor-store.php',
    'admin/includes/class-mmogame-admin-research-reports.php',
    'admin/includes/class-mmogame-learning-dashboard-view.php',
    'admin/mmogame-admin-grades.php',
    'admin/mmogame-admin-learning-dashboard.php',
    'classes/local/class-mmogame.php',
    'classes/local/mmogame-list.php',
    'classes/local/selection/class-mmogame-selection.php',
    'classes/local/wordgame/class-mmogame-wordgame-bank.php',
    'db/install-learning-events.php',
    'db/upgrade-feedback.php',
    'languages/octopus-learning-games-el.po',
    'languages/octopus-learning-games-en_US.po',
    'languages/octopus-learning-games.pot',
    'licenses/assets.txt',
    'octopus-learning-games.php',
    'readme.txt',
    'type/anagram/classes/class-mmogame-anagram-shared-engine.php',
    'type/anagram/classes/class-mmogame-anagram-shared-rest.php',
    'type/anagram/classes/class-mmogame-anagram-shared-service.php',
    'type/anagram/db/install-shared.php',
    'type/anagram/db/install.php',
    'type/crossword/db/install.php',
    'type/hangman/db/install.php',
    'type/pwn/classes/class-mmogame-pwn-rest.php',
    'type/pwn/classes/class-mmogame-pwn-service.php',
    'type/pwn/db/install.php',
    'type/quiz/classes/collaboration/class-mmogame-quiz-collaboration-admin.php',
    'type/quiz/classes/local/class-mmogame-quiz-aduel.php',
    'type/quiz/classes/local/class-mmogame-quiz-feedback.php',
    'type/quiz/db/install-collaboration.php',
    'type/snakes/classes/class-mmogame-snakes-rest.php',
    'type/snakes/classes/class-mmogame-snakes-service.php',
    'type/snakes/db/install.php',
    'type/syllable/classes/class-mmogame-syllable-rest.php',
    'type/syllable/classes/class-mmogame-syllable-service.php',
    'type/syllable/db/install.php',
    'type/wordsearch/classes/class-mmogame-wordsearch-rest.php',
    'type/wordsearch/classes/class-mmogame-wordsearch-service.php',
    'type/wordsearch/db/install.php',
}


class NativeSnapshotTests(unittest.TestCase):
    def test_native_snapshot_matches_full_reviewed_layout(self):
        catalog = json.loads((PORTS / "catalog.json").read_text(encoding="utf-8"))
        raw = {rel: (PORTS / "files" / rel).read_bytes()
               for rel in catalog["files"]}
        # Crossword's reviewed grid template has no separate raw snapshot.
        outputs = {TARGET: "Crossword"}
        for port in PORTS_REGISTRY:
            if port.label == "Crossword":
                continue
            root = next(r for r in PORTS.glob("source-*")
                        if all((r / s).is_file() for s in port.sources))
            for rel, data in port.generate(lambda s: (root / s).read_bytes()).items():
                self.assertEqual(raw[rel], data, rel)
                outputs[rel] = port.label
        tree, _ = arrange(raw, outputs, JS_MAP,
                          {rel for rel in catalog["assets"] if asset(rel)})
        native = PORTS.parent / "wordpress-dev" / "native"
        paths = {p.relative_to(native).as_posix()
                 for p in native.rglob("*") if p.is_file()}
        self.assertEqual(paths, EXPECTED)
        for rel in sorted(paths):
            with self.subTest(path=rel):
                self.assertEqual(kind(rel), "wordpress")
                self.assertEqual((native / rel).read_bytes(), tree[rel])
