# Sync button rendered through the footer component slot

AtoM 2.10.2 offers no extension point for adding an action to a description's
page: the ISAD view (`sfIsadPlugin/modules/sfIsadPlugin/templates/indexSuccess.php`)
and the actions bar (`apps/qubit/modules/informationobject/templates/_actions.php`)
are fixed templates, and a plugin cannot override templates of an application
module. The only component slot available on every page is `footer`
(`apps/qubit/templates/_footer.php`, declared empty in `apps/qubit/config/view.yml`).

The plugin fills that slot with its `syncButton` component on full-page `index`
views when no other plugin uses it. The component renders only for descriptions
that have an `aipUUID` property and users who can edit them, and a small inline
script (with AtoM's CSP nonce) moves the button into the actions bar next to
Edit and Delete. Without JavaScript the button stays above the footer.

The slot is set from the `template.filter_parameters` event, not
`view.configure_format`: the latter fires before `sfPHPView::configure()`, whose
compiled `view.yml` resets the slot to empty (symfony 1.4,
`sfView::initialize()`, `sfViewConfigHandler::addComponentSlots()`).

## Considered options

- Overriding `_actions.php` or the ISAD template: modifies AtoM base files,
  forbidden by `METADOC.md`.
- Adding the button to the sidebar context menu: also a fixed component
  (`informationobject/contextMenu`), same problem.
- No button, command line only: contradicts the specification ("Triggers").

## Consequences

- If another plugin or a future AtoM version fills the `footer` slot, the button
  is not shown; the command line still works.
- The relocation depends on the actions bar keeping the selector
  `#main-column ul.actions` (AtoM 2.10.2, Dominion B5 theme).
