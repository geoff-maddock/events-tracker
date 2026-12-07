### Calendar on the site's theme, readable bars, a list on phones (#2514)

- The calendar's buttons, grid, today marker and headings use the site's theme in both light and dark; the white buttons and blue bars are gone.
- Every bar is the same quiet colour with a dot in front that says what it is: filled for an event, a ring for a series' next date, green for an event you're going to. A legend under the calendar explains them.
- Month view shows the title first, on up to two lines, with a short time after it ("8p", "7:30a"). A day shows three bars and "+N more" for the rest.
- Under 640px wide the calendar opens as a list of the week, with Day and Month still on offer.
- Week and day views open on the afternoon instead of midnight.
- The calendar feed's items carry `kind` (`event` or `series`) and `attending`. `/tag-calendar` uses the same calendar.
