### Offer "pick what to follow" again (#2602)
- **After adding an event.** The page of an event you have just added offers its venue, artists and
  tags to follow, all ticked, with one "Follow these" button. It shows to the event's creator for a
  day, on their first event or on any new one while they follow nothing (`App\Services\FollowOffer`).
- **The picker, once more.** A member who dismissed "Get to know your scene" and still follows
  nothing two weeks later sees it one more time, with "No thanks" instead of "Skip for now".
- **One last offer, not two.** Answering either one sets `profiles.follow_offer_closed_at`, after
  which neither comes back. "Restart Onboarding" clears it.
- **Empty Following lists** (your profile's Following card, followed artists & venues, followed
  series) have a "Pick what to follow" button that opens the picker.
- No new emails.
- The picker's checkboxes, rows and tag pills had no visible outline on the dark theme (the border
  colour was the panel's own); it now sits on the card colour.
