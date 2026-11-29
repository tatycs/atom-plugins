# Plugin tables without Propel

The plugin needs its own storage for pending terms, term mappings, ignored terms
and the METS checksums used by `--all`. AtoM's plugins with tables
(`qtAccessionPlugin`, `qbAclPlugin`) declare them in `config/schema.yml` and
ship Propel classes generated together with AtoM's own model; their tables are
created by AtoM's installation SQL. Those plugins are always enabled in
`config/ProjectConfiguration.class.php`.

For a plugin enabled in Admin > Plugins this route does not work without touching
AtoM: `propel:build-model` collects every `*schema.yml` and regenerates all model
classes, including `lib/model/om/`, and `propel:insert-sql` recreates every table
(symfony 1.4 `sfPropelBaseTask`, AtoM v2.10.2).

The plugin therefore owns plain InnoDB tables prefixed `meta_isad_sync_`,
created by the idempotent task `meta-isad:install` (`CREATE TABLE IF NOT EXISTS`)
and accessed with `QubitPdo`. They use AtoM's charset and collation
(`utf8mb4`, `utf8mb4_0900_ai_ci`, as in `term`) and foreign keys to AtoM tables
with `ON DELETE CASCADE`, so deleting a description, term or authority record in
AtoM also removes the plugin rows that point to it.

Settings (the conflict rules) are not in these tables: they stay in AtoM's
`setting` table, written by `SettingsEditAction`.

## Considered options

- Propel `schema.yml` in the plugin: needs a model build that rewrites AtoM's
  generated classes and an SQL load that recreates AtoM's tables.
- Storing everything in `setting` or `property` rows: no foreign keys, no unique
  constraints and no efficient listing of pending terms with their descriptions.

## Consequences

- After installing or upgrading the plugin, an administrator runs
  `php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:install`. The settings
  page warns while the tables are missing.
- Schema changes in later versions are written as idempotent statements in the
  same task.
- Removing the plugin leaves its tables in the database until they are dropped
  by hand.
