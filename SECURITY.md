# Security

Report suspected vulnerabilities privately to the project maintainer,
using GitHub private vulnerability reporting if enabled on the repository.
Do not post exploit details, SVN credentials, database passwords,
configuration files, real learner data or private server paths in a
public issue.

Include the converter version, relevant plugin versions, a sanitized
reproduction and the expected and observed behavior. Use a disposable
development installation. Publishing is an interactive maintainer-only
operation and must not run through automated workflows.

Never provide an SVN password to this tool as a command-line option or
store one in the project's JSON configuration. The SVN client handles
authentication directly when a maintainer explicitly publishes.
