### Kept pages for visitors with no session (#1862)

- The home, popular, event, artist and venue, series and tag pages can be kept for five minutes and served to requests that carry no session. That is most crawlers, and people arriving from a search result or a shared link. Anyone who has a session, signed in or not, gets a page built for them as before.
- **Off by default.** Turn it on with `GUEST_PAGE_CACHE=true` in `.env`, then `php artisan config:cache`. `GUEST_PAGE_CACHE_SECONDS` changes the five minutes.
- Saving or deleting an event, artist, venue, series, tag, photo, thread, post, blog, link, location or contact drops the kept pages at once, so an event made private is not served from a copy. Counts, and a change that only links two things, can lag by up to five minutes.
- Each visitor still gets their own form token, still returns to the artist or venue page after signing in, and is still counted as a page view.
- On these pages a first-time visitor's Back button goes to the home page instead of the site they came from: that address belongs to one visitor and must not be kept.
- The `X-Guest-Cache` response header says `hit` or `miss`. Without it, the request was not one this applies to.
