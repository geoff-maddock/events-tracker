### Outreach: send email from the app (#2553)

An outreach email draft now has a **Send email** button. It sends that one draft through the site's mail service: from a site address, with replies going to the admin's own address, and a Bcc copy to that address so each message also lands in their inbox. The message goes as plain text, exactly as written: no tracking and no rewritten links. Before sending, the app checks again for do-not-contact, an opted-out address, the bounce and complaint list, and that the address is still one of the page's own. If anything fails, the message stays a draft and an error toast says why. A sent message is logged with `sent_via` (`app`, or `manual` for "I sent it"), and the Log tab marks the ones sent from the app. There's still no bulk send, and Instagram stays by hand.

Setup (production `.env`, then `php artisan config:cache`). The button stays hidden until the from and reply-to addresses are set:

```
OUTREACH_FROM_ADDRESS=      # a site address, e.g. on arcane.city
OUTREACH_FROM_NAME=         # e.g. "Geoff at Arcane City"
OUTREACH_REPLY_TO=          # where replies go
OUTREACH_BCC_REPLY_TO=true  # copy each message to the reply-to address
```

Needs `php artisan migrate`, which adds `outreach_messages.sent_via` and `mail_message_id`.
