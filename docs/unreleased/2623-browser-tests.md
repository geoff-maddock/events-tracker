### Browser tests on every pull request (#2623)

- A new check, "Browser tests", opens the site in Chromium with a freshly seeded database. It signs in and out, adds an event with a venue and a tag, says "I'm going" and follows a venue (signed in, and signed out through the sign-in page), filters the event list from a dropdown, loads the list's next page, and plays SoundCloud and Bandcamp while moving between pages.
- It also opens nine main pages at a phone's width and fails if one scrolls sideways.
- Any test fails on an uncaught JavaScript error, a server error, or a request to another site. The CDN files come from the same versions of their npm packages, and SoundCloud's and Bandcamp's players are stand-ins.
- Run it with `npm run test:browser`; `CLAUDE.md` says how. When it fails on GitHub, the run keeps screenshots and the app's log for a week. A deploy doesn't wait for it.
