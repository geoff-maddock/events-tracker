### Sign-ups and follows in Google Analytics (#2579)
- **Six events.** Google Analytics now gets `sign_up`, `verify`, `login`, `follow`, `attend` and
  `event_create`. The server records each one after it has happened, so visits to a form and failed
  tries aren't counted. Nothing about the person is sent.
- **Links say where they are.** Links in the digests, reminders, alerts, emails to pages' contacts,
  Discord posts and Instagram stories carry `utm_source`, `utm_medium` and `utm_campaign`, so those
  visits no longer count as direct. A full Discord roundup drops tags before it shortens an event.
- `docs/analytics.md` says how to read the numbers, what to set up once in Google Analytics, and how
  to give the site its own nginx log.
- The privacy page says that Google Analytics is told about these actions.
