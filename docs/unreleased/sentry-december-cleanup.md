### Fixes from the December Sentry review

- **Cache folders both users can write (EVENTREPO-ZY, EVENTREPO-YZ).** The site runs as `www-data`, and artisan is also run by hand as the deploying user. A cache folder made by one of them couldn't be written by the other, so an artist page could answer 500 until the folder was removed. `bootstrap/app.php` now sets the umask to `002`, for web requests, the queue worker, the scheduler and artisan alike. Folders made before this keep their old permissions.
- **Animated GIF uploads (EVENTREPO-YS).** Only the first frame of an animated GIF was ever stored, but every frame was decoded first, which could run past PHP's 30 seconds. Only the first frame is read now.
- **Discord webhook addresses stay out of errors.** When Discord timed out, the log line and the saved post and target errors got cURL's message, which holds the full webhook address, a credential. Sentry would get it too when it is reported there. The token in it is masked now.
