"""Static contracts for the read-only, scoped analytics dashboard."""
from layout_fixture import official_has
import json
import re
import unittest

from olg.source_sync import PORTS
from olg.bridge_common import sha


class LearningDashboardTests(unittest.TestCase):
    def setUp(self):
        self.root=PORTS/"files"
        self.model=(self.root/"admin/includes/class-mmogame-admin-learning-dashboard.php").read_text(encoding="utf-8")
        self.view=(self.root/"admin/includes/class-mmogame-learning-dashboard-view.php").read_text(encoding="utf-8")
        self.route=(self.root/"admin/mmogame-admin-learning-dashboard.php").read_text(encoding="utf-8")
        self.attempts=(self.root/"admin/includes/class-mmogame-admin-learning-analytics.php").read_text(encoding="utf-8")
        self.events=(self.root/"admin/includes/class-mmogame-admin-event-analytics.php").read_text(encoding="utf-8")

    def test_same_producers_as_csv(self):
        self.assertIn("$this->learning_table($game,$period,$dataset,$counts,self::analytics_csv_sink($stream))",self.attempts)
        self.assertIn("$this->event_table($game,$period,$dataset,$counts,self::analytics_csv_sink($stream))",self.events)
        self.assertIn("$this->learning_table($game,$period,$view,$counts,$capture)",self.model)
        self.assertIn("$this->event_table($game,$period,$view,$counts,$capture)",self.model)
        for key in ["learning_audit","learning_players","learning_items","learning_player_items",
                    "event_audit","event_players","event_items","event_player_items"]:
            self.assertIn(f"'{key}'",self.model)
        self.assertNotIn("research_csv($stream",self.model)
        self.assertNotIn("SELECT ",self.model)
        self.assertIn("count($rows)<self::PAGE_SIZE",self.model)
        self.assertIn("++$total",self.model)

    def test_capability_explicit_load_and_lock(self):
        self.assertLess(self.route.index("current_user_can"),self.route.index("new MmoGame_Admin_Learning_Dashboard"))
        self.assertLess(self.route.index("if (!$requested)"),self.route.index("new MmoGame_Admin_Learning_Dashboard"))
        self.assertLess(self.model.index("!in_array($view,self::VIEWS,true)"),self.model.index("$this->locked("))
        self.assertLess(self.model.index("$this->locked("),self.model.index("$this->periods($game)"))
        self.assertLess(self.model.index("!array_key_exists($period,$periods)"),self.model.index("$this->learning_table("))
        self.assertLess(self.model.index("!in_array($view,self::views($game,$counts),true)"),self.model.index("$this->event_table("))
        self.assertIn("isset($_GET['olg_analytics'])",self.route)
        self.assertIn("MmoGame_Admin_History::number( filter_var( wp_unslash($_GET['olg_analytics_page']), FILTER_VALIDATE_REGEXP",self.route)

    def test_render_scope_and_nulls(self):
        self.assertIn("$value===null?'—'",self.view)
        self.assertIn("$denominator<=0",self.view)
        self.assertIn("esc_html((string)$cell)",self.view)
        self.assertIn("scope=\"col\"",self.view)
        self.assertIn("'mmogameid'=>$gameid,'numgame'=>$period",self.view)
        self.assertIn("'olg_analytics'=>$view",self.view)
        page=(self.root/"admin/mmogame-admin-grades.php").read_text(encoding="utf-8")
        self.assertIn("mmogame_render_learning_dashboard( $game, $period, $counts )",page)
        self.assertLess(page.index("current_user_can"),page.index("mmogame_render_learning_dashboard("))
        css=(self.root/"css/admin-learning-dashboard.css").read_text(encoding="utf-8")
        self.assertIn("overflow-x: auto",css)

    def test_standalone_wordpress_view_helpers(self):
        # The PHP view test runs outside WordPress. Every directly called
        # WordPress presentation helper must have a stub; pagination needs
        # esc_attr__ even though the single-page rendering path does not.
        test=(PORTS/"tests/learning-dashboard.test.php").read_text(encoding="utf-8")
        calls=set(re.findall(r"(?<![\w:>])((?:esc_\w+|wp_nonce_field|wp_unslash|admin_url|add_query_arg|number_format_i18n|selected|current_user_can|__))\s*\(",self.view+"\n"+self.route))
        stubs=set(re.findall(r"\bfunction\s+(\w+)\s*\(",test))
        self.assertIn("esc_attr__",calls)
        self.assertFalse(calls-stubs,calls-stubs)
        self.assertIn("return esc_attr(__($value,$domain));",test)
        self.assertIn("escaped translated pagination label",test)

    def test_catalogue_and_version(self):
        catalog=json.loads((PORTS/"catalog.json").read_text(encoding="utf-8"))
        self.assertEqual(catalog["wordpress_version"],"1.11.0")
        for rel in [
            "admin/includes/class-mmogame-admin-learning-dashboard.php",
            "admin/includes/class-mmogame-learning-dashboard-view.php",
            "admin/mmogame-admin-learning-dashboard.php",
            "css/admin-learning-dashboard.css",
        ]:
            self.assertEqual(catalog["files"][rel]["sha256"],sha((self.root/rel).read_bytes()))
            self.assertFalse(official_has(rel))
        self.assertEqual(catalog["tests"]["tests/learning-dashboard.test.php"],
                         sha((PORTS/"tests/learning-dashboard.test.php").read_bytes()))
        self.assertIn("define( 'MMOGAME_DB_VERSION', '1.0.23' );",(self.root/"octopus-learning-games.php").read_text(encoding="utf-8"))
