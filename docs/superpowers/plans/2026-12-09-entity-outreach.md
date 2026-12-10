# Entity Outreach Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Admin pages that show which entities can be reached, find emails on their linked sites for review, help write and log one-to-one messages, and let a message carry a claim link into the existing claim queue.

**Architecture:** Everything lives in the Laravel app under `app/Services/Outreach/`, four new models, and flat admin controllers at `/admin/outreach/*` gated by `can:admin`. It reuses `Contact`, `Link`, `entity_owners`, `EntityClaim` and the address guard from `RemoteImageFetcher`. The app never sends a message; it builds `mailto:` and `ig.me` links.

**Tech Stack:** Laravel 12, PHP 8.4, MySQL 8, Blade + Tailwind 4 + Alpine, `Http` client, `symfony/dom-crawler` (already installed), PHPUnit attributes.

**Spec:** `docs/superpowers/specs/2026-12-09-entity-outreach-design.md`. Read it with this plan; the plan does not repeat its reasoning.

## Global Constraints

- No LLM anywhere. No sending, reading or scheduling of messages. No requests to hosts on the skip list.
- Every `/admin/outreach/*` route: `auth` + `can:admin`. Draft and Unlisted entities never appear on an outreach page.
- Values from the spec, all in `config/outreach.php`: `follow_up_days` 14, `recheck_days` 90, `claim_link_days` 90, `max_pages` 6, `min_delay_ms` 1000, `max_crawl_delay` 10, `connect_timeout` 5, `timeout` 10, `max_bytes` 1048576, `max_redirects` 3, `mailto_max_length` 1900, `shared_address_threshold` 3, `popularity_range` `'2-years'`, `user_agent` `ArcaneCityBot/1.0 (+https://arcane.city/about)`.
- CLAUDE.md rules apply: `<x-page-header>` (no `<h1>`), `<x-ui.*>` controls inside `<x-ui.form-group>`, `<x-list-table>`, `<x-empty-state>`, `rounded-lg`/`rounded-full` only, theme colour tokens, `flash()` / `window.notify` for messages, `data-confirm` for confirmations, never the word "entity" in visitor-facing text (the `/claim` pages are visitor-facing: say "page").
- New migrations only; never edit `database/schema/mysql-schema.sql`.
- Tests: feature tests `use RefreshDatabase; protected $seed = true;`, call `$this->withExceptionHandling()` in `setUp`, pin `user_status_id => UserStatus::ACTIVE`, use `#[Test]`. Make an admin with `$user->assignGroup('admin')`. Before **every** phpunit run: `php artisan config:clear`. Run only the task's own test files locally; CI runs the suite.
- `composer phpstan` must stay clean without growing the baseline.
- Four PRs, one per phase, each rebased on `main` (never merge `main` in), each with a `docs/unreleased/<issue>-outreach-<part>.md` note starting `### Title (#issue)`. Ask the owner for the issue number before the first commit.
- Commit messages end with the session's `Co-Authored-By` line.

## Review Focus

Inputs the spec implies but does not spell out; each has a test in the task named.

1. The same address appears on a page in different case or with trailing punctuation (`Booking@X.com`, `booking@x.com.`): one suggestion, lower-cased, no trailing dot. (Task 5)
2. `instagram_username` holds `@name`, a full profile URL, a trailing slash or `?igsh=…`: the `ig.me` link uses the bare handle; a value with nothing usable means no Instagram channel rather than a broken link. (Task 11)
3. A template or entity name contains `&`, `#`, `%`, emoji, line breaks or the text `{{claim_link}}`: the `mailto:` survives intact (`rawurlencode`, `%0D%0A` line breaks) and placeholders are replaced in one pass, so a name is never expanded again. (Task 11)
4. Accept is clicked twice, or in two tabs: one contact, one pivot row, second click is a harmless notice. (Task 9)
5. A claim link whose entity was deleted or made Unlisted after the message was sent: the "no longer valid" page, not a 500 or a 404 stack. (Task 13)

---

## File map

| Path | Responsibility |
|---|---|
| `config/outreach.php` | all settings and lists |
| `app/Models/EntityOutreach.php`, `OutreachMessage.php`, `OutreachSuggestion.php`, `OutreachTemplate.php` | the four tables |
| `app/Services/Outreach/OutreachQueue.php` | to-do, coverage and follow-up queries |
| `app/Services/Http/PublicAddressGuard.php` | host resolve / reject / pin, shared with `RemoteImageFetcher` |
| `app/Services/Outreach/{EmailExtractor,JunkEmailFilter,RobotsRules,PageFetcher,ContactDiscovery}.php` | discovery |
| `app/Services/Outreach/SuggestionReviewer.php` | accept / reject |
| `app/Services/Outreach/{MessageComposer,MessageStatus}.php` | rendering, link building, status effects |
| `app/Services/Outreach/OutreachClaims.php` | claim tokens |
| `app/Http/Controllers/Outreach{,Suggestions,Templates,Messages}Controller.php`, `OutreachClaimController.php` | pages |
| `app/Console/Commands/DiscoverOutreachContacts.php`, `app/Jobs/DiscoverEntityContacts.php` | running discovery |
| `resources/views/outreach/*-tw.blade.php`, `resources/views/outreach/partials/tabs-tw.blade.php` | views |
| `resources/assets/js/outreach.js` (imported by `app.js`) | copy-and-open |

---

# Phase 1 (PR 1): coverage report and to-do list

### Task 1: Config, `entity_outreach` and `outreach_messages`

**Files:**
- Create: `config/outreach.php`, `database/migrations/2026_12_10_000000_create_entity_outreach_table.php`, `database/migrations/2026_12_10_000100_create_outreach_messages_table.php`, `app/Models/EntityOutreach.php`, `app/Models/OutreachMessage.php`, `database/factories/OutreachMessageFactory.php`
- Modify: `app/Models/Entity.php` (two relations)
- Test: `tests/Unit/Models/OutreachMessageTest.php`

**Interfaces (produces):**
- `EntityOutreach` (table `entity_outreach`): columns per spec; casts `discovery_checked_at`, `do_not_contact_at` to datetime; `public static function for(Entity $entity): self` (firstOrCreate on `entity_id`); constants `DISCOVERY_FOUND='found'`, `_NONE='none'`, `_BLOCKED='blocked'`, `_ERROR='error'`, `_NO_LINKS='no_links'`.
- `OutreachMessage`: columns per spec plus `created_by`; constants `CHANNEL_EMAIL='email'`, `CHANNEL_INSTAGRAM='instagram'`; `STATUS_DRAFT`, `_SENT`, `_REPLIED`, `_CLAIMED`, `_UPDATED`, `_DECLINED`, `_NO_RESPONSE` with those lower-case values; `public const STATUSES` (all seven, in that order); relations `entity()`, `contact()`, `template()`, `followUpOf()`, `creator()`; `scopeNotDraft(Builder $q)`.
- `Entity::outreach(): HasOne` (`EntityOutreach`), `Entity::outreachMessages(): HasMany`.
- Indexes: `outreach_messages (entity_id, status)`, `(status, sent_at)`, unique `claim_token`. Both FKs to `entities` cascade on delete.

- [ ] **Step 1:** Write `OutreachMessageTest`: `not_draft_scope_leaves_out_drafts` (factory rows `draft` and `sent`; scope count is 1); `entity_outreach_for_creates_once` (`EntityOutreach::for($e)` twice gives the same id); `deleting_an_entity_removes_its_messages`.
- [ ] **Step 2:** `php artisan config:clear && ./vendor/bin/phpunit tests/Unit/Models/OutreachMessageTest.php` → fails (class not found).
- [ ] **Step 3:** Write config, migrations, models, factory (factory default `status` `sent`, `channel` `email`, `sent_at` now).
- [ ] **Step 4:** Same command → PASS. `composer phpstan` → no new errors.
- [ ] **Step 5:** Commit: `Outreach: config, per-entity state and message log tables`.

### Task 2: `OutreachQueue`

**Files:** Create `app/Services/Outreach/OutreachQueue.php`; Test `tests/Feature/Outreach/OutreachQueueTest.php`.

**Interfaces (produces):**
- `public function candidates(): Builder` — `Entity` query: status Active or Inactive only (never Draft/Unlisted, so start from `Entity::query()` and add `whereHas('entityStatus', name in [Active, Inactive])`).
- `public function unclaimed(Builder $q): Builder` — no owner who is not an admin. Use `whereDoesntHave('owners', fn ($u) => $u->whereDoesntHave('groups', fn ($g) => $g->whereIn('name', ['admin', 'super_admin'])))`; confirm the group relation name and names against `User::isAdmin()` and mirror it exactly.
- `public function withEmailContact(Builder $q): Builder` / `withoutEmailContact(Builder $q): Builder` — a contact with non-empty `email`.
- `public function hasInstagram(Builder $q): Builder` — non-empty `instagram_username`.
- `public function todo(?string $channel = null, ?string $role = null, ?string $tag = null): Builder` — candidates, unclaimed, reachable (email contact or Instagram), no `entity_outreach.do_not_contact_at`, no non-draft `outreachMessages`; `select('entities.*')->withPopularityScore(config('outreach.popularity_range'))`; ordered Active first then `popularity_score` desc then `name`. `$channel` is `'email'`, `'instagram'` or null.
- `public function coverage(): array` — `['total', 'with_email', 'instagram_only', 'nothing', 'nothing_unchecked_links', 'nothing_checked_none', 'nothing_no_links']` as ints, over `candidates()`.
- `public function instagramOnly(): Builder`, `public function nothing(): Builder` — the two coverage lists, name order.

- [ ] **Step 1:** Write tests, each building a few entities with explicit status: `todo_lists_active_before_inactive_then_by_popularity` (two Active with 1 and 3 follows, one Inactive with 5: order is 3, 1, 5); `todo_leaves_out_claimed_declined_messaged_draft_and_unlisted` (one of each, plus an entity with only a `draft` message which **stays**); `todo_keeps_an_entity_owned_only_by_an_admin_or_by_nobody`; `todo_channel_filter`; `coverage_counts_split_instagram_and_nothing` (exact numbers for a fixture of 5 entities).
- [ ] **Step 2:** Run the file → fails.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run → PASS; phpstan clean.
- [ ] **Step 5:** Commit: `Outreach: to-do and coverage queries`.

### Task 3: To-do and coverage pages

**Files:**
- Create: `app/Http/Controllers/OutreachController.php`, `resources/views/outreach/todo-tw.blade.php`, `coverage-tw.blade.php`, `partials/tabs-tw.blade.php`, `docs/unreleased/<issue>-outreach-coverage.md`
- Modify: `routes/web.php` (after the Wrapped admin routes), `resources/views/partials/nav-items-tw.blade.php` (one admin link, beside the existing admin-only items), `CLAUDE.md` (an "Outreach" paragraph under Architecture notes)
- Test: `tests/Feature/Outreach/OutreachPagesTest.php`

**Interfaces (produces):** routes `GET admin/outreach` → `outreach.todo`, `GET admin/outreach/coverage` → `outreach.coverage`. Tabs partial takes `$active` (`todo|review|follow-ups|log|coverage|templates`) and links only to routes that exist (`Route::has`), so later phases just add routes. Pages paginate 50, `noindex`. The to-do row's "Message" button links to `outreach.entities.show` when that route exists, else to the entity page.

- [ ] **Step 1:** Tests: `guest_is_sent_to_login`, `non_admin_gets_403` (both routes), `admin_sees_todo_in_order` (`assertSeeInOrder` of two names), `coverage_shows_counts_and_both_lists`, `unlisted_entity_is_never_shown`.
- [ ] **Step 2:** Run → fails (route missing).
- [ ] **Step 3:** Controller (constructor middleware as `WrappedAdminController`), views (`<x-page-header>`, count cards as in `wrapped/admin-tw`, `<x-list-table>`, `<x-empty-state>`), routes, nav link, docs note, CLAUDE.md paragraph.
- [ ] **Step 4:** Run the file plus `tests/Feature/PageHeaderTest.php tests/Feature/FormControlsTest.php tests/Feature/CornerRadiusTest.php tests/Feature/ThemeColourTest.php` (locate them with `ls tests/Feature | grep -i`) → PASS. `php artisan route:clear`.
- [ ] **Step 5:** Commit: `Outreach: to-do list and coverage report`. Open PR 1.

---

# Phase 2 (PR 2): discovery, review queue, mail hold

### Task 4: `PublicAddressGuard`

**Files:** Create `app/Services/Http/PublicAddressGuard.php`; Modify `app/Services/RemoteImageFetcher.php` (`assertSafeUrl`, `resolveHost` delegate to the guard); Test `tests/Unit/Services/PublicAddressGuardTest.php`.

**Interfaces (produces):**
- `__construct(?callable $resolver = null)` (same resolver contract as `RemoteImageFetcher`).
- `public function check(string $url, array $schemes = ['https']): array` → `['host' => string, 'port' => int, 'ip' => string]`; throws `App\Exceptions\UnsafeUrlException` (new, extends `RuntimeException`) for a bad scheme, no host, unresolvable host, or any non-public address. `RemoteImageFetcher` catches it and rethrows its own `RemoteImageException` with the old messages.

- [ ] **Step 1:** Tests: `rejects_loopback_private_and_link_local` (data provider: `127.0.0.1`, `10.0.0.5`, `192.168.1.1`, `169.254.169.254`, `::1`, `fc00::1`), `rejects_when_any_resolved_address_is_private`, `allows_http_only_when_asked`, `returns_the_address_to_pin`.
- [ ] **Step 2:** Run → fails.
- [ ] **Step 3:** Move the logic; keep `RemoteImageFetcher`'s public behaviour.
- [ ] **Step 4:** Run the new file and the existing `RemoteImageFetcher` tests (`grep -rl RemoteImageFetcher tests`) → all PASS **with no edits to the existing tests**.
- [ ] **Step 5:** Commit: `Share the public-address guard between fetchers`.

### Task 5: `EmailExtractor`

**Files:** Create `app/Services/Outreach/EmailExtractor.php`, fixtures `tests/Fixtures/outreach/{own-site,bandcamp,linktree,cfemail,image-names}.html` (hand-written, small, no real people's addresses: use `example.org`-style domains that are **not** on the junk list, e.g. `spirit-hall.test`); Test `tests/Unit/Services/Outreach/EmailExtractorTest.php`.

**Interfaces (produces):**
- `public function extract(string $html): array` → list of `['email' => string, 'found_via' => 'mailto'|'jsonld'|'cfemail'|'text'|'obfuscated', 'snippet' => string]`, one entry per distinct address (the highest-confidence `found_via` wins, in that order), emails lower-cased and trimmed of trailing `.`/`,`/`;`/`)`, `snippet` ≤ 200 chars of surrounding visible text with whitespace collapsed.
- `public function contactLinks(string $html, string $baseUrl): array` → up to 2 absolute same-host URLs whose path or link text matches `/\b(contact|about|booking|info)\b/i`.
- `public function outboundLinks(string $html, string $baseUrl): array` → distinct absolute http(s) URLs on other hosts, document order.
- It does no filtering of junk (Task 6) and no network.

Cloudflare decode: the hex string's first byte is the key; each following byte XOR key is one character.

- [ ] **Step 1:** Tests: `finds_mailto_and_strips_query` (`mailto:a@b.test?subject=x` → `a@b.test`), `finds_jsonld_email`, `decodes_cfemail`, `finds_text_address`, `finds_at_dot_obfuscation` (`booking [at] spirit-hall [dot] test`, `booking (at) spirit-hall dot test`), `ignores_script_and_style`, `same_address_in_two_cases_and_with_trailing_dot_is_one_result` (Review Focus 1), `mailto_beats_text_for_found_via`, `non_utf8_or_empty_html_returns_empty_list_without_error`, `contact_links_are_same_host_and_capped_at_two`, `outbound_links_exclude_same_host`.
- [ ] **Step 2:** Run → fails.
- [ ] **Step 3:** Implement with `Symfony\Component\DomCrawler\Crawler`; guard the constructor against invalid markup with a try/catch returning `[]`.
- [ ] **Step 4:** Run → PASS.
- [ ] **Step 5:** Commit: `Outreach: email extraction from page HTML`.

### Task 6: `JunkEmailFilter`

**Files:** Create `app/Services/Outreach/JunkEmailFilter.php`; Modify `config/outreach.php` (`junk_local_parts`, `junk_domains`, `asset_extensions`, `skip_hosts`); Test `tests/Unit/Services/Outreach/JunkEmailFilterTest.php`.

**Interfaces (produces):**
- `public function reason(string $email): ?string` → null when acceptable, else one of `'invalid'`, `'local_part'`, `'domain'`, `'asset'`, `'hash'`. Domain match covers subdomains (`x.wixpress.com`). `hash`: local part of 16+ hex characters. `invalid`: fails `filter_var(FILTER_VALIDATE_EMAIL)` or longer than 254.
- `public function isSkippedHost(string $host): bool` → host or a parent is in `skip_hosts` (ignoring a leading `www.`).
- Lists as the spec names them; `skip_hosts` includes `instagram.com, facebook.com, fb.me, fb.com, threads.net, twitter.com, x.com, tiktok.com, youtube.com, youtu.be, linkedin.com, snapchat.com, soundcloud.com, spotify.com, mixcloud.com, music.apple.com`.

- [ ] **Step 1:** Tests with a data provider of `[email, expected reason]`: `noreply@band.test`→`local_part`; `No-Reply@band.test`→`local_part`; `support@bandcamp.com`→`domain`; `a@sentry.wixpress.com`→`domain`; `logo@2x.png`→`asset`; `0123456789abcdef0123@x.test`→`hash`; `not-an-email`→`invalid`; `booking@spirit-hall.test`→null. Plus `skipped_hosts_match_subdomains_and_www` (`www.instagram.com`, `m.facebook.com` true; `spirit-hall.test`, `myinstagram.com` false).
- [ ] **Step 2–4:** Run (fails), implement, run (PASS).
- [ ] **Step 5:** Commit: `Outreach: junk address and skip-host lists`.

### Task 7: `RobotsRules` and `PageFetcher`

**Files:** Create `app/Services/Outreach/RobotsRules.php`, `PageFetcher.php`, `FetchedPage.php` (readonly value object), `app/Exceptions/PageFetchException.php`; Test `tests/Unit/Services/Outreach/RobotsRulesTest.php`, `tests/Feature/Outreach/PageFetcherTest.php`.

**Interfaces (produces):**
- `RobotsRules::parse(string $body, string $agent = 'ArcaneCityBot'): self`; `public function allows(string $path): bool`; `public function crawlDelay(): ?float`. Group choice: the group naming our agent (case-insensitive substring) if any, else `*`. Longest matching rule wins, `Allow` beats `Disallow` on a tie; support `*` and `$`. Empty `Disallow:` allows everything.
- `FetchedPage`: `public string $url` (final), `public string $html`.
- `PageFetcher::__construct(PublicAddressGuard $guard, JunkEmailFilter $filter)`; `public function fetch(string $url): FetchedPage`; throws `PageFetchException` with `public string $kind`: `'unsafe'`, `'skipped_host'`, `'robots'`, `'robots_unavailable'`, `'crawl_delay'`, `'backoff'`, `'http'`, `'not_html'`, `'too_large'`, `'timeout'`, `'redirects'`.
- Behaviour pinned by the spec: schemes http+https; robots per `scheme://host` in `Cache` for 24 h (`outreach:robots:<host>`), 404/410 → allowed, 5xx or timeout → `robots_unavailable`; delay = max(1 s, crawl-delay), crawl-delay > 10 → `crawl_delay`; per-host `outreach:next:<host>` timestamp in `Cache`, `usleep` until it passes, then set it; 429/503 sets `outreach:backoff:<host>` for 1 h and throws `backoff`; redirects followed by hand (max 3), each hop through the guard, the skip-host check and robots; pinned to the checked IP the way `RemoteImageFetcher::request()` does; body cap enforced while reading; `Content-Type` must start `text/html` or `application/xhtml`.
- For tests, `public function setSleeper(callable $sleeper): void` replaces `usleep` so no test waits.

- [ ] **Step 1:** `RobotsRulesTest`: `disallow_all`, `empty_disallow_allows`, `own_agent_group_beats_star`, `longest_match_wins`, `wildcard_and_end_anchor`, `crawl_delay_is_read`, `garbage_body_allows_everything`.
- [ ] **Step 2:** `PageFetcherTest` with `Http::fake()` and an injected resolver: `returns_html_for_an_allowed_page`, `refuses_a_private_address`, `refuses_a_skipped_host_and_a_redirect_to_one`, `refuses_a_robots_disallowed_path`, `robots_404_means_allowed`, `robots_500_skips_the_host`, `crawl_delay_over_ten_skips_the_host`, `waits_at_least_one_second_between_requests_to_a_host` (sleeper records ≥ 1,000,000 µs on the second call), `no_wait_between_different_hosts`, `429_backs_the_host_off_for_later_calls`, `rejects_non_html_and_oversized_bodies`, `sends_the_configured_user_agent` (`Http::assertSent`).
- [ ] **Step 3:** Run both → fail. Implement. Run → PASS.
- [ ] **Step 4:** Commit: `Outreach: polite page fetcher with robots.txt`.

### Task 8: Suggestions table, `ContactDiscovery`, command and job

**Files:**
- Create: `database/migrations/2026_12_11_000000_create_outreach_suggestions_table.php`, `app/Models/OutreachSuggestion.php`, `database/factories/OutreachSuggestionFactory.php`, `app/Services/Outreach/ContactDiscovery.php`, `app/Services/Outreach/DiscoveryResult.php`, `app/Console/Commands/DiscoverOutreachContacts.php`, `app/Jobs/DiscoverEntityContacts.php`
- Modify: `app/Models/Entity.php` (`outreachSuggestions(): HasMany`)
- Test: `tests/Feature/Outreach/ContactDiscoveryTest.php`, `tests/Feature/Outreach/DiscoverCommandTest.php`

**Interfaces (produces):**
- `OutreachSuggestion`: columns per spec; `STATUS_PENDING|ACCEPTED|REJECTED`; unique `(entity_id, email)`; `scopePending`; relations `entity()`, `contact()`, `reviewer()`; `public static function isRejectedEverywhere(string $email): bool`.
- `DiscoveryResult`: `public string $status` (an `EntityOutreach::DISCOVERY_*`), `public array $suggested` (list of `['email','source_url','found_via','snippet']`), `public int $pagesFetched`, `public string $detail`.
- `ContactDiscovery::__construct(PageFetcher, EmailExtractor, JunkEmailFilter)`; `public function discover(Entity $entity, bool $dryRun = false): DiscoveryResult`.
  - Start URLs: the entity's `links` with `Link::isWebUrl()` true and host not skipped; none → `no_links`.
  - Hops: on a `linktr.ee` page, first 3 `outboundLinks` not skipped; otherwise `contactLinks`. Never more than `max_pages` fetches in total; never the same URL twice.
  - Drop a candidate when: `JunkEmailFilter::reason()` is non-null; `EmailSuppression::isSuppressed()`; `EmailOptOut::isOptedOut(.., LIST_ENTITY_CONTACT)`; already an email of one of the entity's contacts (compare normalised); a suggestion row exists for (entity, email); `isRejectedEverywhere`.
  - Status: `found` if any suggestion was written (or would be, in dry run); else `blocked` if every start URL failed with `robots`/`robots_unavailable`/`crawl_delay`; else `error` if every start URL failed otherwise; else `none`.
  - Unless dry run: insert suggestions (`pending`) and update `EntityOutreach::for($entity)` (`discovery_checked_at` now, status, detail).
- Command signature exactly: `outreach:discover {--entity= : slug or id} {--limit=50} {--recheck-days=} {--dry-run}`. Without `--entity` it walks `OutreachQueue::candidates()` restricted to unclaimed entities without an email contact, popularity order, skipping any with `discovery_checked_at` inside the recheck window, up to the limit. Prints one line per entity (`FOUND 2`, `NONE`, `BLOCKED`, `ERROR <detail>`, `NO LINKS`) and a summary. Not added to the scheduler.
- `DiscoverEntityContacts(int $entityId, ?int $userId)`: uses `TracksJobStatus` (`type` `'outreach-discovery'`, label `Find contacts: <name>`); `$timeout = 120`, `$tries = 1`.

- [ ] **Step 1:** `ContactDiscoveryTest` (fake `Http`, real extractor/filter, fixtures from Task 5): `writes_pending_suggestions_with_source_and_how_found`; `skips_social_links_without_requesting_them` (`Http::assertNotSent` for instagram.com); `follows_a_contact_page_on_an_own_site`; `follows_linktree_outbound_links_but_not_social_ones`; `never_fetches_more_than_six_pages`; `does_not_suggest_a_rejected_pair_again`; `does_not_suggest_an_address_rejected_everywhere`; `does_not_suggest_an_existing_contact_or_a_suppressed_address`; `links_with_a_malformed_or_non_http_url_are_ignored`; `no_links_sets_no_links`; `robots_block_sets_blocked`; `dry_run_writes_nothing`.
- [ ] **Step 2:** `DiscoverCommandTest`: `skips_entities_checked_within_the_recheck_window`, `limit_is_respected`, `entity_option_accepts_slug_or_id`, `dry_run_prints_and_writes_nothing`.
- [ ] **Step 3:** Run → fail. Implement. Run → PASS; phpstan clean.
- [ ] **Step 4:** Commit: `Outreach: contact discovery command and job`.

### Task 9: Review queue and the automatic-mail hold

**Files:**
- Create: `database/migrations/2026_12_11_000100_add_auto_mail_hold_to_contacts_table.php`, `app/Services/Outreach/SuggestionReviewer.php`, `app/Http/Controllers/OutreachSuggestionsController.php`, `resources/views/outreach/review-tw.blade.php`, `docs/unreleased/<issue>-outreach-discovery.md`
- Modify: `app/Models/Contact.php` (cast, `scopeReceivesAutoMail`), `app/Console/Commands/NotifyEntities.php` and `app/Services/EntityUpdateSummarySender.php` (use the scope), `app/Http/Controllers/OutreachController.php` (queue the job), `routes/web.php`, `CLAUDE.md`
- Test: `tests/Feature/Outreach/SuggestionReviewTest.php`, `tests/Feature/Outreach/AutoMailHoldTest.php`

**Interfaces (produces):**
- `Contact::scopeReceivesAutoMail(Builder $q): Builder` — non-empty `email` and `auto_mail_hold = false`. `auto_mail_hold` is **not** added to `$fillable` (set explicitly), so the public contact form and API cannot set it.
- `SuggestionReviewer::accept(OutreachSuggestion $s, User $by): Contact` — in a transaction with the suggestion row locked; if already accepted return its contact; creates the contact (`name` entity name, `type` `'Email'`, `visibility_id` = the Public visibility's id looked up by name, `auto_mail_hold` true), `syncWithoutDetaching`, sets status/`contact_id`/`reviewed_*`, `Activity::log($entity, $by, Action::UPDATE, 'Accepted outreach contact …')`.
- `SuggestionReviewer::reject(OutreachSuggestion $s, User $by, bool $everywhere = false): void`.
- `SuggestionReviewer::sharedWith(OutreachSuggestion $s): Collection` — other entities with a suggestion or contact for the same address; the view flags "shared address" when the count including this one is ≥ `shared_address_threshold`.
- Routes: `GET admin/outreach/review` → `outreach.review`; `POST admin/outreach/suggestions/{suggestion}/accept` → `outreach.suggestions.accept`; `POST …/reject` → `outreach.suggestions.reject` (field `everywhere`); `POST admin/outreach/suggestions/reject-shown` → `outreach.suggestions.reject-shown` (field `ids[]`); `POST admin/outreach/entities/{entity}/discover` → `outreach.entities.discover` (dispatches `DiscoverEntityContacts`, returns to the previous page with a toast). No bulk accept route exists.

- [ ] **Step 1:** `SuggestionReviewTest`: `accept_creates_a_public_held_email_contact_and_logs_it`; `accept_twice_creates_one_contact_and_one_pivot_row` (Review Focus 4: two POSTs, `Contact::count()` up by 1, `contact_entity` rows 1, second response is a redirect with a notice); `reject_keeps_the_row_and_hides_it_from_the_queue`; `reject_everywhere_sets_the_flag`; `an_address_on_three_pages_is_flagged_shared`; `non_admin_cannot_accept_or_reject` (403); `there_is_no_bulk_accept_route` (`Route::has('outreach.suggestions.accept-shown')` is false).
- [ ] **Step 2:** `AutoMailHoldTest`: `notify_entities_dry_run_leaves_out_a_held_contact` (run `notifyEntities --dry-run --skip-activity-check`, assert the address is not in the output and a normal contact's is); `update_summary_reports_no_contact_when_the_only_one_is_held` (`EntitySummaryResult::NO_CONTACT`); `the_contact_form_cannot_set_the_hold` (POST to the contact update route with `auto_mail_hold=0` leaves it true).
- [ ] **Step 3:** Run → fail. Implement. Run → PASS, plus `tests/Feature/VisitorLabelsTest.php` if the entity page was touched (it should not be).
- [ ] **Step 4:** Commit: `Outreach: review queue and hold on automatic mail`. Open PR 2.

---

# Phase 3 (PR 3): templates, send helper, log, follow-ups

### Task 10: Templates

**Files:** Create `database/migrations/2026_12_12_000000_create_outreach_templates_table.php` (creates and seeds four rows), `app/Models/OutreachTemplate.php`, `database/factories/OutreachTemplateFactory.php`, `app/Http/Controllers/OutreachTemplatesController.php`, `app/Http/Requests/OutreachTemplateRequest.php`, `resources/views/outreach/templates/{index,form}-tw.blade.php`; Modify `routes/web.php`; Test `tests/Feature/Outreach/OutreachTemplatesTest.php`.

**Interfaces (produces):**
- `OutreachTemplate`: `name`, `channel`, `subject` (null for Instagram), `body`, `is_follow_up` bool, `sort` int; `public const PLACEHOLDERS = ['name', 'url', 'claim_link', 'contact_name', 'sender_name']`; `public static function unknownPlaceholders(string $text): array` (names inside `{{ … }}`, spaces allowed, not in the list); `scopeForChannel(Builder $q, string $channel)`.
- Request rules: `name` required max 100; `channel` in email,instagram; `subject` required when email, max 150, prohibited when instagram; `body` required max 4000; a closure rule failing on `unknownPlaceholders()` of subject+body with message `Unknown placeholder: {{x}}`.
- Routes: `Route::resource('admin/outreach/templates', …)->except('show')->names('outreach.templates')`. Delete uses `data-confirm`.
- Seeded names: `First contact — email`, `Follow-up — email`, `First contact — Instagram`, `Follow-up — Instagram`; each body uses `{{name}}`, `{{url}}`; the first-contact ones also `{{claim_link}}`. Keep Instagram bodies under 600 characters. Wording is the implementer's; plain, first person, no marketing voice.

- [ ] **Step 1:** Tests: `migration_seeds_four_templates`, `unknown_placeholder_is_a_validation_error`, `email_template_needs_a_subject_and_instagram_must_not_have_one`, `admin_can_create_edit_delete`, `non_admin_gets_403`.
- [ ] **Step 2–4:** Run (fail), implement, run (PASS).
- [ ] **Step 5:** Commit: `Outreach: editable message templates`.

### Task 11: `MessageComposer` and the send helper page

**Files:** Create `app/Services/Outreach/MessageComposer.php`, `app/Http/Controllers/OutreachMessagesController.php`, `resources/views/outreach/entity-tw.blade.php`, `resources/assets/js/outreach.js`; Modify `resources/assets/js/app.js` (import), `routes/web.php`; Test `tests/Unit/Services/Outreach/MessageComposerTest.php`, `tests/Feature/Outreach/SendHelperTest.php`.

**Interfaces (produces):**
- `MessageComposer::render(string $text, Entity $entity, User $sender, ?Contact $contact = null, ?string $claimUrl = null): string` — one pass with `strtr` over a map of `{{name}}` etc. (also the spaced form `{{ name }}`); `url` = `route('entities.show', $entity)`; `contact_name` = contact name or entity name; a null `claimUrl` renders `{{claim_link}}` as an empty string.
- `MessageComposer::instagramHandle(?string $raw): ?string` — strips whitespace, a leading `@`, any `http(s)://(www.)instagram.com/` prefix, anything from the first `/`, `?` or `#`; returns null unless the rest matches `/^[A-Za-z0-9._]{1,30}$/`.
- `MessageComposer::mailto(string $to, string $subject, string $body): string` — `mailto:<to>?subject=<rawurlencode>&body=<rawurlencode with line breaks as %0D%0A>`.
- `MessageComposer::mailtoTooLong(string $mailto): bool` — length > `mailto_max_length`.
- `MessageComposer::instagramUrl(string $handle): string` — `https://ig.me/m/<handle>`.
- `MessageComposer::channels(Entity $entity): array` — list of `['channel','address','contact_id','label']`: each contact with an email, then Instagram when `instagramHandle()` is non-null.
- `MessageComposer::claimUrl(string $token): string` — `route('outreach.claim.show', $token)` when that route exists (Phase 4), else `route('entities.claim.create', $entity)` is **not** used: return `''`, and the page hides the claim-link checkbox until the route exists.
- Routes: `GET admin/outreach/entities/{entity}` → `outreach.entities.show` (optional `?follow_up_of=<id>`, `?template=<id>`); `POST admin/outreach/entities/{entity}/messages` → `outreach.messages.store` (fields `channel`, `address`, `contact_id`, `outreach_template_id`, `subject`, `body`, `include_claim_link`, `again`, `follow_up_of_id`); `POST admin/outreach/messages/{message}/sent` → `outreach.messages.sent`; `DELETE admin/outreach/messages/{message}` → `outreach.messages.destroy` (drafts only, else 422).
- `store`: validates the `channel`/`address` pair is one of `channels($entity)`; refuses with a validation error on `again` when the entity has a non-draft message and `again` is not ticked; refuses when `do_not_contact_at` is set; saves a `draft` with the **submitted** subject/body after replacing any remaining `{{claim_link}}` with the real link; when `include_claim_link`, sets `claim_token` = `Str::random(40)` and `claim_expires_at` = now + `claim_link_days`. The form's textarea is pre-filled by `render()` with `{{claim_link}}` left in place so the token only exists once prepared.
- `sent`: `draft` → `sent`, `sent_at` now, `status_changed_at` now; anything else is a no-op with a notice.
- `outreach.js`: one delegated handler on `[data-outreach-copy]`: `navigator.clipboard.writeText(el.dataset.outreachCopy)`, then `window.notify` success and, if `data-outreach-open` is set, `window.open(url, '_blank', 'noopener')`; on clipboard failure, an error toast telling the user to copy from the box. Run `npm run lint` and `npm run build`.

- [ ] **Step 1:** `MessageComposerTest`: `replaces_all_placeholders_in_one_pass` (entity named `Hall {{claim_link}}` keeps that literal text; Review Focus 3); `spaced_placeholders_work`; `instagram_handle_cleaning` data provider (`@spiritpgh`, `https://www.instagram.com/spiritpgh/`, `instagram.com/spiritpgh?igsh=abc`, ` spiritpgh ` → `spiritpgh`; `''`, `@`, `https://instagram.com/`, `bad handle!` → null; Review Focus 2); `mailto_encodes_specials` (subject `R&B #1 100%`, body with `\n` and an emoji → contains `%26`, `%23`, `%25`, `%0D%0A`, no raw space, and decodes back exactly; Review Focus 3); `mailto_too_long_past_1900`; `channels_lists_email_contacts_then_instagram_and_omits_an_unusable_handle`.
- [ ] **Step 2:** `SendHelperTest`: `page_shows_channels_and_history`; `prepare_stores_a_draft_with_a_claim_token_and_keeps_the_entity_on_the_todo_list`; `i_sent_it_marks_sent_and_takes_it_off_the_todo_list`; `second_message_needs_the_again_box` (first response has a validation error and the warning text with the earlier date; with `again=1` it stores); `do_not_contact_blocks_prepare`; `address_must_belong_to_the_entity`; `long_message_offers_copy_instead_of_a_full_mailto` (assert the page says so and the `mailto:` has no `body=`); `only_drafts_can_be_discarded`; `non_admin_gets_403`.
- [ ] **Step 3:** Run → fail. Implement. Run → PASS.
- [ ] **Step 4:** Commit: `Outreach: send helper with mailto and Instagram links`.

### Task 12: Log, status effects, follow-ups

**Files:** Create `app/Services/Outreach/MessageStatus.php`, `resources/views/outreach/log-tw.blade.php`, `resources/views/outreach/follow-ups-tw.blade.php`, `docs/unreleased/<issue>-outreach-send-helper.md`; Modify `app/Services/Outreach/OutreachQueue.php` (`followUps()`), `OutreachController.php` (log, follow-ups), `OutreachMessagesController.php` (`update`, `allowContact`), `app/Console/Commands/NotifyEntities.php`, `app/Services/EntityUpdateSummarySender.php`, `routes/web.php`, `CLAUDE.md`; Test `tests/Feature/Outreach/MessageStatusTest.php`, `tests/Feature/Outreach/FollowUpsTest.php`.

**Interfaces (produces):**
- `MessageStatus::set(OutreachMessage $m, string $status, ?User $by, bool $byHand = true): void` — sets status and `status_changed_at`, then:
  - `replied`/`updated` **and** `$byHand`, or `claimed`: `releaseHold($m->entity)`;
  - `declined`: `EntityOutreach::for(entity)` gets `do_not_contact_at` now and note `Declined (<channel> <address>, <date>)`; for an email message `EmailOptOut::optOut($m->address, LIST_ENTITY_CONTACT)`;
  - `draft` is not a valid target (throws `InvalidArgumentException`).
- `MessageStatus::releaseHold(Entity $entity): void` — sets `auto_mail_hold` false on the entity's contacts.
- `OutreachQueue::followUps(): Builder` — `OutreachMessage` rows with status `sent`, `sent_at` < now − `follow_up_days`, entity without `do_not_contact_at`, and no other non-draft message for the same entity with a later `sent_at`; oldest first.
- Routes: `GET admin/outreach/log` → `outreach.log` (filters `status`, `channel`; the status option `claimed_updated` matches both); `GET admin/outreach/follow-ups` → `outreach.follow-ups`; `PATCH admin/outreach/messages/{message}` → `outreach.messages.update` (`status` in `STATUSES` except draft, `notes` max 2000); `POST admin/outreach/entities/{entity}/allow-contact` → `outreach.entities.allow-contact` (clears `do_not_contact_at` and the note; leaves `EmailOptOut` rows).
- `NotifyEntities` and `EntityUpdateSummarySender` skip an entity whose `outreach.do_not_contact_at` is set (the sender returns `EntitySummaryResult::OPTED_OUT`).
- Tab counts for Review and Follow-ups come from a view composer on `outreach.partials.tabs-tw` registered in `ViewComposerServiceProvider`.

- [ ] **Step 1:** `MessageStatusTest`: `replied_by_hand_releases_the_hold`; `replied_not_by_hand_keeps_the_hold`; `declined_from_instagram_hides_the_entity_and_stops_notify_entities_for_its_email_contact` (`notifyEntities --dry-run --skip-activity-check` output lacks the address); `declined_email_opts_the_address_out`; `allow_contact_again_clears_the_flag_but_not_the_opt_out`; `no_response_does_not_return_the_entity_to_the_todo_list`; `log_filter_claimed_updated_matches_both`; `status_and_notes_can_be_edited_from_the_log`; `non_admin_gets_403`.
- [ ] **Step 2:** `FollowUpsTest` (use `Carbon::setTestNow`): `a_message_sent_15_days_ago_is_listed_and_one_sent_13_days_ago_is_not`; `a_later_message_to_the_same_entity_removes_the_earlier_one`; `replied_no_response_and_declined_are_not_listed`; `follow_up_button_opens_the_helper_with_a_follow_up_template_and_sets_follow_up_of_id`.
- [ ] **Step 3:** Run → fail. Implement. Run → PASS; rerun `AutoMailHoldTest`.
- [ ] **Step 4:** Commit: `Outreach: log, status effects and follow-ups`. Open PR 3.

---

# Phase 4 (PR 4): claim links

### Task 13: Claim link pages

**Files:** Create `app/Services/Outreach/OutreachClaims.php`, `app/Http/Controllers/OutreachClaimController.php`, `resources/views/outreach/claim/{show,invalid}-tw.blade.php`, `database/migrations/2026_12_13_000000_add_outreach_message_id_to_entity_claims_table.php`; Modify `app/Models/EntityClaim.php` (`outreachMessage()` relation; `outreach_message_id` stays out of `$fillable`), `app/Http/Controllers/Auth/RegisterController.php` (`registered()`), `app/Http/Controllers/Auth/VerificationController.php` (`verified()` hook or `redirectPath()`), `routes/web.php`; Test `tests/Feature/Outreach/ClaimLinkTest.php`.

**Interfaces (produces):**
- `OutreachClaims::SESSION_KEY = 'outreach_claim_token'`.
- `OutreachClaims::find(string $token): ?OutreachMessage` — null unless the token matches, `claim_used_at` is null, `claim_expires_at` is in the future, and the entity still resolves **through the normal `Entity` scope for a guest** (so a deleted or Unlisted entity gives null). Compare with a plain indexed lookup; the token is 40 random characters.
- `OutreachClaims::entityFor(string $token): ?Entity` — the entity of a token even when used or expired (for the "normal claim form" link), still null when deleted or unlisted.
- `OutreachClaims::confirm(OutreachMessage $m, User $user): EntityClaim` — transaction, message row locked; creates a pending `EntityClaim` with `message` = `Via the outreach link sent to <address> on <sent date or created date, Y-m-d>.`, sets `outreach_message_id`, `claim_used_at` now, then `MessageStatus::set($m, 'replied', $user, byHand: false)`; `Activity::log` as `EntityClaimsController::store` does; sends `EntityClaimSubmitted` to `config('app.admin')` through `BestEffortMailer`.
- `OutreachClaims::redirectAfterAuth(Request $request): ?RedirectResponse` — a redirect to the claim page when the session key holds a token `find()` still accepts, else null. `RegisterController::registered()` and the verification controller return it when non-null.
- Routes: `GET claim/{token}` → `outreach.claim.show`, middleware `throttle:30,1`, token constrained to `[A-Za-z0-9]{40}`; `POST claim/{token}` → `outreach.claim.confirm`, middleware `auth`, `verified`, `throttle:10,60`.
- `show`: invalid → `invalid` view with status 200 (and a link to `entities.claim.create` when `entityFor()` is non-null). Valid + guest → store the token under `SESSION_KEY`, `session()->put('url.intended', url()->current())`, render the guest view with Sign up / Log in. Valid + signed in but unverified → same view saying to verify first. Valid + verified → the confirm form. Already owner → flash "Already yours", redirect to the page, token untouched. Already a pending claim → flash "Already requested", token untouched.
- Copy says "page", never "entity". Both views `noindex`.

- [ ] **Step 1:** `ClaimLinkTest`, using real sessions (`$this->post('/login', …)`), not `actingAs()`, for the round trips: `opening_the_link_does_not_use_it_up` (GET twice as guest, `claim_used_at` still null); `guest_sees_sign_up_and_log_in_and_the_token_is_kept`; `after_login_the_user_lands_back_on_the_claim_page`; `after_registering_the_user_is_sent_back_to_the_claim_page` (skip the captcha the way existing registration tests do: find one with `grep -rl "g-recaptcha-response" tests`); `unverified_user_cannot_confirm`; `confirm_creates_a_pending_claim_linked_to_the_message_and_marks_it_replied`; `confirm_does_not_transfer_ownership` (owners unchanged); `confirm_does_not_release_the_mail_hold`; `a_used_link_shows_no_longer_valid_with_the_normal_claim_link`; `an_expired_link_shows_no_longer_valid`; `a_link_for_a_deleted_or_unlisted_page_shows_no_longer_valid_not_an_error` (Review Focus 5: assert 200 and the invalid text for both cases); `owner_gets_already_yours_and_the_token_is_untouched`; `a_malformed_token_is_a_404`; `visitor_pages_do_not_say_entity`.
- [ ] **Step 2:** Run → fail. Implement. `php artisan route:clear`. Run → PASS, plus `tests/Feature/EntityClaimTest.php` and `tests/Feature/VisitorLabelsTest.php`.
- [ ] **Step 3:** Commit: `Outreach: personal claim links into the claim queue`.

### Task 14: Claim queue badge and approval hook

**Files:** Modify `app/Http/Controllers/EntityClaimsController.php` (`index` eager-loads `outreachMessage`; `approve` calls the hook inside its transaction), `resources/views/entity-claims/index-tw.blade.php`, `resources/views/outreach/entity-tw.blade.php` (show the claim-link checkbox now that the route exists; show a draft's link), `CLAUDE.md`; Create `docs/unreleased/<issue>-outreach-claim-links.md`; Test: add to `tests/Feature/Outreach/ClaimLinkTest.php`.

**Interfaces (consumes):** `MessageStatus::set($claim->outreachMessage, OutreachMessage::STATUS_CLAIMED, $reviewer, byHand: false)`.

- [ ] **Step 1:** Tests: `claims_queue_shows_the_outreach_badge` (text `From your outreach` with channel, address and date); `approving_marks_the_message_claimed_and_releases_the_hold`; `denying_leaves_the_message_replied_and_the_hold_on`; `approving_a_claim_without_an_outreach_message_still_works`; `prepared_message_contains_a_working_claim_url` (prepare with the checkbox, extract the URL from the stored body, GET it → 200 guest view).
- [ ] **Step 2:** Run → fail. Implement. Run → PASS with `EntityClaimTest.php`.
- [ ] **Step 3:** Commit: `Outreach: claim approval closes the loop`. Open PR 4.

---

## Spec coverage

| Spec section | Task |
|---|---|
| Data model | 1, 8, 9, 10, 13 (each table lands with the PR that first uses it, rather than all in PR 1) |
| Coverage report, to-do list, tabs | 2, 3 |
| Discovery: pages, fetching, extraction, junk | 4–8 |
| Review queue | 9 |
| Hold on automatic mail; decline covers the entity | 9, 12 |
| Templates, send helper, double-message warning | 10, 11 |
| Log, follow-ups | 12 |
| Claim links, approval | 13, 14 |
| Access | every page task has a 403 test |
