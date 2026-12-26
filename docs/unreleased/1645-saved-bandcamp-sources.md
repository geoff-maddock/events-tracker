### Bandcamp music is saved, so it plays without asking Bandcamp (#1645)

- Artists whose link is their Bandcamp front page play again. Bandcamp refuses our server that page (403), so the releases are read from the artist's public `/music` page instead.
- The album and track ids, titles and artwork of each Bandcamp link are kept in the database (`bandcamp_sources`). The music itself still streams from Bandcamp's own player. A link is saved the first time it is opened in the player or in an Audio section, or within about five minutes of being added.
- `php artisan bandcamp:refresh` does the background lookups, ten links every five minutes with a pause between requests (`--limit`, `--pause`, `--dry-run`). Every run ends with how many links are saved, how many have music, and when the next check is due, even when nothing needed looking up. Saved links are checked again after 30 to 40 days.
- A refusal or an error is logged and never replaces what was saved. If Bandcamp asks us to slow down, or refuses three links in a row, all lookups stop for a while.
- When there is nothing to play, the player bar offers "Open on Bandcamp" (or SoundCloud).
