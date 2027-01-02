"""Static contracts for the new event reports. PHP mocks exercise the actual reducer."""
from layout_fixture import official_has
import json
import re
import unittest

from olg.source_sync import PORTS
from olg.bridge_common import sha


class EventAnalyticsTests(unittest.TestCase):
    def setUp(self):
        self.root = PORTS / "files"
        self.analytics = (self.root / "admin/includes/class-mmogame-admin-event-analytics.php").read_text(encoding="utf-8")
        self.report = (self.root / "admin/includes/class-mmogame-admin-research-reports.php").read_text(encoding="utf-8")
        self.page = (self.root / "admin/mmogame-admin-grades.php").read_text(encoding="utf-8")

    def test_scoped_projection_and_index(self):
        schema = (self.root / "db/install-learning-events.php").read_text(encoding="utf-8")
        columns = re.search(r"SELECT ([a-z0-9_,]+)'", self.analytics)[1].split(",")
        self.assertEqual(set(columns), {
            "id", "source_type", "mode", "scopekind", "auserid", "queryid",
            "event_type", "outcome", "iscorrect", "recordedms",
        })
        for col in columns:
            self.assertRegex(schema, rf"(?m)^\s*{col}\s+(?:bigint|varchar|tinyint)")
        self.assertIn("KEY player (mmogameid,auserid,id)", schema)
        self.assertIn("WHERE mmogameid=%d AND numgame=%d", self.analytics)
        self.assertIn("(auserid,id)>(%d,%d)", self.analytics)
        self.assertIn("ORDER BY auserid,id LIMIT 500", self.analytics)
        self.assertIn("if ($source_rows!==(int)($counts['_learning_events']??0))", self.analytics)

    def test_shared_and_unlinked_excluded_from_transitions(self):
        self.assertIn("$record['scope']!=='individual' || $record['source']==='wordsearch'", self.analytics)
        self.assertIn("$source==='wordsearch'?'found_only'", self.analytics)
        self.assertIn("'scored_action_accuracy_pct'=>$source==='wordsearch'?null:", self.analytics)
        self.assertIn("$record['query']!==null", self.analytics)
        self.assertIn("'shared_context'", self.analytics)
        self.assertIn("'reveal_between_first_and_later_correct'", self.analytics)
        self.assertIn("MmoGame_Learning_Metrics::percent($s['transition_01'],$wrong)", self.analytics)

    def test_routing_under_existing_report_boundary(self):
        self.assertIn("extends MmoGame_Admin_Learning_Analytics", self.analytics)
        self.assertIn("extends MmoGame_Admin_Event_Analytics", self.report)
        dispatch = self.report.index("$this->event_csv(")
        self.assertLess(self.report.index("!array_key_exists($period,$periods)"), dispatch)
        self.assertIn("self::event_reports_available($game,$counts)", self.report)
        self.assertIn("self::EVENT_DATASETS", self.report)
        self.assertIn("event_aggregate", self.page)
        for key in ["event_player_items", "event_players", "event_items", "event_audit"]:
            self.assertIn(f"'{key}'", self.analytics)
        handler = self.page.split("function mmogame_export_research_from_request()", 1)[1]
        self.assertLess(handler.index("current_user_can"), handler.index("check_admin_referer"))
        self.assertLess(handler.index("check_admin_referer"), handler.index("$store->locked"))
        self.assertLess(handler.index("$store->locked"), handler.index("research_csv"))
        self.assertLess(handler.index("research_csv"), handler.index("header("))

    def test_version_and_catalog(self):
        catalog = json.loads((PORTS / "catalog.json").read_text(encoding="utf-8"))
        self.assertEqual(catalog["wordpress_version"], "1.11.1")
        self.assertEqual(catalog["tests"]["tests/event-analytics.test.php"],
                         sha((PORTS / "tests/event-analytics.test.php").read_bytes()))
        filename="admin/includes/class-mmogame-admin-event-analytics.php"
        self.assertIn(filename,catalog["files"])
        self.assertFalse(official_has(filename))
        bootstrap=(self.root/"octopus-learning-games.php").read_text(encoding="utf-8")
        self.assertIn("define( 'MMOGAME_DB_VERSION', '1.0.23' );",bootstrap)
