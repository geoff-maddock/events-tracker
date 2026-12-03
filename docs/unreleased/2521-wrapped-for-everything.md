### A Wrapped for tags, entities, series and the whole site (#2521, #2522, #2523, #2524, #2525)

The animated year-in-review is no longer only a user's. Tags, entities, series and the site itself each have one, built from public listings, and whoever can watch one can save it as a video to share.

- **Tags** (`/tags/{tag}/wrapped/{year}`): for anyone, signed in or not. Shows against earlier years and the tag's rank, a bar per month, the rooms it lives in, who carries it, first-timers, who books it, the tags it travels with, its biggest night, new followers.
- **Entities** (`/entities/{entity}/wrapped/{year}`): told as a venue's, a promoter's or an act's year, whichever the entity mostly was. Private to the people who can edit the entity until one of them presses **Make it public** on its last card; then anyone can watch it, and it can be made private again. An unlisted entity's can't be made public.
- **Series** (`/series/{series}/wrapped/{year}`): the editions listed this year, who came through, who was on the most, where it was held. Private and publishable like an entity's. Needs four public editions in the year.
- **The site** (`/wrapped/{year}`): every public show of the year, for anyone: the busiest night, the rooms and the new ones, the acts on the most bills, the genres and the ones on the way up, and how many people added or fixed a listing (a number, no names). Linked from the home page and from the end of each user's own Wrapped.
- **Where they're offered:** a banner on the tag, entity, series and home page from December 1 to January 31. An entity's or series' banner shows to its editors, and to everyone once it is public. Tags and entities need five public shows in the year.
- **The same for everyone:** only public events are counted, an unlisted entity is never named, and attendance and followers are totals without names. Each is built the first time it is opened, rebuilt at most daily while the year runs, and final once the year is over.
- **Telling them apart:** each kind has its own accent colour, and each subject its own tempo and key in the soundtrack. The last card and the video carry the subject's arcane.city address.
- **Under the hood:** `SubjectWrappedBuilder` does the counting and a new `subject_wrapped` table stores the results. Cards are pictures that take all their words from the payload, with two new ones (a bar per month, and a list of names scrolling past).
- **Deploy:** run the migrations (`subject_wrapped`) before the new code serves pages: entity and series pages read that table during the season.
