### Smaller main script, and Carbon's security fixes

- axios is gone from the main script. Every page loaded it and nothing made a request with it; the site's scripts use `fetch`.
- Carbon is updated to 3.17.0, which fixes two advisories about slow parsing of long input.
- The old SQLite test database is no longer in the repository. Nothing read it.
