### One scrollbar, not two (#2537)

- A long list showed two scrollbars on the right. The labels kept for screen readers sit far down the list, and were positioned against the page instead of the scrolling content area, so the window grew as tall as the list and got a scrollbar of its own.
- On a window wider than about 2650px the content area's scrollbar also sat in the middle of the screen, at the edge of the 2400px content. The scrolling area now spans the full width with the content centred inside it.
