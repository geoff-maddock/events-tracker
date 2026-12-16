# Poster extras, woven into the layouts — design

Follows `2026-12-16-event-posters-design.md` (PR #2569). Today the extras
(fruit, animals, plants, sparkles, music) are sticker-sized motifs dropped
into each layout's free corners, on top of everything. This makes them part
of the picture.

## Intent

The admin turns on extras to give a poster character. Stickers in the gaps
read as clip-art; the user wants the drawings **interleaved into the image,
with more style, larger, and more integrated**, while **each layout keeps
working exactly as it does** (same structure, same text, same positions).

The user's own examples: *a cat walking on something, a plant hanging over,
sparkles or fruit around a shape*. And: *the size and style can be unique to
the type, much larger than the sticker size, or only be peeping out slightly
around parts of the layout.*

## Goals

- Each set has its own **behaviour**, size and style:
  - **Animals walk on something**: a big, full-bodied cat / bird / snail /
    fish-in-a-bowl walking along (or sitting on) the top edge of a card,
    panel, sign or photo. Roughly a ticket row tall.
  - **Plants hang over or grow up**: a vine with layered leaves draped over
    a top corner/edge and swaying; a cactus or mushroom growing up from a
    bottom edge; a big leaf rising from behind the header (up to about a
    fifth of the poster). The largest set.
  - **Fruit and sparkles go around a shape**: a garland or halo of many
    small pieces around a round or square shape (date block, count badge,
    date sticker, stamp, line roundel). The ring is sized by the shape.
    Sparkles twinkle, fruit sways.
  - **Music** (proposed, accepted with the rest): notes and a record drift
    out of a shape (a flyer, the count badge) in a rising trail. Medium.
- **Peeking**, open to every set: an extra drawn *behind* a part of the
  layout so only a slice shows — a cat's ears over the receipt's edge, half
  a lemon behind a polaroid, a leaf tip under a ticket stub, a record behind
  the marquee sign.
- Extras are **two to three times today's size**, and never cover words.
  **What they may cover (decided by the user):** anything that isn't words —
  card backgrounds, the gaps between rows, the poster's edge (running off it
  is a fine way to get size) and **at most a corner of a flyer photo** (flyers
  often carry the event's name). They never touch an event's name, date,
  day, month, venue, time, age, the header's words, a count, or the footer
  text. With 5 events most layouts have only ~28-unit gaps, so this is how
  real size happens outside Polaroid wall and Receipt.
- **Any mix of sets** still works (the existing `?deco=` toggles stay).
- Everything is in the **saved PNG and the video**.

## Non-goals

- No change to any layout's structure, text or positions, or to the picker
  beyond what exists (layout, palette, extras toggles).
- No per-layout × per-set bespoke artwork (30 designs).
- No themed one-set-only posters; no new sets.
- No user placement or dragging.

## Anti-goals (would make this a failure even if it works)

- A drawing covers an event's name, date, venue or the footer text.
- The poster reads as a poster *of drawings*: at most **one or two very
  large extras per poster**, whatever is turned on.
- The same poster renders differently on each load (placements must be
  deterministic, so the picture, the page and the video agree).
- Extras that float detached from what they're "on" while it animates in.

## Constraints

- Server-drawn inline SVG in Blade; the browser only rasterizes. No
  external images or fonts for extras (the canvas export must stay clean).
- The video recorder bakes only `transform`, `opacity` and
  `stroke-dashoffset` of animated elements (`posters.js`). New motion
  (walking, swaying, twinkling, drifting) must be expressible in those, or
  the recorder must be extended in the same change.
- Motion lives in `posters/partials/motion.blade.php`, inside the
  reduced-motion media query, on the 12 s loop; the saved PNG is the poster
  at rest, so each extra must look right unanimated.
- House rules: theme tokens don't apply inside the SVG; tests must not grow
  the PHPStan baseline; feature note in `docs/unreleased/2569-…`.
- Admin-only, like the rest of posters.

## Approaches considered

1. **Layered places per layout, planned on the server (chosen).** Each
   layout declares typed places tied to its own parts; a planner assigns
   sets to places; the layout draws each extra beside the part it belongs
   to, behind it (peek) or on it, inside that part's animated group.
   Shared artwork, layout-specific placement, any mix works. Chosen by me;
   the user said "go ahead".
2. **Placement in the browser** from measured bounding boxes. Rejected: the
   PNG, video and tests rely on the server's SVG, and JS layout is fragile.
3. **Hand-drawn art per layout and set** (30 combinations). Rejected: too
   much one-off work, and it forces one set at a time.

## The design

### Places

Each layout declares a list of places. A place has:

- `kind`: `walk` (a horizontal top edge: x1, x2, y), `hang` (a corner or
  top edge to drape over: point/edge and which side), `ring` (a shape to go
  around: centre and radius, or a rect), `grow` (a bottom edge to grow up
  from), `peek` (a point and direction behind a part, with how much may
  show).
- `size`: the most room it gives (small / medium / large / huge, or a
  number), so a layout controls where the big moments can happen.
- `part`: the id of the layout part it belongs to (`header`, `card-2`,
  `footer`, `badge`, `paper`, …). The extra moves in and out with that part
  (a sibling group with the part's animation class and delay).
- `layer`: `behind` (drawn before the part — peeks, big leaves rising from
  behind) or `on` (drawn after it — walkers, vines, rings).
- `priority`: best places first.

Each layout also declares its **word zones**: a rectangle around every piece
of text it draws (each name line, meta line, date block's numbers, header
words, counts, footer text), computed from the same geometry. A placement's
drawn bounds may not intersect a word zone; a flyer photo is a **photo zone**
a placement may overlap by at most a corner (say up to a quarter of its
width and height). The planner shrinks an extra to fit, or falls back to a
peek, rather than break this; a test checks it for every layout, with 1, 3
and 5 events and all sets on.

Places are computed in the layout from its existing geometry (rows, card
positions, counts), so they follow the poster as it changes length.

### Which set uses which place

| Set | Main kind | Also |
| --- | --- | --- |
| Animals | walk | peek (ears/eyes over an edge) |
| Plants | hang, grow; one huge `behind` leaf | peek (leaf tip) |
| Fruit | ring | peek (half a fruit) |
| Sparkles | ring | scattered small twinkles near a ring |
| Music | trail out of a shape (uses `ring` places as the source) | peek (record) |

### The planner

A small service (extending today's `PosterDecorations`) takes the turned-on
sets and the layout's places and returns placements: which motif, which
place, the size, mirror/turn, an animation delay. Rules:

- Each set first claims places of its main kind, best first; then peeks.
- One place, one extra. At most **two huge/large extras per poster**.
- Taking turns between sets so one set doesn't take everything.
- **Deterministic**: the same poster (same events, layout, sets) always
  gets the same placements — seed any variety from the poster's content,
  never randomness.

### Drawing

- Layouts call one partial at each part, before and after it:
  `extras(part, layer)`, which draws the placements for that part and layer.
  The current end-of-SVG `decorations` include goes away.
- One drawing partial per behaviour: walker, vine/hanger, grower, ring,
  trail, peeker. They reuse and extend the motif artwork; animals and
  plants need new, larger, more detailed drawings (side-view walking cat,
  a bird, a snail; vines with layered leaves, a big leaf, cactus, mushroom).
  Fruit/sparkle/music motifs can be reused at small sizes in rings/trails.
- A peek is clipped by the part in front of it simply by draw order (behind
  the part). The part must have an opaque fill where the peek sits.

### Motion

- Walk: the animal moves along its edge between two points and pauses to
  sit (transform), with a small leg/bob cycle (transform).
- Hang: the vine sways from its anchor (rotate around the anchor point).
- Grow: scale up from the bottom edge as the part lands.
- Ring: pieces pop in around the shape in order, then twinkle (sparkles,
  opacity/scale) or sway (fruit, rotate).
- Trail: notes rise and fade along the trail (transform + opacity).
- Peek: slides out from behind the part a little after it lands.
- All on the 12 s loop, entering after their part has landed, leaving with it.

### Picker

Unchanged: the five toggles, any mix. Copy changes from "Little drawings in
the corners" to something that fits the new behaviour.

## Decided by the user

- Layouts stay as they are; extras are woven in, larger, more stylish.
- Animals walk on things; plants hang over; fruit/sparkles go around shapes.
- Size and style differ per set; some much larger; some only peeping out.
- Any mix of sets stays (not contradicted; the toggles remain).

## Settled with the builder check

- **Extras may cover anything but words**, a flyer photo by at most a corner,
  and may run off the poster edge (user's answer).
- Extras ride with their part by a **sibling group carrying the same
  animation class and delay**, not by going inside the part's group: putting
  them inside would change that group's fill-box and move the pivot of its
  scale/rotate animations (`pm-slam`, `pm-pop`, `pm-spin`). Builder's call.
- Every set that's turned on appears at least once; total extras with all
  five sets on, and how sets share the few round shapes, are the builder's.

## My calls (for the user to check)

- Music's behaviour (a trail out of a shape).
- At most one or two very large extras per poster.
- `grow` for cactus/mushroom, alongside `hang`.
- Extras ride with their part's animation (see above for how).
- The current corner-sticker partial and spots are replaced, not kept.

## Left to the builder

- Exact places per layout (within the rules above), sizes and delays.
- The artwork itself, in the existing sticker-outline style but larger and
  richer; each set can have its own line weight and detail.
- Keyframe details, and whether walking needs a recorder change (it
  shouldn't: transform only).
- How places and placements are represented in PHP.
