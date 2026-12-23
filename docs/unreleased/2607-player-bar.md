### Player bar that stays while you browse (#2607)

- The Listen buttons can open a slim player at the bottom of the page instead of a separate window. It is one height whatever is playing, and the page leaves room for it.
- SoundCloud tracks use our own controls: play, pause, previous, next, position and volume, with the uploader's name, and SoundCloud's logo linked to the track. Bandcamp doesn't allow that, so its own small player sits in the same spot.
- A size button switches to a larger player, with a position bar for Bandcamp and SoundCloud's own waveform. Small is the default, and the choice is remembered. Bandcamp's player starts again when its size changes.
- The playlist opens above the bar: pick, reorder, remove, shuffle, clear (with Undo), follow the artist, and a Buy link where there is one.
- It can move to its own window and back, and only one tab or window plays at a time. The playlist is remembered in the browser.
- Off by default. Set `PLAYER_BAR_ENABLED=true`, and `PAGE_VISITS_ENABLED=true` so music goes on between pages. With it off, the Listen buttons open the player window as before.
- Tonight, This Week and This Weekend have a play button for their own shows (and the chosen tag), when someone on them has music linked.
