### Lighter list pages: filter lists load when they are opened (#2593)

- The filter dropdowns for venues, artists, tags, promoters and series no longer put their whole list in the page. A list is fetched the first time its dropdown is opened, then works as before: the full list, with search. On production `/events` carried 3,298 options, 214 of its 505 KB before compression.
- This covers the events, attending, event photos, calendar, series, entities, threads, posts and photos lists. A chosen filter is still in the page, so its name shows straight away.
- A list that can't be loaded says so, and opening the dropdown again retries it.
- New address `GET /filter-options/{list}/{by}` returns one of the lists that were already in the page. There is none for users, so member names can't be collected from it. The user filters, and the series filter on `/threads` (which also lists the private series a member may see), are unchanged.

Deploy: `npm run build` (one CSS rule).
