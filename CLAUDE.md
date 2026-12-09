# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

Events Tracker — Laravel 12 CMS for tracking events, series, venues, artists, promoters, and related entities for music/arts communities. PHP 8.2+ (sandbox and CI run PHP 8.4), MySQL 8. The frontend is Blade views built with Vite and Tailwind 4, plus jQuery and plain JS. Legacy app skeleton (Kernels/Handler/providers) retained by choice.

Default branch for PRs is `main` 

## Common commands

```bash
# Static analysis (Larastan, level 5)
composer phpstan
./vendor/bin/phpstan analyse

# Full test pipeline (fresh migrate + seed on the testing DB, then phpunit)
composer tests

# Parallel (what CI runs; each process gets its own <db>_test_N database, so the DB user needs CREATE/DROP on those)
php artisan test --parallel --processes=4

# PHPUnit directly
./vendor/bin/phpunit tests
./vendor/bin/phpunit tests/Feature/EventsControllerTest.php           # single file
./vendor/bin/phpunit --filter testEventCreation tests/Feature/...     # single test
php artisan test                                                       # Laravel wrapper

# Frontend
npm run dev        # Vite dev server
npm run build      # production build (alias: npm run prod)
npm run lint       # eslint resources/assets/js and public/js
npm run format     # prettier on resources/**/*.{js,css} (not Blade)

# Laravel
php artisan migrate:fresh
php artisan db:seed --class=ProdBasicDatabaseSeeder   # or ProdExtra / ProdPittsburgh
php artisan serve
```

`composer.json` scripts call `php-latest` (a system alias). Plain `php artisan ...` works fine in dev.

PHPUnit env (`phpunit.xml`) forces `APP_ENV=testing`, `CACHE_DRIVER=array`, `SESSION_DRIVER=array`, `QUEUE_DRIVER=sync`, `BCRYPT_ROUNDS=4`. CI runs the suite in parallel, without coverage, after building and clearing the production caches (`config:cache`, `route:cache`, `view:cache`); the dependency audits run in their own daily workflow (`audit.yml`). Tests run against a real MySQL database (`.env.testing`, the stage DB) — `composer tests` clears any cached config and runs `migrate:fresh --seed --env=testing` first, so a working DB connection is required.

A cached config (`bootstrap/cache/config.php`) makes Laravel ignore `phpunit.xml` and `.env.testing`, which would point `RefreshDatabase` at the dev DB. `tests/CreatesApplication.php` refuses to run in that case (or when `APP_ENV` isn't `testing`, or the DB is a live one); run `php artisan config:clear` and retry.

Mark tests and data providers with PHPUnit attributes (`#[Test]`, `#[DataProvider('name')]`) or a `test` method prefix; the `@test` / `@dataProvider` docblock annotations are deprecated and PHPUnit 12 ignores them.

PHPStan has a `phpstan-baseline.neon`. Don't try to fix baseline errors as part of unrelated work, and don't grow it: fix new errors in code. Both `app/` and `tests/` are analysed.

## Architecture notes worth knowing up front

**Filters.** `app/Filters/QueryFilter.php` is the base class; each model has a sibling `*Filters.php` (e.g. `EventFilters`, `EntityFilters`). Controllers/API endpoints pipe request input through these to apply `filters[field]=value`, `filters[tag]=…`, `sort`, `direction`. When adding a filterable field, extend the relevant `*Filters` class — don't add ad-hoc `where` clauses in controllers. Filter names and values come straight from the query string: only public methods declared on the concrete class are callable, and a method typed `?string` gets a repeated parameter joined into a comma list (type it `mixed` if it should take arrays). Keep filter parameters `?string` or `mixed` and validate or cast inside: a typed `?int`/`?float` parameter throws on non-numeric input.

**List pages.** A filterable, sortable list action is `startList()`, its own query tail (eager loads, `paginate`), then `finishList()` for the view data, from the `BuildsListPages` trait (`app/Http/Controllers/Concerns`); `clearList()` backs the reset links. `EventsController`, `SeriesController`, `ThreadsController` and `EntitiesController` each wrap these in their own `start…List()` helper. The other list controllers call the trait directly. Don't hand-roll the session store and list builder set-up in a new action. In the view, the filter section is the `<x-filter-panel>` component (badges in its `badges` slot as `<x-filter-badge>`, extra buttons in `actions`); `resources/assets/js/filter-panel.js` opens and closes it. The result count, per-page select, order select and page links are `<x-list-toolbar>`; no list has its own. Its order select is each `sortOptions` field in both directions, named by what comes first ("Soonest first", "Name A–Z"), and still submits `sort` and `direction`. A list shown as a table is `<x-list-table>` with `<x-list-table.cell>` cells, which stacks into cards under 640px; mark an id or slug column `admin`.

**Calendar.** The calendar pages share `partials/calendar-tw` (FullCalendar from a CDN, its options and the legend) and the `.calendar-tw` rules in `resources/css/tailwind.css`; don't style `.fc` in a view. A feed item's `kind` and `attending` choose its dot, and its `backgroundColor` is ignored.

**Embed loaders.** The `load-embeds` / `embeds` routes of events, entities and series are one implementation, the `LoadsEmbeds` trait; a controller supplies `embedQuery()`.

**Entity is polymorphic-ish.** A single `Entity` model represents venues, artists, promoters, DJs, producers, etc. What it *does* is a `Role` (venue, artist, dj, promoter, ...; many-to-many). What it *is* is an `EntityType` (Space, Group, Individual, Interest). There's no venue controller: `/venue`, `/venue/{slug}` and the other role routes go to `EntitiesController` (`indexRoles`, `showByRoleAndSlug`). Don't introduce per-subtype models. "Entity" is the code's word only: a visitor reads "Artists & Venues", a role ("Venue") or "page", and `VisitorLabelsTest` fails on a public page that says "entity".

**Events ↔ Entities ↔ Series ↔ Tags** are many-to-many with pivot tables, plus polymorphic `Photo`, `Tag`, `Comment`, `Like` relations attached to multiple parent types. Check existing relations on the model before adding new ones; duplication here is easy. Each link table has a unique index on its pair of ids, so `attach()` of an id that is already linked throws: use `sync()` or `syncWithoutDetaching()` unless the parent was just created, and `array_unique()` ids that come from a request. The `photos` relation and the primary photo helpers (`getPrimaryPhoto()`, `getPrimaryPhotoPath()`, `addPhoto()`) come from the `OwnsPhotos` trait; a model needs its own photo pivot table to use it (threads and posts have none). `follows()`, `followedBy($user)` and `followers()` on entities, series, tags and threads come from the `Followable` trait.

**Visibility and deletes.** Most content models have a `visibility_id` (public/private/etc.). Any query that lists content must apply it through the existing scopes and helpers rather than its own `where`. `Event`, `Series` and `Thread` share the `HasVisibility` trait (`app/Models/Concerns`): `visible($user)` for lists, `visibleTo(?User)` for a query that joins the table, `isVisibleTo($user)` for one record, `public()` for public-only output (sitemap, social posts, counts, caches). Blogs, forums and posts have their own simpler `visible()`. The day views (home, upcoming, week) get their cards from `Event::cardsByDay()` and their series from `Series::byDay()`; don't query from a Blade view. The home page and `/events/upcoming/{date}` are one partial, `events/days-tw`: a headed section per day of the shared event card, the day's series as one line, and plain links between days (nothing is fetched after load). A default "public" list filter can be overridden from the query string, so it isn't access control. The series lists use `visibleOrCancelled($user)` instead of `visible()`, since they offer cancelled series (the Cancelled page, the visibility filter), and default to public through `startList()`'s `fieldDefaults`: a default that holds per field whatever else is filtered, where `defaultFilters` is dropped as soon as any filter is set. Deletes are hard deletes; only `DiscordTarget` uses soft deletes.

**Unlisted entities.** An entity with status Unlisted is for admins only. That is a global scope on `Entity` (`App\Models\Scopes\UnlistedEntityScope`), so every query, relation and route binding already leaves them out for everyone else, including queue jobs and the scheduler; don't add your own status `where`. `Entity::withUnlisted()` opts out for maintenance code. An event or series whose venue or promoter is unlisted has a null `venue` / `promoter` for non-admins: guard on the relation (not `venue_id`) and use `venueLabel()` / `promoterLabel()` to show the name as plain text. Updates go through `keepHiddenEntityRefs()` and `syncEntities()` so someone who can't see such an entity doesn't remove it. Validate entity ids from requests with `App\Rules\VisibleEntity`, not `exists:entities,id`, and use `publicVenue()` for output that leaves the site (email, Discord). Raw `DB::table('entities')` queries and joins bypass the scope. The cached option lists behind form selects and list filters come from `App\Services\OptionLists`, which owns their cache keys and invalidation (admins get their own entity lists); don't write a `Cache::remember('form-opts-…')` in a controller.

**User attribution.** `created_by` / `updated_by` are populated on most models — trait-driven, generally automatic, but verify when adding a new model.

**Auth.** Web uses session auth; API supports both HTTP basic auth (via the `auth.either` middleware, `App\Http\Middleware\AuthenticateEither`) and Sanctum tokens (acquire via `POST /api/tokens/create`). API routes live in `routes/api.php` and `app/Http/Controllers/Api/`. The API docs at `/api/docs` show `public/postman/schemas/api.yml`, written by hand: a new or changed API route goes into it in the same PR (`OpenApiSpecParityTest` fails otherwise, or list the route in its `UNDOCUMENTED` with the reason). A suspended or banned account is refused by `CheckBanned`, which sits in the `web` and `api` groups and is ordered after the sign-in middleware in `Kernel::__construct`; don't move it to the global stack, where no user is known yet. Test anything that depends on who is signed in with a real session value, token or basic header: `actingAs()` sets the user before any middleware runs and hides ordering mistakes.

**Frontend bundling.** Vite, configured in `vite.config.mjs`, with Tailwind 4 via `@tailwindcss/postcss`. The bundle entry is `resources/assets/js/app.js` (axios, SweetAlert2). The hand-written jQuery scripts in `public/js` are loaded directly by the layout, and Alpine.js comes from a pinned CDN script there (used for small `x-data` menus and modals). There's no Vue. The navigation links of the desktop sidebar and the mobile drawer are one partial, `partials/nav-items-tw`. Confirmations use the one `data-confirm` handler in `resources/assets/js/bootstrap.js` (on a form, submit button or link). Messages are toasts: a `flash()` from the controller, or `window.notify({ title, message, level })` from a script (`resources/assets/js/toast.js`); errors and warnings stay until closed. Don't leave a failed request silent, and don't use a SweetAlert popup for a plain message. `npm run lint` covers both `resources/assets/js` and `public/js`. Text colours come from the theme tokens (`text-success`, `text-warning`, `text-destructive`, `text-muted-foreground`), which differ per theme; a fixed shade like `text-green-500` needs a `dark:` sibling, and `ThemeColourTest` fails on one without it (black and white, for scrims and text on photos, are fine). The tokens take an opacity too (`bg-success/10`, `border-destructive/50`).

**Cards.** Event, series and entity cards (`events/card-tw`, `series/card-tw`, `entities/card-tw`) have two views, a grid and compact rows, switched by `html[data-card-view="list|grid|posters"]` (set before first paint by the layout's head script, changed by the `<x-list-toolbar view-switch>` buttons through `resources/assets/js/card-media.js`). Event cards (`data-card="event"`) have a third, posters: small whole flyers, many across, three on a phone, with the name, date and venue under each; it replaced the Event Grid page, whose `/events/grid/...` addresses redirect to the lists. Series and entity cards stay a grid there, so a page with no event cards passes `:posters="false"` to the switch. A link opens a list in a view with `?view=posters`. The event card is cached on entity and series pages: bump `Event::CARD_MARKUP_VERSION` when its markup changes. Mark a part that belongs to one view with `card-grid-only-tw` or `card-list-only-tw`; those rules sit outside the CSS layers at the end of `resources/css/tailwind.css` so utility classes can't override them. The picture is `<x-card-media>`, which shows the whole photo (`Photo::getStorageCard()`, the uncropped 600px variant) and never the square thumbnail. Use `Event::cardDateLabel()` for the date and the `plain` badges for chips.

**Wrapped.** A user's year in review (`/users/{user}/wrapped/{year}`, admin page `/admin/wrapped`). `UserWrappedBuilder` computes the payload, an ordered list of cards that leaves out any card the user has nothing for; `UserWrappedService` stores it in `user_wrapped` the first time it is opened (nothing is generated ahead of time) and owns the season (December 1 to January 7; `seasonYear()`) and the prompt. The prompt's × and "Not now" are stored per user and year; a banner's × sets the `wrapped_closed` cookie to the year, which hides every Wrapped banner for that year in that browser. It is private to its owner and admins (`UserWrappedPolicy`), and counted as the owner sees the site: `visible($owner)`, no unlisted entities unless the owner is an admin. The viewer is a standalone page with its own Vite entries (`resources/assets/js/wrapped.js`, `resources/css/wrapped.css`), which only draws what the payload holds: put counting and copy in the builder. Bump `UserWrappedBuilder::VERSION` when the payload's shape changes. The owner can save it as a video: `resources/assets/js/wrapped-video.js` draws a shorter cut of the cards on a canvas and records it in the browser, so a card added to the story needs a painter there too. Its photos load through `users.wrapped.image`, since a canvas with a cross-origin photo can't be recorded; that route only fetches URLs under the payload's `img`, `thumb` and `flyers` keys (`UserWrappedService::imageUrls()`). Things that aren't users have a Wrapped too (#2521): a tag's (`/tags/{tag}/wrapped/{year}`) and the whole site's (`/wrapped/{year}`) are for anyone; an entity's and a series' (`/entities/{entity}/wrapped/{year}`, `/series/{series}/wrapped/{year}`) are for whoever can edit them until one of them makes it public with the switch on its last card (`subject_wrapped.public_at`). Each has a builder extending `SubjectWrappedBuilder`, which does the counting, and is stored in `subject_wrapped` by `SubjectWrappedService`. Those are shown to everyone allowed, so they count `Event::public()` only, never name an unlisted entity whoever runs the build, and give attendance and followers as totals. A card's `type` names its picture and every word on it comes from the payload, so reuse a picture (`venues` is any ranked list with photos, `tone` changes its colour) before adding one; a new picture needs drawing in both `wrapped.js` and `wrapped-video.js`. `SubjectWrappedPolicy` decides who may watch, and whoever may watch may save the video (`wrapped.image`). The banners on entity, series and home pages come from view composers in `ViewComposerServiceProvider`.

**Outreach.** Admin-only pages under `/admin/outreach` (`OutreachController`, `can:admin`): a to-do list of pages to write to and a coverage report of how many can be reached by email, Instagram only, or neither. `App\Services\Outreach\OutreachQueue` owns what counts as unclaimed (no owner who isn't an admin), reachable and already contacted, so a new outreach query goes through it; the has-an-email-contact condition is deliberately not an `EntityFilters` filter. Only Active and Inactive entities are listed: Draft and Unlisted never appear, even for admins. The tabs partial `outreach/partials/tabs-tw` skips a tab whose route doesn't exist. The app never sends a message.

**Services.** Non-trivial integrations (Instagram, oEmbed embeds, calendar export, flyer analysis, RSS, image handling) live under `app/Services/`. Prefer extending a service over adding logic to controllers. The JSON-LD of event, series and entity pages comes from `EventSchema`, `SeriesSchema` and `EntitySchema`, not from model methods. Events, series and entities are created and changed only through `EventWriter`, `SeriesWriter` and `EntityWriter` (`create` / `replace` / `patch`), which the web and API controllers both call; put write logic there, not in a controller. Admin changes to a user account (activate, suspend, delete, purge, signup approve/ban) go through `UserAccounts`, and the send-now digests through `DigestSender`.

## Things to avoid

- Don't edit existing migrations — always add a new one.
- Don't edit `database/schema/mysql-schema.sql` by hand. It is the one schema dump a fresh install loads before running the migrations, written by `php artisan schema:dump`; a column added there and not in a migration never reaches an existing database. Every schema change is a migration. `php artisan db:schema-diff` compares a database with a fresh build.
- Don't modify the `Prod*DatabaseSeeder` files casually; they're used for fresh production installs.
- Don't add a `setXAttribute()` mutator just to store an empty form field as null. List the attribute in the model's `BLANK_TO_NULL_DATES` or `BLANK_TO_NULL_INTS` (the `BlankToNull` trait on `Event`, `Series` and `Thread`).
- Don't write an `<h1>` in a view. A page's title is `<x-page-header>` (`title`, or a `title` slot for markup; the line under it in the default slot; `above`, `crumbs` and `actions` slots; `record` for the page of one event, series, artist, venue or tag; `center`; `flush` inside a `space-y` / `gap` parent). `PageHeaderTest` fails on a view with its own `<h1>` and lists the few exemptions.
- Don't hand-write the "nothing to show" block of a list; use `<x-empty-state>` (`icon`, `boxed`, `compact`, an `actions` slot).
- Don't use `rounded-md`, `rounded-sm`, `rounded-xl` or larger. Corners are `rounded-lg` (cards, controls, buttons, chips) or `rounded-full` (pills, avatars); plain `rounded` is only for something under about 24px tall (a checkbox, inline code). `CornerRadiusTest` fails on the others.
- Don't write a raw `<input>`, `<select>` or `<textarea>` in a view (a hidden input is fine). Use `<x-ui.input>`, `<x-ui.select>` (options in the slot), `<x-ui.select-field>` (options from an array), `<x-ui.textarea>` and `<x-ui.checkbox>` (`:checked`), which are one height and one look; write an Alpine binding on them as `::value`. `FormControlsTest` fails on a raw one and lists the few exemptions.
- Don't wire a form field's error by hand. Put the control in `<x-ui.form-group>` (`name`, `label`, `:error`, `help-text`, `required`; `for` when the control's id isn't the name): the `x-ui` input, select, textarea and checkbox inside pick up `aria-invalid`, `aria-describedby` and `aria-required` from it. The summary of a failed form comes from `partials/session-messages`.
- Don't add guidance to `agents.md`; it only points other agents here. This file is the source of truth.
- `app/Http/helpers.php` (now just `flash()`) and `app/Http/Flash.php` are autoloaded as files (see composer.json). Write markup in Blade rather than adding HTML-building helpers.

## Docs to consult when relevant

- `docs/deployment_notes.md` — production deploy, queue worker, scheduler
- `docs/api_notes.md` — API examples
- `docs/feature_notes.md` — changelog/features. A new entry is its own file in `docs/unreleased/` (`<issue>-<short-name>.md`, starting with a `### Title (#issue)` heading), not an edit to `feature_notes.md`, so open PRs don't conflict
- `docs/discord-integration.md` — Discord auto-repost: targets, modes, rollout
- `CONTRIBUTING.md`, `SECURITY.md`
