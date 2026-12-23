### Trial pages for a player that keeps playing (#2607)

- `/player-trial` checks on real phones and in Safari whether music survives a page change: four plain pages with a bare player bar that plays SoundCloud and Bandcamp tracks from upcoming shows. Nothing links to it, and it is a 404 unless `PLAYER_TRIAL_ENABLED=true`.
- The bar sits outside `<body>`, the only part Turbo replaces on a page change. "Copy results" gives a log of what the browser did. The pages come out once the trial has an answer.
