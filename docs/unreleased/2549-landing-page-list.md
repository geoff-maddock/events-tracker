### Landing page: one list, day by day (#2549)

The home page is now one list with a heading per day, built from the same event card as every other list, instead of a column per day.

- **Much shorter.** A day takes only the room its events need. Four days that took 22 screens on a phone take about 10, and a wide screen shows two or three days at once.
- **The view switch works here**: compact rows, the grid with flyers, or posters, and the choice is remembered as on the other lists.
- **Whole flyers**, not square crops, and the inline player in the grid view.
- **Series are one line per day** ("Also today: …") under that day's events, linking to each series. The series cards, with their follow buttons, are no longer on the home page.
- **Days are links.** A day in the strip jumps to its section if it is on the page and opens its own page otherwise; "… and later" at the bottom replaces "Load Next Events". Back works normally. (The days after these load on scroll since #2592.)
- **The introduction starts closed** for everyone, with one line under the title for signed-out visitors, so the first event is on the first screen. A visitor who opens it gets it open again next time.

The old fragment addresses redirect: `/events/day/{date}` to `/events/by-date/…` and `/events/add/{date}` to `/events/upcoming/{date}`.
