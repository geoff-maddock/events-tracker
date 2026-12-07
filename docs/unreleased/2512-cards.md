### Cards show the whole flyer, and lists have a compact view (#2512)

Event, series and entity cards cropped every picture to a square, so a portrait flyer lost its headline, and one card filled a phone screen.

- **The whole flyer.** A card's picture is a 4:5 frame that shows the entire photo over a blurred copy of itself. Nothing is cropped.
- **Compact rows.** A list can be shown as rows: a small picture, the title, the date, the venue and the first few performers, about 130px each. Phones start in this view, wider screens in the grid. The switch is on every page that lists cards (the events, entities and series lists, Tonight and the other time windows, search, Popular, Radar, tag, entity and series pages); the choice is remembered in that browser and applies to all of them.
- **A missing picture shows an icon**, not the browser's broken-image mark over the alt text, and its link goes to the page instead of an empty lightbox.
- **Short dates.** "Thu Dec 3 · 8 PM", with the year only when it isn't this year. The full date and end time are in the tooltip and on the event's page.
- **Lighter chips.** On cards a performer or tag chip is one link (the performer's page, the list filtered by the tag) without the second filter or info icon. Cards show up to four performers and four tags, then "+N". The venue is no longer repeated among the performers.

**Deploy:** run the migration, then `php artisan photos:generate-variants --cards --limit=500` until a run writes nothing (`--dry-run` first to see the count). Photos whose file is missing from storage are reported as failed and stay in the count. It writes an uncropped 600px `md-` copy of each primary photo. Until a photo has one, its card shows the 1200px hero image, which looks the same but is heavier.

For developers: the picture is `<x-card-media>`, the image is `Photo::getStorageCard()`, the date is `Event::cardDateLabel()`, and `plain` on `<x-entity-badge>` / `<x-tag-badge>` gives the single-link chip. A card part meant for one view only takes `card-grid-only-tw` or `card-list-only-tw`; the switch is `<x-card-view-switch>` and the view is `html[data-card-view]`, set in the layout's head script and by `resources/assets/js/card-media.js`.
