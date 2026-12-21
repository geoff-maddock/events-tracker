### Follow and "I'm going" for signed-out visitors (#2578)
- **Guests see the buttons.** Artist, venue, series and tag pages show Follow, and event pages show
  "I'm going", to visitors who aren't signed in, in the same place members see them. The star on
  event cards no longer drops a guest on a plain sign-in page that then sends them home. On tag
  pages the guest star is labelled "Follow", since a lone star means nothing to someone arriving
  from search.
- **Sign in, and it's done.** A guest's click goes to sign in with a line saying what will happen
  ("Sign in to follow Spirit", "Sign up to save Night Market to your list"). After signing in they
  are back on the page they were on (the list, for a card star) with a toast: "You're following
  Spirit".
- **New accounts too.** Someone who signs up instead is sent back to the page; the follow or RSVP
  is done when they click the verification link, even if the mail app opens it in another
  browser. An unverified member signing in waits for verification the same way.
- The click only remembers the intent (`App\Services\PendingActions`, session key
  `pending_action`); the follow or RSVP happens on the sign-in POST or the signed verification
  link. `/sign-in-to/` is disallowed in robots.txt and its links are `rel="nofollow"`.
- The event card markup changed: `Event::CARD_MARKUP_VERSION` is now 7.
