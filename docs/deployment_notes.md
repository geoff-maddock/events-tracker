# Deployment Notes

Follow these steps to configure and deploy the application
0. Verify pre-requisites and set up environment
1. Clone code from Github repository into environment
2. Add required configurations
3. Add optional configurations
4. Configure and secure webserver
5. Build app
6. Open app and login

## Platform / Pre-requisites
* A Linux server that can run Laravel: NGINX, PHP-FPM, MySQL. Production is:
	 ```
    Digital Ocean Droplet
		Ubuntu 22.04 LTS
		4 vCPUs
		8 GB RAM / 80 GB Disk (shared with a stage and a dev copy of the site)
  ```
* PHP 8.4 (the lowest version the code runs on)
	```
	gmaddock@Wrecked:/var/www/events-tracker$ php -v
  PHP 8.4.17 (cli) (built: Jan 18 2026 14:18:33) (NTS)
	```
* Verify required extensions are installed:  pdo_mysql, zip
* MySQL 8
  ```
  gmaddock@Wrecked:/var/www/events-tracker$ mysql -V
  mysql  Ver 8.0.45-0ubuntu0.22.04.1 for Linux on x86_64 ((Ubuntu))
  ```
* NodeJS 24 (`package.json` accepts 20.19+ or 22.12+)
  ```
  gmaddock@Wrecked:/var/www/events-tracker$ node -v
  v24.14.1
  ```
* Provision a database and add a user with access
```
        - CREATE DATABASE
        ```
        CREATE DATABASE `stage_events_tracker` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci */ /*!80016 DEFAULT ENCRYPTION='N' */
        ```
        - CREATE USER
        ```
        CREATE USER 'stage_user'@'%' IDENTIFIED BY 'ActualPassword';
        GRANT ALL ON stage_events_tracker.* TO 'stage_user'@'%';
        FLUSH PRIVILEGES; 
        ```
        - Log in with this user to test
```

## Installing / Getting started
* Connect to the server
* Go to the default path for deployments
```bash
cd /var/www
```
* Clone the repo.
```bash
$ git clone git@github.com:geoff-maddock/events-tracker.git project-name
$ cd project-name
```

* Install the PHP dependencies.
```
$ composer install
```

* Install node dependencies
```
$ npm install
```

## Configuration
* Copy .env.example to .env and add values
  ** Add a database configuration that matches your provisioned database 
  ```
  	APP_ENV=local
    APP_DEBUG=false
    APP_KEY=THIS_VALUE_ADDED_BY_KEY_GENERATION
    APP_URL=https://project-domain.com
    APP_FEEDBACK_EMAIL=your-feedback-email@domain.com
    APP_NOREPLY_EMAIL=noreply@domain.com
    APP_ADMIN_EMAIL=your-admin-email@domain.com
    APP_SUPERUSER=1
    APP_FB_APP_ID=1111111111
    FACEBOOK_APP_ID=999
    FACEBOOK_APP_SECRET=999
    FACEBOOK_GRAPH_VERSION=v5.0

    DB_CONNECTION=mysql
    DB_HOST=127.0.0.1
    DB_PORT=3306
    DB_DATABASE=stage_events_tracker
    DB_USERNAME=stage_user
    DB_PASSWORD=database_password
  ```
* Run key generation `php artisan key:generate`
* Run `composer install`
* Run `npm install`
* Run node build for your environment
  - ```npm run build```
* Run migrations to create the initial database (new installs only — never use `migrate:fresh` on an existing deployment as it drops all data).
  - ```php artisan migrate```
* Seed database tables from one of the provided default seeders.  Only run this when starting the production app the first time.
  - ```php artisan db:seed --class=ProdBasicDatabaseSeeder```
    - The most basic data to run the app, some additional config will be required.
  - ```php artisan db:seed --class=ProdExtraDatabaseSeeder```
    - This includes base data for all modules and more fleshed out permissions.  No specific content.
  - ```php artisan db:seed --class=ProdPittsburghDatabaseSeeder```
    - This includes everything in the ProdExtra seeder, plus some base specific data for Pittsburgh.
* Add a DNS A record with your authoritative DNS Provider for your domain
* Point web server to /html/index.php
  - Configure NGINX [Recommended]
  - [EXAMPLE]
    ```
        server {

        root /var/www/events-tracker/public;
        index index.php index.html index.htm;

        # Make site accessible from http://localhost/
        server_name events-tracker.com;

        location / {
                # First attempt to serve request as file, then
                # as directory, then fall back to displaying a 404.
                try_files $uri $uri/ /index.php?$args;
                # Uncomment to enable naxsi on this location
                # include /etc/nginx/naxsi.rules
        }

        error_page 404 /404.html;
        error_page 500 502 503 504 /50x.html;
        location = /50x.html {
                root /usr/share/nginx/html;
        }

        location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        }
    ```
* Set up SSL 
  - Configure Lets Encrypt
    - https://www.digitalocean.com/community/tutorials/how-to-secure-nginx-with-let-s-encrypt-on-ubuntu-18-04
    `sudo certbot --nginx -d your-domain.com`
* Modify permissions
```
	sudo chgrp -R www-data storage bootstrap/cache
	sudo chmod -R ug+rwx storage bootstrap/cache
```

That covers `storage/logs/laravel.log`: the web server writes it through the group. Don't make
it world-writable (`chmod 777`). If the deploying user and `www-data` both write under
`storage`, give the deploying user a `umask 002` so the files it creates stay group-writable.

The scheduled `sitemap:generate` command writes `sitemap*.xml` straight into
`public/`, so the **sitemap files must be writable by the user that runs
`schedule:run`** (`www-data` — check with `sudo grep -rn 'schedule:run'
/var/spool/cron/crontabs/ /etc/cron.d/ /etc/crontab`). A manual run as the
deploying user leaves them owned by that user, and every subsequent cron run
then fails:

```bash
	sudo chgrp www-data public/sitemap*.xml
	sudo chmod 664 public/sitemap*.xml
```

Deliberately **not** making `public/` itself group-writable: replacing an
existing file only needs write permission on the file, so the daily run works
without handing PHP the ability to create files in the docroot. The trade-off
is that new sitemap files cannot be created by the scheduler — if a section
outgrows one file (45k URLs) or a new section is added to the command, the
first run after that must be done by a user who can write `public/`:

```bash
	php artisan sitemap:generate && sudo chgrp www-data public/sitemap*.xml && sudo chmod 664 public/sitemap*.xml
```

The command checks all of this up front and exits non-zero naming the offending
files, so the condition shows up as a failed command rather than a silent
staleness — Spatie's `writeToFile()` is a bare `file_put_contents()` that only
raises a warning on failure. Verify a fix with a run as the scheduler user:

```bash
	sudo -u www-data php /var/www/project-name/artisan sitemap:generate
```

* Build assets
```bash
npm run build
```

### Optional Configurations
- S3 Storage [RECOMMENDED]
- A mail service: Amazon SES or Mailgun, chosen with `MAIL_MAILER` [RECOMMENDED]. The example `.env` writes mail to the log.
- Sentry DSN for error reports and the monitoring below [RECOMMENDED]
- Discord, see `docs/discord-integration.md` [OPTIONAL]
- Facebook API key [OPTIONAL]
- AI Provider API key [OPTIONAL]

## Log in to running app
* Visit the domain at https://domain.name
* Log in with the default admin user
  ** admin@yourdomain.com / encodedpassword

# Developers
## CI and Testing

Pull requests and pushes to `main` run `.github/workflows/php.yml`:
- `composer validate`
- `config:cache`, `route:cache` and `view:cache`, as production runs them, then cleared
- ESLint (`npm run lint`) and the Vite production build (`npm run build`)
- PHPStan (Larastan, level 5, with `phpstan-baseline.neon`)
- the PHPUnit suite against a MySQL 8 service container (migrate + seed first)

The deploy (`build-prod.yml`) only runs for a commit whose `php.yml` run passed.

The dependency audits (`composer audit` and the npm audit in `.github/scripts/npm-audit.mjs`)
are a separate workflow, `.github/workflows/audit.yml`. It runs every day, on pull requests
that change a dependency file, and on demand from the Actions tab. It does not block a deploy:
a failed daily run is the notice that an advisory was published, and GitHub emails it to
whoever last changed that workflow file.

Run parts of CI manually:

```bash
composer phpstan
composer tests            # clears cached config, migrate:fresh --seed on the testing DB, then phpunit
npm run lint && npm run build
```

## Deploying to production

On the server, one command deploys the latest `main`:

```bash
cd /var/www/events-tracker
bin/deploy
```

How it does that depends on whether the server is set up for releases:

- **With releases** (see below), each deploy is built in its own folder and the site switches to
  it in one step. A build that fails changes nothing, and `bin/deploy rollback` goes back.
- **Without**, it updates the checkout in place. Visitors can get errors while it runs, and there
  is no rollback.

### In place

`bin/deploy` runs these steps in order and stops at the first one that fails:

1. Removes `bootstrap/cache/*.php`. A stale cached config can stop every artisan command.
2. `git checkout main && git pull --ff-only`.
3. `composer install --no-dev --optimize-autoloader`. Always: a lockfile change that isn't installed is an outage.
4. `php artisan migrate --force`.
5. `npm ci && npm run build`.
6. `config:cache`, `route:cache`, `view:cache`, with `SENTRY_RELEASE` set to the deployed commit so Sentry tags each error with it.
7. `php artisan queue:restart`. The worker keeps old code in memory until restarted.
8. Requests `/up` and the home page (from `APP_URL`, or `DEPLOY_CHECK_URL` if set) and fails unless both answer 200.

In place there is no rollback and no maintenance mode. If a step fails, the message names it; fix the
cause and run `bin/deploy` again. A pull on its own is not a deploy: without steps 3 to 7 the
site runs new code with old dependencies, old cached routes and config, and an old worker.

The script refuses to run unless `.env` has `APP_ENV=production`. On the dev checkout a cached
config makes PHPUnit ignore `.env.testing`; the test suite refuses to run in that case, and
`php artisan config:clear && php artisan route:clear` fixes it.

`.github/workflows/build-prod.yml` (**Actions → Build Prod → Run workflow**) runs the same
script over SSH. It first checks that the **PHP Composer** CI run for that exact commit passed,
and passes the commit to `bin/deploy`, which stops if `main` has moved. It works the same way
with releases.

### Releases (#2622)

The layout, for a checkout in `/var/www/events-tracker`:

| Path | What it is |
| --- | --- |
| `/var/www/events-tracker` | `.env`, `storage/`, the files in `public/` that aren't in git (uploads, sitemaps, site verification) and the git clone. Every release links to these. The code in it is no longer updated or served. |
| `/var/www/events-tracker-releases/<time>-<commit>` | One release: code, `vendor/`, built assets, cached config and compiled views. |
| `/var/www/events-tracker-releases/current` | A symlink to the live release. nginx, cron and the queue worker use this path. |

```bash
cd /var/www/events-tracker
bin/deploy                    # deploy the latest main
bin/deploy list               # the releases on the server; * marks the live one
bin/deploy rollback           # go back to the release before the live one
bin/deploy rollback <name>    # go to a named release
```

A deploy (`bin/deploy-release`) unpacks `main` into a new folder, installs the PHP packages,
builds the assets, caches config, routes and views, runs the migrations, and asks the new release
for its home page. Only then does it change the symlink, in one step, and restart the queue
worker. If anything fails before that, the site stays as it was and the folder is removed. After
the switch it requests `/release.txt` (the live release's name), `/up` and the home page; if one
of them is wrong it goes back to the previous release by itself and exits with an error.

What to know:

- **Migrations are never undone**, by a rollback or a failed deploy, and they run while the
  previous release is live. Each one has to work with the code before it as well: add a column in
  one deploy, and drop or rename one only after the code that used it is gone.
- **Run artisan from the live release**: `cd /var/www/events-tracker-releases/current`. Where this
  page says `cd /var/www/events-tracker` or `artisan` for production, use that path.
- **A change to `.env`** takes effect with the next `bin/deploy`, which caches the config again.
- **A new sitemap file** has to be created in the checkout, or the next deploy leaves it behind:
  `php artisan sitemap:generate --path=/var/www/events-tracker/public`, then the `chgrp` and
  `chmod` above. Files that already exist are written through their links.
- **Disk space.** A release takes about 170 MB. The live one and the three before it are kept;
  `DEPLOY_KEEP=<n>` changes that. A release that was rolled back is removed by the next deploy.
- PHP-FPM doesn't need a reload: every release has paths of its own, so opcache never mixes two.

#### Setting it up, once

Nothing changes for visitors until step 3, and undoing steps 3 and 4 puts the site back on the
checkout. Don't run `bin/deploy` between steps 2 and 3.

1. Deploy in place once more, so that the checkout has these scripts, then create the folder:
   ```bash
   sudo install -d -o "$USER" -g www-data -m 2775 /var/www/events-tracker-releases
   ```
   The deploying user has to be in the `www-data` group (`id`).
2. Build the first release. It prints the path when it is done:
   ```bash
   cd /var/www/events-tracker && bin/deploy setup
   ```
3. In the site's nginx configuration, change the root, and in the PHP block pass the release's
   real path **after** the `include`. With `$document_root`, PHP can go on running the previous
   release for up to two minutes after a switch:
   ```nginx
   root /var/www/events-tracker-releases/current/public;

   location ~ \.php$ {
       include snippets/fastcgi-php.conf;
       fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
       fastcgi_param DOCUMENT_ROOT $realpath_root;
       fastcgi_pass unix:/run/php/php8.4-fpm.sock;
   }
   ```
   ```bash
   sudo nginx -t && sudo systemctl reload nginx
   curl https://<site>/release.txt    # the release's name
   ```
4. Change the path to `/var/www/events-tracker-releases/current/artisan` in the cron entry
   ("Scheduled tasks") and in the queue worker's supervisor file ("Background queue worker"), then
   `sudo supervisorctl reread && sudo supervisorctl update`.
5. Run `bin/deploy`, then `bin/deploy rollback`, then `bin/deploy` again, to see that both work.

## Database schema

A fresh install is built from two things: `database/schema/mysql-schema.sql`, loaded first, and
the files in `database/migrations` that it doesn't already record as run. That dump is the only
schema file, it is generated (`php artisan schema:dump`), and it is never edited by hand. Every
schema change is a new migration.

To check that a database has the structure a fresh install would have:

```bash
php artisan db:schema-diff                          # this environment's database
php artisan db:schema-diff --database=other_db      # another database on the same server
```

It builds a fresh copy in a scratch database named `<database>_schema_check`, compares tables,
columns, indexes and foreign keys, drops the scratch database, and exits non-zero if anything
differs. The database being checked is only read. The database user needs to be able to create
and drop the scratch database; otherwise pass `--against=<name>` with a freshly migrated
database someone else created. Index and foreign key names are not compared, only what they
cover.

Run it against production before rebuilding the server or moving the database, and after any
change made to a database by hand.

## Background queue worker

Long-running actions (Instagram posting, account data exports) run as queued jobs
instead of blocking the web request. This requires the **database** queue driver
and a running worker process.

### One-time setup
```bash
# In .env
QUEUE_DRIVER=database
# Optional: also email users when a queued job finishes
QUEUE_NOTIFY_EMAIL=false

# Create the queue tables (jobs, failed_jobs, job_batches, notifications, job_statuses)
php artisan migrate
```

### Run the worker
A worker must be running for queued jobs to process. In production, supervise it:

```ini
; /etc/supervisor/conf.d/events-worker.conf
[program:events-queue]
process_name=%(program_name)s_%(process_num)02d
; with releases: /var/www/events-tracker-releases/current/artisan
command=php /var/www/events/artisan queue:work --sleep=3 --tries=3 --timeout=700
autostart=true
autorestart=true
stopwaitsecs=1260
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/var/www/events/storage/logs/queue-worker.log
```

```bash
supervisorctl reread && supervisorctl update && supervisorctl start events-queue:*
# Restart the worker after every deploy so it picks up new code:
php artisan queue:restart
```

For local development, run `php artisan queue:work` in a separate terminal, or set
`QUEUE_DRIVER=sync` to execute jobs inline (the test suite always uses `sync`).

Users see queued job progress and completion under the **Notifications** item in
the sidebar (`/job-status`).

## Scheduled tasks

Everything registered in `app/Console/Kernel::schedule()` — the daily and weekly
notification emails, entity notifications, the Instagram autopost, the Discord reminder
and digest commands, user cleanup, export cleanup, feedback invitations, the admin activity
summary and weekly admin test email, the entity stats roll-up, the nightly housekeeping,
the Bandcamp and SoundCloud lookups, the sitemap and `monitor:check` — runs from a **single** cron entry
(`php artisan schedule:list` prints the exact list):

```crontab
* * * * * php /var/www/events/artisan schedule:run >> /dev/null 2>&1
```

With releases, the path is `/var/www/events-tracker-releases/current/artisan`.

Laravel's scheduler works by having cron invoke `schedule:run` every minute; the
framework then decides which commands are actually due. Without that one line,
**nothing scheduled runs at all**, and there is no error — the commands simply never
fire. That failure mode is silent, so check it explicitly rather than assuming.

Confirm what the app believes is scheduled:

```bash
php artisan schedule:list
```

Confirm cron is actually invoking it — the entry may live in the deploying user's
crontab, `www-data`'s, root's, or `/etc/cron.d/`:

```bash
sudo grep -rn 'schedule:run' /var/spool/cron/crontabs/ /etc/cron.d/ /etc/crontab
```

Scheduled commands inherit the timezone set per-task in the Kernel (most use
`America/New_York`), not the server timezone.

### Nightly housekeeping (#2392)

Five scheduled commands delete data that nothing else removes:

| Command | What it deletes |
| --- | --- |
| `cache:prune-expired` | Expired files in the file cache (`storage/framework/cache`). The file store only deletes an entry when it is read again, and most page-fragment keys never are. The (empty) directories are left in place. |
| `clicks:prune` | Ticket-link clicks older than 365 days (`ClickTrack::RETENTION_DAYS`). The dashboard totals live in `entity_stats_daily` and are kept. Re-running `entities:rollup-stats` for a day older than that rebuilds follows and responses and leaves the stored click total as it is. |
| `searches:prune` | Records of searches older than 365 days (`SearchLog::RETENTION_DAYS`). The privacy policy gives this period, so change both together. |
| `queue:prune-failed --hours=720` | Failed jobs older than 30 days. |
| `sanctum:prune-expired --hours=24` | API tokens more than a day past their expiry. |

The first three take `--dry-run`. `cache:prune-expired` has to run as the user that owns the
cache directories (`www-data`, the scheduler's user); it exits non-zero, which is reported
to Sentry, if it finds expired files it cannot delete. To clear the backlog right after
deploying: `sudo -u www-data php artisan cache:prune-expired`.

Session files are not a leak: PHP's session garbage collection already deletes them after
`SESSION_LIFETIME`; the large count is one day of cookieless (bot) requests.

Some scheduled commands queue jobs rather than doing the work inline, so they also
need the queue worker above to be running.

### Not scheduled: creating the next event of each series

`series:create-events` is in the Kernel but commented out, by choice (#2112). Run it by hand,
first with `--dry-run` to see what it would create:

```bash
php artisan series:create-events --dry-run
php artisan series:create-events
```

## Monitoring (#2399)

What tells you something has stopped, and what you have to set up once.

| Failure | How it is noticed |
| --- | --- |
| Site or database down | `GET /up` returns 503 (or nothing). Needs an external uptime check, see below. |
| Cron or the scheduler stopped | `monitor:check` runs every 15 minutes and checks in to the Sentry cron monitor `scheduler-heartbeat`. Missed check-ins raise a Sentry issue. |
| A scheduled command failed | An exception is reported to Sentry as usual. A non-zero exit without one is reported as `MonitoringAlert: Scheduled command failed ...`. |
| Queue worker stopped or stuck | `monitor:check` reports `Queue is not being worked` when a due job has waited `MONITOR_QUEUE_MAX_WAIT_MINUTES` (default 45). |
| `QUEUE_DRIVER` lost from `.env` | `monitor:check` reports `The queue driver is "sync" in production`: jobs would be running inside web requests. |
| A queued job failed | The worker reports the exception to Sentry; the row is in `failed_jobs` (`php artisan queue:failed`). |
| Facebook/Instagram token expiring | `monitor:check` asks the Graph API once a day and reports when the page token is invalid or within `MONITOR_TOKEN_WARN_DAYS` (default 14) of expiry. |

All of the Sentry reports need `SENTRY_DSN` set, and the same problem is reported again
only after `MONITOR_REPEAT_HOURS` (default 6). Run `php artisan monitor:check` by hand to
see what it finds.

One-time setup:

1. **Uptime check.** Point an external service (UptimeRobot, Better Stack, Sentry Uptime)
   at `https://<site>/up`, alerting on anything but 200. The route uses no session and
   makes one trivial database query.
2. **Sentry cron monitor.** Nothing to create: the first check-in from production creates
   `scheduler-heartbeat` with its schedule. Open it under Crons in Sentry and confirm who
   is notified. It is the only cron monitor the app uses.

Not covered: mail delivery. A send that throws is reported like any error, but mail that is
accepted and never arrives is not noticed; the weekly `adminTest` email is still the only
end-to-end check.

Database backups are made outside the app (see "Backups" below); nothing here checks that
they ran.

## Backups

The app does not back anything up. What needs a backup:

- **The database.** Everything except the uploaded image files is in it.
- **`.env`.** `APP_KEY` signs the unsubscribe links in every email already sent, and the
  file holds the credentials of every integration.
- **Uploaded images.** With S3 storage they are in the bucket, not on the server.

Production makes two sets of database dumps from cron, both on the server itself:

- a nightly `mysqldump` of the app database, gzipped, kept 60 days;
- the Ubuntu `automysqlbackup` package (daily, weekly and monthly dumps of every database,
  configured in `/etc/default/automysqlbackup`).

Both are on the same disk as the database. They cover a bad migration or a mistaken delete,
not the loss of the server: copy the dumps somewhere else as well. Watch the disk too; old
dumps and MySQL binary logs are what fill it.

To restore production, load the dump into the empty database that `.env` names, then run the
migrations newer than the dump. `migrate` works on the `.env` database, whatever the dump was
loaded into:

```bash
gunzip -c events_tracker-YYYYMMDD-HHMMSS.sql.gz | mysql -u <user> -p <DB_DATABASE from .env>
php artisan migrate --force
```

Try a restore now and then; a dump that has never been restored is not known to work. Load it
into a scratch database and compare that one with a fresh build. This reads the scratch
database only and touches nothing else:

```bash
mysql -u <user> -p -e 'CREATE DATABASE restore_check'
gunzip -c events_tracker-YYYYMMDD-HHMMSS.sql.gz | mysql -u <user> -p restore_check
php artisan db:schema-diff --database=restore_check
mysql -u <user> -p -e 'DROP DATABASE restore_check'
```

A dump older than the newest migration shows those migrations as differences; that is expected.
## Email unsubscribe and SES bounce handling (#2103)

Bulk mail (weekly/daily digests, follower and forum alerts, entity contact mail) carries
`List-Unsubscribe` and `List-Unsubscribe-Post` headers and a footer link. All of them are
Laravel signed URLs with no expiry, so they need no login and old emails keep working.
They are signed with `APP_KEY`: **rotating `APP_KEY` breaks every unsubscribe link already
sent.**

- `GET /email/unsubscribe/{user}/{list}` turns one list off and shows a confirmation;
  `POST` to the same URL is RFC 8058 one-click (CSRF-exempt, returns 204).
- `GET|POST /email/preferences/{user}` is the logged-out preference page.
- `GET|POST /email/unsubscribe/contact?email=…` opts an entity contact address out of
  entity mail (`email_opt_outs`), without suppressing account mail to that address.

### SES bounces and complaints

`POST /webhooks/ses` takes SES notifications through SNS, verifies the SNS signature, and
writes permanent bounces and complaints to `email_suppressions` (source `ses`). It only
acts on topics listed in `SES_SNS_TOPIC_ARNS`; with that unset it rejects everything.

1. In SNS (us-east-2), create a topic, e.g. `ses-notifications`.
2. Add the ARN to `.env`, then `php artisan config:clear`:
   ```
   SES_SNS_TOPIC_ARNS=arn:aws:sns:us-east-2:<account>:ses-notifications
   ```
   (comma-separated for more than one)
3. Subscribe `https://arcane.city/webhooks/ses` to the topic (protocol HTTPS). The endpoint
   confirms the subscription itself; the log shows `SesWebhook: confirmed the SNS subscription`.
4. In SES, point the `arcane.city` identity's Bounce and Complaint notifications at the topic
   (or add an SNS event destination for Bounce and Complaint on `SES_CONFIGURATION_SET`;
   both formats are handled).
5. Check it with the SES mailbox simulator: send to `bounce@simulator.amazonses.com` and
   `complaint@simulator.amazonses.com`, then look for the two rows in `email_suppressions`.

## Digest engagement gate (#2083)

The first gated run of each digest sends a one-time wave of "paused" notices to every
dormant subscriber who would have received that digest. Check the numbers first:

```bash
php artisan notifyWeekly --dry-run
php artisan notify --dry-run
```

Each prints e.g. `DRY RUN: would send 120 weekly digest(s), 85 paused notice(s); skipped 0
paused and 448 with nothing this week.` After the first run, dormant users are skipped
quietly (the "paused" count). Run the first gated digests while still on Mailgun, which
already suppresses its known bounces; the notice wave then never reaches SES (#2087).

## Hero image variants (#1932)

New uploads get a 1200px `lg-` WebP that entity and event heroes serve through `srcset`.
Existing photos fall back to the full image until the backfill gives them one. It covers
primary (hero) photos only, newest first, in batches, and is safe to re-run:

```bash
php -d memory_limit=512M artisan photos:generate-variants --dry-run --thumbnails --limit=50
php -d memory_limit=512M artisan photos:generate-variants --thumbnails --limit=200   # repeat until 0 remain
```

The first line of output says how many primary photos are left. `--thumbnails` also rebuilds
each WebP thumbnail with today's encoder and keeps it only if it is at least 10% smaller.
Thumbnails from before about mid-July 2026 came out 30–50% smaller in testing; newer ones are
left alone. Legacy main images that were never size-capped can be large, which is why the
memory limit is raised. A photo whose file is missing is logged, skipped and retried next run.
