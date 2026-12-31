# Contributing

This project is specific to Moodle mmoGame and WordPress Octopus Learning
Games. Changes to the Moodle source and the WordPress-only code are
developed in their respective projects.

- Use Python 3.12 or later and run the converter regression suite:
  `python -m unittest discover -s tests -v`.
- Never hand-edit the live WordPress `generated/` or `shared/` folders.
  Review the corresponding Moodle input and converter adaptation instead.
- Native WordPress changes belong to the development plugin, outside the
  managed folders. Update the reviewed templates explicitly when a clean
  reference build must incorporate those changes.
- Preserve the exact pinned baseline and reviewed source snapshots.
  Update a reviewed input and its catalog hash together only after review.
- Exercise changes on a separate development installation. Native
  WordPress tests require an explicitly configured disposable database.
- Do not use SVN publication in CI, contributor tests or pull requests.
  Changes to publishing need local or mocked SVN/Git tests and explicit review.
  Do not publish the converter to GitHub from CI or a regression test.
- Do not commit `config.json`, secrets, working copies, backups or reports
  from real installations.

See [maintenance guide](docs/MAINTENANCE.md) and [QA checklist](docs/QA-CHECKLIST.md).
