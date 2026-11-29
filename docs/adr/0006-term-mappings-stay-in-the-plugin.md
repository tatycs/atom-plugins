# Term mappings stay in the plugin

When a pending term is resolved by choosing an existing term ("Brasilia" to
"Brasília"), the mapping is stored by the plugin and reused by later syncs. It is
not written to the AtoM term's "Use for" labels, which would change the published
vocabulary as a side effect of a metadata sync.

## Consequences

- Mappings are visible and editable only on the plugin's settings page.
- Removing the plugin removes the mappings; AtoM's vocabulary is unaffected.
