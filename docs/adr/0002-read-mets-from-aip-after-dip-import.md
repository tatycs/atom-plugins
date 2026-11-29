# Read the METS from the AIP after the DIP import

AtoM offers no extension point inside the Archivematica DIP import: the SWORD
worker always builds the native `qtPackageExtractorMETSArchivematicaDIP`
(`qtPackageExtractorFactory::build()`, which derives the class from the
`X-Packaging` header that Archivematica hard-codes in `upload_qubit.py`), and
the extracted DIP is deleted when processing ends
(`qtPackageExtractorBase::__destruct()`, AtoM `v2.10.2`). We therefore act
after the import: each imported description keeps the `aipUUID` and
`relativePathWithinAip` properties, and the same METS is preserved inside the
AIP, so the plugin fetches `METS.<aip-uuid>.xml` from the Storage Service
through its `extract_file` endpoint, the endpoint AtoM already calls in
`arStorageServicePlugin` (`extractFileAction.class.php`).

## Considered options

- **Override the native extractor class** (same class name in a plugin):
  rejected; it depends on autoload order and breaks on AtoM upgrades.
- **Change base AtoM or Archivematica** to add a hook or a new packaging type:
  rejected; it violates the rule that base code is not modified.

## Consequences

- The plugin needs AtoM's Storage Service settings (`storage_service_api_url`
  and credentials) to be configured.
- The AIP must be stored and reachable when the plugin runs.
