# All plugins in one repository

Every AtoM plugin of this project lives in the `atom-plugins` repository, one
directory per plugin under `plugins/<name>Plugin/` (owner's decision,
2026-11-29). The layout was set up when the repository was created; this
record states it as a decision before the second plugin starts.

- Rules (`METADOC.md`), license (ADR 0001), glossary, roadmap, changelog and
  ADRs are shared by all plugins.
- Each plugin keeps its own version (`$version` in its configuration class) and
  its own install guide and manual.
- Releases are tagged per plugin: `<name>Plugin-v<version>`, for example
  `metaIsadSyncPlugin-v1.0.0`. `CHANGELOG.md` has one section per plugin
  release (`## [<name>Plugin <version>] - <date>`).
- Installing one plugin means copying its directory into `<atom>/plugins/`;
  nothing outside `plugins/<name>Plugin/` is needed at run time.

## Considered options

- One repository per plugin: separate history, issues and downloads, but the
  rules, license, glossary and decisions would be repeated in each repository
  and drift apart.
- Git submodules or subtree splits to publish each plugin alone: possible later
  if a plugin needs its own repository; the per-plugin directory and tags keep
  that door open.
