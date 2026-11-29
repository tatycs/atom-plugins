# AtoM Plugins

Vocabulary for plugins that extend how AtoM receives descriptive metadata from
Archivematica.

## Packages and sources

**AIP METS**:
The METS file stored inside an Archivematica AIP; the authoritative source of the
metadata a plugin reads.
_Avoid_: DIP METS, package METS

**DIP import**:
AtoM's native processing of a DIP uploaded by Archivematica, which creates
descriptions from the **AIP METS** copy carried in the DIP.
_Avoid_: DIP upload (that is the Archivematica side), ingest

## Metadata

**ISAD column**:
A `metadata.csv` column named `isad.` followed by the exact column name of AtoM's
ISAD CSV template, such as `isad.scopeAndContent`.
_Avoid_: ISAD field, custom column

**ISAD metadata**:
The values of the **ISAD columns** for one row of `metadata.csv`, as recorded in the
**AIP METS**.

## Operations

**Sync**:
Applying the current **ISAD metadata** of an **AIP METS** to the AtoM descriptions
created from that AIP by a **DIP import**, run again whenever the metadata changes in
Archivematica.
_Avoid_: re-import, update, refresh
