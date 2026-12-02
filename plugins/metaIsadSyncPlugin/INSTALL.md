# metaIsadSyncPlugin – installation

[Português](INSTALL.pt_BR.md) · User manual: [MANUAL.md](MANUAL.md)

metaIsadSyncPlugin applies the ISAD metadata recorded in Archivematica
(`isad.*` columns of `metadata.csv`) to the AtoM descriptions created from an
AIP, and syncs them again after a metadata reingest. It runs inside AtoM; the
operating system and the way AtoM is installed (Docker, virtual machine or a
server) do not matter, only the AtoM version and the services below.

## 1. Requirements

### Tested

| Component | Version |
|---|---|
| AtoM | 2.10.2 (Docker, Alpine Linux container) |
| PHP | 8.3.36 |
| Database | Percona Server 8.4 (MySQL 8 compatible) |
| AtoM theme | Dominion B5 (`arDominionB5Plugin`) |
| Archivematica | 1.18.0, Storage Service 0.24 |

### Required

1. **AtoM 2.10.x.** The plugin relies on classes and behaviour checked in the
   AtoM 2.10.2 code.
2. **PHP 8.3.36 or later** (or 8.4.27, 8.5.12), or a distribution package
   with the fixes backported. Earlier releases have two critical remote code
   execution vulnerabilities (CVE-2026-109618, CVE-2026-109619) that can be
   exploited without logging in, before AtoM or any plugin runs, so no plugin
   can work around them. See the
   [php.net advisory of 21 October 2026](https://www.php.net/archive/2026.php#2026-10-21-5).
3. **MySQL 8 or Percona 8**, as AtoM 2.10 requires. MariaDB is not supported:
   the plugin compares names with the `utf8mb4_0900_as_ci` collation, which only
   MySQL 8 has.
4. **AtoM's job worker (Gearman) running**, for the Sync button and "Sync
   affected descriptions". The command line works without it.
5. **`arStorageServicePlugin` enabled and configured** with the Archivematica
   Storage Service (endpoint, user, API key): the plugin reads the AIP METS
   through it.
6. **Archivematica uploads DIPs to this AtoM** (DIP upload configured in the
   Archivematica dashboard), so the descriptions exist before a Sync.

### Not tested

- AtoM 2.9 or earlier: probably needs changes (older theme, PHP and model).
- Themes other than Dominion B5: the plugin works, but the Sync button may stay
  above the page footer instead of the sidebar "Tasks" list.
- Archivematica versions other than 1.18: the METS format has been stable for
  several versions, but they were not tried.
- Very large AIPs (METS files of hundreds of megabytes).

### Large METS files

The plugin loads the whole AIP METS into memory and parses it with
`LIBXML_PARSEHUGE`, so libxml's usual size limits (10 MB per text node, 256
levels of nesting) do not apply: METS files of large AIPs exceed them. The
limits that still apply are PHP's `memory_limit` (the parsed document needs
several times the file size) and the job's run time. The METS only comes from
the Storage Service configured in AtoM, after authentication; network access
and external entities stay disabled (`LIBXML_NONET`, no entity substitution).
For very large AIPs, raise `memory_limit` for the job worker and the command
line, and prefer the command line or cron to the Sync button.

## 2. Installation

`<atom>` below is the AtoM root folder: `/atom/src` in AtoM's Docker images,
usually `/usr/share/nginx/atom` in a traditional installation. Run the `php`
commands from that folder, as the user that runs AtoM (`www-data` on Ubuntu),
or inside the AtoM container in Docker.

### 2.1 Download

Download the repository (or a release archive) and keep only the plugin folder:

```bash
git clone https://github.com/tatycs/atom-plugins.git
```

### 2.2 Copy the plugin into AtoM

```bash
cp -r atom-plugins/plugins/metaIsadSyncPlugin <atom>/plugins/
```

In Docker, copy it into the AtoM source folder mounted in the containers (the
one mounted as `/atom/src`), so both the web and the worker containers see it.

### 2.3 Enable the plugin

In AtoM: **Admin > Plugins**, tick **metaIsadSyncPlugin**, **Save**. Or from the
command line:

```bash
php symfony tools:atom-plugins add metaIsadSyncPlugin
```

### 2.4 Clear the cache

```bash
php symfony cc
```

Clearing the cache affects users who are working in AtoM; do it when nobody is.

### 2.5 Create the plugin tables and menu entries

```bash
php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:install
php symfony cc
```

This creates five tables (`meta_isad_sync_*`) and two menu entries: **Admin >
ISAD sync** (settings) and **Manage > Pending terms (ISAD)**. It is safe to run
again. The second `cc` makes the menus appear.

The plugin's commands use `bin/meta-isad`, not `php symfony`: AtoM's `symfony`
script does not see the tasks of plugins enabled in Admin > Plugins.

### 2.6 Restart the job worker

The worker learns the plugin's job (`metaIsadSyncJob`) when it starts.

- Docker: `docker restart <atom worker container>` (for example
  `atom-atom_worker-1`).
- Traditional installation (systemd): `sudo systemctl restart atom-worker`.

### 2.7 Check (optional)

```bash
php symfony tools:run plugins/metaIsadSyncPlugin/test/storeRoundTrip.php
php plugins/metaIsadSyncPlugin/bin/meta-isad help meta-isad:sync
```

The first command must end with "All checks passed." Both change nothing.

## 3. Configuration

1. **Storage Service connection:** **Admin > Settings > Storage Service**:
   endpoint (for example `http://storage-service:8000/api/v2`), user and API
   key of a Storage Service user. A dedicated user (for example `atom`) is
   recommended.
2. **Plugin settings:** **Admin > ISAD sync**:
   - **Conflict rules**: what to do when values differ, when a field is empty
     in AtoM, and when a value was removed in Archivematica.
   - **Permissions**: the AtoM groups that may change these settings and the
     groups that may run the plugin. Administrators can always do both; AtoM's
     own permissions still apply (editing the description, creating terms).

## 4. Command line and cron

```bash
php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync --user=<atom-user> --aip=<uuid>
php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync --user=<atom-user> --slug=<description-slug>
php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync --user=<atom-user> --all
```

- `--aip`: every description of that AIP; `--slug`: that description and the
  ones below it; `--all`: every imported AIP, skipping AIPs whose METS did not
  change.
- `--user` is the AtoM user recorded as the author of the changes; for cron,
  create a dedicated user.
- `--dry-run` shows the report without saving anything.
- `--on-different=update|keep`, `--on-empty-in-atom=fill|skip` and
  `--on-emptied-in-mets=clear|keep` override the conflict rules for one run.
- Every run's report is also stored in **Manage > Jobs**.

Cron example (traditional installation, every night at 2:00):

```cron
0 2 * * * cd /usr/share/nginx/atom && php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync --user=sync-bot --all
```

In Docker, run the same command with
`docker exec -w /atom/src <atom container> php plugins/metaIsadSyncPlugin/bin/meta-isad ...`.

## 5. Upgrading

1. Replace `<atom>/plugins/metaIsadSyncPlugin` with the new version.
2. `php symfony cc`
3. `php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:install` (applies
   any new table or menu entry; existing data is kept)
4. `php symfony cc`
5. Restart the job worker.

## 6. Uninstalling

1. **Admin > Plugins**: untick **metaIsadSyncPlugin**, **Save**; then
   `php symfony cc`.
2. **Admin > Menus**: delete "ISAD sync" and "Pending terms (ISAD)".
3. Remove `<atom>/plugins/metaIsadSyncPlugin`.
4. Optional, to remove the plugin's data (cannot be undone): drop the tables
   `meta_isad_sync_pending_term_object`, `meta_isad_sync_pending_term`,
   `meta_isad_sync_term_mapping`, `meta_isad_sync_ignored_term` and
   `meta_isad_sync_mets_checksum`, and delete the AtoM settings whose name starts
   with `meta_isad_sync_`.

Descriptions keep the values the plugin wrote; terms and authority records
created from the pending terms page stay in AtoM.

## 7. Troubleshooting

| Symptom | Cause and fix |
|---|---|
| "The task meta-isad:sync does not exist" | Use `php plugins/metaIsadSyncPlugin/bin/meta-isad`, not `php symfony`. |
| "Plugin tables missing" | Run `meta-isad:install` (section 2.5). |
| "No job worker is available" after the Sync button | Restart the job worker (section 2.6). |
| Menu entries do not appear | Run `php symfony cc` after `meta-isad:install`. |
| Texts in English in a Portuguese interface | Run `php symfony cc` after installing or upgrading. |
| Storage Service "HTTP 401" in the report | Wrong user or API key in Admin > Settings > Storage Service. |
| The Sync button is above the footer, not in "Tasks" | The theme is not Dominion B5; the button still works. |
| Folder rows (`objects/folder/`) listed as "Rows skipped" | Expected: Archivematica records folder metadata, but AtoM's DIP import never applies it (with or without an arrangement), so the plugin cannot either. |
| A language code is "not a valid code" | Use AtoM's codes (`pt`, `en`, `pt_BR`), not ISO 639-2 (`por`). |

More detail: [specification](../../docs/specs/metaIsadSyncPlugin-v1.md),
[decisions (ADRs)](../../docs/adr/), [changelog](../../CHANGELOG.md).
