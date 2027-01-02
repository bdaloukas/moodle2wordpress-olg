import copy
import unittest
from unittest.mock import Mock, call
from types import SimpleNamespace
from olg.demo import media
from olg.demo.scenes import wordpress_manifest, with_wordpress_hangman_scene, WP_HANGMAN_SINGLE
from olg.demo.media import validate_plan,wordpress_generated,wordpress_station_state
from olg.multiinput_port import MODES,generate
from pathlib import Path

class WordPressDemoTests(unittest.TestCase):
    def plan(self):
        names=("quiz-split-2","quiz-split-4","appearance","multiinput","feedback","quiz",
            "anagram","crossword","hangman","pwn","snakes","syllable","wordsearch",
            "quiz-majority","quiz-unanimity","quiz-arguegraph")
        pages={k:{"page_id":i+1,"game_id":i+10} for i,k in enumerate(names)}
        stations={k:{"id":pages[k]["game_id"],"secret":"a"*64} for k in names[-3:]}
        return wordpress_manifest({"base_url":"http://localhost/wordpress","token":"a"*12,"pages":pages,"stations":stations})
    def test_native_scenes(self):
        p=self.plan();validate_plan(p)
        self.assertEqual(len(p["scenes"]),16)
        self.assertEqual(p["accounts"],{})
        self.assertTrue(wordpress_generated(p))
        self.assertIn("appearance",{s["id"] for s in p["scenes"]})
        for row in p["scenes"]:
            self.assertEqual(row["steps"][0]["selector"],".mmogame-launch")
            for step in row["steps"]:
                if step["action"]=="count":self.assertLessEqual(step["value"],4)
    def test_station_seed_restriction(self):
        p=self.plan();row=next(r for r in p["scenes"] if r["id"]=="quiz-majority")
        state=wordpress_station_state(p,row)
        self.assertEqual(state["origins"][0]["origin"],"http://localhost")
        self.assertTrue(state["origins"][0]["localStorage"][0]["name"].startswith("olg:quiz-collab:"))
        q=copy.deepcopy(p);q["base_url"]="https://example.test"
        with self.assertRaises(ValueError):validate_plan(q)
        q=copy.deepcopy(p);q["wordpress_stations"][row["id"]]["id"]=1
        with self.assertRaises(ValueError):validate_plan(q)
    def test_wordpress_launch_waits_for_scripts_and_open_overlay(self):
        page=Mock(url="http://localhost/wordpress/?page_id=1")
        launch=Mock(); overlay=Mock()
        page.locator.side_effect=lambda selector: SimpleNamespace(first=launch if selector==".mmogame-launch" else overlay)
        trace=Mock()
        trace.attach_mock(page.wait_for_load_state,"ready")
        trace.attach_mock(launch.click,"click")
        trace.attach_mock(overlay.wait_for,"open")
        media.perform_step(page,{"action":"click","selector":".mmogame-launch"},"http://localhost/wordpress",False,{},1500)
        self.assertEqual(trace.mock_calls,[call.ready("domcontentloaded",timeout=1500),call.click(),call.open(state="visible",timeout=1500)])
    def test_wordpress_diagnostic_is_bound_to_synthetic_shortcode(self):
        plan=self.plan(); scene="multiinput"; item=plan["pages"][scene]
        page=Mock(url="http://localhost/wordpress/?page_id="+str(item["page_id"]))
        page.title.return_value="OLG Demo "+plan["demo_token"]+" "+scene+" – Site"
        wrapper=Mock();wrapper.count.return_value=1;wrapper.first.get_attribute.return_value=str(item["game_id"])
        login=Mock();login.is_visible.return_value=False
        page.locator.side_effect=lambda selector: wrapper if selector==".mmogame-wrapper" else login
        self.assertTrue(media.wordpress_diagnostic_target(plan,page,scene))
        page.url="http://localhost/wordpress/olg-demo-"+plan["demo_token"]+"-"+scene+"/"
        self.assertTrue(media.wordpress_diagnostic_target(plan,page,scene))
        page.title.return_value="A real course"
        self.assertFalse(media.wordpress_diagnostic_target(plan,page,scene))
        page.title.return_value="OLG Demo "+plan["demo_token"]+" "+scene
        wrapper.first.get_attribute.return_value="99999"
        self.assertFalse(media.wordpress_diagnostic_target(plan,page,scene))
    def test_wordpress_diagnostics_keep_only_known_routes_and_safe_summary(self):
        tracker=object.__new__(media.BrowserDiagnostics)
        tracker.base="http://localhost/wordpress"
        resource=tracker.resource(SimpleNamespace(url="http://localhost/wordpress/?rest_route=%2Foctopus-learning-games%2Fv1%2Fajax&secret=PRIVATE",resource_type="fetch"))
        self.assertEqual(resource,{"resource":"/octopus-learning-games/v1/ajax","type":"fetch"})
        response=SimpleNamespace(json=lambda:{"data":{"state":1,"sessionkeys":["PRIVATE"],"attemptkeys":["PRIVATE"],"querydefinitions":{"1":"PRIVATE"}}})
        self.assertEqual(tracker.ajax_summary(resource["resource"],response),{"method":resource["resource"],"service_error":False,"state":1,"sessionkeys_returned":1,"attemptkeys_returned":1})
    def test_hangman_single_gate_and_legacy_direct_gate(self):
        plan=self.plan()
        hangman=next(r for r in plan["scenes"] if r["id"]=="hangman")
        self.assertEqual(hangman["steps"][1],WP_HANGMAN_SINGLE)
        for already_visible in (False,True):
            with self.subTest(already_visible=already_visible):
                page=Mock(url="http://localhost/wordpress/?page_id=9")
                mode,nickname,entry=Mock(),Mock(),Mock()
                nickname.is_visible.return_value=already_visible
                page.locator.side_effect=lambda selector: SimpleNamespace(first=mode if selector==WP_HANGMAN_SINGLE["selector"] else nickname if selector==".olg-hangman-gate input" else entry)
                media.perform_step(page,WP_HANGMAN_SINGLE,"http://localhost/wordpress",False,{},1500)
                entry.wait_for.assert_called_once_with(state="visible",timeout=1500)
                self.assertEqual(mode.click.call_count,0 if already_visible else 1)
        old=copy.deepcopy(plan)
        row=next(r for r in old["scenes"] if r["id"]=="hangman")
        del row["steps"][1]
        upgraded=with_wordpress_hangman_scene(old)
        self.assertEqual(upgraded,plan)
        self.assertNotEqual(old,plan)
        validate_plan(upgraded)
    def test_pwn_demo_uses_internal_arithmetic_engine(self):
        setup=(Path(__file__).resolve().parents[1]/"olg/demo/setup_wordpress.php").read_text()
        self.assertIn("'pwn'=>['pwn','alone',null]",setup)
        self.assertIn("'qbank'=>$bank===null?'':'WordPress'",setup)
        self.assertIn("'qbankparams'=>$bank===null?'':(string)$categories[$bank]",setup)
    def test_native_overlay_css_is_reviewed_and_not_a_baseline_guard(self):
        from olg.bridge_common import sha
        from olg.ownership import kind
        import json
        root=Path(__file__).resolve().parents[1]
        catalog=json.loads((root/"ports/catalog.json").read_text())
        rel="css/mmogame-wp.css"
        css=(root/"ports/files"/rel).read_bytes()
        self.assertEqual(catalog["files"][rel]["sha256"],sha(css))
        self.assertEqual((root/"wordpress-dev/native"/rel).read_bytes(),css)
        self.assertNotIn(rel,catalog["guards"])
        self.assertEqual(kind(rel),"wordpress")
        self.assertIn(b"background: #fff;",css)
        self.assertIn(b".mmogame-overlay > .mmogame-close",css)
        self.assertIn(b"bottom: 12px;",css)
    def test_reviewed_source_generator(self):
        root=Path(__file__).resolve().parents[1]/"ports/source-multiinput"
        result=generate(lambda r:(root/r).read_bytes())
        expected=(root.parent/"files/js/mmogame-multiinput.js").read_bytes()
        self.assertEqual(result["js/mmogame-multiinput.js"],expected)
        self.assertNotIn("cooperative",MODES["pwn"])
        self.assertNotIn("hangman",MODES)

if __name__=="__main__":unittest.main()
