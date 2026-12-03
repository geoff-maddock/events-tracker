### Tag Wrapped, and a Wrapped for things that aren't users (#2521, #2523)

Every tag with at least five public shows in a year has a Wrapped: the same animated story as a user's, telling the year of the shows filed under it. Anyone can watch it at `/tags/{tag}/wrapped/{year}`, signed in or not, and save it as a video. The tag page links to it from December 1 to January 31.

- **The story:** shows this year against earlier years and where the tag ranks, a bar per month, the calendar of nights, the rooms it lives in, who carries it, who was on one of its bills for the first time, who books it, the tags it travels with, the weekday and usual start, its biggest night, how many people marked its shows as attending, new followers, what is still to come, and a ticket of the headline numbers with the tag's address.
- **The same for everyone:** only public events are counted, an unlisted entity is never named, and attendance and followers are totals without names. It is built the first time it is opened, rebuilt at most daily while the year runs, and final once the year is over.
- **Groundwork for more:** the counting lives in `SubjectWrappedBuilder` and the stories are kept in a new `subject_wrapped` table, ready for entities, series and the whole site. Cards are now pictures that take all their words from the payload, with two new ones (a bar per month, and a list of names scrolling past), and each kind of Wrapped has its own accent colour and its own take on the soundtrack.
- **Deploy:** run the migrations (`subject_wrapped`).
