# Changelog

All changes to this repository are recorded here.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added
- metaIsadSyncPlugin install guides: section on large METS files (`LIBXML_PARSEHUGE`, memory limit, network and
  entities disabled), suggested by Johan Pieterse on the AtoM Users list.
- metaIsadSyncPlugin install guides: PHP 8.3.36 or later is required, because earlier releases have two
  critical remote code execution vulnerabilities (CVE-2026-109618, CVE-2026-109619) fixed on 2026-10-21.
- ADR 0012: all plugins live in this repository, one directory per plugin, with per-plugin versions and tags.
- metaIsadSyncPlugin `test/webPermissions.php`: requests the plugin pages in-process as a passwordless
  non-administrator user and checks the Sync button, pending terms and settings access against the group settings.

### Changed
- metaIsadSyncPlugin README: status updated to 1.0.0 with the real-AIP tests; it still said "Not yet tried on a
  real AIP" (pointed out on the AtoM Users list).
- Removed environment-specific details before publishing: `test/webPermissions.php` uses `localhost`;
  `docs/HANDOFF.md` no longer names a home directory on the teaching VM.
- metaIsadSyncPlugin version 1.0.0; `docs/HANDOFF.md` records the screens tested on the teaching VM and the
  untested permissions check.

## [metaIsadSyncPlugin 1.0.0] - 2026-11-29

First release of metaIsadSyncPlugin (tag `metaIsadSyncPlugin-v1.0.0`).

### Added
- `LICENSE` with the AGPL-3.0 text (repository creation on GitHub).
- Initial repository layout: `plugins/`, `docs/adr/`, `README.md`, `CHANGELOG.md`, `METADOC.md`.
- ADR 0001: all plugins are licensed AGPL-3.0-or-later.
- English adopted as the project language for code and documentation.
- ADR 0002: read the METS from the AIP in the Storage Service after the DIP import.
- `GLOSSARY.md` with the terms AIP METS, DIP import, ISAD column, ISAD metadata and Sync.
- Glossary terms Conflict, Conflict rule, Pending term, Term mapping and Ignored term.
- `ROADMAP.md`: version 1 targets ISAD(G); AtoM's other CSV templates are deferred.
- Specification `docs/specs/metaIsadSyncPlugin-v1.md`, agreed in the grilling session.
- ADR 0003: Dublin Core prevails over ISAD.
- ADR 0004: level of description always follows `isad.levelOfDescription`.
- ADR 0005: controlled vocabularies are never created automatically.
- ADR 0006: term mappings stay in the plugin.
- `docs/decisions/2026-11-29-grilling-metaIsadSyncPlugin.md`: record of the 48 questions and answers of the grilling session.
- `docs/HANDOFF.md`: state of the work and next steps for the session on the owner's computer; links to the grilling record.
- `plugins/metaIsadSyncPlugin/` 0.1.0 scaffold: plugin configuration (`$summary`, `$version`), settings page saving the
  three conflict rules as AtoM settings, pending terms page (empty until the plugin storage exists), Sync button and
  action, task `meta-isad:sync` validating `--aip`/`--slug`/`--all`, `--user` and the rule overrides, lists of the 44
  synced and 12 excluded ISAD columns (checked against AtoM `v2.10.2`'s ISAD template), plugin `README.md`.
- ADR 0007: the Sync button is rendered through the `footer` component slot.
- `plugins/metaIsadSyncPlugin/bin/meta-isad`: command line entry point, because AtoM's `symfony` script does not
  discover tasks of plugins enabled in Admin > Plugins (ADR 0008).
- ADR 0008: the command line entry point lives in the plugin.
- metaIsadSyncPlugin translations in `i18n/en/messages.xml` and `i18n/pt_BR/messages.xml` (XLIFF, same format as
  AtoM's plugins), covering the 20 interface strings; checked on the teaching VM in both cultures.
- `GLOSSARY.md`: Brazilian Portuguese equivalents of the domain terms, used by the translations.
- metaIsadSyncPlugin storage: five `meta_isad_sync_*` tables (pending terms and their descriptions, term mappings,
  ignored terms, METS checksums), the idempotent task `meta-isad:install`, access classes `metaIsadSyncTermStore`,
  `metaIsadSyncChecksumStore` and `metaIsadSyncVocabulary`, a warning on the settings page while the tables are
  missing, and `test/storeRoundTrip.php` (runs in a rolled-back transaction). Created and tested on the teaching VM.
- ADR 0009: plugin tables without Propel.
- ADR 0010: removed values come from superseded dmdSecs.
- ADR 0011: institutions choose who manages and who runs the plugin.
- metaIsadSyncPlugin METS reader: `metaIsadSyncStorageService` fetches `METS.<uuid>.xml` through the Storage Service
  `extract_file` endpoint (AIP directory name from the package's `current_path`); `metaIsadSyncMetsReader` picks,
  for each original file and for the SIP-level `objects` directory, the current DC and CUSTOM `dmdSec` (not
  superseded or deleted, latest `CREATED`, later `DMDID` on a tie) and maps `isad_*` elements back to the template
  columns, splitting `|` values and reporting unknown `isad_*` names. Test `test/metsReader.php` with the fixture
  `test/fixtures/METS.reingested.xml` (31 checks pass).
- metaIsadSyncPlugin sync engine, first part: `metaIsadSyncEngine` applies free-text columns and notes under the
  conflict rules, with Dublin Core precedence (ADR 0003); `metaIsadSyncFieldMap` (column to AtoM field, after AtoM's
  CSV import and DIP import); `metaIsadSyncReport` (changes, conflicts kept, skipped rows, unknown and not yet synced
  columns). `meta-isad:sync` now syncs, with `--dry-run`. Test `test/engine.php` (33 checks pass on the teaching VM).
- metaIsadSyncPlugin sync engine, second part: controlled vocabularies. `metaIsadSyncTermResolver` resolves values
  through term mappings, ignored terms and exact names (case-insensitive, accent-sensitive) and never creates terms;
  the engine applies subject, place, genre and name access points, level of description (ADR 0004), description
  status and level of detail, and records unknown values as pending terms. Pending terms page with Add, Add all, Use
  existing term (suggestions ignoring case and accents) and Ignore; the settings page lists term mappings and ignored
  terms with Remove and Stop ignoring. Translations extended to 58 strings in `en` and `pt_BR`. Test
  `test/vocabulary.php` (19 checks pass on the teaching VM).
- metaIsadSyncPlugin sync engine, third part (a): languages and scripts (validated ISO 639 / ISO 15924 codes,
  `dc:language` precedence), alternative identifiers with labels, events (types, actors, dates; Dublin Core creation
  event precedence; invalid dates reported), actor histories, and the revision-history line ("Updated via Archivematica
  sync on <date> by <user>"), whose earlier occurrences are ignored when comparing. All 44 synced columns are now
  handled. The METS reader keeps empty positions in aligned columns (events, alternative identifiers). Test
  `test/fields.php` passes on the teaching VM (actor checks skipped: no authority record there).
- metaIsadSyncPlugin sync engine, third part (b): AtoM job `metaIsadSyncJob`, registered through the plugin's
  `config/gearman.yml`, writing the report to the job output; the Sync button and "Sync affected descriptions" on the
  pending terms page start it; command line runs are also stored in Admin > Jobs. `metaIsadSyncRunner` is shared by
  the command line and the job. Translations extended to 67 strings in `en` and `pt_BR`.
- `docs/test-data/`: sample `metadata.csv` with `dc.*` and `isad.*` columns for the real-AIP test, and what to expect.
- `docs/test-data/exercicio04-metadata.csv`: the `metadata.csv` used in the first real-AIP test on the teaching VM
  (copy of the owner's `exercicio 04` transfer); results recorded in `docs/HANDOFF.md`.



- metaIsadSyncPlugin permissions chosen by each institution: the settings page lists AtoM user groups that may change
  the settings and groups that may run the plugin; administrators always can, and AtoM's own permissions still apply
  (ADR 0011, `metaIsadSyncPermissions`, `test/permissions.php`). The Sync button shows "Syncing… m:ss" with a
  spinner while its job runs, is disabled meanwhile, and reloads the page when the job ends (new action
  `metaIsadSync/status`). Translations: 77 strings in `en` and `pt_BR`.
- metaIsadSyncPlugin menu entries: `meta-isad:install` adds Admin > "ISAD sync" and Manage > "Pending terms (ISAD)"
  to AtoM's menus (editable in Admin > Menus; existing entries are kept), and the pending terms page links to the
  settings for users who may manage them. Before, the plugin pages were reachable only by URL.
- metaIsadSyncPlugin installation guide in English and Brazilian Portuguese (`INSTALL.md`, `INSTALL.pt_BR.md`):
  requirements (tested, required, not tested), step-by-step installation for Docker and traditional installations,
  configuration, command line and cron, upgrading, uninstalling and troubleshooting; linked from both READMEs.
- metaIsadSyncPlugin report lists `metadata.csv` rows of subfolders as skipped (AtoM's DIP import never applies
  folder metadata, with or without an arrangement; checked in the code), instead of ignoring them silently. Found in the multi-level test on the teaching
  VM; `docs/test-data/niveis-metadata.csv` added.
- `docs/test-data/structmap/`: `metadata.csv` and `mets_structmap.xml` of the custom structMap test (Series > File >
  Item); results and the Archivematica and AtoM behaviour checked in the code are in the specification and the handoff.
- metaIsadSyncPlugin user manual in Brazilian Portuguese and English (`MANUAL.pt_BR.md`, `MANUAL.md`): preparing
  `metadata.csv`, Dublin Core precedence, terms and roles, custom structMap, syncing by level, report, metadata reingest,
  pending terms, settings and known limits; linked from the READMEs and the installation guides.
### Fixed
- metaIsadSyncPlugin settings page showed the browser title "Index setting": AtoM's settings menu component
  (`apps/qubit/modules/settings/actions/menuComponent.class.php`, 2.10.2) builds it from the action name. The settings
  and pending terms pages now set their own translated title.
- metaIsadSyncPlugin read no ISAD column from a metadata reingest: Archivematica nests `<mets:xmlData>` in the new
  CUSTOM `dmdSec`; the reader now walks through it (test fixture updated to match). A value removed in a reingest is
  now detected by comparing with the superseded `dmdSec`, since Archivematica drops empty cells (ADR 0010); the
  report lists removed columns. Found while removing a name access point by metadata reingest on the teaching VM.
- The Sync button never showed on ISAD description pages: AtoM replaces the route's resource with the logged-in user
  while building the page. It is now inserted through `response.filter_content` with the description taken from the
  page's action, and placed in the sidebar Tasks list under Calculate dates, on two lines, with "Last sync: <date>"
  (owner's choice; ADR 0007 rewritten). Translations: 71 strings in `en` and `pt_BR`.
- metaIsadSyncPlugin buttons on light backgrounds (pending terms rows, Stop ignoring, Search, the Sync button outside
  the actions bar) used the dark-bar style `atom-btn-outline-light` and were invisible; they now use `atom-btn-white`.
- Pending terms actions called a method of another action class, which symfony does not load; the access check now
  lives in `metaIsadSyncWeb`.
- The Add action is now `addTerm`: AtoM's route `add` (`/:module/add`) sent it to `edit`, giving "page not found".
  All plugin URLs were then checked to reach their actions. Found while testing the screens on the teaching VM.
- Event descriptions in the report no longer show a double space when the event has no actor.
- metaIsadSyncPlugin settings page was open to anonymous users: its `security.yml` used the key `settings:` (the
  action name in `arStorageServicePlugin`) instead of `all:`. Found on the teaching VM before any setting was saved.

### Changed
- metaIsadSyncPlugin pt_BR: "Pending terms" is now "Termos pendentes de avaliação" (page title, empty-list
  message, menu label, manual, install guide and glossary).
- metaIsadSyncPlugin: the Sync button now syncs the description where it is used and its descendants (an item only
  itself, a fonds everything below it, across all its AIPs) instead of the whole AIP, and shows on any description
  with imported descendants; "Last sync" shows the last Sync started there; "Sync affected descriptions" syncs only
  those descriptions; `--slug` follows the button. Only a Sync of a whole AIP stores its METS checksum. The job keeps
  its class name `metaIsadSyncJob` as name, like AtoM's jobs. Specification updated (owner's decision).
- Current plugin installed on the teaching VM; the job worker runs `metaIsadSyncJob` (recorded in `docs/HANDOFF.md`).
- The METS reader splits `|` only in list columns, as AtoM's CSV import does, and keeps a present but empty column as
  "emptied in Archivematica" while ignoring absent columns. Specification updated accordingly.
- The intermediate (SIP-level) description is found through its AIP relation, since the DIP import gives it no
  `aipUUID` property; the Sync button and `--all` use the same rule.
- Specification: named the three command line overrides (`--on-different`, `--on-empty-in-atom`, `--on-emptied-in-mets`).
- `docs/HANDOFF.md`: teaching environment confirmed (AtoM `v2.10.2`, Archivematica `v1.18.0`); next step 1 done.
- `ROADMAP.md` lists per-field conflict rules and translations as later work, and folder rows in arranged DIPs.
- Specification: resolved the open questions on `revisionHistory` (synced value first, then the plugin's line) and `eventActorHistories` (updates existing authority records under the conflict rules).
