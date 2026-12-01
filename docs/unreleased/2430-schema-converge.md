### Production and a fresh install build the same database (#2430)

`php artisan db:schema-diff` found 20 tables where production and a fresh install (schema dump plus migrations) disagreed. Five migrations bring both to one definition. Each step looks first, so it only changes a database that is still the other way.

A fresh install changes to what production has:

- 15 `text` columns become `mediumtext`, so a restore of production data can't cut a long description short.
- `events.slug` is unique, and `events.series_id` is a foreign key to `series` (emptied when the series is deleted).
- `tags.updated_by`, and foreign keys from `tags.created_by` / `updated_by` to `users`.
- A unique index on `alias_entity`, and indexes on `event_responses.created_at` and `users.user_status_id`.
- `aliases.name` is `utf8mb4`; `event_shares` has an `int` id and `datetime` dates; `profiles.setting_public_profile` defaults to 0 (a new profile still gets 1 from the `Profile` model).

Production changes to what a fresh install has:

- `tags.name` is unique.
- `events.do_not_repost`, `users.user_status_id` and the five `profiles.setting_*` flags are `not null`. No row held a null.
- `event_types.slug` is `not null`, and the unused `event_types.short` column is dropped.
- The `social_facebook_accounts` table is dropped. Its drop migration was recorded as run, but the table was still there; no code reads it.

Deploy: `php artisan migrate`, then `php artisan db:schema-diff` should report a match. One step rebuilds the `events` and `profiles` tables; it took 16 seconds on a copy of production's size. If two tags share a name by then, the last migration stops and names them, with the other four already applied.
