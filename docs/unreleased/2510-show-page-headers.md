### Event, series and entity pages lead with the facts (#2510)

The first screen of these pages used to be a photo in a black box, with the date, venue and price in small grey text in the sidebar. Now the facts and the main action come first.

- **Events:** the date, doors and show times, venue (with a map link), ages and prices sit under the title in normal-size text. Below them are the actions: **I'm going** (it becomes "You're going" once answered), **Tickets**, **Add to calendar** and the event link. One button is filled at a time: "I'm going" until a member has answered, otherwise Tickets.
- **Series:** the schedule, start and end time, the next date and the venue sit under the title, with **Follow**, **Tickets** and the series link.
- **Entities:** roles, type and follower count under the name, with **Follow** and **Website**.
- **The star beside the title is gone.** Attending and following are the labelled buttons above.
- **Photos keep their own shape.** A portrait flyer or a square logo is shown as it is, up to 420px tall, with no black bars beside it. On event and series pages the description sits next to the photo when there is room. On a phone the title, facts and buttons come before the photo.
- **No empty boxes.** An Audio card with no players in it is removed, "Added by" and "Founded" only show when there is something to say, an entity's details card is skipped when it would be blank, and social links carry their names instead of being bare icons.
- **Share.** Each of the three pages has a **Share** button: the phone's share sheet where there is one, otherwise the link is copied.
- **Ages and prices are set apart**, as "18+ • Presale: $15 • Door: $15".
- A venue nothing is known about has no Venue Facts card, and a series with no details has no details card.
- The Audio card keeps its heading once the players load, in line with the Photos heading.
- The cards of the main column (Upcoming Events, Performs With, Lineup, Schedule, Past Events) use the same card as the sidebar, and the thread cards on event and series pages carry the same heading. A series' thread count reads "3 threads" instead of a bare number.
- A series page only holds a place for the Audio card when the series or its lineup has a SoundCloud or Bandcamp link, so the card no longer appears and then vanishes.
- A venue's social links appear once, in Venue Facts, not again in the card under it. The photo upload area has a visible dashed outline in both themes.
- The sidebar cards share one padding, long links in a description wrap inside their card, an entity with nothing coming up says "No upcoming events listed.", and one follower is "1 follower".

The main photo of the three pages is the `<x-show-photo>` component, and a card is `<x-show-card>` (`title`, `icon`, `subtitle`, an `aside` slot). A share button is any element with `data-share` (`resources/assets/js/share.js`).
