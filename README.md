# AtoM Plugins

Plugins for [Access to Memory (AtoM)](https://www.accesstomemory.org), built to
install on top of upstream AtoM without modifying its base code (`apps/`,
`lib/`, `config/`, `vendor/`).

## Plugins

| Plugin | What it does | Install | Manual |
|---|---|---|---|
| [metaIsadSyncPlugin](plugins/metaIsadSyncPlugin/) | Syncs ISAD metadata from Archivematica AIP METS files to AtoM descriptions | [EN](plugins/metaIsadSyncPlugin/INSTALL.md) · [PT-BR](plugins/metaIsadSyncPlugin/INSTALL.pt_BR.md) | [EN](plugins/metaIsadSyncPlugin/MANUAL.md) · [PT-BR](plugins/metaIsadSyncPlugin/MANUAL.pt_BR.md) |

## Repository layout

| Path | Contents |
|---|---|
| `plugins/` | One directory per plugin (`<name>Plugin/`), following AtoM's Symfony 1.4 plugin format |
| `docs/adr/` | Architecture Decision Records: what was decided and why |
| `GLOSSARY.md` | Domain vocabulary used in the project (created when the first term is defined) |
| `CHANGELOG.md` | Record of every change, by version |

## Change documentation

Every change to this repository is recorded in `CHANGELOG.md`. Decisions that
are hard to reverse, non-obvious and the result of a real trade-off are
recorded as ADRs in `docs/adr/`.

## License

AGPL-3.0-or-later, the same license as AtoM. See [`LICENSE`](LICENSE) and
[ADR 0001](docs/adr/0001-agpl-3.0-license.md).
