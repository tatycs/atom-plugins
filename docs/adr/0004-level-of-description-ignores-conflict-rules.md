# Level of description always follows `isad.levelOfDescription`

A non-empty `isad.levelOfDescription` replaces the AtoM value regardless of the
conflict rules and of any level assigned through Archivematica's arrangement. The
DIP import always writes a level (`Item` for files, `File` for the SIP-level
description, `qtPackageExtractorMETSArchivematicaDIP`), so under the default
"keep AtoM" rule an archival level such as `Series` would never be applied.

## Consequences

- A manual change of level in AtoM is overwritten by the next sync when the column
  has a value.
- A level not found in AtoM's taxonomy is not created; it becomes a pending term
  (ADR 0005).
