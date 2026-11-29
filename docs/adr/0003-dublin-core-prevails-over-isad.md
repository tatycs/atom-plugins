# Dublin Core prevails over ISAD

When a `dc.*` value and an `isad.*` value in the same `metadata.csv` row map to the
same AtoM field, the plugin keeps the Dublin Core value; ISAD only fills fields that
Dublin Core does not reach. A reader may expect the richer ISAD value to win, but
AtoM's native DIP import already writes the Dublin Core mapping, and keeping it
avoids two sources fighting over the same field.

## Considered options

- **ISAD prevails**: rejected by the project owner; it would silently override what
  AtoM's own import produced from Dublin Core.
