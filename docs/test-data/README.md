# Test data for step 5

`exercicio04-metadata.csv` is the file used in the first real-AIP test
(2026-11-29): the owner's `exercicio 04` transfer with `isad.*` columns and a
row for `objects/`. Results are in `docs/HANDOFF.md`. Language codes must be
the ones AtoM uses (`pt`, `en`, `pt_BR`); ISO 639-2 codes such as `por` are
reported as invalid.

## Generic sample

`metadata.csv` is a sample for a real Archivematica transfer with three files
in `objects/`: put any two images named `foto1.jpg` and `foto2.jpg` next to a
`metadata/` folder holding this file, as Archivematica expects
(`<transfer>/metadata/metadata.csv`). The `dc.*` columns come before the
`isad.*` columns, as the specification recommends.

What each row exercises:

| Row | Exercises |
|---|---|
| `objects/` | SIP-level row: intermediate description, `dc.creator`/`dc.date` creation event, level of description, free text, a language, a note |
| `objects/foto1.jpg` | `\|` kept in free text, `\|` lists (subjects, languages), a place, an event of another type with valid dates, alternative identifiers with labels |
| `objects/foto2.jpg` | `dc.subject` prevailing over `isad.subjectAccessPoints`, a value not in AtoM (pending term), an invalid language code |

Expected after the DIP import and a Sync with the default conflict rules: the
values fill empty fields; "Valor que não existe no AtoM", "Formaturas",
"Ensino superior", "Educação" and "Marília" become pending terms unless those
terms exist in AtoM; "xx-invalido" is reported as invalid; "Série" and "Item"
must exist as levels of description in the AtoM interface language, otherwise
they are pending too.
