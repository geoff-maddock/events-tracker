### Lists load more on scroll (#2592)

- A list loads its next page as you near the bottom, on phones and on desktop: the event lists, Tonight / This Week / This Weekend, the text feed, artists and venues, series, tags, threads, photos, blogs, posts, reviews, users and your attending list.
- The home page does the same with days: the next four are added under the last one.
- The page links under a list are gone while this works. On a wide screen the ones above it stay, to jump far into a long list.
- After five pages in a row it waits for a click on "Load more", so the footer can be reached. A failed load says so and offers "Try again".
- Back from an event returns to the same place in the list, also in a browser that builds the page anew.
- If the list's filters, order or page size were changed in another tab, it stops and offers to reload rather than mixing two lists.
- Events at the same time, and any rows that sort alike, now have a fixed order. Before, one could show on two pages and another on none, with the page links as well. This holds for the API lists too.
