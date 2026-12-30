# Reading Google Analytics

How to follow a visitor from arriving to signing up and following something (#2579). The
site sends to Google Analytics 4 when `GOOGLE_ANALYTICS` is set.

## The events

| Event | When | Parameters |
|---|---|---|
| `sign_up` | an account was created | `method` (`password`, `code`) |
| `verify` | a new member proved their email: opened the link, or typed the emailed code | |
| `login` | a member signed in | `method` (`password`, `code`) |
| `follow` | something new was followed | `object_type` (`entity`, `series`, `tag`, `thread`, `event`), `count` |
| `attend` | "I'm going" on an event | |
| `event_create` | an event was added with the form | |

- The server records an event once the thing has happened (`App\Services\FunnelEvents`), and the
  browser sends it with the next page. A failed form, a visit to a form or a repeated click isn't
  counted.
- `follow` is sent once for each kind of thing followed together, as in "Pick what to follow", with
  how many in `count`. For the number of follows, add up `count`; the event count is how many times
  people followed.
- Signing up with an emailed code sends `sign_up` and `verify` together.
- Being signed in by the verification link or by "remember me" is not a `login`.
- What is done through the API isn't counted. Google Analytics counts browsers, so a visitor who
  blocks it isn't either; for exact totals use the activity log.

### Set up once in Google Analytics

1. **Remove the old `login` and `register_user` events.** Nothing in the app sends those two, so
   look under Admin > Data display > Events for rules that create them (and in Tag Manager, if it is
   used). Left on, the old `login` is added to the new one.
2. **Register the parameters** under Admin > Data display > Custom definitions: `object_type` as an
   event-scoped dimension, and `count` as an event-scoped metric. They fill in from then on, not for
   earlier dates.
3. **Mark `sign_up` as a key event**, so the acquisition reports show it by source. `verify` too, if
   the count of real members matters more.

## Where visits come from

The links the site sends out carry campaign tags (`App\Services\Utm`):

| Source / medium | Campaign | Links in |
|---|---|---|
| `email` / `email` | `digest` | the weekly update, Essential Events, the site update |
| | `reminder` | the daily reminder |
| | `alert` | new event, thread and post alerts, and changes to an event someone is attending |
| | `page` | emails to an artist's or venue's contacts |
| | `wrapped2026` (the year changes) | the Wrapped line in the first weekly email of January |
| `discord` / `social` | `autopost`, `reminder`, `digest` | Discord posts |
| `discord` / (not set) | (not set) | a weekly Discord roundup too long for all the tags |
| `instagram` / `social` | `autopost` | Instagram stories posted by the site |
| `ig` | | the link in the Instagram profile, tagged by Instagram |

- Left without tags on purpose: account emails (verification, password, claims), so opening one
  doesn't replace where a new member first came from; signed links such as unsubscribe; Instagram
  captions, where a link can't be tapped; and a Discord roundup with no room even for the source.

## The funnel

Explore > Funnel exploration, with the steps `session_start`, `sign_up`, `verify`, `follow`, broken
down by session source / medium. Make it an open funnel to see members who follow on a later visit.

Two things to keep in mind:

- **Use engaged sessions, not sessions.** About half of all sessions are bots.
- Analytics loads after the first tap or a few seconds (#2302), so a visitor who leaves sooner isn't
  counted at all. An event waits for it to load, and is lost if the visitor leaves first.

## The server's own log

By default every site on a server logs to one file, in a format that doesn't say which site was
asked for. To give this one its own log, with the host and how long each request took:

1. In `/etc/nginx/conf.d/log-format-site.conf`:

   ```nginx
   log_format site '$remote_addr - $remote_user [$time_local] "$request" '
                   '$status $body_bytes_sent "$http_referer" "$http_user_agent" '
                   '$host $request_time';
   ```

2. In the site's `server` block that serves the pages (the one with `listen 443`):

   ```nginx
   access_log /var/log/nginx/arcane.city.access.log site;
   ```

3. nginx's own logrotate rule covers `/var/log/nginx/*.log` and keeps 14 days, and logrotate refuses
   a file that two rules name. In `/etc/logrotate.d/nginx`, change the first line from
   `/var/log/nginx/*.log {` to `/var/log/nginx/access.log /var/log/nginx/error.log {`, adding any
   other log in that folder, then create `/etc/logrotate.d/nginx-arcane-city`:

   ```
   /var/log/nginx/arcane.city.access.log {
       weekly
       rotate 8
       missingok
       notifempty
       compress
       delaycompress
       create 0640 www-data adm
       sharedscripts
       postrotate
           invoke-rc.d nginx rotate >/dev/null 2>&1
       endscript
   }
   ```

4. Check both, then reload:

   ```bash
   sudo nginx -t && sudo systemctl reload nginx
   sudo logrotate --debug /etc/logrotate.conf 2>&1 | grep -iE 'error|arcane'
   ```
