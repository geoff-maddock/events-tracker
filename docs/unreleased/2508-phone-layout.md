### Phone layout fixes (#2508)

Pages no longer scroll sideways on a phone, and the small controls are easier to hit.

- **No sideways scroll.** The calendar, blogs and register pages were wider than a phone screen, which also pushed the "+" button and footer links off the edge. The content column can now shrink to the screen, so a wide table scrolls inside its own box instead of stretching the page.
- **Register** has less padding on small screens, and the reCAPTCHA box is scaled down where the card is narrower than it.
- **Calendar** opens with its filters closed, like every other list, and its title, view switch and arrows wrap onto separate rows on a phone instead of being cut off.
- **Search in the top bar** is a button on phones. It opens the same full-screen search the cramped field used to.
- **Bigger touch targets.** On touch screens, tag and entity chips, the follow star, the venue link icon and the list selects are at least 40px tall. Nothing changes with a mouse.
