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

**Conflict**:
A field whose AtoM value differs from the value expected from the **AIP METS**, or
which is empty on one side and filled on the other. Equal values are never a
**Conflict**.
_Avoid_: divergence, mismatch

**Conflict rule**:
The administrator's standing choice of how a **Sync** resolves one kind of
**Conflict** (different values, empty in AtoM, emptied in Archivematica), applied
without asking anyone at run time.
_Avoid_: conflict policy, merge strategy

## Controlled vocabularies

**Pending term**:
A value from **ISAD metadata** that names a term, authority record or level of
description not found in AtoM, so it was not applied during a **Sync**.
_Avoid_: missing term, new taxonomy

**Term mapping**:
A remembered link from a **Pending term**'s value to an existing AtoM term in the same
taxonomy, applied automatically by later **Syncs**.
_Avoid_: correspondence, alias, use-for

**Ignored term**:
A **Pending term** the user chose not to resolve; later **Syncs** skip it silently until
the choice is undone.

## Brazilian Portuguese (pt_BR)

Equivalents used in the plugins' `i18n/pt_BR/messages.xml`. "Settings" follows AtoM's
own pt_BR translation ("Definições").

| Term | pt_BR |
|---|---|
| Sync (noun / verb) | sincronização / sincronizar |
| Conflict | conflito |
| Conflict rule | regra de conflito |
| Pending term | termo pendente (de avaliação) |
| Term mapping | mapeamento de termo |
| Ignored term | termo ignorado |
| ISAD metadata | metadados ISAD |
| Settings | definições |

