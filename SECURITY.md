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

GitHub source publication is a separate maintainer operation. Use trusted
complete source snapshots only; regression tests execute local Python code.
The publisher refuses private paths, non-portable ZIP paths, obvious secret
patterns and mismatched baseline bytes. These checks do not prove an entire
source tree contains no personal data or secrets: review the complete plan,
especially deletions, workflow changes and configuration examples. The tool
uses the native Git credential helper and never accepts a password or token
as a CLI/config option. Local tests use disposable local repositories only.
Do not retry an uncertain push until you have checked the actual remote HEAD.
