"""The unified CLI and SVN publication are tested without remote writes."""
import contextlib
import io
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch, Mock
import shutil
import json
import zipfile

import main
from olg import svn_release as svn
from olg.release_audit import REQUIRED, SECURITY_REQUIRED, PREFIX
from olg.release_policy import ARTWORK_RENAMES, RELICENSED, LICENSE_NEW, NEW_URL, SNAKES_CLIENT
from olg.source_sync import PORTS

class CliReleaseTests(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root=Path(self.temp.name)
        self.config=self.root/'config.json'
        self.config.write_text(json.dumps({'svn':'svn.exe','svn_username':'author','svn_work_dir':str(self.root/'reports')}), encoding="utf-8")
        self.output=contextlib.ExitStack()
        self.addCleanup(self.output.close)
        self.output.enter_context(contextlib.redirect_stdout(io.StringIO()))
        self.output.enter_context(contextlib.redirect_stderr(io.StringIO()))

    def test_explicit_zip_preview_requires_no_source_or_target(self):
        with patch.object(main,'run_release',return_value=0) as run, patch.object(main,'package_workspace') as build:
            self.assertEqual(main.main(['--config',str(self.config),'--svn-preview','test.zip']),0)
            run.assert_called_once_with(Path('test.zip'),publish=False,svn_executable='svn.exe',username='author',work_dir=str(self.root/'reports'))
            build.assert_not_called()

    def test_automatic_package_preview_and_blockers(self):
        self.config.write_text(json.dumps(dict(source='moodle', target='wp', output='review')), encoding="utf-8")
        with patch.object(main,'run_release',return_value=0) as run, patch.object(main,'package_workspace',return_value={'blockers':[],'package':'generated.zip'}):
            self.assertEqual(main.main(['--config',str(self.config),'--svn-preview']),0)
            self.assertEqual(run.call_args.args,(Path('generated.zip'),))
            self.assertFalse(run.call_args.kwargs['publish'])
        with patch.object(main,'run_release') as run, patch.object(main,'package_workspace',return_value={'blockers':['failed']}):
            self.assertEqual(main.main(['--config',str(self.config),'--svn-preview']),1)
            run.assert_not_called()

    def test_publish_requires_interactive_terminal(self):
        with patch('sys.stdin.isatty',return_value=False), patch.object(main,'run_release') as run, patch.object(main,'package_workspace') as build:
            self.assertEqual(main.main(['--publish']),2)
            run.assert_not_called()
            build.assert_not_called()

    def test_publish_explicit_zip_passes_intent(self):
        with patch('sys.stdin.isatty',return_value=True), patch('sys.stdout.isatty',return_value=True), patch('sys.stderr.isatty',return_value=True), patch.object(main,'run_release',return_value=3) as run:
            self.assertEqual(main.main(['--config',str(self.config),'--publish','test.zip']),3)
            self.assertTrue(run.call_args.kwargs['publish'])

    def test_modes_are_mutually_exclusive(self):
        with self.assertRaises(SystemExit):
            main.parse_arguments(['--apply','--publish','x.zip'])

    def test_native_test_gate_delegates(self):
        with patch.object(main,'load_config',return_value={'target':'wp'}), patch.object(main,'run_native_tests',return_value=1) as run:
            self.assertEqual(main.main(['--wp-tests']),1)
            run.assert_called_once_with({'target':'wp'})


class SvnReleaseTests(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root=Path(self.temp.name)
        self.path=self.root/'octopus-learning-games.1.12.2.zip'
        self.work=self.root/'review'
        files={name:b'fixture' for name in REQUIRED | SECURITY_REQUIRED}
        files.update({name:LICENSE_NEW for name in RELICENSED})
        files[SNAKES_CLIENT]+=b'\n'+NEW_URL
        files['licenses/assets.txt']=b'\n'.join(name.encode() for name in ARTWORK_RENAMES.values())
        files.update({'octopus-learning-games.php':(PORTS/'files/octopus-learning-games.php').read_bytes(),
                      'readme.txt':(PORTS/'files/readme.txt').read_bytes(),
                      'generated/layout.json':b'{"schema":4}',
                      'generated/languages/example.json':b'{}','shared/icon.svg':b'<svg/>'})
        with zipfile.ZipFile(self.path,'w') as archive:
            for name,data in files.items(): archive.writestr(PREFIX+name,data)
        self.stack=contextlib.ExitStack()
        self.addCleanup(self.stack.close)
        self.stack.enter_context(contextlib.redirect_stdout(io.StringIO()))
        self.stack.enter_context(contextlib.redirect_stderr(io.StringIO()))
        self.client=Mock()
        self.client.last_revision.return_value='10'
        self.stack.enter_context(patch.object(svn,'find_svn',return_value='svn'))
        self.stack.enter_context(patch.object(svn,'SVN',return_value=self.client))
        self.checkout=self.stack.enter_context(patch.object(svn,'checkout',side_effect=self.fake_checkout))
        self.stage=self.stack.enter_context(patch.object(svn,'stage_release',side_effect=self.fake_stage))
        self.stack.enter_context(patch.object(svn,'check_status'))
        self.verify=self.stack.enter_context(patch.object(svn,'verify_published',return_value='11'))
        self.stack.enter_context(patch('sys.stdin.isatty',return_value=True))
        self.stack.enter_context(patch('sys.stdout.isatty',return_value=True))
        self.stack.enter_context(patch('sys.stderr.isatty',return_value=True))

    def fake_checkout(self,client,run_dir):
        wc=run_dir/'svn-working-copy'
        (wc/'trunk').mkdir(parents=True)
        (wc/'tags'/'1.0.3').mkdir(parents=True)
        (wc/'trunk'/'readme.txt').write_text('Stable tag: 1.0.3\n', encoding="utf-8")
        (wc/'trunk'/svn.MAIN).write_text('Version: 1.0.3\n', encoding="utf-8")
        return wc,'10'
    def fake_stage(self,client,wc,package,old,new,version):
        shutil.rmtree(wc/'trunk')
        shutil.copytree(package,wc/'trunk')
        shutil.copytree(package,wc/'tags'/version)
    def state(self):
        return next(self.work.glob('release-*/PUBLICATION-STATUS.txt')).read_text(encoding="utf-8")
    def test_audit_and_preview_never_commit(self):
        self.assertEqual(svn.run_release(self.path,work_dir=self.work),0)
        self.assertIn('PREVIEW completed',self.state())
        audit=json.loads(next(self.work.glob('release-*/PACKAGE-AUDIT.json')).read_text(encoding="utf-8"))
        self.assertEqual(audit['blockers'],[])
        self.assertEqual(audit['sha256'],svn.sha256(self.path))
        self.client.run.assert_not_called()
        self.stage.assert_not_called()
        self.client.commit_interactive.assert_not_called()

    def test_reject_invalid_package_before_checkout(self):
        self.path.write_bytes(b'bad')
        self.assertEqual(svn.run_release(self.path,work_dir=self.work),2)
        self.checkout.assert_not_called()
        self.client.run.assert_not_called()

    def test_cancel_does_not_prompt_password_or_commit(self):
        with patch('builtins.input',return_value='no'):
            self.assertEqual(svn.run_release(self.path,publish=True,username='author',work_dir=self.work),0)
        self.assertIn('CANCELLED',self.state())
        self.stage.assert_called_once()
        self.client.commit_interactive.assert_not_called()
        self.client.run.assert_not_called()

    def test_approved_publication_one_commit_and_verify(self):
        with patch('builtins.input',return_value='PUBLISH 1.12.2'):
            self.assertEqual(svn.run_release(self.path,publish=True,username='author',work_dir=self.work),0)
        self.client.run.assert_not_called()
        self.client.commit_interactive.assert_called_once()
        args = self.client.commit_interactive.call_args.args
        self.assertEqual(args[1:], ('1.12.2', 'author'))
        self.assertEqual(args[0].name, 'svn-working-copy')
        self.assertFalse(self.client.commit_interactive.call_args.kwargs)
        self.verify.assert_called_once()
        self.assertIn('SVN CONTENT VERIFIED',self.state())

    def test_repository_changed_blocks_before_password(self):
        self.client.last_revision.return_value='11'
        self.assertEqual(svn.run_release(self.path,publish=True,username='author',work_dir=self.work),2)
        self.client.commit_interactive.assert_not_called()
        self.client.run.assert_not_called()

    def test_ambiguous_commit_does_not_retry(self):
        self.client.commit_interactive.side_effect=svn.ReleaseError('network interrupted')
        with patch('builtins.input',return_value='PUBLISH 1.12.2'):
            self.assertEqual(svn.run_release(self.path,publish=True,username='author',work_dir=self.work),3)
        self.client.commit_interactive.assert_called_once()
        self.client.run.assert_not_called()
        self.verify.assert_not_called()
        self.assertIn('UNCERTAIN',self.state())

    def test_repeated_version_is_blocked(self):
        def checkout(client,run):
            wc,rev=self.fake_checkout(client,run)
            (wc/'tags'/'1.12.2').mkdir()
            return wc,rev
        self.checkout.side_effect=checkout
        self.assertEqual(svn.run_release(self.path,work_dir=self.work),2)
        self.stage.assert_not_called()
        self.client.run.assert_not_called()
        self.client.commit_interactive.assert_not_called()


class SvnCommandTests(unittest.TestCase):
    """Exercise the real command builder (not the higher-level SVN mock)."""

    def setUp(self):
        temp = tempfile.TemporaryDirectory(prefix='olg svn test ')
        self.addCleanup(temp.cleanup)
        self.root = Path(temp.name)
        self.config = self.root / 'svn-config'
        self.client = svn.SVN('svn.exe', self.config)

    def test_delete_global_options_precede_end_of_options(self):
        completed = svn.subprocess.CompletedProcess([], 0, stdout=b'D removed', stderr=b'')
        wc = self.root / 'working copy'
        paths = ('trunk/old directory', 'trunk/old.php')
        with patch.object(svn.subprocess, 'run', return_value=completed) as execute:
            self.assertEqual(self.client.run('delete', '--', *paths, cwd=wc), b'D removed')
        command = execute.call_args.args[0]
        self.assertEqual(command, [
            'svn.exe', 'delete', '--non-interactive', '--no-auth-cache',
            '--config-dir', str(self.config), '--', *paths
        ])
        self.assertEqual(execute.call_args.kwargs['cwd'], wc)
        self.assertEqual(execute.call_args.kwargs['input'], b'')

    def test_native_commit_inherits_all_terminal_streams(self):
        completed = svn.subprocess.CompletedProcess([], 0)
        wc = self.root / 'working copy'
        with patch.object(svn.subprocess, 'run', return_value=completed) as execute, \
                contextlib.redirect_stdout(io.StringIO()), \
                patch('sys.stdin.isatty', return_value=True), \
                patch('sys.stdout.isatty', return_value=True), \
                patch('sys.stderr.isatty', return_value=True):
            self.client.commit_interactive(wc, '1.12.2', 'author')
        command = execute.call_args.args[0]
        self.assertEqual(command, [
            'svn.exe', 'commit', '--username', 'author', '--message',
            'Release Octopus Learning Games 1.12.2', '--force-interactive',
            '--no-auth-cache', '--config-dir', str(self.config), '--',
            'trunk', 'tags/1.12.2'
        ])
        self.assertNotIn('--non-interactive', command)
        self.assertNotIn('--password', command)
        self.assertNotIn('--password-from-stdin', command)
        self.assertEqual(execute.call_args.kwargs,
                         {'cwd': wc, 'timeout': 1200, 'check': False})

    def test_native_commit_fails_with_no_retry(self):
        completed = svn.subprocess.CompletedProcess([], 1)
        with patch.object(svn.subprocess, 'run', return_value=completed) as execute, \
                contextlib.redirect_stdout(io.StringIO()), \
                patch('sys.stdin.isatty', return_value=True), \
                patch('sys.stdout.isatty', return_value=True), \
                patch('sys.stderr.isatty', return_value=True):
            with self.assertRaisesRegex(svn.ReleaseError, 'Interactive SVN commit failed'):
                self.client.commit_interactive(self.root, '1.12.2', 'author')
        execute.assert_called_once()

    def test_native_commit_requires_terminal(self):
        with patch.object(svn.subprocess, 'run') as execute, \
                patch('sys.stdin.isatty', return_value=False):
            with self.assertRaisesRegex(svn.ReleaseError, 'interactive terminal'):
                self.client.commit_interactive(self.root, '1.12.2', 'author')
        execute.assert_not_called()

    def test_command_without_delimiter_retains_options(self):
        completed = svn.subprocess.CompletedProcess([], 0, stdout=b'1.14.5\n', stderr=b'')
        with patch.object(svn.subprocess, 'run', return_value=completed) as execute:
            self.client.run('--version', '--quiet')
        self.assertEqual(execute.call_args.args[0], [
            'svn.exe', '--version', '--quiet',
            '--non-interactive', '--no-auth-cache', '--config-dir', str(self.config)
        ])


@unittest.skipUnless(shutil.which('svn') and shutil.which('svnadmin'),
                     'SVN and svnadmin required for an isolated file:// repository test')
class LocalSvnStagingTests(unittest.TestCase):
    """Real SVN integration; only an ephemeral local repository is ever modified."""

    def test_stage_and_commit_removals_to_local_repository(self):
        with tempfile.TemporaryDirectory(prefix='olg-local-svn-') as tmp:
            root = Path(tmp)
            repository = root / 'repository'
            svn.subprocess.run([shutil.which('svnadmin'), 'create', str(repository)],
                               check=True, capture_output=True)
            url = repository.resolve().as_uri()
            client = svn.SVN(shutil.which('svn'), root / 'svn-config')
            seed = root / 'seed'
            (seed / 'trunk' / 'obsolete dir').mkdir(parents=True)
            (seed / 'trunk' / 'obsolete dir' / 'old.txt').write_bytes(b'delete subtree')
            (seed / 'trunk' / 'remove me.txt').write_bytes(b'delete file')
            (seed / 'trunk' / 'keep.txt').write_bytes(b'keep')
            (seed / 'trunk' / 'edit.txt').write_bytes(b'old')
            (seed / 'tags' / '1.0.3').mkdir(parents=True)
            (seed / 'tags' / '1.0.3' / 'marker.txt').write_bytes(b'old tag')
            (seed / 'assets').mkdir()
            (seed / 'assets' / 'marker.txt').write_bytes(b'listing asset')
            client.run('import', seed, url, '--message', 'Local test seed')
            package = root / 'package'
            (package / 'new dir').mkdir(parents=True)
            (package / 'new dir' / 'new.txt').write_bytes(b'add new file')
            (package / 'edit.txt').write_bytes(b'new')
            (package / 'keep.txt').write_bytes(b'keep')
            new = svn.inventory(package)
            with patch.object(svn, 'REPO', url):
                wc, revision = svn.checkout(client, root)
                old = svn.inventory(wc / 'trunk')
                self.assertEqual(svn.deletion_roots(old, new),
                                 ['obsolete dir', 'remove me.txt'])
                svn.stage_release(client, wc, package, old, new, '1.12.2')
                self.assertEqual(client.last_revision(url), revision, 'Staging must not commit')
                svn.equal_trees(svn.inventory(wc / 'trunk'), new, 'Local staged trunk')
                svn.equal_trees(svn.inventory(wc / 'tags' / '1.12.2'), new, 'Local staged tag')
                client.run('commit', '--message', 'Isolated local test commit',
                           'trunk', 'tags/1.12.2', cwd=wc)
                committed = client.last_revision(url)
                self.assertNotEqual(committed, revision)
                for rel, name in (('trunk', 'verified-trunk'), ('tags/1.12.2', 'verified-tag')):
                    client.run('export', '-r', committed, url + '/' + rel, root / name)
                    svn.equal_trees(svn.inventory(root / name), new, 'Local committed ' + rel)
                self.assertEqual(client.run('cat', url + '/tags/1.0.3/marker.txt'), b'old tag')
                self.assertEqual(client.run('cat', url + '/assets/marker.txt'), b'listing asset')
