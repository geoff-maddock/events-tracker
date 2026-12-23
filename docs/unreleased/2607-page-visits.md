### Page changes without a full reload (#2607)

- With `PAGE_VISITS_ENABLED=true`, links between the public pages (home, events, series, artists and venues, tags, calendar, radar, search) swap the page's body instead of loading a new page. It is what lets a player keep playing across pages. Off by default; when off, Turbo isn't downloaded and every link loads as before.
- The pages are listed in `config/page_visits.php`. Every other page, error pages, downloads and most forms still load in full.
- List filters become part of the address, so Back returns to the filtered list and the link can be shared.
- Before turning it on in production, turn off "Page changes based on browser history events" in Google Analytics (web stream, Enhanced measurement). The site sends one page view per page change itself.
