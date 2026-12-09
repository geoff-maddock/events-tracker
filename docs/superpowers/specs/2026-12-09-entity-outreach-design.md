# Entity outreach: design

Status: **draft for approval**. Nothing is built yet.
Date: 2026-12-09

## Why

Arcane lists about 2,300 Pittsburgh artists, venues and promoters, and most
pages were typed in by the site admin rather than by the people themselves.
The goal is to get those people to claim their page, or at least send
corrections. Nobody is contacted by hand today because there is no practical
way to work through a list that size: no view of who is reachable, no place
to keep track of who was written to, and no quick way to hand someone the
keys to their page.

## What exists today (and what this builds on)

| Area | Today | Used how |
|---|---|---|
| Contacts | `Contact` (`name, email, phone, other, type, visibility_id`), many-to-many with `Entity` through `contact_entity`. `type` is free text; most rows are `Email`. `visibility_id` is stored but never enforced: `entities/show-tw` prints every contact's name and email to any visitor. | Accepted suggestions become ordinary contacts, and so appear on the public page at once. |
| Links | `Link` many-to-many with `Entity`. No separate "own site" column: the site, Bandcamp and Linktree are all `links` rows. `instagram_username` is a column on `entities`. | Discovery reads `links`; Instagram uses the column. |
| Ownership | `entity_owners` pivot, `Entity::owners()`, `isOwnedBy()`, `syncOwners()`. `created_by` is attribution only. | "Unclaimed" means no owner for whom `User::isAdmin()` is false (so admin, super_admin, or no owner at all). |
| Claims | `EntityClaim` + `EntityClaimsController`: a verified user asks at `entities/{entity}/claim`, an admin with `grant_entity_ownership` approves at `/entity-claims`, approval fully transfers ownership and emails everyone. | Claim links create a claim in this queue. |
| Automatic mail | `notifyEntities` (scheduled monthly) emails the email contacts of every entity, skipping an entity when a user matching a contact email logged in within two months, and mails the admin a list of Instagram-only entities. `EntityUpdateSummarySender` sends a page summary on demand. Both honour `EmailOptOut::LIST_ENTITY_CONTACT`. | Must not pick up discovered contacts on their own (see "Hold"). |
| Outbound HTTP | `RemoteImageFetcher`: resolves the host, rejects non-public addresses, pins the request to the checked address, follows redirects by hand. https and images only. | Its guard is reused for page fetches. |
| Jobs | Database queue, one worker. `TracksJobStatus` + `JobStatus` show a queued job's progress in the UI. | Single-entity "Find contacts" button. |
| Admin pages | Flat controllers gated with `can:admin` (`WrappedAdminController` at `/admin/wrapped`, `SignupReviewController`, `FeedbackAdminController`). Admins pass every gate through `Gate::before`. | Same pattern, under `/admin/outreach`. |
| Popularity | `Entity::scopeWithPopularityScore($range)`: follows plus events in the range. | To-do ordering. |

Numbers from the dev database (1,341 entities; production is larger):
211 have an email contact; of the 1,130 without one, 582 have an Instagram
handle and 548 have neither; 413 of the 1,130 have at least one link.
Links are mostly Bandcamp (262) and SoundCloud (90), then Facebook, Instagram
and Linktree (26), plus about 160 other hosts that are mostly own sites.
One admin account owns 1,176 of the pages.

## Goals

1. See who can be reached: a coverage report of entities with no contact,
   split into "has Instagram" and "nothing".
2. Find emails on an entity's own linked pages, politely, and only save one
   after an admin clicks Accept.
3. Make sending one message take a few seconds: pick a template, open a
   filled-in `mailto:` or copy the text and open `ig.me/m/<handle>`.
4. Keep a log of who was written to, on which channel, and what came of it;
   warn before a second message; list follow-ups after 14 days.
5. Work the list in a useful order: Active entities first, then by popularity.
6. Let each message carry a personal claim link that leads to a claim in the
   existing approval queue.

## Non-goals

- No LLM, at build or run time, in any part of the feature.
- The app does not send, read or schedule messages, and never signs in to
  Gmail or Instagram. A human presses send in their own mail client or in
  Instagram.
- No scraping of Instagram, Facebook or any other social site.
- No API endpoints in the first version (so no change to `api.yml`).
- No automatic discovery schedule. Discovery is run by hand, like
  `series:create-events`.
- `notifyEntities` keeps working as it does, apart from the hold below.
  Retiring its Instagram summary email in favour of the coverage page is a
  possible follow-up, not part of this.

## Anti-goals

- A contact is saved, or a person contacted, without an admin's click.
- A discovered address starts getting automatic mail before its owner has
  heard from a human and answered.
- A claim link hands over a page without approval, or is burnt by a link
  preview before the person opens it.
- Someone who said no is contacted again.
- The crawler hits a host hard, ignores `robots.txt`, or can be pointed at an
  internal address.

## Approaches considered

**A. A separate local Python tool using the public API** (the earlier
sketch). Rejected: the API has no has-contacts filter and no ownership
change, a claim link needs the app anyway, and the log would live outside the
site.

**B. Inside the app, reusing contacts, claims, the queue and the admin
pattern, with small new tables for suggestions, templates and the log.**
Chosen. Everything the feature needs to read is already an Eloquent
relation, the claim queue exists, and the send helper is just a page.

**C. Inside the app, but modelling outreach as a `SurveyCampaign`-style
campaign with invitations.** Rejected: survey invitations are per user, and
the people being contacted are not users yet. Bending that model would cost
more than three small tables.

Within B, two decisions were made by the site owner on 2026-12-09:

- **Claim links always need approval.** The link creates a claim in
  `/entity-claims`, marked as coming from outreach. Nothing transfers until
  Approve is clicked. (Instant transfer and a per-message choice were the
  alternatives.)
- **Discovered contacts are held out of automatic mail until they engage.**
  They get no `notifyEntities` reminder and no update summary until their
  outreach is marked replied, claimed or updated. A decline opts the address
  out for good.

## Design

### Data model

Four new tables and two new columns. There is no shared attribution trait
in the app; the tables below carry their own `reviewed_by` / `created_by`
columns where it matters and the services set them.

**`entity_outreach`**: one row per entity, created on first need.

| Column | Notes |
|---|---|
| `entity_id` | unique, FK, cascade on delete |
| `discovery_checked_at`, `discovery_status` | `found`, `none`, `blocked` (robots), `error`, `no_links`; plus `discovery_detail` (short text) |
| `do_not_contact_at`, `do_not_contact_note` | set by a decline or by hand; hides the entity from the to-do list |

**`outreach_suggestions`**: the review queue.

| Column | Notes |
|---|---|
| `entity_id`, `email` | unique together; `email` stored through `EmailSuppression::normalize()` |
| `source_url`, `found_via`, `snippet` | the page it was on; `mailto`, `text`, `obfuscated`, `cfemail` or `jsonld`; up to 200 characters of surrounding text |
| `status` | `pending`, `accepted`, `rejected` |
| `rejected_everywhere` | boolean; this address is never suggested for any entity |
| `contact_id` | the contact created on accept (nullable, null on delete) |
| `reviewed_by`, `reviewed_at` | |

A rejected row stays, which is what "remember the rejection" means:
discovery skips any (entity, email) pair that already has a row, and any
email with a `rejected_everywhere` row.

**`outreach_templates`**: `name`, `channel` (`email` or `instagram`),
`subject` (email only), `body`, `is_follow_up`, `sort`. Seeded by the
migration with one first-contact and one follow-up template per channel, so
the pages are usable on day one; the wording is the admin's to edit.

**`outreach_messages`**: the log.

| Column | Notes |
|---|---|
| `entity_id` | FK, cascade |
| `channel`, `address` | `email` or `instagram`; the address or handle as used |
| `contact_id`, `outreach_template_id` | nullable, null on delete |
| `subject`, `body` | the text as prepared, so the log shows what was actually said |
| `status` | `draft`, `sent`, `replied`, `claimed`, `updated`, `declined`, `no_response` |
| `sent_at`, `status_changed_at`, `notes` | |
| `follow_up_of_id` | the earlier message this follows up |
| `claim_token`, `claim_expires_at`, `claim_used_at` | 40 random characters, unique, nullable; 90 days |
| `created_by` | the admin who prepared it |

The brief's "claimed/updated" is stored as two statuses (`claimed`,
`updated`) because they are set differently: `claimed` by claim approval,
`updated` by hand when someone sends corrections. The log shows them under
one "Claimed / updated" filter. *(Builder's call, flagged for the owner.)*

**New columns**

- `contacts.auto_mail_hold` (boolean, default false): set on a contact
  created from a suggestion.
- `entity_claims.outreach_message_id` (nullable FK, null on delete): the
  message whose link produced the claim.

### Services (`app/Services/Outreach/`)

- **`OutreachQueue`**: the queries behind the pages: coverage counts and
  lists, the to-do list, follow-ups. One place defines "unclaimed" (no owner
  for whom `User::isAdmin()` is false; an entity with no owners counts),
  "reachable" (any contact with an email, or an Instagram handle) and
  "already contacted". An admin who really does run a venue takes it off
  the list with "Do not contact".
- **`ContactDiscovery`**: runs discovery for one entity and writes
  suggestions and the `entity_outreach` row.
- **`PageFetcher`**: the polite, safe GET (below).
- **`RobotsRules`**: fetches, caches (24 h) and answers "may I fetch this
  path?".
- **`EmailExtractor`**: pure function, HTML in, candidate list out. No
  network, so it is unit-tested against saved fixture pages.
- **`JunkEmailFilter`**: pure function over a config list.
- **`SuggestionReviewer`**: accept / reject.
- **`MessageComposer`**: renders a template for an entity and builds the
  `mailto:` and `ig.me` targets.
- **`OutreachClaims`**: resolves a claim token and turns it into an
  `EntityClaim`.

Settings live in `config/outreach.php`: follow-up days (14), recheck days
(90), claim link lifetime (90 days), pages per entity (6), user agent, the
skip-host list and the junk lists.

### Coverage report

`/admin/outreach/coverage`. Counts across the top, then two lists
(`<x-list-table>`):

- **Instagram only**: no email contact, has `instagram_username`.
- **Nothing**: no email contact, no Instagram. Sub-counted by discovery
  state: has links not yet checked, checked and none found, no links at all.
  That shows how much discovery could still turn up.

Draft and Unlisted entities are left out of every outreach page.

### Contact discovery

**Which pages.** An entity's `links` whose host is not on the skip list.
The skip list covers social and streaming hosts: Instagram, Facebook,
Threads, X/Twitter, TikTok, YouTube, LinkedIn, Snapchat, and also
SoundCloud, Spotify, Mixcloud and Apple Music (script-rendered or no contact
details, so not worth a request). That leaves own sites, Bandcamp and
Linktree. From each fetched page, one hop further:

- on an own site, up to two same-host links that look like a contact page
  (`contact`, `about`, `booking`, `info` in the path or link text);
- on Linktree, up to three outbound links to hosts not on the skip list.

At most 6 pages per entity.

**How it fetches (`PageFetcher`).**

- Identifies itself: `ArcaneCityBot/1.0 (+https://arcane.city/about)`.
- `robots.txt` per host, cached a day. Honours `Disallow` for its own agent
  and `*`. A `Crawl-delay` above 1 s is honoured up to 10 s; above that the
  host is skipped as `blocked`. A `robots.txt` that cannot be fetched
  (5xx, timeout) means skip the host this run; a 404 means allowed.
- At least 1 second between requests to the same host, kept as a
  per-host "next allowed at" time in the cache so the command and a queued
  job respect the same clock.
- 5 s connect, 10 s total, 1 MB body cap, `text/html` only, 3 redirects.
- A 429 or 503 stops requests to that host for the rest of the run.
- The address guard from `RemoteImageFetcher` (resolve, reject non-public
  addresses, pin, re-check each redirect hop) is moved into a shared class
  that both fetchers use. Page fetches also allow plain `http`, since some
  small sites have no TLS; a redirect to a skip-list host ends the fetch.

**What it extracts (`EmailExtractor`).** In order of confidence, each
candidate tagged with how it was found:

1. `mailto:` links;
2. `email` in JSON-LD;
3. Cloudflare-protected addresses (`data-cfemail`, a fixed XOR decode);
4. addresses in visible text;
5. simple obfuscations in visible text (`name [at] domain [dot] com`,
   `name (at) domain dot com`).

Script and style contents are ignored. It is all pattern matching.

**What it throws away (`JunkEmailFilter`).**

- local parts such as `noreply`, `no-reply`, `donotreply`, `mailer-daemon`,
  `postmaster`, `abuse`, `privacy`, `legal`, `dmca`, `webmaster`;
- platform and tracking domains: Bandcamp, Linktree, Wix, Squarespace,
  WordPress, Shopify, GoDaddy, Sentry, Cloudflare, Google, `example.com`
  and similar;
- file names that look like addresses (`logo@2x.png`: a "TLD" of png, jpg,
  jpeg, gif, webp, svg, css, js);
- long hex local parts (tracking ids), and anything that fails the app's
  email validation;
- addresses in `EmailSuppression` (already bounced or complained) or opted
  out of entity mail;
- addresses that are already a contact of that entity, or already have a
  suggestion row for it, or are rejected everywhere.

An address that turns up for three or more entities is still suggested but
flagged "shared address" in the review queue, since it is usually a label,
a booking agency or a platform the list missed.

**How it runs.**

- `php artisan outreach:discover {--entity=} {--limit=50} {--recheck-days=90} {--dry-run}`
  does the work inline, entity by entity in to-do order, skipping any entity
  checked within the recheck window. `--dry-run` prints what it would
  suggest and writes nothing. It is not scheduled.
- A "Find contacts" button on an entity's outreach page queues
  `DiscoverEntityContacts` for that one entity, tracked with
  `TracksJobStatus`. Worst case is about a minute on the single worker.

### Review queue

`/admin/outreach/review`. One row per pending suggestion: entity (linked),
address, how it was found, the source page (linked), the snippet, and the
"shared address" flag with the other entities. Three buttons:

- **Accept**: creates a `Contact` (`name` = the entity's name, `email`,
  `type` = `Email`, public visibility as the brief asks, `auto_mail_hold` = true), attaches it
  with `syncWithoutDetaching`, marks the suggestion accepted, logs an
  `Activity` on the entity.
- **Reject**: marks it rejected for this entity.
- **Reject everywhere**: also sets `rejected_everywhere`.

The address is then on the entity's public page, like every contact (the
page does not look at `visibility_id`); it was already public on the page
it was found on, which the review row links to. Nothing else writes a
contact. A bulk "reject all shown" is fine; there is
deliberately no bulk accept.

### The hold on automatic mail

`Contact` gets a scope (for example `receivesAutoMail()`) that excludes
`auto_mail_hold` rows; `NotifyEntities` and `EntityUpdateSummarySender` use
it instead of their own `whereNotNull('email')`. The hold is cleared for an
entity's contacts only when an admin sets one of its outreach messages to
`replied` or `updated` in the log, or approves a claim that came from one.
A claim link being confirmed does not clear it (a forwarded link must not
switch on mail to a scraped address).

A decline covers the whole entity, whichever channel it came through:
marking a message `declined` sets `do_not_contact_at`, and both
`NotifyEntities` and `EntityUpdateSummarySender` skip an entity that has
it. For an email message the address is also opted out with
`EmailOptOut::optOut($email, LIST_ENTITY_CONTACT)`. "Allow contact again"
clears `do_not_contact_at` and leaves the address opt-out in place.

### To-do list

`/admin/outreach` (the landing tab). An entity is on it when it is
unclaimed, reachable, not `do_not_contact`, and has no outreach message
other than a draft. Order: status Active first, then
`popularity_score` descending, using `withPopularityScore('2-years')` so
acts that have played recently rank above ones that were busy long ago.
*(The range is the builder's call, flagged for the owner; `null` gives
all-time.)* Filters: channel (email / Instagram), role, tag. Each row shows
name, roles, channels available, score, and a "Message" button.

The has-contacts condition lives in `OutreachQueue`, not in `EntityFilters`:
those filters are public query-string parameters, and this one is only
useful to the outreach pages.

Tabs across all outreach pages: To do · Review (n) · Follow-ups (n) · Log ·
Coverage · Templates. One link is added to the admin section of
`partials/nav-items-tw`.

### Send helper

`/admin/outreach/entities/{entity}`: the page for writing to one entity.

```
Spirit Hall — Venue · Active · score 212          [Find contacts]
Channels:  ✉ booking@…  (Email contact)     ◎ @spiritpgh

⚠ Already messaged: Instagram @spiritpgh on 2026-11-02 — sent, no reply yet

Template [ First contact — email      ▾ ]
Subject  [ Your page on Arcane City             ]
Message  [ Hi Spirit Hall, …                    ]
         [ … {{claim_link}} …                   ]
☑ Include a personal claim link

[ Prepare ]
────────────────────────────────────────────────────────
Draft ready:   [ Open in mail ]   or   [ Copy message & open Instagram ]
               [ I sent it ]   [ Discard ]
History: (earlier messages to this entity, newest first)
```

- **Templates** are edited at `/admin/outreach/templates`. Placeholders:
  `{{name}}`, `{{url}}` (the entity's public page), `{{claim_link}}`,
  `{{contact_name}}`, `{{sender_name}}`. They are filled by plain string
  replacement, never compiled as Blade. Saving a template with an unknown
  placeholder is a validation error.
- **Prepare** stores an `outreach_messages` row as `draft` with the rendered
  text and, if ticked, a claim token. The text can be edited before
  preparing; the stored body is what was prepared.
- **Open in mail** is an `<a href="mailto:…">` with subject and body
  percent-encoded. If the link would pass about 1,900 characters (where some
  mail clients cut it off) the page says so and offers "Copy message" with a
  `mailto:` that carries the subject only.
- **Copy message & open Instagram** writes the body to the clipboard and
  opens `https://ig.me/m/<handle>` in a new tab; a toast confirms the copy
  (`window.notify`). The handle is cleaned of `@`, spaces and any pasted URL
  prefix.
- **I sent it** moves the draft to `sent` with `sent_at`. Only then does the
  entity leave the to-do list and count towards the "already messaged"
  warning.
- **The warning** appears whenever the entity has any non-draft message, and
  Prepare then needs a ticked "Message again anyway" box. For an entity with
  `do_not_contact_at` the form is replaced by the note and an "Allow
  contact again" button.

### Outreach log and follow-ups

`/admin/outreach/log`: `<x-list-table>` of messages: entity, channel,
address or handle, template, sent date, status, notes. Filters by status and
channel. Status and notes are edited in place (a small form per row).
Status effects:

| Set to | Effect |
|---|---|
| `replied`, `updated` (set by hand) | clears the mail hold on the entity's contacts |
| `claimed` | set by claim approval; clears the hold |
| `declined` | `do_not_contact_at` set; email opted out; entity hidden from to-do and follow-ups and skipped by automatic mail |
| `no_response` | drops it from follow-ups; the entity does not return to the to-do list |

`/admin/outreach/follow-ups`: messages with status `sent`, `sent_at` more
than 14 days ago, and no later message to the same entity. Per row: "Follow
up" (opens the send helper with a follow-up template and `follow_up_of_id`
set), "Replied", "No response".

### Claim links

`GET /claim/{token}`, throttled.

1. The token is looked up on `outreach_messages`. Unknown, expired or used:
   a plain page saying the link is no longer valid, with a link to the
   entity's normal claim form when the entity is known.
2. **Opening the link changes nothing.** Mail scanners and Instagram's link
   preview fetch URLs before a person does, so the token is only used up by
   the confirming POST in step 4.
3. A guest sees a short page: "Claim **Spirit Hall** on Arcane City", with
   Sign up and Log in buttons. The token is kept in the session, and the
   page also sets `url.intended` to itself. After login, registration or
   email verification the user is sent back to `/claim/{token}`. Login
   follows the intended URL; registration and verification redirect to
   `RouteServiceProvider::HOME` today with no hook, so each gets a check
   for the session key. If the session is lost, for
   example the verification email is opened on another device, clicking the
   original link again works.
4. A signed-in, verified user sees "Claim Spirit Hall as *name*?" and a
   confirm button. The POST creates a pending `EntityClaim` (message: "Via
   the outreach link sent to *address* on *date*", `outreach_message_id`
   set), sets `claim_used_at`, moves the outreach message to `replied`
   (without clearing the mail hold), and notifies the admin with the existing `EntityClaimSubmitted` mail. The
   user is told an admin will confirm shortly.
5. If the user already owns the page, or already has a pending claim for it,
   they get the existing "already yours" / "already requested" messages and
   the token is left alone.
6. In `/entity-claims` the claim carries a badge: "From your outreach:
   Instagram @spiritpgh, 2026-12-09". Approval works as today, and in the
   same transaction sets the linked outreach message to `claimed` and clears
   the mail hold. A denial leaves the message at `replied`.

A token works once. A second person using a forwarded link after the first
gets the "no longer valid" page and the normal claim form.

### Access

Every `/admin/outreach/*` route is `auth` + `can:admin`. `/claim/{token}`
is public for GET; the confirming POST needs `auth` and `verified`. Claim
approval stays behind `grant_entity_ownership`. No new policy class: there
is no per-record rule beyond "admin".

### Testing

- `EmailExtractor` and `JunkEmailFilter`: unit tests over saved HTML
  fixtures (own site, Bandcamp, Linktree, a Cloudflare-protected page, a
  page of image file names).
- `PageFetcher` and `RobotsRules`: `Http::fake()` with an injected resolver,
  as `RemoteImageFetcher`'s tests do: disallowed path, crawl delay, private
  address, redirect to a skip-list host, oversized body, 429.
- Feature tests: accept / reject / reject everywhere, and that a rejected
  pair is not suggested again; `notifyEntities --dry-run` leaves out a held
  contact and includes it after `replied` (with `--skip-activity-check`,
  since the command otherwise skips recently signed-in contacts), and skips
  a `do_not_contact` entity; to-do ordering and exclusions;
  the double-message warning; follow-up cut-off at 14 days.
- Claim link: with a real session rather than `actingAs()`. GET does not
  consume the token; guest, register and verify round trip; confirm creates
  the claim; approval marks the message `claimed`; expired and used tokens.
- Admin routes return 403 for a non-admin.

### Delivery

Four PRs, each usable on its own, each with a `docs/unreleased/` note:

1. Tables, `OutreachQueue`, coverage report, to-do list.
2. Discovery (`PageFetcher`, extractor, filter, command, job), review queue,
   the mail hold.
3. Templates, send helper, log, follow-ups.
4. Claim links.

Deploy needs `migrate` only. CLAUDE.md gets a short "Outreach" paragraph
with PR 1 and grows with the later ones.

## Left to the builder

- Exact class, route and view names; column types and indexes.
- Whether the to-do and log pages use `BuildsListPages` or a plain
  paginator (they are admin pages with two or three filters).
- The contents of the skip-host and junk lists beyond those named here.
- The wording of the seeded templates and of every page.
- How the shared address guard is factored out of `RemoteImageFetcher`,
  provided its existing tests still pass unchanged.

## Calls made here that the owner should check

1. `claimed` and `updated` are two statuses, shown as one filter.
2. Popularity for ordering counts the last two years of events.
3. SoundCloud, Spotify and Mixcloud links are skipped along with the social
   sites.
4. Discovery follows one hop (contact/about pages; Linktree's outbound
   links), at most 6 pages per entity.
5. A claim link lasts 90 days and works once; opening it does not use it up.
6. Plain `http` pages are fetched (https is not required).
7. Discovery is not scheduled; it is run by hand with `--limit`.
8. Marking a message `no_response` does not put the entity back on the
   to-do list.
9. Draft and Unlisted entities are left out; Inactive ones are listed after
   Active.
10. No API endpoints in this version.
11. An accepted address shows on the entity's public page straight away,
    because the page shows every contact whatever its visibility.
12. A decline stops automatic mail to the whole entity, not just the one
    address; "Allow contact again" does not undo the address opt-out.
13. Confirming a claim link does not release the mail hold; your approval,
    or setting `replied` / `updated` by hand, does.
14. "Unclaimed" is any page with no non-admin owner. An admin's own venue
    comes off the list with "Do not contact".
