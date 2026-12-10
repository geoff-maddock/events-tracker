### Contact search: clear failures, retried next run (#2553)

- `outreach:discover` stops before searching when it can't write the file cache (for example when run as a different user than the web server), and says which user to run it as. Before, every site whose cache entry landed in such a folder failed with "ERROR 0 pages".
- A search that failed is tried again on the next run instead of being skipped for the 90-day recheck window.
- The Coverage page says "Search failed" or "Site blocks searches" for those pages instead of "Checked, none found".
