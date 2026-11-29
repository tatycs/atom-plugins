# Handoff

State of the work at the end of the first (cloud) session, 2026-11-29. The next
session runs on the owner's computer, with access to the AtoM and Archivematica
machines used for teaching.

## Done

- Repository layout, rules (`METADOC.md`), glossary, roadmap and changelog.
- ADRs 0001–0006 in `docs/adr/`.
- Agreed specification of the first plugin:
  `docs/specs/metaIsadSyncPlugin-v1.md`. No open questions.
- Questions and answers behind it:
  `docs/decisions/2026-11-29-grilling-metaIsadSyncPlugin.md`.
- No plugin code yet.

## Before starting

1. Configure the commit identity in the new clone so every commit is authored by
   the repository owner (see `METADOC.md`, section Commits):
   `git config user.name "<owner name>"` and `git config user.email "<owner email>"`,
   the same identity as the repository's initial commit.
2. Find out, from the owner, how the teaching machines are reached (VMs on the PC,
   university server over SSH, other) and which AtoM and Archivematica versions they
   run. The specification targets AtoM 2.10 and Archivematica 1.18.

## Second session (owner's computer), 2026-11-29

- Teaching environment: AtoM and Archivematica in Docker on one Hyper-V VM;
  the AtoM checkout is at `v2.10.2-2` (net zero: a commit and its revert) and
  Archivematica at `v1.18.0-7`. Access details and working rules are kept
  outside the repository.
- Step 1 below done: plugin 0.1.0 scaffold, installed and enabled on the
  teaching VM. Checked there: `bin/meta-isad meta-isad:sync` validates its
  options and `--all` runs; anonymous users get the login page on the settings
  and pending terms pages; description pages still render; the owner saved the
  conflict rules as an administrator; interface strings render in `en` and
  `pt_BR` (AtoM's default culture on the VM is `pt_BR`). Not checked: the Sync
  button (the VM has no description with an `aipUUID` yet).
- Every new interface string needs an entry in both `i18n/en/messages.xml` and
  `i18n/pt_BR/messages.xml`, using the pt_BR terms in `GLOSSARY.md`.
- `php symfony meta-isad:sync` does not work for database-enabled plugins;
  use `bin/meta-isad` (ADR 0008).
- `arStorageServicePlugin` is enabled on the VM and its settings point to the
  Storage Service with a dedicated user `atom`. Authentication checked with the
  plugin's client: the configured key gets 404 for an unknown package, a wrong
  key gets 401.
- The Storage Service on the VM has no AIP yet (checked 2026-11-29).
- Conflict rules are stored as AtoM settings (`meta_isad_sync_on_*`), saved by
  `SettingsEditAction` like `arStorageServicePlugin`; no table needed for them.
- The button uses the `footer` component slot (ADR 0007).

## Release 1.0.0, 2026-11-29

- Version 1.0.0 closed (tag `metaIsadSyncPlugin-v1.0.0`).
- Screens tested logged in as an administrator on the teaching VM: settings
  page with the permissions section (defaults: no group may change settings,
  "autenticado" may run the plugin); menu entries #69 and #70; pending terms
  page: Use existing term ("Exercícios" → subject "Animais"), Ignore
  ("Áudio"), both listed on the settings page and undone with Remove and Stop
  ignoring. Both values return as pending terms at the next sync of "Audio de
  exercício". Browser titles of the plugin pages fixed; pt_BR label changed
  to "Termos pendentes de avaliação".
- Sync button timer ("Sincronizando… 0:0X") seen by the owner on "Video do
  Susto (teste de autoridade)".
- Permissions as a non-administrator, tested 2026-11-29 with
  `test/webPermissions.php` (passwordless editor user `teste-isad`, created
  and deleted by the script; requests in-process): with "run" = autenticado
  the editor sees the Sync button and opens the pending terms page, and gets
  403 on the settings page; with "run" = no group the button is hidden and the
  pending terms page gives 403; with "run" = editor the button returns. 7/7
  passed; the setting was restored (absent, so defaults apply).

## Next steps

1. ~~Scaffold `plugins/metaIsadSyncPlugin/`~~ (done, 0.1.0).
2. ~~Plugin storage~~ (done): five `meta_isad_sync_*` tables created by
   `meta-isad:install` (ADR 0009), created on the teaching VM; round-trip test
   `test/storeRoundTrip.php` passes there. The tables are still empty. The
   pending terms page and the mapping and ignored lists on the settings page do
   not use them yet; that comes with step 4.
3. ~~METS reader~~ (done in the repository, tested with the fixture; not yet
   copied to the VM and not yet tried on a real AIP). `metaIsadSyncStorageService`
   and `metaIsadSyncMetsReader`; the `dmdSec` rules follow metsrw 0.6.1
   (`original`, `update`, `*-superseded`, `deleted`).
4. Sync engine applying the precedence, conflict rules and controlled-vocabulary
   rules of the specification; revision-history line; report stored as an AtoM job.
   In three parts:
   - ~~Part 1~~ (done, tested with unsaved descriptions and a dry run): free-text
     columns, notes, conflict rules, DC precedence, `--dry-run`.
   - ~~Part 2~~ (done; engine and resolver tested on the VM, web pages not yet
     tried there): controlled vocabularies, pending terms, pending terms page,
     mapping and ignored lists on the settings page. "Sync affected
     descriptions" needs the AtoM job and comes with part 3.
   - ~~Part 3a~~ (done, tested with unsaved descriptions; actor checks skipped,
     the VM has no authority record): events, languages and scripts,
     alternative identifiers, `eventActorHistories`, revision-history line.
     All 44 columns handled.
   - ~~Part 3b~~ (done in the repository; runner and job class checked on the
     VM, job not yet run by the worker): AtoM job and report in Admin > Jobs,
     Sync button, "Sync affected descriptions". The job worker
     (`atom-atom_worker-1`) must be restarted once to learn the new ability.
   Installed on the VM (2026-11-29, after a checkpoint): plugin copied, cache
   cleared, job worker restarted ("New ability: metaIsadSyncJob"). Checked
   there: a command line dry run stores its report as a job; a job sent to the
   worker for an unknown AIP runs, logs the Storage Service 404 and ends in
   error (messages in pt_BR); plugin pages ask anonymous users to log in; no
   PHP errors. Test jobs #2459 and #2460 remain in Admin > Jobs. Not checked:
   the pages as a logged-in user, and any Sync of a real AIP.
5. ~~Tests with a real AIP~~ (done 2026-11-29, command line). Parent
   description "Teste metaIsadSyncPlugin" (#2461, slug
   `teste-metaisadsyncplugin`) created in AtoM; a copy of the owner's
   `exercicio 04` transfer (`teste-metaIsadSync` in a transfer source location, original
   untouched) with `docs/test-data/exercicio04-metadata.csv` was started
   through the dashboard's internal `create_package` (processing config
   `atom`, access system ID = that slug); AIP
   `be56d8e8-77df-4487-bf57-79dcb3c7159f` stored, DIP imported by AtoM job
   #2462 (5 descriptions). Dry run, real run (16 changes, 3 pending terms,
   2 invalid values) and a second run (0 changes) behaved as expected; the
   saved values were checked in the database. Findings: `language` takes
   AtoM's two-letter codes (`pt`, `pt_BR`), so ISO 639-2 `por` is reported as
   invalid; an ISAD value is not reported when a Dublin Core value prevails.
   Screens tested by the owner (logged in) on 2026-11-29 after three fixes
   (invisible buttons, cross-action call, `add` route): Add created the
   place "Marília" (#2517); "Sync affected descriptions" started job
   #2518, which applied it to "Video do Susto". The Sync button now shows in
   the sidebar Tasks list (seen by the owner). Not yet tried: clicking it,
   Use existing term, Ignore and the settings lists.
   Authority and role test (2026-11-29): transfer `teste-autoridade` (AIP
   `595b87eb-…`, description "Video do Susto (teste de autoridade)" #2527) with
   `isad.eventActors`/`eventTypes`/`eventActorHistories`/`nameAccessPoints`;
   actor and role were pending, the owner added them (Marina Okada Ferreira
   #2538, role "Filmagem" #2539), and the button sync (job #2541) created the
   event, the history and the name access point. A metadata-only reingest with
   `isad.nameAccessPoints` removed (`docs/test-data/autoridade-reingest-metadata.csv`)
   then exposed two upstream behaviours (nested xmlData, dropped empty cells;
   ADR 0010); after the fix and a worker restart the button sync (job #2550)
   removed the access point and kept the event. The conflict rule "emptied in
   Archivematica" was set to "Clear in AtoM" by the owner for this test.
   Permissions by group (ADR 0011), the Sync progress indicator and the menu
   entries (Admin > ISAD sync #69, Manage > Pending terms (ISAD) #70) are
   installed on the VM; not yet seen logged in.
   `--all` checked as cron would run it (jobs #2552, #2553): the first run
   skipped the AIP whose METS was unchanged and synced the reingested one
   (0 changes, checksum stored); the second run skipped both.
   Multi-level test: series "Série de teste (vários níveis)" #2554 under the
   fonds, DIP of transfer `teste-niveis` (AIP `efad1003-…`) with subfolders;
   AtoM put the 4 items directly under the intermediate file #2557 (no folder
   descriptions). Dry runs by level: item 1 description, file 5, series 6,
   fonds 13 across 3 AIPs. Subfolder rows are now reported as skipped. The
   real sync of this AIP has not been run yet.
   AtoM on the VM builds odd slugs from accented titles ("s-erie-de-teste-
   v-arios-n-iveis", "exerc-icio-04-…"), probably the Alpine container's
   iconv transliteration; not a plugin issue.
   Custom structMap test: transfer `teste-structmap` (AIP `105b3a7b-…`) with
   `docs/test-data/structmap/`; AtoM built Série arranjada > Dossiê imagens /
   Dossiê mídia > items (#2600–#2617), applied Dublin Core to the items, used
   the file name as title where `dc.title` was missing and created no
   intermediate description. Plugin dry run: 5 changes on items, `objects` row
   skipped; no plugin change needed.
   Known issue: AtoM's pt_BR translation names two event types "Produção"
   (Creation, Manufacturing), so that value cannot be resolved reliably.
   The AtoM nginx access log stopped on 2026-11-23, so it cannot tell whether
   someone is using AtoM; ask the owner before clearing the cache.

## Upstream facts verified in code (useful while implementing)

| Fact | Where (tag) |
|---|---|
| The DIP carries a full copy of the AIP METS | Archivematica `MCPServer/assets/workflow.json`, "Copy METS to DIP directory" (`v1.18.0`) |
| `dc.*` columns go to `MDTYPE="DC"`; other columns to `MDTYPE="OTHER" OTHERMDTYPE="CUSTOM"`, element names normalised to lower case with `_` | `create_mets_v2.py` `createDmdSecsFromCSVParsedMetadata()`; `archivematicaFunctions.py` `normalizeNonDcElementName()` (`v1.18.0`) |
| Metadata reingest appends `dmdSec`s with `status="update"` | `archivematicaCreateMETSReingest.py` `update_metadata_csv()` (`v1.18.0`) |
| AtoM reads Dublin Core by the `dublincore` element, using one `dmdSec` per item (latest `CREATED`) | `lib/QubitMetsParser.class.php` `processDmdSec()`, `getDmdSec()` (AtoM `v2.10.2`) |
| The DIP import has no extension point and deletes the package at the end | `qtPackageExtractorFactory::build()`, `qtPackageExtractorBase::__destruct()` (AtoM `v2.10.2`) |
| Imported descriptions keep `objectUUID`, `aipUUID`, `relativePathWithinAip` | `qtPackageExtractorMETSArchivematicaDIP::addRelatedMetadata()` (AtoM `v2.10.2`) |
| AtoM's CSV import fills no ISAD field by itself except publication status | Tested on AtoM `v2.10.2`: title-only ISAD CSV imported and exported |
| Empty `metadata.csv` cells are dropped and never reach the METS | `archivematicaCreateMETSMetadataCSV.py` `parseMetadataCSV()` (`v1.18.0`); seen in a metadata reingest on the VM |
| A metadata reingest nests `<mets:xmlData><mets:xmlData>` in the new CUSTOM `dmdSec` | `archivematicaCreateMETSReingest.py` `update_metadata_csv()` + metsrw `add_dmdsec()` (`v1.18.0`); seen on the VM |
| Folder rows of `metadata.csv` are written to the folder's `dmdSec` | `create_mets_v2.py` directory divs get `DMDID` (`v1.18.0`); seen in the multi-level AIP |
| AtoM's DIP import never applies folder metadata | `qtPackageExtractorMETSArchivematicaDIP::process()`: physical structMap → `addChildrenFromOriginalFileGrp()` (files only); logical structMap → `createInformationObjectFromStructMapDiv()` sets title and level only (`v2.10.2`) |
| A custom structMap is accepted as `metadata/mets_structmap.xml` (files pointed by `CONTENTIDS`) and copied into the AIP METS | `create_mets_v2.py` `include_custom_structmap()` (`v1.18.0`) |
| AtoM uses a logical structMap only when `LABEL="Hierarchical"`; each `TYPE` must be an existing level, or the whole DIP upload fails | `QubitMetsParser::getStructMap()`, `getDipUploadMappings()` (`v2.10.2`) |
| A metadata reingest can be started and fed without credentials from inside the containers | SS `Package.start_reingest(pipeline, 'metadata')`; dashboard `_copy_from_transfer_sources()` and `MCPClient.approve_partial_reingest()` |

## Notes on the cloud test environment

The first session ran AtoM 2.10.2 on the container's PHP 8.3 (with APCu), with
Percona 8.4 and Elasticsearch 7.10.1 (Docker Hub image) in containers. AtoM's own
Docker image could not be built there because Alpine's package mirror was blocked.
That environment is discarded with the cloud session.
