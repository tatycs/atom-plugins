# Controlled vocabularies are never created automatically

Terms (subjects, places, genres, levels of description, description status, level
of detail, event types) and authority records (names, event actors) that do not
exist in AtoM are not created by a sync. They become pending terms that a person
adds, maps to an existing term or ignores. AtoM's own CSV import creates missing
terms, so this deliberately departs from upstream behaviour to keep vocabularies
under archival control and avoid spelling variants multiplying.

## Consequences

- A sync can leave fields incomplete until the pending terms are resolved and the
  affected descriptions are synced again.
- The plugin needs its own storage for pending terms, term mappings and ignored
  terms.
