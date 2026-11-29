# Sync button inserted into the page and moved to the sidebar Tasks list

AtoM 2.10.2 offers no extension point for adding an action to a description's
page: the ISAD view (`sfIsadPlugin/modules/sfIsadPlugin/templates/indexSuccess.php`),
the actions bar (`apps/qubit/modules/informationobject/templates/_actions.php`)
and the sidebar (`_actionIcons.php`, `_calculateDatesLink.php`) are fixed
templates, and a plugin cannot override templates of an application module.

The plugin listens to `response.filter_content` (`sfResponse::sendContent()`,
symfony 1.4; AtoM's `sfEacPlugin` uses the same event) and inserts the output of
its `syncButton` component before `</footer>` on HTML pages of a description.
The component renders only for descriptions created by a DIP import and users
who can edit them. A small inline script (with AtoM's CSP nonce) moves the two
items, the button and "Last sync: <date>", into the sidebar Tasks list, under
Calculate dates, which AtoM shows to the same users. Without that list, or
without JavaScript, they stay above the footer. The label is split over two
lines to fit the sidebar.

The description is taken from the page's action (`$this->resource`), not from
the route: AtoM reuses the matched route object when it generates other links,
such as the user menu, which replaces the route's `resource` before the page is
sent (seen on the teaching VM: a `QubitUser` on description pages).

## History

The first version filled the `footer` component slot from
`template.filter_parameters` and read the description from the route; it never
showed on ISAD description pages (2026-11-29). The owner then chose the sidebar
Tasks list over the actions bar, next to Calculate dates, which is also a
background job.

## Considered options

- Overriding `_actions.php`, `_actionIcons.php` or the ISAD template: modifies
  AtoM base files, forbidden by `METADOC.md`.
- The `footer` component slot: did not work on ISAD pages (see History).
- No button, command line only: contradicts the specification ("Triggers").

## Consequences

- The relocation depends on the sidebar keeping the Calculate dates link
  (`#action-icons a[href$="/calculateDates"]`, AtoM 2.10.2, Dominion B5 theme).
- Any error while rendering the button leaves the page unchanged.
