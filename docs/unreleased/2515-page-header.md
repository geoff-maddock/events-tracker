### One page title style (#2515)

Every page's title now comes from one component, `<x-page-header>`, instead of an `<h1>` written in each view (131 of them, in 17 different styles).

- **One size and colour.** A title is the text colour, 24px on a phone and 30px from a tablet up. Before, list pages had it in the link colour and other pages in the text colour, at anything from 24px to 36px. The name on an event, series, artist, venue or tag page keeps its larger size.
- **What sits with the title is laid out the same way everywhere**: the line under it, a "back to" link over it, the "/ Techno" crumbs beside it, and buttons to its right (under it on a phone).
- The landing page intro, the pop-out player, Wrapped and the error pages keep their own headings.

For developers: don't write an `<h1>` in a view; `PageHeaderTest` fails on one.
