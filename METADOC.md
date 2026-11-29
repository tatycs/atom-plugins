# Development instructions

## Language
- All code, comments, commit messages and documentation are written in English.

## Commits
- Every commit is authored and committed by the repository owner, using the git
  identity configured in the clone (`git config user.name` / `user.email`).
- Do not add `Co-Authored-By`, session links or any other AI attribution
  trailers to commit messages.

## Recording changes
- Every change (code, configuration, documentation) is added to `CHANGELOG.md`,
  under `[Unreleased]`, in the same commit as the change.
- Decisions that meet three criteria (hard to reverse,
  surprising without context, the result of a real trade-off) become an ADR in
  `docs/adr/`.
- Domain terms defined during the work go into `GLOSSARY.md`.

## Sources
- AtoM and Archivematica behaviour is verified in the source code of the latest
  stable release tag of Artefactual's official repositories. Documentation is a
  secondary source; any divergence between code and documentation is recorded.
- When a decision relies on upstream code, cite the file, function, lines and tag.

## Constraints
- Never modify AtoM base files. All functionality lives inside `plugins/<name>Plugin/`.
- All plugins are licensed AGPL-3.0-or-later (ADR 0001).
