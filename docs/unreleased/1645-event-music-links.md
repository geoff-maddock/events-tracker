### Music linked in an event's description plays in the player (#1645)

- Bandcamp and SoundCloud links in an event's description are in the player: on the event's page, in Tonight, This Week and This Weekend, and in every list of shows. They come after the event's artists, and links to an artist who is already on the event are left out.
- Saving an event, on the site or through the API, saves its music links in the database. They are looked up within about five minutes, so saving doesn't wait for Bandcamp or SoundCloud. Upcoming events saved before this are picked up too.
- SoundCloud results are kept in the database like Bandcamp's, instead of for a week in the cache. The table is now `audio_sources`.
- The command is now `php artisan audio:refresh` and covers both. `bandcamp:refresh` still works.
- Artists with their own domain (Bandcamp redirects their pages there, and it can't be read) are counted apart from failures and tried once a month. To make one play, link to the address in the embed code from Bandcamp's "Share / Embed", such as `https://bandcamp.com/EmbeddedPlayer/album=123/`.
- `php artisan audio:refresh --problems` lists the links that couldn't be read.
