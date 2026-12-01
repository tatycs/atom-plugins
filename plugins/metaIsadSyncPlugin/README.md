# metaIsadSyncPlugin

**Installation and requirements:** [INSTALL.md](INSTALL.md) · [Português: INSTALL.pt_BR.md](INSTALL.pt_BR.md)

**User manual:** [MANUAL.md](MANUAL.md) · [Português: MANUAL.pt_BR.md](MANUAL.pt_BR.md)

Syncs ISAD metadata recorded in an Archivematica AIP METS (`isad.*` columns of
`metadata.csv`) to the AtoM descriptions created from that AIP by a DIP import.
Specification: [`docs/specs/metaIsadSyncPlugin-v1.md`](../../docs/specs/metaIsadSyncPlugin-v1.md).

Targets AtoM 2.10 and Archivematica 1.18. License: AGPL-3.0-or-later.

## Status

Version 1.0.0. Tested with real AIPs on AtoM 2.10.2 and Archivematica 1.18.0
(Storage Service 0.24): first ingest, metadata-only reingest (changed and
removed values), multi-level transfers, a custom structMap, authority records
and roles, and permissions by group. See `docs/HANDOFF.md` for the test log.

The command line syncs all 44 ISAD columns under the conflict
rules (free text, notes, access points and other controlled vocabularies,
languages and scripts, alternative identifiers, events, actor histories) and
appends a line to the revision history; unknown values go to the pending terms
page (`--dry-run` shows the report without saving). The Sync button and "Sync
affected descriptions" run the AtoM job `metaIsadSyncJob`; every run's report
is stored in Admin > Jobs.

## Layout

| Path | Contents |
|---|---|
| `config/metaIsadSyncPluginConfiguration.class.php` | Summary and version for Admin > Plugins; enables the modules; inserts the Sync button into description pages (ADR 0007) |
| `lib/metaIsadSyncFields.class.php` | The 44 synced and 12 excluded ISAD template columns; METS element name mapping |
| `lib/metaIsadSyncConflictRules.class.php` | The three conflict rules, their defaults and command line overrides |
| `lib/metaIsadSyncAip.class.php` | AIP UUID of a description (`aipUUID` property) |
| `lib/metaIsadSyncSchema.class.php` | The plugin tables (ADR 0009) |
| `lib/metaIsadSyncVocabulary.class.php` | Controlled vocabularies of the synced fields |
| `lib/metaIsadSyncTermStore.class.php` | Pending terms, term mappings and ignored terms |
| `lib/metaIsadSyncChecksumStore.class.php` | METS checksums used by `--all` |
| `lib/metaIsadSyncStorageService.class.php` | Fetches the AIP METS from the Storage Service |
| `lib/metaIsadSyncMetsReader.class.php` | Reads the current DC and ISAD metadata of each file and of the SIP level |
| `lib/metaIsadSyncFieldMap.class.php` | ISAD column to AtoM field, and the Dublin Core elements that prevail |
| `lib/metaIsadSyncEngine.class.php` | Applies a METS to the descriptions of an AIP under the conflict rules |
| `lib/metaIsadSyncReport.class.php` | Result of a Sync |
| `lib/metaIsadSyncRunner.class.php` | Runs a Sync over a list of AIPs (command line and job) |
| `lib/job/metaIsadSyncJob.class.php`, `config/gearman.yml` | AtoM job behind the Sync button |
| `lib/metaIsadSyncTermResolver.class.php` | Finds terms and authority records; creates them only from the pending terms page |
| `lib/metaIsadSyncMenus.class.php` | Menu entries for the plugin pages, created by `meta-isad:install` |
| `lib/metaIsadSyncPermissions.class.php` | Groups allowed to manage and to run the plugin (ADR 0011) |
| `lib/metaIsadSyncWeb.class.php` | Helpers for the web actions (POST and CSRF check, vocabulary labels) |
| `lib/task/metaIsadSyncInstallTask.class.php` | The `meta-isad:install` task |
| `i18n/` | Translations: `en` and `pt_BR` |
| `test/storeRoundTrip.php` | Round-trip test of the tables |
| `test/metsReader.php`, `test/fixtures/` | Test of the METS reader (no database, no network) |
| `test/engine.php` | Test of the sync engine (reads the database, saves nothing) |
| `test/vocabulary.php` | Test of controlled vocabularies (rolled-back transaction, creates no term) |
| `test/permissions.php` | Test of the group permissions |
| `test/fields.php` | Test of languages, identifiers, events and the revision-history line |
| `lib/task/metaIsadSyncTask.class.php` | The `meta-isad:sync` task |
| `bin/meta-isad` | Command line entry point that loads the task (ADR 0008) |
| `modules/metaIsadSyncSettings/` | Settings page, administrators only: `/metaIsadSyncSettings` |
| `modules/metaIsadSyncPendingTerms/` | Pending terms page: `/metaIsadSyncPendingTerms` |
| `modules/metaIsadSync/` | Sync button component and its `/<slug>/metaIsadSync/sync` action |

## Installation

1. Copy or link this directory to `plugins/metaIsadSyncPlugin` in the AtoM root.
2. Enable it in Admin > Plugins.
3. Clear the symfony cache (`php symfony cc`) when nobody is using the system.
4. Create the plugin tables and menu entries (safe to run again after an upgrade),
   then clear the cache again so the menus show:
   `php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:install`
   Menu entries: Admin > "ISAD sync" (settings) and Manage > "Pending terms
   (ISAD)"; they can be moved, renamed or deleted in Admin > Menus.
5. Restart the AtoM job worker (it reads the plugin's `config/gearman.yml` when
   it starts), so the Sync button can start `metaIsadSyncJob`.
6. Optional check: `php symfony tools:run plugins/metaIsadSyncPlugin/test/storeRoundTrip.php`

## Command line

Run from the AtoM root. AtoM's `symfony` script does not see tasks of plugins
enabled in Admin > Plugins, so the plugin has its own entry point (ADR 0008):

```
php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync --user=<atom-user> --aip=<uuid>
php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync --user=<atom-user> --slug=<description-slug>   # the description and its descendants
php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync --user=<atom-user> --all
php plugins/metaIsadSyncPlugin/bin/meta-isad help meta-isad:sync
```

Add `--dry-run` to see the report without saving anything. Options
`--on-different=update|keep`, `--on-empty-in-atom=fill|skip` and
`--on-emptied-in-mets=clear|keep` override the settings page for one run.
