### Event posters (#2569)

An admin can make a poster of any list of upcoming events, to save and share: tonight, this weekend or this week (with the same tag filter), the event list as its filters leave it, a tag, an artist or venue, a series, an event on its own, the events they're attending, the events from what they follow (as on Your Radar), or a hand-picked set (`/posters/events?ids=…`). The poster links are on those pages and the home page, and only admins see them; every poster route needs an admin for now.

The poster page offers six layouts (sticker wall, ticket stubs, receipt, marquee, transit map, polaroid wall) and twelve palettes, each after a scene (metal, hip-hop, jazz and experimental, indie, punk, techno, disco, an everything-goes default, and four with gradient grounds: reggae and latin, synthwave, psych, goth). A gradient palette fades its ground, header and footer while text stays solid, and the gradient goes into the saved image and video. The first palette follows the list's genre tags. **Extras** sprinkle small drawings into a poster's free corners: fruit, animals, plants, sparkles and music, in any mix (`?deco=fruit,plants`). A poster features up to five events (the most attended, then those with a flyer, then the soonest) and says how many more there are.

It animates on the page. **Save image** downloads a still 1080 × 1350 PNG, **Save video** a 9 second video of the animation (MP4 in Chrome, Edge and Safari, which Instagram needs; WebM elsewhere), made in the browser, and **Share** sends the image through the phone's share sheet.

Only public events and public venues are ever on a poster, whoever makes it. Photos are served from the site (`posters/photo/{event}`), since a browser can't save a canvas that drew a photo from the photo storage.
