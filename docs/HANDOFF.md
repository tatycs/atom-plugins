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

## Next steps

1. Scaffold `plugins/metaIsadSyncPlugin/` following AtoM's plugin format:
   `config/metaIsadSyncPluginConfiguration.class.php` with `public static $summary`
   and `public static $version` (required by `sfPluginAdminPlugin`), modules for the
   settings page, the pending terms page and the sync button, and a symfony task for
   the command line.
2. Plugin storage (tables) for settings, conflict rules, pending terms, term
   mappings, ignored terms and the METS checksums used by `--all`.
3. METS reader: fetch `METS.<aip-uuid>.xml` through the Storage Service
   `extract_file` endpoint (as `arStorageServicePlugin/.../extractFileAction.class.php`
   does), pick the most recent non-superseded DC and CUSTOM `dmdSec`s, map
   `isad_<lowercase>` elements back to the ISAD template columns.
4. Sync engine applying the precedence, conflict rules and controlled-vocabulary
   rules of the specification; revision-history line; report stored as an AtoM job.
5. Tests on the teaching machines with a real AIP whose `metadata.csv` has `dc.*`
   and `isad.*` columns.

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

## Notes on the cloud test environment

The first session ran AtoM 2.10.2 on the container's PHP 8.3 (with APCu), with
Percona 8.4 and Elasticsearch 7.10.1 (Docker Hub image) in containers. AtoM's own
Docker image could not be built there because Alpine's package mirror was blocked.
That environment is discarded with the cloud session.
