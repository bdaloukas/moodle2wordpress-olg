"""Readme-only publishing: simulated remote operations and optional real SVN."""
import contextlib
import io
import json
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest
from unittest.mock import patch, Mock
import xml.etree.ElementTree as ET

import main
from olg import svn_readme as readme
from olg import svn_release as release
from olg.source_sync import PORTS

BASE = (PORTS / 'files/readme.txt').read_bytes()
PHP = (PORTS / 'files/octopus-learning-games.php').read_bytes()
VERSION = release.get_header(PHP.decode(), 'Version')
EDIT = BASE.replace(b'== Description ==', b'== Description ==\n\nPractice together in class.')
PLAN = 'a' * 64


class ReadmeTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.path = self.root / 'readme.txt'
        self.path.write_bytes(EDIT)
        self.reports = self.root / 'reports'
        self.stack = contextlib.ExitStack()
        self.addCleanup(self.stack.close)
        self.stack.enter_context(contextlib.redirect_stdout(io.StringIO()))
        self.stack.enter_context(contextlib.redirect_stderr(io.StringIO()))

    def test_metadata_and_summary(self):
        readme.compare_metadata(BASE, EDIT, VERSION)
        readme.compare_metadata(BASE, BASE.replace(b'multiplayer\n', b'classroom\n'), VERSION)
        for data in (EDIT.replace(b'Stable tag: '+VERSION.encode(), b'Stable tag: 9.0.0'),
                     EDIT.replace(b'Requires PHP: 8.1', b'Requires PHP: 7.4'),
                     EDIT.replace(b'Stable tag:', b'Stable tag: 1.0.0\nStable tag:'),
                     b'\x00' + EDIT, EDIT + b' ' * 10240, b'not a readme',
                     EDIT.replace(b'== Description ==', b'== Invalid ==')):
            with self.subTest(data=data[:100]), self.assertRaises(release.ReleaseError):
                readme.compare_metadata(BASE, data, VERSION)

    def test_cli_preview_has_no_build_configuration(self):
        config = self.root/'config.json'
        config.write_text(json.dumps({'svn':'test-svn'}))
        with patch.object(main, 'run_readme', return_value=0) as call, patch.object(main,'package_workspace') as build:
            self.assertEqual(main.main(['--config',str(config),'--readme-preview',str(self.path)]),0)
            call.assert_called_once_with(self.path,publish=False,svn_executable='test-svn',
                                         username=None,work_dir=None,expected_plan=None)
            build.assert_not_called()
        with patch.object(main,'run_readme',return_value=0) as call:
            self.assertEqual(main.main(['--config',str(config),'--readme-preview']),0)
            self.assertEqual(call.call_args.args[0], PORTS/'files/readme.txt')

    def test_cli_invalid_modes_and_noninteractive(self):
        for args in (['--readme-publish'],['--readme-preview','--readme-plan',PLAN],
                     ['--readme-preview','--apply']):
            with self.assertRaises(SystemExit):
                main.parse_arguments(args)
        with patch('sys.stdin.isatty',return_value=False), patch.object(main,'run_readme') as call:
            self.assertEqual(main.main(['--readme-publish','--readme-plan',PLAN]),2)
            call.assert_not_called()

    def fixture(self, run_dir, trunk=BASE, tag=BASE):
        wc = run_dir/'svn-working-copy'
        for rel, data in [('trunk',trunk),('tags/'+VERSION,tag)]:
            p = wc/rel
            p.mkdir(parents=True)
            (p/'readme.txt').write_bytes(data)
            (p/release.MAIN).write_bytes(PHP)
            (p/'other.php').write_bytes(b'<?php // unchanged')
        client = Mock()
        client.last_revision.return_value='10'
        client.check_version.return_value='1.14.2'
        def xml(*args, **kwargs):
            doc=ET.Element('status')
            for rel, original in [('trunk',trunk),('tags/'+VERSION,tag)]:
                if (wc/rel/'readme.txt').read_bytes()!=original:
                    entry=ET.SubElement(doc,'entry',path=rel+'/readme.txt')
                    ET.SubElement(entry,'wc-status',item='modified',props='normal')
            return doc
        client.xml.side_effect=xml
        return client,wc

    def test_prepare_exact_paths_and_digest(self):
        run=self.root/'run'
        client,wc=self.fixture(run)
        with patch.object(release,'checkout',return_value=(wc,'10')):
            prepared=readme.prepare(client,run,EDIT)
        _,revision,version,trees,changes,digest=prepared
        self.assertEqual((revision,version),('10',VERSION))
        self.assertEqual(changes,list(readme.readme_targets(VERSION)))
        self.assertEqual(len(digest),64)
        self.assertEqual((wc/'trunk'/release.MAIN).read_bytes(),PHP)
        self.assertEqual((wc/'tags'/VERSION/release.MAIN).read_bytes(),PHP)
        self.assertIn('Practice together', (run/'README-DIFF.txt').read_text())
        self.assertEqual(json.loads((run/'README-PLAN.json').read_text())['plan_sha256'],digest)
        (wc/'trunk'/'other.php').write_bytes(b'changed')
        with self.assertRaises(release.ReleaseError):
            readme.check_staged(client,wc,trees,changes)

    def test_prepare_noop_and_one_changed_copy(self):
        for i, (trunk,tag,expected) in enumerate([(EDIT,EDIT,[]),(EDIT,BASE,[f'tags/{VERSION}/readme.txt'])]):
            run=self.root/str(i)
            client,wc=self.fixture(run,trunk,tag)
            with patch.object(release,'checkout',return_value=(wc,'10')):
                self.assertEqual(readme.prepare(client,run,EDIT)[4],expected)

    def test_unexpected_status_or_properties_block(self):
        run=self.root/'run'
        client,wc=self.fixture(run)
        with patch.object(release,'checkout',return_value=(wc,'10')):
            _,_,_,trees,changes,_=readme.prepare(client,run,EDIT)
        for text in ('<status><entry path="trunk/other.php"><wc-status item="modified" props="normal"/></entry></status>',
                     '<status><entry path="trunk/readme.txt"><wc-status item="modified" props="modified"/></entry></status>',
                     '<status><entry path="assets/x"><wc-status item="added" props="normal"/></entry></status>'):
            client.xml.side_effect=None
            client.xml.return_value=ET.fromstring(text)
            with self.assertRaises(release.ReleaseError):
                readme.check_staged(client,wc,trees,changes)

    def test_publish_plan_confirmation_concurrency_and_commit(self):
        for name, plan, approval, head, result, commits in [
            ('preview',None,'', '10',0,0),
            ('stale','b'*64,'PUBLISH README '+VERSION,'10',2,0),
            ('cancel',PLAN,'cancel','10',0,0),
            ('race',PLAN,'PUBLISH README '+VERSION,'11',2,0),
            ('success',PLAN,'PUBLISH README '+VERSION,'10',0,1),
            ('rejected',PLAN,'PUBLISH README '+VERSION,'10',3,1),
        ]:
            with self.subTest(name=name), contextlib.ExitStack() as stack:
                client=Mock()
                client.last_revision.return_value=head
                if name=='rejected':
                    client.commit_readme_interactive.side_effect=release.ReleaseError('protected tag')
                changes=list(readme.readme_targets(VERSION))
                for stream in ('stdin','stdout','stderr'):
                    stack.enter_context(patch('sys.'+stream+'.isatty',return_value=True))
                stack.enter_context(patch.object(release,'find_svn',return_value='svn'))
                stack.enter_context(patch.object(release,'SVN',return_value=client))
                stack.enter_context(patch.object(readme,'prepare',return_value=(self.root,'10',VERSION,{},changes,PLAN)))
                stack.enter_context(patch.object(readme,'check_staged',return_value=ET.Element('status')))
                verify=stack.enter_context(patch.object(readme,'verify_published',return_value='11'))
                stack.enter_context(patch('builtins.input',return_value=approval))
                code=readme.run_readme(self.path,publish=plan is not None,expected_plan=plan,
                                       username='author',work_dir=self.reports)
                self.assertEqual(code,result)
                self.assertEqual(client.commit_readme_interactive.call_count,commits)
                self.assertEqual(verify.call_count,int(name=='success'))
                if commits:
                    client.commit_readme_interactive.assert_called_once_with(self.root,VERSION,'author',changes)

    def test_verify_revision_and_published_trees(self):
        run=self.root/'run'
        client,wc=self.fixture(run)
        with patch.object(release,'checkout',return_value=(wc,'10')):
            _,revision,version,trees,changes,_=readme.prepare(client,run,EDIT)
        client.last_revision.return_value='11'
        def xml(*args, **kwargs):
            if args[0]=='info':
                return ET.fromstring('<info><entry><relative-url>^/plugin</relative-url></entry></info>')
            return ET.fromstring('<log><logentry revision="11"><paths>'+''.join(
                f'<path action="M" prop-mods="false">/plugin/{p}</path>' for p in changes
            )+'</paths></logentry></log>')
        client.xml.side_effect=xml
        def export(*args, **kwargs):
            rel=args[-2].removeprefix(release.REPO+'/').split('@')[0]
            shutil.copytree(wc/rel,args[-1])
        client.run.side_effect=export
        self.assertEqual(readme.verify_published(client,run,version,trees,changes,revision),'11')
        client.xml.side_effect=lambda *a, **k: (xml(*a, **k) if a[0]=='info' else ET.fromstring(
            '<log><logentry revision="11"><paths><path action="M">/plugin/trunk/code.php</path></paths></logentry></log>'))
        with self.assertRaises(release.ReleaseError):
            readme.verify_published(client,run,version,trees,changes,revision)
        client.last_revision.side_effect=['11','12']
        with self.assertRaises(release.ReleaseError):
            readme.verify_published(client,run,version,trees,changes,revision)

    def test_native_commit_only_allows_readme_paths(self):
        client=release.SVN('svn',self.root/'config')
        paths=list(readme.readme_targets(VERSION))
        with patch.object(client,'_commit_interactive') as call:
            client.commit_readme_interactive(self.root,VERSION,'author',paths)
            self.assertEqual(call.call_args.args[3],paths)
            for unsafe in (['trunk'],paths+['trunk/'+release.MAIN],[],['tags/other/readme.txt']):
                with self.assertRaises(release.ReleaseError):
                    client.commit_readme_interactive(self.root,VERSION,'author',unsafe)
            self.assertEqual(call.call_count,1)

    @unittest.skipUnless(shutil.which('svn') and shutil.which('svnadmin'), 'SVN CLI and svnadmin required')
    def test_local_repository_atomic_readme_commit_and_verification(self):
        repo=self.root/'repo'
        subprocess.run(['svnadmin','create',str(repo)],check=True)
        url=repo.as_uri()
        run=self.root/'run'
        run.mkdir()
        seed=self.root/'seed'
        for rel in ('trunk','tags/'+VERSION):
            folder=seed/rel
            folder.mkdir(parents=True)
            (folder/'readme.txt').write_bytes(BASE)
            (folder/release.MAIN).write_bytes(PHP)
            (folder/'other.php').write_bytes(b'<?php // unchanged')
        client=release.SVN(shutil.which('svn'),run/'config')
        client.run('import',seed,url,'-m','seed')
        with patch.object(release,'REPO',url):
            wc,revision,version,trees,changes,plan=readme.prepare(client,run,EDIT)
            self.assertEqual(changes,list(readme.readme_targets(VERSION)))
            client.run('commit','-m','readme only','--',*changes,cwd=wc)
            self.assertGreater(int(readme.verify_published(client,run,version,trees,changes,revision)),int(revision))


if __name__ == '__main__':
    unittest.main()
