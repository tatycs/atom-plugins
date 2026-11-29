# metaIsadSyncPlugin – user manual

[Português](MANUAL.pt_BR.md) · Installation: [INSTALL.md](INSTALL.md)

## 1. What the plugin does

When AtoM imports a DIP from Archivematica it reads only Dublin Core. The plugin
completes the description with the **ISAD(G)** fields you recorded in
Archivematica, and does it again whenever the metadata changes there.

```
metadata.csv (dc.* + isad.*) → Archivematica → AIP (METS) → DIP → AtoM
                                                   ↑                 ↓
                                  the plugin reads the AIP METS and completes the description
```

Archivematica is the source. Change the metadata there (reingest) and sync in
AtoM.

## 2. Preparing metadata.csv

### 2.1 General rules

- ISAD column = `isad.` + the exact column name of AtoM's ISAD CSV template
  (`isad.scopeAndContent`, `isad.arrangement`…).
- Put the `dc.*` columns **before** the `isad.*` ones.
- The `objects/` row = the whole set (becomes the intermediate description in
  AtoM). Always fill `dc.title` in it.
- One row per file: `objects/file.ext`.
- Folder rows (`objects/folder/`) are **not** applied: AtoM never uses folder
  metadata. They show in the report as "Rows skipped".

Example:

```csv
filename,dc.title,dc.date,isad.levelOfDescription,isad.scopeAndContent,isad.subjectAccessPoints
objects/,Faculty photographs,1965,File,Photographs of events.,
objects/photo1.jpg,Graduation 1965,1965,Item,Ceremony | conferral of degrees.,Graduations|Higher education
```

### 2.2 Synced columns (44)

| Kind | Columns |
|---|---|
| Text | identifier, title, extentAndMedium, archivalHistory, acquisition, scopeAndContent, appraisal, accruals, arrangement, accessConditions, reproductionConditions, physicalCharacteristics, findingAids, locationOfOriginals, locationOfCopies, relatedUnitsOfDescription, descriptionIdentifier, institutionIdentifier, rules, sources, revisionHistory |
| Notes | languageNote, publicationNote, generalNote, archivistNote |
| Vocabularies | levelOfDescription, descriptionStatus, levelOfDetail, subjectAccessPoints, placeAccessPoints, genreAccessPoints, nameAccessPoints |
| Languages and scripts | language, script, languageOfDescription, scriptOfDescription |
| Events | eventActors, eventTypes, eventDates, eventStartDates, eventEndDates, eventActorHistories |
| Identifiers | alternativeIdentifiers, alternativeIdentifierLabels |

Not synced: legacyId, parentId, qubitParentSlug, accessionNumber, repository,
digitalObjectPath, digitalObjectURI, culture, publicationStatus,
physicalObjectName, physicalObjectLocation, physicalObjectType.

### 2.3 How to fill them

| Case | How |
|---|---|
| Several values in a list | Separate with `\|` (`Graduations\|Higher education`) or repeat the column. |
| Text containing `\|` | Text columns keep the `\|`. |
| Languages and scripts | AtoM codes: `pt`, `en`, `pt_BR`, `Latn`. Not `por`. |
| Start and end dates | `YYYY-MM-DD`. `eventDates` is free text (`c. 1965`). |
| Events | The `event*` columns are read **by position**: the 1st actor goes with the 1st type and the 1st date. Use `\|\|` to leave a position empty. No type = Creation. |
| Who created, filmed, accumulated | `isad.eventActors` + `isad.eventTypes` (the role). |
| Person the record is about | `isad.nameAccessPoints` (shown as "Subject"). |
| Alternative identifiers | `isad.alternativeIdentifiers` and `isad.alternativeIdentifierLabels` with the same count. |

### 2.4 Dublin Core and ISAD in the same field

When a `dc.*` and an `isad.*` column reach the same AtoM field, **Dublin Core
wins** (AtoM already applied it). Examples: `dc.title` × `isad.title`,
`dc.description` × `isad.scopeAndContent`, `dc.subject` ×
`isad.subjectAccessPoints`. With `dc.creator` or `dc.date`, the Dublin Core
creation event wins; ISAD events of other types are added.

Exception: a filled `isad.levelOfDescription` **always** replaces AtoM's level.

### 2.5 Terms, authority records and roles

The plugin **never creates** terms, authority records, roles or levels on its
own. A value not found in AtoM becomes a **pending term** (section 5). Accents
matter: "Brasilia" does not find "Brasília"; case does not.

### 2.6 Custom structMap (arrangement levels)

For AtoM to build levels (Series → File → Item), add
`metadata/mets_structmap.xml` to the transfer with
`TYPE="logical" LABEL="Hierarchical"`, each `TYPE` matching an existing level of
description, and files in `CONTENTIDS="objects/…"`. Template:
[docs/test-data/structmap/mets_structmap.xml](../../docs/test-data/structmap/mets_structmap.xml).
In this mode there is no intermediate description, and an item without
`dc.title` gets its file name as title.

## 3. Syncing

### 3.1 Button

On the description, sidebar, **Tasks → Sync ISAD metadata from Archivematica**.

| Where you click | What is synced |
|---|---|
| Item | the item only |
| File | the file and its items |
| Series or fonds | everything below it, from every AIP |

While it runs: "Syncing… 0:07". When it ends the page reloads. "Last sync"
shows the last sync started from that description.

### 3.2 Command line

See [INSTALL.md, section 4](INSTALL.md#4-command-line-and-cron). Use
`--dry-run` to see what would change without saving.

### 3.3 Report

Every sync is stored in **Manage → Jobs**:

| Section | Meaning |
|---|---|
| Changes | what was changed |
| Conflicts kept | differences kept by the rules |
| Pending terms | values with no AtoM term |
| Invalid values | invalid codes or dates |
| Rows skipped | rows with no AtoM description (folders, `objects/` without intermediate) |
| Removed in Archivematica | columns removed in a reingest |

A changed description gets the line "Updated via Archivematica sync on … by …"
in its revision history.

## 4. Updating and removing values

1. Archivematica → **Archival storage** → AIP → **Re-ingest** → **Metadata only**.
2. **Ingest** → **Add metadata files** → choose the new `metadata.csv`.
3. Approve and wait until the AIP is stored.
4. AtoM → sync button.

To **remove** a value, leave it out of the reingest `metadata.csv`. The plugin
notices the column that disappeared. AtoM clears it only if the rule "Filled in
AtoM, emptied in Archivematica" is set to **Clear in AtoM**.

## 5. Pending terms

**Manage → Pending terms (ISAD)**:

| Action | Does |
|---|---|
| Add | creates the term, authority record or role in AtoM |
| Use existing term | links the value to an existing term (remembered) |
| Ignore | the value is ignored from now on (undo on the settings page) |
| Add all | adds everything you are allowed to create |
| Sync affected descriptions | syncs the descriptions with pending terms |

After Add or Use existing term, sync to apply.

## 6. Settings

**Admin → ISAD sync**.

### Conflict rules

| Situation | Options | Default |
|---|---|---|
| Values differ | Update from Archivematica / Keep AtoM value | Keep |
| Empty in AtoM, filled in Archivematica | Fill / Do not fill | Fill |
| Filled in AtoM, emptied in Archivematica | Clear in AtoM / Keep | Keep |

Equal values are never changed. Columns that were never in `metadata.csv` are
never touched.

### Permissions

Choose the groups that may **change the settings** and those that may **run the
plugin**. Administrators always can. Running also needs AtoM permission to edit
the description; adding terms needs permission to create them. New groups show
in the list as soon as they are created.

Also here: lists of **term mappings** (Remove) and **ignored terms** (Stop
ignoring).

## 7. Known limits

- Folder metadata is not applied (AtoM never uses it).
- Levels built by a custom structMap or an arrangement get no metadata.
- Only the description's source culture is synced; translations are not.
- In AtoM's pt_BR translation two roles are named "Produção"; use the English
  name (`Creation`) in `isad.eventTypes`.
- A removal is noticed only in a reingest; the first ingest never clears.
