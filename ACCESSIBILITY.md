# Accessibility

The palette should work for everyone who uses a Filament panel, including people
who use only a keyboard, a screen reader, or high contrast mode. We use
[WCAG 2.2](https://www.w3.org/TR/WCAG22/) level AA as a guide. We do not claim
conformance, and the gaps we know about are listed below.

## What is supported

- **Keyboard.** Every command can be reached and run without a pointer. Type `?`
  in the palette for the list of shortcuts.
- **Focus.** Focus moves to the search input on open, stays inside the dialog,
  and returns to where it was on close.
- **Screen readers.** The palette is a labelled modal dialog with a combobox and
  listbox. The highlighted result is exposed through `aria-activedescendant`,
  and result counts, loading and errors are announced.
- **High contrast.** The highlighted row gets a system-coloured outline in forced
  colours mode, in the `standard` and `groups` templates.
- **Right-to-left.** Layouts mostly use logical CSS properties and the chevrons
  flip.
- **Languages.** Every string, including those only screen readers hear, can be
  translated.

The quick action buttons and the chevron on a row are pointer shortcuts, hidden
from assistive technology on purpose. Press Tab on the row to step inside and
reach the same commands.

## Known limitations

- Tab in the search input steps inside the highlighted row when it has actions,
  instead of moving to the next control. Screen readers are not told which rows
  can be stepped into.
- The search input is named only by its placeholder.
- Group headings are visible but not exposed to screen readers as groups.
- In the `preview` template, the side pane is hidden on narrow screens and its
  content is not announced when the highlight moves. The highlighted row also
  has low contrast and no forced colours outline.
- Placeholder text, and footer text in light mode, are below the 4.5:1 contrast
  that WCAG AA asks for.
- With reduced motion on, the loading spinner slows down but does not stop, and
  the palette still fades in and out.

The `standard` and `groups` templates are the better choice today if your users
rely on assistive technology.

## In your own panel

- Colours come from your panel theme and from CSS custom properties on
  `.fi-cp-root`. Check contrast after changing them. `--fi-cp-text-soft` sets the
  placeholder colour and `--fi-cp-text-muted` the footer text.
- Give commands labels that make sense without their icon or group heading.
- Turn off two-key shortcuts with `chords.enabled` in the config file if they
  clash with assistive technology.
- Published views no longer receive package updates, including accessibility
  fixes.

## Reporting a barrier

Open a
[bug report](https://github.com/usamamuneerchaudhary/filament-command-palette/issues/new?template=bug_report.md)
with your browser, operating system, any assistive technology, what you were
trying to do and what got in the way. If you would rather not post publicly,
email hello@usamamuneer.me.
