# Grilling session: metaIsadSyncPlugin v1 (2026-11-29)

Record of the design interview that produced
`docs/specs/metaIsadSyncPlugin-v1.md`. Each question shows the recommendation
made, the owner's answer and where the decision ended up. The session was held in
Portuguese; questions and answers are summarised here in English. When a later
question revised an earlier answer, both are kept and the revision is marked.

## Round 1

| # | Question | Recommended | Answer | Outcome |
|---|---|---|---|---|
| Q1 | How is the plugin triggered: command line (cron), button, or both? | Command line only | **Both**, because metadata can be updated in Archivematica and AtoM must be resynchronised | Spec: Triggers |
| Q2 | Apply ISAD at the same levels where AtoM applies Dublin Core? | Yes | Yes | Spec: Where metadata is applied |
| Q3 | If `dc.title` and `isad.title` are both present, does ISAD win? | ISAD wins | **Dublin Core prevails** | ADR 0003 |
| Q4 | Columns named `isad.` + exact AtoM ISAD template column? | Yes | Yes | Spec: ISAD columns |
| Q5 | Sync only descriptive fields, excluding import-control and structural columns? | Yes | Yes (later counted: 44 synced, 12 excluded) | Spec: Synced / Excluded fields |

## Round 2

| # | Question | Recommended | Answer | Outcome |
|---|---|---|---|---|
| Q6 | Does the Archivematica value overwrite a manual AtoM edit? | Yes | Ask the user when the field is already filled | Superseded by Q12, Q17, Q22 |
| Q7 | Does an emptied ISAD value clear the AtoM field? | Yes | Same as Q6 | Superseded by Q23 |
| Q8 | Accept repeated columns and `\|`-separated values? | Yes | Yes | Spec: Multiple values |
| Q9 | Create missing access-point terms, as AtoM's CSV import does? | Yes | Yes, and notify which terms were created | **Revised by Q29** |
| Q10 | Include events in v1, with the Dublin Core creation event prevailing? | Yes | Yes | Spec: Precedence |
| Q11 | Name the plugin `isadSyncPlugin`? | Yes | Use the prefix `meta` (the owner's company) | `metaIsadSyncPlugin` |

## Round 3

| # | Question | Recommended | Answer | Outcome |
|---|---|---|---|---|
| Q12 | Define a conflict (empty, equal, different) | As proposed | Proposed a **settings page** where the user chooses how to update, applied without questions | Led to Q17–Q24 |
| Q13 | Review screen before applying, per-field keep/replace | Yes | Replaced by the settings page | Superseded by Q22 |
| Q14 | Terminal asks; cron keeps and reports | Yes | Replaced by the settings page | Superseded by Q17–Q20 |
| Q15 | Report lists new terms/authorities and skipped conflicts, on screen and in Admin > Jobs | Yes | Yes | Spec: Recording and reporting |
| Q16 | Button on any DIP-imported description, syncing the whole AIP, for users who can edit | Yes | Yes | Spec: Triggers |

## Round 4

| # | Question | Recommended | Answer | Outcome |
|---|---|---|---|---|
| Q17 | Settings options: Ask / Always replace / Always keep, default Ask | Yes | Conflicts are resolved by the settings for every trigger, including the button; different values: update from Archivematica or keep AtoM; empty in AtoM: fill or not; equal values: nothing at all | Spec: Conflict rules |
| Q18 | With Ask, cron keeps and reports | Yes | Superseded (no Ask option) | – |
| Q19 | Global rules in v1, per-field rules in v2 | Yes | Owner doubted it: AtoM might auto-fill fields. **Test run** on AtoM 2.10.2: a title-only ISAD CSV import fills no ISAD field except publication status. Owner then stressed that the level of description is not set unless provided and is important (Q25–Q28). Global rules confirmed in the final summary | Spec: Conflict rules; `ROADMAP.md` (per-field rules later) |
| Q20 | Command-line option to override the settings for one run | Yes | Yes | Spec: Conflict rules |
| Q21 | Settings page for administrators only, showing the Storage Service connection status | Yes | Yes | Spec: Settings page |
| Q22 | No Ask option and no review screen | Yes | Yes | Spec: Conflict rules |
| Q23 | Filled in AtoM, emptied in Archivematica: clear or keep, default keep | Yes | Yes | Spec: Conflict rules |
| Q24 | Defaults: different keep AtoM; empty in AtoM fill | Yes | Yes | Spec: Conflict rules |

## Round 5

| # | Question | Recommended | Answer | Outcome |
|---|---|---|---|---|
| Q25 | Level of description always follows `isad.levelOfDescription`, ignoring conflict rules | Yes | Yes | ADR 0004 |
| Q26 | `isad.levelOfDescription` prevails over Archivematica arrangement levels | Yes | Yes | ADR 0004 |
| Q27 | Unknown level: not created, skipped and reported | Yes | Yes, and subjects, places, etc. must be controlled too | ADR 0005 |
| Q28 | Publication status stays out of the sync | Yes | Yes | Spec: Out of scope |
| Q29 | Revision of Q9: access points are never created; skipped and reported | Yes | Yes, plus an **Add** button in the report and a way to re-sync the incomplete descriptions afterwards | ADR 0005; Spec: Pending terms page |
| Q30 | `eventActors` must already exist as authority records | Yes | Yes | ADR 0005 |
| Q31 | Languages as ISO codes; invalid codes skipped and reported | Yes | Yes | Spec: Value formats |
| Q32 | Row whose file has no AtoM description: skipped and reported | Yes | Yes | Spec: Where metadata is applied |
| Q33 | Target AtoM 2.10 | Yes | Yes | Spec: Target versions |

## Round 6

| # | Question | Recommended | Answer | Outcome |
|---|---|---|---|---|
| Q34 | Pending terms page with Add / Add all | Yes | Yes | Spec: Pending terms page |
| Q35 | Adding requires AtoM permission; new levels only by administrators | Yes | Yes | Spec: Pending terms page |
| Q36 | Button to re-sync the affected descriptions | Yes | Yes | Spec: Pending terms page |
| Q37 | Mapping to an existing term deferred to v2 | Defer | **Mapping must be in v1** | Spec: Pending terms page |
| Q38 | "Use existing term" with suggestions ignoring case and accents | Yes | Yes | Spec: Pending terms page |
| Q39 | Remember mappings; editable on the settings page | Yes | Yes | Glossary: Term mapping |
| Q40 | Write the variant to the AtoM term's "Use for" labels? | No | No | ADR 0006 |
| Q41 | Remember Ignore, undoable | Yes | Yes | Glossary: Ignored term |

## Round 7

| # | Question | Recommended | Answer | Outcome |
|---|---|---|---|---|
| Q42 | Write values in the description's source culture; translations later | Yes | Yes | Spec: Value formats; `ROADMAP.md` |
| Q43 | Dates: `eventDates` free text, start/end `YYYY-MM-DD`; invalid skipped and reported | Yes | Yes | Spec: Value formats |
| Q44 | Command-line scope `--aip`, `--slug`, `--all` with METS checksums | Yes | Yes | Spec: Triggers |
| Q45 | Append a revision-history line when something changes | Yes | Yes, and asked whether the author is recorded | Spec: Recording and reporting |
| Q46 | Author: AtoM user for the button; `--user` for terminal and cron (service user) | Yes | Yes | Spec: Triggers, Recording and reporting |

## Open questions resolved after the specification was written

| # | Question | Recommended | Answer | Outcome |
|---|---|---|---|---|
| Q47 | `revisionHistory`: apply the synced value first, then append the plugin's line | Yes | Yes | Spec: Fields with special handling |
| Q48 | `eventActorHistories`: fill only when empty | Fill only when empty | Updating the history of an existing authority record is acceptable; creating authorities is not. Follows the conflict rules | Spec: Fields with special handling |

## Final confirmation

The owner confirmed the summary of all decisions and asked for the specification
and ADRs 0003–0006 to be written.
