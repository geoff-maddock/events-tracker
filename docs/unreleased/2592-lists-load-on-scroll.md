### Lists load more on scroll (#2592)

- On a phone or tablet (under 1024px wide) a list loads its next page as you near the bottom: the event lists, Tonight / This Week / This Weekend, the text feed, artists and venues, series, tags, threads, photos, blogs, posts, reviews, users and your attending list. The page links are hidden there while it works. From 1024px up nothing changes.
- After five pages in a row it waits for a tap on "Load more", so the footer can be reached. A failed load says so and offers "Try again".
- Back from an event returns to the same place in the list, also in a browser that builds the page anew.
- If the list's filters, order or page size were changed in another tab, it stops and offers to reload rather than mixing two lists.
- Events at the same time, and any rows that sort alike, now have a fixed order. Before, one could show on two pages and another on none, with the page links as well. This holds for the API lists too.
- To turn it on for desktop, change `ENABLED` in `resources/assets/js/infinite-list.js`.
