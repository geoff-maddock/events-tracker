### A page for the Instagram bio link (#2580)

- **`/ig`** is made for someone who taps the bio link on a phone: pick venues and artists to follow, then today's events and the weekend's (on a Sunday, next weekend's), with links to search, the calendar and adding an event. While Wrapped is in season it shows the Wrapped banner too, so the bio link can point here all year.
- **Pick several at once.** A guest's picks are kept through sign up and email verification and all followed then, like a single guest follow (#2578); a member's are followed right away. `PendingActions::rememberFollows()` stores them as one action.
- The picks are the most popular active artists and venues (`PopularContent`, ids cached for an hour), without the ones a member already follows.
- The page is noindexed: search engines have the home page and `/events/this-weekend` for the same events. Instagram tags bio-link taps itself (`utm_source=ig`), so the link needs no tag.
- **Captions say "link in bio".** An Instagram post's caption now has one line pointing to the bio link, taking turns between a few, in place of the event's or artist's address, which Instagram doesn't make clickable. A post of the whole week says it once.
