### "Artists & Venues" instead of "Entities"; every control has a name (#2515)

- "Entities" is gone from what visitors read. The sidebar, footer, list page, search results and headings say "Artists & Venues"; a role page says its role ("Venues", "Add Venue"); forms and filters say "Related Artists & Venues" or "artist or venue"; one of them is its "page". Messages and the help page follow. The addresses (`/entities/...`) and the API are unchanged.
- The sidebar's "Event Calendar" is now "Calendar" under Events, beside Tonight, This Week and This Weekend, and it shows in the phone menu too.
- "Listen" in the sidebar has a tooltip, also read out by screen readers, saying it plays acts playing soon.
- Controls a screen reader couldn't name now have one: the From and To dates of the event filters, a tag tile with no picture, the theme switch before its script starts, the lightbox's arrows and close button, and embedded players and videos.
- Two tests guard this: one fails on any link, button, form control or image without a name on the main public pages, the other on any page that says "entity" to a visitor.
- The last Bootstrap classes are gone from the views, along with the search box's unused Bootstrap variant.
