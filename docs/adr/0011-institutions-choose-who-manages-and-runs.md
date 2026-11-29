# Institutions choose who manages and who runs the plugin

Who may change the plugin settings and who may run the plugin (Sync button,
pending terms page, "Sync affected descriptions") differs from one institution to
another: the teaching VM already has a custom group, "estagiários". The owner
asked for this to be decided by each institution, not fixed in the code
(2026-11-29).

The settings page holds two lists of AtoM user groups (`acl_group`): groups that
may manage the settings and groups that may run the plugin. They are stored as
AtoM settings with a JSON list of group ids (`meta_isad_sync_groups_manage`,
`meta_isad_sync_groups_run`) and checked by `metaIsadSyncPermissions`.

- Administrators can always do both, so nobody locks the plugin by mistake; the
  administrator group is not listed.
- The plugin's groups only open the plugin; they never replace AtoM's own
  permissions. Running still needs permission to edit the description, and
  adding a pending term still needs permission to create terms or authority
  records.
- "authenticated" means every logged-in user; anonymous users can never manage
  or run the plugin.
- Defaults keep the earlier behaviour: settings for administrators only; running
  for every logged-in user who can edit the description.
- The command line is not affected: it is run by whoever administers the server.

## Considered options

- Fixed roles in `security.yml` (administrators only): what the plugin had; not
  adjustable per institution.
- AtoM's ACL permissions per action (Admin > Groups): AtoM has no ACL actions for
  plugins, and adding them would mean changing AtoM's ACL model.
