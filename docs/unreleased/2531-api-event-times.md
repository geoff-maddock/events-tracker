### API: event and series times are real instants in both directions (#2531)

- A time sent to the API with a zone or offset (`2027-08-15T00:00:00Z`) is converted to Pittsburgh time before it is stored. The zone used to be dropped and the digits kept, which put an 8 PM show at midnight or 1 AM on the next day.
- API responses give `soundcheck_at`, `door_at`, `start_at`, `end_at`, `last_start_at`, `next_start_at` and each showing's times as the instant they name. They used a fixed UTC-5 all year, so they were an hour late from March to November. **A client that corrected for that needs updating**: summer times in responses are now one hour earlier.
- A value read from the API can be sent back unchanged. A plain local time (`2027-08-14 20:00:00`) is stored as written, as before, and the web form is unaffected.
- Events already stored with a shifted time are not changed by this; they are repaired separately.
