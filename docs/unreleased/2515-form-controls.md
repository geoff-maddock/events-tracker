### One set of form controls (#2515)

The last hand-written inputs, selects and text areas (98, in 32 views, mostly list filters and admin pages) are now the shared `x-ui` controls.

- **One height.** Every text field and select is 42px tall, the height the searchable selects and the list filters already had. The fields of the add and edit forms were 36px, so they grow by 6px and now line up with the selects beside them.
- **One look.** Filter fields had five different mixes of corner radius, padding and focus ring; they share one now.
- **Errors are announced.** The related artists and tags selects of the event, blog and permission forms take their error and help text from their group, instead of each wiring it by hand.
- The "Do not repost" and "Hold date" checkboxes look like the other checkboxes.

For developers: don't write a raw `<input>`, `<select>` or `<textarea>` in a view; `FormControlsTest` fails on one and lists the few exemptions. An Alpine binding on a component is written `::value`.
