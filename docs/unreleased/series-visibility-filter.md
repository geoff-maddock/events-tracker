### Series lists show public series by default, with a visibility filter

The series list was meant to show only public series, but that default was dropped as soon as any other filter was applied (the filter form had no visibility field to carry it), so cancelled series came back with every search.

- The filter panel of the series lists has a **Visibility** select: All, or one visibility.
- **Public is the default** on the series list, the following list, the tag and related-entity lists and the text export. It holds whatever other filters are set, including on shared filter links that don't mention visibility.
- Choosing **All** (or another visibility) switches it off, and that choice is remembered like any other filter until Reset.
- **Cancelled series can be listed again.** The shared visibility rule keeps cancelled records out of every list, which had left the Cancelled Series page empty. The series lists now include them when asked: on that page, or with Visibility set to Cancelled or All. Private, proposal and guarded series follow the same rule as before.

Under the hood, `ListEntityResultBuilder::setFieldDefaults()` (the `fieldDefaults` argument of `startList()`) holds defaults that apply field by field, next to the all-or-nothing `setDefaultFilters()`.
