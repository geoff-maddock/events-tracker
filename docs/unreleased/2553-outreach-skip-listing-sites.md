### Outreach: contact search skips listing sites (#2553)

The contact search no longer requests Discogs, Sonicbids, Metal Archives, ReverbNation, Bandsintown, Songkick, Resident Advisor, setlist.fm, AllMusic, Wikipedia or archive.org copies. These sites don't give a page's own contact details and mostly refuse automated requests, so searches there failed and were retried on every run. A page whose only links go to them is now marked as having no links to check. On the next `outreach:discover` run, pages that failed this way are searched again and get their correct status.
