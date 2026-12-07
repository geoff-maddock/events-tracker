### List toolbar and table lists (#2513)

- The bar above a list is one line from 1024px up: the result count on the left, then "per page", the order, the list/grid switch and the page links (now with previous and next arrows) on the right.
- Sort field and direction are one select in plain words: "Soonest first", "Latest first", "Name A–Z", "Recently added". It still sends the same `sort` and `direction` parameters, so saved links work.
- Every list uses that bar. Blogs, categories, roles, permissions, groups, menus, entity types, activity, users, posts, reviews, photos and a user's attending list no longer have their own per-page and sort controls.
- The table lists (blogs, categories, roles, permissions, groups, menus, entity types) share `<x-list-table>`. Under 640px each row becomes a small card with the column name before each value, so nothing scrolls sideways. The ID column, and the slug of a blog, are shown to admins only.
- Forum: the "Show All Threads" and "Show Paged Threads" buttons are gone; the per-page select does that.
- The footer sits at the bottom of the window on a short page (login, a quiet Tonight).
