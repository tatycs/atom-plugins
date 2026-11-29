# metaIsadSyncPlugin – version 1 specification

Status: agreed (grilling session, 2026-11-29). Vocabulary follows `GLOSSARY.md`.

## Purpose

Apply **ISAD metadata** recorded in an Archivematica **AIP METS** to the AtoM
descriptions created from that AIP by a **DIP import**, and **Sync** them again
whenever the metadata changes in Archivematica.

## Target versions

- AtoM 2.10 (tested against tag `v2.10.2`).
- Archivematica 1.18 (tag `v1.18.0`) as the producer of the METS.

## Input

### ISAD columns

In Archivematica's `metadata.csv`, an **ISAD column** is `isad.` followed by the exact
column name of AtoM's ISAD CSV template
(`lib/task/import/example/isad/example_information_objects_isad.csv`).

Archivematica writes non-DC columns to a `dmdSec` with `MDTYPE="OTHER"
OTHERMDTYPE="CUSTOM"` and normalises element names (non-word characters become
`_`, then lower case; `normalizeNonDcElementName()`), so `isad.scopeAndContent`
arrives as `<isad_scopeandcontent>`. The plugin maps these names back to the
template columns.

### Synced fields (44)

identifier, title, levelOfDescription, extentAndMedium, archivalHistory,
acquisition, scopeAndContent, appraisal, accruals, arrangement, accessConditions,
reproductionConditions, language, script, languageNote, physicalCharacteristics,
findingAids, locationOfOriginals, locationOfCopies, relatedUnitsOfDescription,
publicationNote, generalNote, subjectAccessPoints, placeAccessPoints,
nameAccessPoints, genreAccessPoints, descriptionIdentifier, institutionIdentifier,
rules, descriptionStatus, levelOfDetail, revisionHistory, languageOfDescription,
scriptOfDescription, sources, archivistNote, alternativeIdentifiers,
alternativeIdentifierLabels, eventDates, eventTypes, eventStartDates,
eventEndDates, eventActors, eventActorHistories.

### Excluded columns (12)

legacyId, parentId, qubitParentSlug, accessionNumber, repository,
digitalObjectPath, digitalObjectURI, culture, publicationStatus,
physicalObjectName, physicalObjectLocation, physicalObjectType.

### Multiple values

Both forms are accepted: a repeated column (one METS element per value, as
Archivematica writes it) and `|`-separated values (AtoM's template convention).
As in AtoM's CSV import, `|` splits only list columns (access points, event
columns, alternative identifiers, languages and scripts); free-text columns
keep it. A repeated free-text column is joined with line breaks; a repeated
note column gives one note per value.

### Present and absent columns

A column absent from a row's CUSTOM `dmdSec` is ignored for that row, so "Clear
in AtoM" never touches fields that were not in `metadata.csv`. Archivematica
drops empty cells, so a removed value shows only after a metadata reingest: an
ISAD column that the superseded CUSTOM `dmdSec` had and the current one lacks is
"emptied in Archivematica" for the conflict rules (ADR 0010). (A column present
with an empty value would count the same way, but Archivematica never writes
one.)

A metadata reingest writes the new CUSTOM `dmdSec` with a nested
`<mets:xmlData><mets:xmlData>`; the plugin reads through it.

### Source of the METS

The METS is read from the AIP in the Storage Service after the DIP import
(ADR 0002). When a metadata reingest has added newer `dmdSec`s
(`status="update"`, `archivematicaCreateMETSReingest.py`), the most recent
non-superseded DC and CUSTOM `dmdSec` of each file or directory is used.

## Where metadata is applied

The same levels where AtoM applies Dublin Core in a DIP import:

- each file-level description (`Item` by default);
- the intermediate description created from the SIP-level row (`objects/`), which
  AtoM only creates when the DIP has no arrangement (physical structMap).

A DIP whose METS has a logical structMap labelled "Hierarchical" (an Archivematica
arrangement, or a custom `metadata/mets_structmap.xml` with `TYPE="logical"
LABEL="Hierarchical"`) is imported by AtoM with one description per `div`: title
from `LABEL`, level from `TYPE` (which must be an existing level of description).
Items still get their Dublin Core and the `aipUUID`/`objectUUID` properties, so
they are synced; the structural levels have no metadata and no link to the METS,
and the `objects/` row has no intermediate description (reported as skipped).
An item without `dc.title` gets its file name as title in AtoM, so `isad.title`
replaces it only under "Update from Archivematica".

Rows of subfolders of `objects/` are not applied. Archivematica writes them to
the folder's `dmdSec`, but AtoM's DIP import never uses folder metadata: without
an arrangement it creates no folder descriptions, and with one
(`recursivelyAddChildrenFromStructMap()`) it gives them only a title and a level,
with no link back to the folder in the METS. They are listed in the report
("Rows skipped") whenever the whole AIP or its intermediate description is
synced.

File-level descriptions are matched through the `objectUUID` and `aipUUID`
properties stored by the DIP import. The intermediate description has no
properties; it is matched through its relation of type `AIP_RELATION_ID` to the
AIP record (`qtPackageExtractorMETSArchivematicaDIP::getParentForFileGrp()`).
A `metadata.csv` row whose file has no AtoM description is skipped and
reported.

## Precedence

1. **Dublin Core over ISAD**: when a DC element and an ISAD column map to the same
   AtoM field, the DC value is the expected value (ADR 0003). The creation event
   built from `dc:creator`/`dc:date` prevails over an ISAD creation event; ISAD
   events of other types are added.
2. **Level of description**: a non-empty `isad.levelOfDescription` always replaces
   the AtoM value, ignoring the **Conflict rules** and any level assigned through
   Archivematica's arrangement (ADR 0004).

## Conflict rules

For each synced field the plugin compares the expected value with the AtoM value:

| Situation | Behaviour | Default |
|---|---|---|
| Equal values | Nothing, ever | – |
| Different values | Update from Archivematica / Keep AtoM | Keep AtoM |
| Empty in AtoM, filled in METS | Fill / Do not fill | Fill |
| Filled in AtoM, emptied in METS | Clear in AtoM / Keep AtoM | Keep AtoM |

- The rules are set by administrators on the plugin settings page and apply to the
  button, the command line and cron alike; nobody is asked at run time.
- The command line can override them for one run with
  `--on-different=update|keep`, `--on-empty-in-atom=fill|skip` and
  `--on-emptied-in-mets=clear|keep`.
- In version 1 the rules apply to all fields; per-field rules are deferred.

## Controlled vocabularies

Subjects, places, genres, names (including `eventActors`), levels of description
and the other taxonomy-backed fields (`descriptionStatus`, `levelOfDetail`,
`eventTypes`) are never created automatically (ADR 0005). A value not found in
AtoM becomes a **Pending term**, unless a **Term mapping** or an **Ignored term**
already covers it.

- A value matches a term (or, for names, an authority record's authorised form
  of name) of the same taxonomy by exact name in any culture, ignoring case but
  not accents: "brasília" finds "Brasília", "Brasilia" does not. Joining
  spellings is left to a Term mapping.
- Access point columns are compared as sets. "Update from Archivematica"
  replaces the access points of that kind with the values found; values still
  pending are left out until they are resolved. When every value of a column is
  pending or ignored, the column is not compared.
- Dublin Core `subject` and `coverage` prevail over `subjectAccessPoints` and
  `placeAccessPoints` (ADR 0003).
- A single-term column (`levelOfDescription`, `descriptionStatus`,
  `levelOfDetail`) with several values keeps the last one.

### Pending terms page

- Lists each **Pending term** with its taxonomy and the affected descriptions.
- Actions per term: **Add** (create the term or authority record), **Use existing
  term** (search within the same taxonomy, with suggestions that ignore case and
  accents; the choice is stored as a **Term mapping**), **Ignore** (stored as an
  **Ignored term**, undoable). Bulk **Add all** is available.
- **Add** requires AtoM permission to create terms or authority records; new
  levels of description require an administrator.
- **Sync affected descriptions** re-runs the **Sync** for exactly the descriptions
  that had pending terms (not their whole AIPs).
- **Term mappings** live in the plugin and are listed and editable on the settings
  page; they are not written to AtoM's "Use for" labels (ADR 0006).

## Value formats

- `language`, `languageOfDescription`: ISO 639 codes; `script`,
  `scriptOfDescription`: ISO 15924 codes. Invalid codes are skipped and reported.
- `eventDates` is free text; `eventStartDates` and `eventEndDates` use
  `YYYY-MM-DD`. Invalid dates are skipped and reported.
- Values are written in the description's source culture; translations are
  deferred.

## Triggers

- **Button**, in the sidebar Tasks list (ADR 0007), shown to users who can edit
  the description when it or any of its descendants came from a DIP import. It
  syncs that description and everything below it, whatever the levels: on an
  item, only the item; on a file, the file and its items; on a fonds, the whole
  fonds, across every AIP its descriptions came from (owner's decision,
  2026-11-29, replacing "every description of that AIP"). Next to it, "Last
  sync" shows the last Sync started from that description.
- **Command line**: `--aip=<UUID>` (every description of that AIP),
  `--slug=<slug>` (that description and its descendants, as the button) or
  `--all` (every imported AIP, for cron). With `--all`, a stored checksum of each
  processed METS lets unchanged AIPs be skipped; only a Sync of a whole AIP
  stores it. `--user=<AtoM user>` is required; cron uses a dedicated service
  user. `--dry-run` prints the report without saving anything.

## Recording and reporting

- When at least one field changes, a line is appended to the description's
  revision history, for example
  `Updated via Archivematica sync on 2026-11-29 by <user>`.
- Each run produces a report (changes, conflicts kept, invalid values, pending
  terms, author) shown on screen or in the terminal and stored in AtoM's
  Admin > Jobs.

## Settings page

Holds the **Conflict rules**, the **Term mappings** and the **Ignored terms**, and
shows whether AtoM's Storage Service connection (`storage_service_api_url` and
credentials) is configured, without duplicating it.

It also holds two lists of AtoM user groups, chosen by each institution (ADR 0011):
groups that may change the settings and groups that may run the plugin (button,
pending terms page, "Sync affected descriptions"). Administrators can always do
both. Running still needs AtoM permission to edit the description, and adding a
pending term needs AtoM permission to create terms or authority records.
Defaults: settings for administrators; running for every logged-in user.

## Out of scope for version 1

- Publication status.
- Per-field conflict rules.
- Translations (cultures other than the source culture).
- AtoM CSV templates other than ISAD (see `ROADMAP.md`).

## Events, identifiers and codes

- Event columns are read in parallel by position, keeping empty positions
  (`Ana||Bia`); `NULL` counts as empty and a missing type means creation, as in
  AtoM's CSV import. Events are compared as a set of (type, actor, date, start
  date, end date). "Update from Archivematica" replaces the description's events
  with the expected ones; when the row has `dc:creator` or `dc:date`, AtoM's
  creation events are left alone and ISAD creation events are left out. An event
  whose type or actor is pending is not created.
- `alternativeIdentifiers` and `alternativeIdentifierLabels` are compared as
  (label, identifier) pairs; different counts are reported and skipped.
- A valid `dc:language` prevails over `language`; AtoM's DIP import keeps only
  the last one.

## Fields with special handling

- `revisionHistory`: the synced value is applied first (following the
  **Conflict rules**); the plugin's own line is appended afterwards. Lines
  matching `Updated via Archivematica sync on YYYY-MM-DD by <user>` are left
  out when comparing and kept after the synced value, so the plugin's own
  lines never cause a conflict.
- `eventActorHistories`: updates the history of an authority record that already
  exists, following the **Conflict rules**; authority records are never created
  (ADR 0005). The authority record is shared, so an update changes the history shown
  for every description linked to it. An empty position does not clear a
  history.

## Known upstream behaviour to document for users

- AtoM uses a single `dmdSec` per item, the one with the most recent `CREATED`
  (first one on a tie; `QubitMetsParser::getDmdSec()`). Since Archivematica creates
  the DC and CUSTOM `dmdSec`s in the same second, placing an `isad.*` column before
  the `dc.*` columns in `metadata.csv` may make AtoM's own DC import miss the Dublin
  Core (inference from static reading, not yet tested). Recommend `dc.*` columns
  first.
