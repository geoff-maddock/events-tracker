### What people search for and don't find (#2624)

- A new admin page, `/admin/searches` (also on All Modules), lists the most common searches of the last 30, 90 or 365 days: those that found nothing, and all of them. It shows how many visitors made each search, never who.
- Searches that differ only in capitals or spaces count as one. Words still being typed in the search box are left out, and so are crawlers that say what they are.
- `php artisan searches:prune` runs every night and deletes the records of searches older than a year, as `clicks:prune` does for ticket clicks. The privacy policy now gives the period. `--dry-run` says how many would go.
