# metaIsadSyncPlugin

Syncs ISAD metadata recorded in an Archivematica AIP METS (`isad.*` columns of
`metadata.csv`) to the AtoM descriptions created from that AIP by a DIP import.
Specification: [`docs/specs/metaIsadSyncPlugin-v1.md`](../../docs/specs/metaIsadSyncPlugin-v1.md).

Targets AtoM 2.10 and Archivematica 1.18. License: AGPL-3.0-or-later.

## Status

Version 0.1.0 is a scaffold. The settings page saves the conflict rules; the
Sync button, the pending terms page and the command line validate their input
but do not change any description yet.

## Layout

| Path | Contents |
|---|---|
| `config/metaIsadSyncPluginConfiguration.class.php` | Summary and version for Admin > Plugins; enables the modules; adds the Sync button slot (ADR 0007) |
| `lib/metaIsadSyncFields.class.php` | The 44 synced and 12 excluded ISAD template columns; METS element name mapping |
| `lib/metaIsadSyncConflictRules.class.php` | The three conflict rules, their defaults and command line overrides |
| `lib/metaIsadSyncAip.class.php` | AIP UUID of a description (`aipUUID` property) |
| `lib/task/metaIsadSyncTask.class.php` | The `meta-isad:sync` task |
| `bin/meta-isad` | Command line entry point that loads the task (ADR 0008) |
| `modules/metaIsadSyncSettings/` | Settings page, administrators only: `/metaIsadSyncSettings` |
| `modules/metaIsadSyncPendingTerms/` | Pending terms page: `/metaIsadSyncPendingTerms` |
| `modules/metaIsadSync/` | Sync button component and its `/<slug>/metaIsadSync/sync` action |

## Installation

1. Copy or link this directory to `plugins/metaIsadSyncPlugin` in the AtoM root.
2. Enable it in Admin > Plugins.
3. Clear the symfony cache (`php symfony cc`) when nobody is using the system.

## Command line

Run from the AtoM root. AtoM's `symfony` script does not see tasks of plugins
enabled in Admin > Plugins, so the plugin has its own entry point (ADR 0008):

```
php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync --user=<atom-user> --aip=<uuid>
php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync --user=<atom-user> --slug=<description-slug>
php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync --user=<atom-user> --all
php plugins/metaIsadSyncPlugin/bin/meta-isad help meta-isad:sync
```

Options `--on-different=update|keep`, `--on-empty-in-atom=fill|skip` and
`--on-emptied-in-mets=clear|keep` override the settings page for one run.
