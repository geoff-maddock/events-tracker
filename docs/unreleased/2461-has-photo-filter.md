### Filter events, entities and series by whether they have a photo (#2461)

To find the records that still need an image, the lists can now be narrowed to those with no photo (or to those with one).

- **Web:** the filter panels of the event lists (list, grid, photo, attending), the calendar pages, the entity list and the series list have a **Photo** select: Any, Has a photo, No photo. An active choice shows as a filter badge.
- **API:** `filters[has_photo]=0` on `GET /api/events`, `/api/events/attending`, `/api/entities`, `/api/entities/following` and `/api/series` returns only records with no photo; `1` returns only those with at least one. `false` / `true` and `no` / `yes` are accepted too, and any other value is ignored. Documented in the API spec (`/api/docs`) and `docs/api_notes.md`.
- It combines with every other filter and with the usual visibility rules.

A record counts as having a photo when any photo is linked to it, primary or not. The rule lives in `App\Filters\HasPhotoFilter`, shared by `EventFilters`, `EntityFilters`, `SeriesFilters` and the calendar feed.
