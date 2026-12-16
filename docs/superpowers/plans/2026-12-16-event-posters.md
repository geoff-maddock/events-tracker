# Event Posters Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Anyone can open a fun SVG poster of a list of upcoming events (a time window, a tag, an artist/venue, a series, a hand-picked set) and save it as a 1080×1350 PNG to share.

**Architecture:** `PosterBuilder` turns a base event query into a `Poster` payload (public events only, up to 5 featured). `PosterController` renders `posters/show-tw`, which includes a registered design (`posters/designs/sticker`) that writes an inline, animated `<svg>`. `resources/assets/js/posters.js` inlines the photos (served same-origin by `posters.photo`), strips the motion style, draws the SVG on a canvas and downloads or shares the PNG.

**Tech Stack:** Laravel 12, Blade, plain JS (Vite entry), PHPUnit 12.

**Spec:** `docs/superpowers/specs/2026-12-16-event-posters-design.md`

## Global Constraints

- Only `Event::public()` events on a poster, whoever is looking; venue names from `publicVenue()`.
- No visitor-facing "entity" (`VisitorLabelsTest`); page title via `<x-page-header>`; no raw form controls; corners `rounded-lg`/`rounded-full`; text colours from theme tokens.
- Featured: at most 5 (`PosterBuilder::FEATURED = 5`), ranked attendees count desc, has a primary photo, soonest; shown soonest first.
- Hand-picked list: `?ids=` comma list, at most 12 ids (`PosterBuilder::MAX_PICKED = 12`), non-numeric dropped, de-duplicated.
- Poster SVG: `viewBox="0 0 1080 1350"`, animation only inside `<style data-poster-motion>`, wrapped by `@media (prefers-reduced-motion: no-preference)`.
- Feature note in `docs/unreleased/<issue>-event-posters.md`. No API route (no `api.yml` change).

## Review Focus

- A private, cancelled-visibility or past event in the list: left off the poster and out of the "+N more" count.
- An event whose venue is unlisted: the poster shows no venue name (not the hidden name).
- `posters/photo/{event}` for a private event, an event without a photo, or a non-numeric id: 404, never a fetch.
- `?ids=` with junk (`abc`, empty, 50 ids, repeats): no error; junk dropped, capped at 12.
- A long event name (60+ characters): wraps to at most 3 lines and is cut with an ellipsis, never runs off the poster.

---

### Task 1: PosterBuilder

**Files:**
- Create: `app/Services/Posters/Poster.php`, `app/Services/Posters/PosterBuilder.php`
- Test: `tests/Feature/PosterBuilderTest.php`

**Interfaces:**
- Produces: `PosterBuilder::build(Builder $events, string $title, string $kicker, string $backUrl, string $backLabel): Poster`; `PosterBuilder::pickedIds(mixed $raw): array<int,int>`.
- `Poster` (readonly): `string $title, string $kicker, string $range` ("Dec 17–29", "Dec 19" for one day, "Dec 30 – Jan 4" across months), `array $featured` (list of `['id','name','lines'(1–3 upper-case strings),'dow','day','month','time','venue'(?string),'age'(?string),'photo'(?string URL of posters.photo),'url']`), `int $total`, `int $more`, `string $backUrl, string $backLabel`, `string $filename` (slug of title, `arcane-city-<slug>.png`).

- [ ] **Step 1: Write failing tests** — `test_only_public_upcoming_events_are_counted` (public future ×3, private ×1, past ×1 → total 3); `test_featured_are_ranked_by_attendance_then_photo_then_date_and_shown_by_date` (6 events, attendance via `EventResponse` attending; assert 5 featured ids in date order, lowest-ranked left out, `more` = 1); `test_an_unlisted_venue_is_not_named`; `test_long_names_wrap_to_three_lines_with_an_ellipsis`; `test_picked_ids_drop_junk_and_cap_at_twelve` (`pickedIds('3,abc,3,,'.implode(',', range(10,60)))` → starts `[3,10,…]`, count 12).
- [ ] **Step 2:** `php artisan config:clear && ./vendor/bin/phpunit tests/Feature/PosterBuilderTest.php` — FAIL (class missing).
- [ ] **Step 3: Implement.** Count with `(clone $events)->public()->future()` then reorder: `withCount('attendees')`, `reorder()->orderByDesc('attendees_count')`, photo-first via `withExists(['photos as has_photo' => is_primary = 1])`, then `start_at`; take 5, eager load `venue`, `photos`; sort featured by `display_start_at ?? start_at`. Wrap names with `wordwrap(mb_strtoupper(...), 24)`, 3 lines max, last line cut with "…". Time label as `cardDateLabel()` uses ("8 PM", "7:30 PM"); age from `min_age` (21 → "21+", 18 → "18+", else null).
- [ ] **Step 4:** run the test file — PASS.
- [ ] **Step 5: Commit** `Posters: build a poster from a list of events`.

### Task 2: Poster photo route

**Files:**
- Create: `app/Http/Controllers/PosterController.php` (method `photo(Event $event): Response`)
- Modify: `routes/web.php` — `Route::get('posters/photo/{event}', …)->name('posters.photo')->whereNumber('event')->middleware('throttle:300,1,poster-photo')`
- Test: `tests/Feature/PosterPageTest.php`

**Interfaces:** Produces route `posters.photo` used by Task 1's `photo` field.

- [ ] **Step 1: Failing tests** — `test_photo_of_a_private_event_is_not_served` (404), `test_event_without_a_photo_is_404`, `test_photo_of_a_public_event_is_served_from_the_photo_disk` (`Storage::fake('external')`, put bytes at the photo's card path; 200, `Content-Type` image, `Cache-Control` contains `public`).
- [ ] **Step 2:** run — FAIL.
- [ ] **Step 3: Implement** — 404 unless `$event->isVisibleTo(null)` and it has a primary photo; read `Storage::disk('external')->get($photo->getStorageCard())` (404 when missing), mime from `Storage::mimeType`, headers `Cache-Control: public, max-age=86400`, `X-Content-Type-Options: nosniff`.
- [ ] **Step 4:** run — PASS. **Step 5: Commit** `Posters: serve poster photos from the site`.

### Task 3: Poster pages and the sticker design

**Files:**
- Create: `app/Services/Posters/PosterDesigns.php` (`const DEFAULT = 'sticker'`, `view(string $key): string`), `resources/views/posters/show-tw.blade.php`, `resources/views/posters/designs/sticker.blade.php`
- Modify: `PosterController` (actions `window(Request, string $window)`, `tag(Tag)`, `entity(Entity)`, `series(Series)`, `events(Request)`), `routes/web.php`
- Test: `tests/Feature/PosterPageTest.php`

Routes (names): `posters/when/{window}` (`posters.window`, `?tag=`), `tags/{tag}/poster` (`posters.tag`), `entities/{entity}/poster` (`posters.entity`), `series/{series}/poster` (`posters.series`), `posters/events` (`posters.events`). Base queries: window → `Event::query()->between(range)` (+ tag); tag → `whereHas('tags', id)`; entity → events linked or at the venue (as `EntitiesController::entityEvents`); series → `where('series_id', id)`. Kicker copy: "What's on", title e.g. "This Weekend", "Techno", "Brillobox", "Picked for you".

- [ ] **Step 1: Failing tests** — each route returns 200 with the event name in an `<svg`; `test_private_event_is_not_on_any_poster`; `test_series_poster_of_a_series_the_guest_cannot_see_is_404`; `test_an_empty_list_shows_the_empty_state` (no `<svg viewBox="0 0 1080 1350"`); `test_hand_picked_poster_keeps_only_public_ids`; `test_unknown_window_is_404`.
- [ ] **Step 2:** run — FAIL.
- [ ] **Step 3: Implement.** Sticker design ports the reviewed sample (cream dotted ground, tilted black header with kicker + range, pink "+N more" sticker header badge, rows: tilted photo frame / coloured date block (pink, blue, yellow, green, orange) / name lines / "Venue · time · age", blue footer "+N MORE" and "ARCANE.CITY"); rows spaced to fill 5, fewer rows centred; a row with no photo shows its day number large in the frame. Page: `<x-page-header>` (crumb back to the list), poster in a `max-w-md` frame, buttons `data-poster-save` and `data-poster-share`, `<x-empty-state>` when total is 0, `@vite('resources/assets/js/posters.js')`.
- [ ] **Step 4:** run the file plus `tests/Feature/VisitorLabelsTest.php tests/Feature/PageHeaderTest.php tests/Feature/FormControlsTest.php tests/Feature/CornerRadiusTest.php tests/Feature/ThemeColourTest.php` — PASS. **Step 5: Commit** `Posters: poster pages and the sticker design`.

### Task 4: Save and share the image

**Files:** Create `resources/assets/js/posters.js`; Modify `vite.config.mjs` (input).

- [ ] **Step 1: Implement** `posterBlob(svg): Promise<Blob>` — clone, remove `[data-poster-motion]`, replace each `<image>` href by a data URL (`fetch` → `FileReader`), serialize, load as `Image` from a Blob URL, draw on a 1080×1350 canvas, `toBlob('image/png')`. Save → download `data-filename`. Share → `navigator.canShare({files})` ? share file : share link (same as `share.js`). Failures → `window.notify({level:'error'})`; the button is disabled while working.
- [ ] **Step 2:** `npm run lint` and `npm run build` — no errors. **Step 3: Commit** `Posters: save or share a poster as an image`.

### Task 5: Links and notes

**Files:** Modify `resources/views/events/time-window-tw.blade.php`, `tags/show-tw`, `entities/show-tw`, `series/show-tw` (a "Poster" icon link in header actions, for everyone); Create `docs/unreleased/<issue>-event-posters.md`.

- [ ] **Step 1:** Test `test_list_pages_link_to_their_poster` (guest GET of tag, entity, series, this-weekend pages shows the poster route).
- [ ] **Step 2:** run — FAIL; add links; run — PASS. Run `composer phpstan` — no new errors.
- [ ] **Step 3: Commit** `Posters: link to the poster from list pages`, push, open the PR.
