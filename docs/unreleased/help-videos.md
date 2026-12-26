### New how-to videos: slots in the help page and beside what they explain

The help videos are being re-recorded for the current site, as ten short videos. This adds the places they will appear, each switched on by putting its YouTube id in `config/help_videos.php`.

- **One list of videos.** `config/help_videos.php` has a key per video (`overview`, `follow`, `add-event`, `find-shows`, `your-page`, `your-account`, `listen`, `series`, `wrapped`, `api`) with its title, length and whether it was filmed in portrait. A video with no `id` shows nowhere, so the links can ship before the videos are uploaded and appear one by one.
- **`<x-help-video key="…" />`** is a "Watch: title (length)" link to YouTube; with `embed` it is a thumbnail that loads the player (from `youtube-nocookie.com`) only when clicked, portrait videos in a narrow 9:16 frame.
- **Help page:** the five old embedded videos (2022, showing the old site) are gone. Each section shows its new video, the "Video tutorials" section lists the videos that are up, and it and its contents link are hidden while none are.
- **Elsewhere:** the overview in the home page's introduction for signed-out visitors; the follow video on Your Radar's "Get Started" panel and the empty list of your shows; the add-event, artist-or-venue and series videos under the image box of their create forms; the page video on the claim page; the account video on the email preferences page; the API video on the API guide.
- **Help page text brought up to date:** "I'm going" instead of a star, signed-out visitors can use Follow and I'm going, Add Occurrence for a series' night, a series' next date shows as a ring, cancelling sets Cancelled At (no email is sent), the flyer is analysed from the Event Image box, a paragraph on Listen, and Blade instead of Vue.

Deploy: nothing beyond the usual `config:cache`. To turn a video on, set its `id` and deploy.
