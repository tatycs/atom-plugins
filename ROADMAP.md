# Roadmap

## Version 1
- `metaIsadSyncPlugin`: ISAD(G) descriptive metadata sent from Archivematica
  (`isad.*` columns in `metadata.csv`) synced to the descriptions created by the
  DIP import. Specification: `docs/specs/metaIsadSyncPlugin-v1.md`.

## Later versions
- Per-field conflict rules.
- Translations (cultures other than the description's source culture).
- Support for AtoM's other CSV templates (for example RAD, DACS, and others listed
  in AtoM's CSV import documentation and CSV templates page).
- metaIsadSyncPlugin: apply `metadata.csv` folder rows to the folder descriptions that an
  Archivematica arrangement creates in AtoM (matched by path, since AtoM keeps no link to
  the folder in the METS); needs an AIP with an arrangement to test.
