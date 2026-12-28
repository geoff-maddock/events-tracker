### Page views and ticket clicks count people, not bots (#2584)

- A view of an artist or venue page, and a click on a ticket link, are now counted by the page itself, in the visitor's browser. Before, every request for the address counted, and most came from crawlers that look like an ordinary browser.
- Ticket links work as before for everyone. Opening one from an email, or by typing its address, is no longer counted.
- The stats pages start page views again from the day this goes live. The old totals are kept in `entity_stats_daily.unverified_views` and aren't shown.
- Ticket clicks recorded before this count only if they came from a page of the site. An admin's click list says "Not from a page here" on the others.
- **After deploying**, rebuild the daily click totals once: `php artisan entities:rollup-stats --days=180`.
- Search engines are asked not to follow "Claim this page" links (`nofollow`, and `robots.txt`).
