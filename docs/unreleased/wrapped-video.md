### Wrapped: save it as a video to share

The last card of a Wrapped has a **Save as video** button, for the owner only. It records a vertical 1080×1920 video of the year, with the soundtrack, that can be posted to an Instagram story or reel.

- **A shorter cut.** The video shows every card of the story for about four seconds, so a full Wrapped comes to about a minute. The cards, colours and animations follow the story's.
- **Made in the browser.** The cards are drawn on a canvas and recorded there in real time, so it takes as long as the video is, and the page has to stay open and in front while it records. Nothing is uploaded and nothing is rendered on the server.
- **MP4 where the browser can.** Chrome, Edge and Safari record an MP4, which is what Instagram takes. Firefox can only record WebM; the video is still saved, with a note saying so. A browser that can't record a canvas at all doesn't show the button.
- **Share or download.** When the video is ready it can be played back, downloaded, or, on a phone, handed straight to another app through the share sheet.
- **Photos come through the site.** A canvas that has drawn a photo from another origin can't be recorded, and the photo storage sends no CORS headers, so the video loads its photos from `/users/{id}/wrapped/{year}/image?src=…`. That route is for the owner alone and only fetches a URL that is one of the photos in their stored Wrapped.

An admin looking at someone else's Wrapped is not offered the video.

Deploy: `npm run build`.
