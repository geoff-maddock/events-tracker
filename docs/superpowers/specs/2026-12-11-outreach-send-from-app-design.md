# Outreach: send email from the app — short design

**Status:** awaiting approval (2026-12-11)
**Builds on:** `2026-12-09-entity-outreach-design.md`

## Why

Today an outreach email is drafted in the app, then copied to Gmail through a `mailto:` link, sent by hand, and logged with "I sent it". That's three steps per message, and the log only knows what was clicked. Geoff wants the app to send the email and record that it did.

## Decided

- **How it's sent:** through the site's existing mail service (Mailgun today), **from a site address, with Geoff's address as Reply-To.** No Gmail login, and the app never reads an inbox.
- Still one message per click: no bulk send, and nothing goes out without the click.

## Changed rule

The old rule, "The app never sends a message", becomes: **the app sends an outreach email only when an admin clicks Send on one email draft.** Instagram stays by hand. The `mailto:` link plus "I sent it" stays for messages Geoff would rather send from Gmail.

## Design

- **Send button** in the "Ready to send" box of an email draft (`outreach/entities/{entity}`), next to the existing `mailto:` link. Uses the existing `data-confirm` handler: "Send this email to {address}?"
- **Route:** `POST admin/outreach/messages/{message}/send`, admin only, classified in `WriteRouteAuthorizationTest`.
- **What a click does** (a new `App\Services\Outreach\OutreachMailer::send(OutreachMessage, User)`):
  1. Refuses unless the message is a draft on the email channel.
  2. Checks again at send time: the page's do-not-contact, an `EmailOptOut` for the address, and the address still being one of the page's own channels.
  3. Sends the draft's subject and body as **plain text**: no HTML, no tracking pixel, no rewritten links. The claim link is already in the text.
  4. On success: status `sent`, `sent_at`, plus new columns `sent_via = app` (versus `manual` for "I sent it") and `mail_message_id`.
  5. On failure (the mail service refuses, or the address is on the suppression list): the message stays a draft, and an error toast says why.
- **Headers:**
  - From: `config('outreach.mail.from_address')` and `from_name`, from `OUTREACH_FROM_ADDRESS` and `OUTREACH_FROM_NAME`.
  - Reply-To: `OUTREACH_REPLY_TO`.
  - Bcc to the Reply-To address (`outreach.mail.bcc_reply_to`, on by default), so every sent message also lands in Geoff's Gmail.
  - The button is hidden, and the route refuses, until from and reply-to are set.
  - No address is written in the code.
- **Sent in the request**, not queued, so the toast reports the real result.
- **Log tab:** shows "sent from the app" or "sent by hand".
- **Sending happens once:** a second click, or a resubmitted form, finds the message no longer a draft and does nothing.
- **Docs:** update the Outreach paragraph in CLAUDE.md, and add a release note.

## Left out (for now)

- **Recording bounces:** production sends through Mailgun, and the only bounce webhook is the one for SES (`/webhooks/ses`). Mailgun already refuses to send to a bounced address again. When SES goes live, that webhook can mark the matching message `bounced` through `mail_message_id`: a small follow-up.
- **Open and click tracking:** unreliable, and it makes mail look like marketing.
- **Reading replies:** replies are still marked by hand.

## Builder's calls

The migration columns, the mailable class name, button placement within the box, and test layout.
