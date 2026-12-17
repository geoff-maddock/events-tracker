### iCal feed no longer crashes on a schemeless event link (EVENTREPO-103)

Exporting an event's iCal feed built the `URL` property straight from the event's `primary_link`. `primary_link` is validated as an http/https URL on write today, but legacy and imported rows can still hold a schemeless value such as `Filmpittsburgh.org`. eluceo/ical's `Uri` validates with `filter_var(..., FILTER_VALIDATE_URL)` and threw `InvalidArgumentException: Filmpittsburgh.org is no valid URI`, which brought down the whole `/events/{event}/ical` response.

`ICalBuilder` now normalises the link before building the `Uri`: a value that is already a valid URL is used as-is, a schemeless value gets `https://` prepended when that makes it valid, and anything else falls back to the event's own (always valid) URL. The feed renders instead of 500ing.
