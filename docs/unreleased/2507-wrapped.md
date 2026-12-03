### Arcane City Wrapped: an animated year in review for every user (#2507)

Every user who marked shows as attending gets a **Wrapped** for the year: a story of full-screen cards, in the style of riso-printed gig flyers, that plays in the browser at `/users/{id}/wrapped/{year}`.

- **Cards**, each with its own animation: the year's flyers, shows marked (with a bar per year and a "Most ever" stamp), nights out on a dot calendar with the longest streak, the busiest night's flyers, top venues and neighbourhoods, genres, the most-seen act, days of the week, what the user added to the site, a bulk-import spike, the hours they edit, shows still to come, and a summary ticket.
- **A card only appears when the user has something for it.** No tags, no genre card; no contributions, none of the three contribution cards. With one or two shows the attendance cards give way to a short "quiet year" card.
- **Play:** auto-advance, tap or arrow keys to move, hold to pause, `m` to mute, Esc to close. With reduced motion every card is drawn complete and nothing advances by itself.
- **Sound** is a soundtrack synthesised in the browser (no audio files) with cues per card. It only ever starts from a click: the first screen offers "Play with sound" and "Start without sound", and every card has a sound toggle.
- **Private.** Only the owner and admins can open a Wrapped, whatever the profile's public setting; anyone else gets a 403. Everything is counted as the owner sees the site, so private events of others and unlisted entities never appear.
- **Offered in season.** From December 1 to January 31, a signed-in user with shows that year is asked once, "Watch your Arcane City Wrapped?". The user menu has a "Your Wrapped" link over the same weeks. Watching it or choosing "Not now" ends both for that year.
- **On the profile**, below the main profile section, the owner sees a banner for the latest year and links to earlier years. It stays there all year, watched or not.
- **Admin page** at `/admin/wrapped` (All Modules → Wrapped): everyone with shows in a year, their summary, when their Wrapped was generated, watched and dismissed, with **View Wrapped** and **Regenerate**. An admin opening someone else's Wrapped is recorded in the activity log (new "View" action) and doesn't count as watched.

Nothing is generated ahead of time: a Wrapped is computed the first time it is opened and stored in the new `user_wrapped` table. While its year is still running it is rebuilt at most once a day, so late-December shows land; after January 1 it is left as it is.

Counting: attendance comes from `event_responses` (attending only). A show's night is its stored local date, and each additional showing of a short run is a night of its own. Contributions come from the user's activity log.

Deploy: run the migrations (the `user_wrapped` table and the "View" action) and `npm run build` (the viewer is its own Vite entry). No scheduler or queue changes.

Not in this release: the API endpoint and the December 1 email.
