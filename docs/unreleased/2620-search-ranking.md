### Search puts the name you typed first (#2620)

- Artists, venues and series called what you typed come first, then those with it as an alias, then names that start with it, names that contain it, and pages that only mention it. "Brillobox" used to list three other pages above Brillobox. Events are ordered the same way in the search box; on the search page upcoming events still come before past ones, and the name decides the order within each.
- Punctuation and spacing in names no longer matter: "mr. small's" finds Mr. Smalls and "bottle rocket" finds Bottlerocket.
- When nothing matches, the search looks for a name one or two letters away and shows its results, saying so: "brilobox" shows Brillobox. A search under five letters is not corrected.
- `GET /api/search` returns the corrected name as `spelling`, null when the results are for the keyword itself.
- The search box finds artists and venues by alias, as the search page did.
