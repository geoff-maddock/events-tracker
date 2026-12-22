### Outreach entity page survives a stale route cache after deploy

The admin outreach "write to an entity" page (`/admin/outreach/entities/{entity}`) called `route('outreach.messages.send', $draft)` unconditionally in the Send-email form. That route was added recently, so in the short window just after a deploy — before the compiled route cache was rebuilt — the route was not yet registered and the page fataled with "Route [outreach.messages.send] not defined" (Sentry EVENTREPO-104).

The Send button is now guarded with `Route::has('outreach.messages.send')`, so during that window it is hidden and the page still renders; the mail-app and copy alternatives next to it don't depend on the route. This mirrors the public-home-page guard added for `wrapped.site` (#2577). Once the route cache is rebuilt the button returns, and normal operation is unchanged.
