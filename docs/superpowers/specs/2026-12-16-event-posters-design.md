# Event posters — design

## Intent

A fun, shareable picture of what's coming up: this weekend, a tag, a venue or
artist, a series, or a hand-picked set of events. Anyone can open the poster
for a list on arcane.city, watch it animate, and save it as an image to post on
Instagram, Discord or anywhere else. It is a playful output that leads people
back to the site, not a restyle of the site (the visual identity stays as is,
2026-12-09).

## Goals

- A poster page for: a time window (tonight, this weekend, this week, with the
  same optional `?tag=`), a tag, an artist/venue page, a series, and a
  hand-picked list of event ids.
- Every visitor, signed in or not, can open it and save the image. Not just the
  owner of a page, not just admins.
- It features a few events (up to 5) and ends with "+N more at arcane.city".
- "Save image" downloads a 1080×1350 PNG (Instagram portrait). Where the device
  can share files (phones), "Share" opens the share sheet with the image;
  elsewhere it shares the link.
- The page shows the poster animated (entrance, gentle idle motion), except
  for visitors who ask for reduced motion. The saved image is the still poster.

## Non-goals (this PR)

- More layouts. Each new one is a Blade view plus a line in `PosterLayouts`.
- A server-rendered PNG and link previews with the poster as `og:image`
  (approach B). Can be added later by rendering the same templates on the
  server.
- Saving the animation as a video (the way Wrapped does).
- An API endpoint.

## Anti-goals

- A poster that names a private event, or a venue that is unlisted, on an
  image that leaves the site.
- A poster that costs a heavy query per view or hammers photo storage.

## Approaches considered

- **A. Server draws the SVG, the browser makes the PNG (chosen by the user).**
  A builder picks the events and gives a payload; each design is a Blade
  template that writes SVG into the page; JS draws that SVG on a canvas and
  downloads a PNG. Photos come through a same-origin route, because photo
  storage sends no CORS headers and a canvas with a cross-origin photo can't be
  exported (the reason Wrapped has its image route). Nothing new on production.
  Shared links unfurl without the poster picture.
- B. Server also makes the PNG (Imagick or resvg on production). Link previews
  with the picture, but a new production dependency, deploy step and font
  issues.
- C. Draw in the browser from JSON. Most flexible for animation, but every
  design lives only in JS and duplicates what Blade does.

## Design

- `App\Services\Posters\PosterBuilder` takes a base event query and a title
  context and returns a `Poster` (title, kicker, date range label, featured
  events, total, more count, link back, design key). Featured events: up to 5
  by attendance (attendees count), then having a photo, then soonest; shown in
  date order.
- **Only public events** (`Event::public()`), whoever is looking: the poster is
  made to leave the site. Venue names come from `publicVenue()`. Unlisted
  entities are already out through their global scope, and the entity/series
  poster of something the viewer can't see 404s through route binding /
  visibility.
- Each featured event carries: name, day-of-week, day number, month, time
  label, venue name (public), age label, photo URL (the poster photo route),
  event URL.
- `PosterController` actions: `window`, `tag`, `entity`, `series`, `events`
  (`?ids=1,2,3`, at most 12, de-duplicated). A list with no public upcoming
  events shows the page with an empty state, no poster.
- `posters/photo/{event}`: serves the card-size variant of a public event's
  primary photo from the site, read straight from the photo disk; 404 for
  anything else. Throttled, cached by the browser.
- Layouts and palettes, picked by the visitor (added at the user's request
  mid-build): `PosterLayouts` (sticker wall, ticket stubs, receipt; each a
  Blade view under `posters/layouts/`) and `PosterPalettes` (eight palettes,
  each after a scene: Block Party, Doom, Boombox, Late Set, Basement, Xerox,
  Warehouse, Disco). Every palette has the same colour roles, so any layout
  draws in any palette. The first palette shown follows the list's tags
  (the tag of a tag poster, then the featured events' tags, most used first);
  `?layout=` and `?palette=` switch them. Each layout writes one `<svg>`
  1080×1350, with the animation in a `<style data-poster-motion>` (under
  `prefers-reduced-motion: no-preference`) that the saver removes.
- Page `posters/show-tw`: `<x-page-header>` with a crumb back to the list, the
  poster, "Save image" and "Share" buttons, a short line on where it can go.
  Own Vite entry `resources/assets/js/posters.js`: inlines each `<image>` as
  a data URL (fetched from the photo route), removes the motion style,
  serializes, draws to a 1080×1350 canvas, `toBlob`, download or
  `navigator.share({files})`. A failed save says so with a toast.
- Links: a "Poster" button on the time-window pages, and in the header actions
  of tag, artist/venue and series pages.
- Text on the poster comes from the payload; no "entity" anywhere a visitor
  reads.

## Left to the builder

Exact copy on buttons and headings, the caching of the payload (short cache
keyed by list and date is fine but not required), and test layout.

## Later changes (at the user's request, after the first review)

- **Admins only for now.** Every poster route is behind `auth` + `can:admin`,
  and every poster link is wrapped in `@can('admin')`. The builder still puts
  only public events on a poster.
- **More lists:** the event list as its saved filters leave it
  (`events/poster`), the admin's attending list (`events/attending/poster`),
  events from what they follow (`posters/following`, `Event::recommendedFor`),
  and one event's own poster (`posters/events?ids={id}`). Links on the event
  list, attending, event, home (this week) and radar pages.
- **Save video.** A 9 second recording of the animation, made in the browser
  with MediaRecorder (MP4 where the browser records it, else WebM). An SVG
  frame takes longer to draw than it lasts, so the animations are paused and
  stepped: each frame is drawn while the recorder is paused, then recorded for
  one frame's time, and the animation time follows the recorded time. No new
  dependency (a WebCodecs muxer was considered; installing it was not done).
- **Three more layouts:** Marquee (a sign with blinking bulbs over a
  letterboard), Transit map (a line that draws itself, a stop per event, a
  train riding it) and Polaroid wall (taped-up instant photos, 3 + 2).
- **Extras** (`?deco=`, `PosterDecorations`): sets of small hand-drawn motifs
  (fruit, animals, plants, sparkles, music), toggled on the page in any mix.
  Each layout lists its free places, best first; the motifs take turns
  between the sets, at most three plus two per set. They pop in after the
  events and bob, and are in the saved image and video (the recorder also
  bakes `stroke-dashoffset` now, for the transit line).
