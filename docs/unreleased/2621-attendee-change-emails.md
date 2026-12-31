### Email people going to an event when it is moved or cancelled (#2621)

People who marked themselves attending an upcoming event now get an email when it changes. The help page already said so, but nothing was sent.

- **What sends one.** A new date or time, a new venue, a cancellation, or a cancelled event that is back on. The email shows the new details and the old ones. Other edits, a date added to a run, and changes to past events send nothing.
- **One email for several edits.** It goes out ten minutes after the first change and says how the event stands by then. An edit that was undone in that time sends nothing.
- **Deleted events.** Deleting an event also deletes its RSVPs, so whoever was going is told it was removed from the site and to check with the venue. If it was cancelled earlier they already know, and no second email goes out.
- **Who gets it.** Active members with a confirmed address who were going before the change. Not the person who made the change, and not someone who can't see the event, unless it is about its cancellation.
- **A setting to turn it off.** "Changes to events you're going to" is on the email preferences page and the profile form, and in the email's unsubscribe link. It starts on, except for members who have every other email list off.
- **Digests.** The daily and weekly emails now mark an event as cancelled when only its visibility is set to Cancelled, as well as when it has a cancelled date.

The API's profile has a new field, `setting_attending_update`.

Deploy: `php artisan migrate`, then restart the queue worker.
