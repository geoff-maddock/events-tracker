# Outreach: Send From the App — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a Send button on an email draft. It mails the draft through the site's mailer, from a site address with Geoff's Reply-To, and records that the app sent it.

**Architecture:** A new service, `OutreachMailer`, re-checks the guards, sends a plain-text `OutreachEmail` mailable and marks the message sent. A thin controller action calls it. Two new columns on `outreach_messages` record how the message was sent.

**Tech Stack:** Laravel 12, PHPUnit 12, Blade/Tailwind.

**Spec:** `docs/superpowers/specs/2026-12-11-outreach-send-from-app-design.md`

## Global Constraints

- One message per click, and only for a draft on the `email` channel. No bulk send.
- The body is plain text only: no HTML part, no tracking, no link rewriting.
- No email address is written in code. From, from-name and reply-to come from `.env` through `config('outreach.mail.*')`.
- The Send button is hidden, and the route refuses, until `from_address` and `reply_to` are set.
- When a send fails, or the mailer's suppression listener cancels it, the message stays a draft.
- No migration is edited. Every write route is classified in `WriteRouteAuthorizationTest`.

## Review Focus

- **Double submit:** a second POST on an already-sent message must not send again. Test: `Mail::assertSentCount(1)`.
- **Address suppressed** (`EmailSuppression`): the listener returns false and `send()` returns null, so the message stays a draft and an error is shown.
- **The mailer throws** (SMTP down): the message stays a draft and an error toast is shown, with no 500.
- **Do-not-contact set, or address opted out, after the draft was made:** sending is refused.
- **Config unset:** the button is not rendered and the POST is refused with 422.

---

### Task 1: Columns, config, mailable, OutreachMailer

**Files:**
- Create: `database/migrations/2026_12_14_000000_add_sent_via_to_outreach_messages_table.php`. Adds a nullable `sent_via` string(10) after `sent_at`, and a nullable `mail_message_id` string(255).
- Modify: `app/Models/OutreachMessage.php`. Constants `SENT_VIA_APP = 'app'` and `SENT_VIA_MANUAL = 'manual'`, the fillable columns and the docblock properties.
- Modify: `config/outreach.php`. Adds `'mail' => ['from_address' => env('OUTREACH_FROM_ADDRESS'), 'from_name' => env('OUTREACH_FROM_NAME'), 'reply_to' => env('OUTREACH_REPLY_TO'), 'bcc_reply_to' => env('OUTREACH_BCC_REPLY_TO', true)]`.
- Create: `app/Mail/OutreachEmail.php` and `resources/views/emails/outreach-plain.blade.php`. The view is text only: `{!! $body !!}`.
- Create: `app/Services/Outreach/OutreachMailer.php`:
  - `configured(): bool`
  - `send(OutreachMessage $message): void`. It throws `OutreachSendRefused` (a new exception carrying a user-facing message) on any refusal or failure. On success it sets status `sent`, `sent_at`, `status_changed_at`, `sent_via = app` and `mail_message_id`.
- Modify: `OutreachMessagesController::sent()`. Sets `sent_via = manual`.
- Test: `tests/Feature/Outreach/SendFromAppTest.php`, using `Mail::fake()` for the guard cases.

### Task 2: Route, controller action, view

- Route: `POST admin/outreach/messages/{message}/send`, named `outreach.messages.send`, `whereNumber`, with `auth` and `can:admin`.
- `OutreachMessagesController::send(OutreachMessage)` calls the mailer. On success it flashes "Sent to {address}". It catches `OutreachSendRefused`, flashes an error, and redirects back to the entity.
- `entity-tw`: when `$canSend` and the draft is email, show a primary "Send email" form with `data-confirm`. The mailto button becomes the outline style. The text line explains both ways to send.
- `log-tw`: under the sent date, show "from the app" when `sent_via === 'app'`.
- Tests:
  - The button shows only when configured.
  - A POST sends one mail with the right from, reply-to, bcc, to, subject and text, and marks the message sent.
  - A double POST still sends one mail.
  - A suppressed address keeps the draft.
  - A mailer exception keeps the draft.
  - Do-not-contact and an opted-out address are refused.
  - A non-email draft is refused.
  - A non-admin gets 403.

### Task 3: Docs

- `WriteRouteAuthorizationTest`: add `POST admin/outreach/messages/{message}/send` to `admin`.
- CLAUDE.md, Outreach paragraph: change "The app never sends a message" to the new rule, and describe the Send button.
- `docs/unreleased/2553-outreach-send-from-app.md`, including the `.env` keys.
