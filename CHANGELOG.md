# Changelog

All changes to this repository are recorded here.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added
- `LICENSE` with the AGPL-3.0 text (repository creation on GitHub).
- Initial repository layout: `plugins/`, `docs/adr/`, `README.md`, `CHANGELOG.md`, `METADOC.md`.
- ADR 0001: all plugins are licensed AGPL-3.0-or-later.
- English adopted as the project language for code and documentation.
- ADR 0002: read the METS from the AIP in the Storage Service after the DIP import.
- `GLOSSARY.md` with the terms AIP METS, DIP import, ISAD column, ISAD metadata and Sync.
- Glossary terms Conflict, Conflict rule, Pending term, Term mapping and Ignored term.
- `ROADMAP.md`: version 1 targets ISAD(G); AtoM's other CSV templates are deferred.
- Specification `docs/specs/metaIsadSyncPlugin-v1.md`, agreed in the grilling session.
- ADR 0003: Dublin Core prevails over ISAD.
- ADR 0004: level of description always follows `isad.levelOfDescription`.
- ADR 0005: controlled vocabularies are never created automatically.
- ADR 0006: term mappings stay in the plugin.
- `docs/decisions/2026-11-29-grilling-metaIsadSyncPlugin.md`: record of the 48 questions and answers of the grilling session.
- `docs/HANDOFF.md`: state of the work and next steps for the session on the owner's computer; links to the grilling record.

### Changed
- `ROADMAP.md` lists per-field conflict rules and translations as later work.
- Specification: resolved the open questions on `revisionHistory` (synced value first, then the plugin's line) and `eventActorHistories` (updates existing authority records under the conflict rules).
