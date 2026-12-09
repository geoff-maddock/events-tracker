### Outreach: contact discovery and review queue (#2553)

Admins can look for contact addresses on the websites linked from pages that have no email contact. "Find contacts" on the To do and Coverage tabs checks one page in the background; `php artisan outreach:discover` (run by hand, not scheduled; start with `--dry-run`) checks many. The finder identifies itself, follows robots.txt, waits between requests, fetches a few pages per site and never visits social media sites. Nothing it finds is saved as a contact.

What it finds waits on the new Review tab, oldest first, with the page it was found on, how it was found and the text around it. An address that turns up on three or more pages is marked as shared. Accept adds the address as a public Email contact on that page; Reject hides it for that page, and Reject everywhere for every page. There is no bulk accept.

A contact added from the Review tab gets no automatic mail (the reminder emails and the update summary) until its owner gets in touch. The contact form and the API cannot change that.
