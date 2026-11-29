# Removed values come from superseded dmdSecs

The conflict rule "Filled in AtoM, emptied in Archivematica" needs a signal that
a value was removed in Archivematica. The specification first used "an ISAD
column present with an empty value". That never reaches the METS: Archivematica
drops empty `metadata.csv` cells (`IgnoreEmptyStringValuesOrderedListsDict` in
`parseMetadataCSV()`, `archivematicaCreateMETSMetadataCSV.py`, v1.18.0), so a
blank `isad.nameAccessPoints` cell writes no element at all. Seen on the teaching
VM on 2026-11-29 with a metadata reingest.

A metadata reingest replaces a row's CUSTOM `dmdSec` with a new one
(`STATUS="update"`) and keeps the old one as `original-superseded` or
`update-superseded` (metsrw `FSEntry.add_dmdsec()`). The plugin compares the
current CUSTOM `dmdSec` with the superseded one it replaced: an ISAD column the
superseded `dmdSec` had and the current one lacks counts as emptied in
Archivematica and goes through the conflict rule (default "Keep AtoM"). A column
that was never in any `dmdSec` of the row is still ignored, so fields edited only
in AtoM are never touched.

## Considered options

- Treat every column missing from the current `dmdSec` as emptied: would clear
  AtoM fields that never came from Archivematica.
- Ask users to write a placeholder such as `NULL` in the cell: unusual for
  Archivematica users and easy to forget; AtoM's CSV import already reads `NULL`
  as empty only in event columns.
- Never clear: makes the rule "Clear in AtoM" useless.

## Consequences

- To remove a value, the archivist removes it from `metadata.csv` (empty cell or
  no column) and runs a metadata reingest; the next Sync applies the conflict rule.
- The first ingest can never empty anything; only a reingest can.
- The report lists the removed columns ("Removed in Archivematica (reingest)").
