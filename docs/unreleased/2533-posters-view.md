### Posters: the Event Grid becomes a view of every event list (#2533)

- The list/grid switch above a list of event cards has a third option, **posters**: small whole flyers, many across, with the event's name, date and venue under each. Flyers are no longer cropped to a square, and nothing needs hovering to be read. A phone shows three across.
- The choice is remembered like the other two, and applies wherever event cards are listed: the events list, the time windows, search, tag, entity and series pages. Series and entity cards have no posters view and stay a grid.
- On the events list in date order, the first poster of each day carries the day above it.
- The Event Grid page is gone, with its nav item. Every `/events/grid/...` address redirects permanently to the matching `/events/...` list, filters kept, and opens it as posters (`?view=posters`, which any list link can carry).
- The events list shows fewer events a page than the grid did (it defaulted to 100); the per-page select raises it.
- The photos page's filter form posted to the grid; it now filters the photos page.
