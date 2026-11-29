# Command line entry point in the plugin

AtoM's `symfony` script discovers tasks only in the plugins listed in
`config/ProjectConfiguration.class.php` (`sfSymfonyCommandApplication::loadTasks()`,
symfony 1.4, which reads `$configuration->getPluginPaths()` of the project
configuration). Plugins enabled in Admin > Plugins are stored in the `plugins`
setting and loaded only by the application configuration
(`sfPluginAdminPluginConfiguration::initialize()`, AtoM v2.10.2). None of
AtoM's database-enabled plugins ships a task. Verified on the teaching VM:
with the plugin enabled and the cache cleared, `php symfony help meta-isad:sync`
answers that the task does not exist.

The plugin therefore ships `bin/meta-isad`, a copy of AtoM's `symfony` script
whose command application also loads `lib/task/metaIsadSyncTask.class.php`:

    php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync --user=<user> --aip=<uuid>

## Considered options

- Adding the plugin to `ProjectConfiguration.class.php`: modifies an AtoM base
  file, forbidden by `METADOC.md`.
- `php symfony tools:run <file>` (`runCustomLogicTask`): accepts no arguments of
  its own, so `--aip`, `--user` and the rule overrides could not be passed.

## Consequences

- The command is `php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync`,
  not `php symfony meta-isad:sync`; cron entries use the longer form.
- The script must be run from inside the AtoM container (or host) with the AtoM
  root three levels above it; it changes to that directory itself.
- If AtoM changes its CLI bootstrap (`symfony`, `vendor/symfony/lib/command/cli.php`),
  the script has to follow.
