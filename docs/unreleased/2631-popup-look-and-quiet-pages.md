### "Get to know your scene" stands out, and leaves out quiet pages (#2631)
- **Look.** On the dark theme the picker is a lighter grey than the page behind it, with outlines that
  show on that grey. The light theme is unchanged. The colours are in `.raised-panel-tw`.
- **Quiet artists and venues.** Only those with a public event in the last 12 months or coming up are
  offered. Inactive ones already weren't. The same list (`PopularContent::entities()`) feeds the
  Instagram landing page and the weekly email's suggestions, so they change too.
- **Ticked checkboxes on the light theme.** The tick was white on white, here and on every other form
  that uses `<x-ui.checkbox>`; a ticked box is now filled.
