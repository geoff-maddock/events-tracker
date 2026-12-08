### Event pages: download an .ics as well as adding to Google Calendar (#2530)

- "Add to calendar" on an event page is now a small menu: Google Calendar, or "Download .ics" for Apple Calendar and Outlook. It opens and closes from the keyboard.
- The file (`/events/{event}/ical`) carries the title, start and end, the venue, the event's link, and one entry for each date of an event with several showings. It is only given for an event the visitor may see.
- Calendar entries now give the venue's street address after its name, unless the venue's location is guarded. The subscribed feed at `/events/ical` gets the same.
