# Poster Extras, Woven Into the Layouts — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the corner-sticker extras with per-set behaviours (animals walk on edges, plants hang over / grow up, fruit and sparkles ring shapes, music trails out, anything peeks from behind) woven into each of the six poster layouts, larger, never covering words.

**Architecture:** Each layout's numbers move out of Blade `@php` into a PHP geometry class that also lists the layout's *places* (where extras may go) and *word/photo zones* (what they must not cover). A planner assigns the turned-on sets to places, deterministically, and returns placements grouped by part and layer; each layout draws `posters.partials.extras` before (behind) and after (on) each part, in a sibling group carrying that part's animation. Golden SVG snapshots prove the layouts themselves don't change.

**Tech Stack:** Laravel 12, Blade inline SVG, PHPUnit 11, plain CSS keyframes in `posters/partials/motion.blade.php`, the canvas recorder in `resources/assets/js/posters.js`.

**Spec:** `docs/superpowers/specs/2026-12-16-poster-extras-integration-design.md` (read it; parent design `2026-12-16-event-posters-design.md`).

## Global Constraints

- Layouts keep working exactly as they do: same structure, text and positions. With no extras on, every layout's SVG is byte-identical to before (snapshots, Task 1).
- Extras may cover anything but words: card backgrounds, gaps, the poster edge, and **at most a corner of a flyer photo** (≤ 25% of its width and ≤ 25% of its height). Never an event's name, date, day, month, venue, time, age, the header's words, a count, or footer text.
- At most **two large extras** (drawn size ≥ 180) per poster. Every set that's on appears at least once.
- Deterministic: same poster, layout and sets → identical SVG. No `rand()`; vary only from a crc32 seed.
- Any mix of the five sets (`?deco=`, `PosterDecorations::parse()`, unchanged).
- Everything inline SVG; no external images/fonts. Saved PNG strips `<style data-poster-motion>`, so every extra must look complete at rest (no transform, full opacity).
- Motion only via `transform`, `opacity`, `stroke-dashoffset` (what `posterVideo()` in `posters.js` bakes), 12 s loop, inside the reduced-motion media query.
- An extra moves with its part through a **sibling** `<g class="{part's pm-class}" style="animation-delay: {part's delay}">`, never inside the part's own animated group.
- Admin-only routes, unchanged. Run `php artisan config:clear` before phpunit. Don't grow the PHPStan baseline (run with the private-tmp neon if `/tmp/phpstan` is stale). Commits end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. **Squeezed long names** (`textLength` on 24-char, 3-line names): word zones must use the squeezed width, not a character estimate → covered by the 3-line fixture in Task 1 and the `SvgTextBoxes` check in Tasks 2–4.
2. **Events without a photo** draw a fallback block with the day/month as text: that block is a word zone, not a photo zone → `test_fallback_photo_block_is_a_word_zone` in Task 2.
3. **One event**: places "between rows" don't exist; the planner must still place every turned-on set without error → count-1 fixtures in Task 7's coverage test.
4. **Receipt scaled down** (`$scale < 1` for long receipts): zones and places must apply the receipt's offset and scale → `test_receipt_zones_follow_its_scale` in Task 3.
5. **No range** (`$poster->range === ''`): sticker, tickets, polaroid and transit draw their header differently; zones must follow → the no-range fixture in Task 1, checked in Tasks 2–4.

---

## File Structure

- `tests/Support/PosterFixtures.php` — builds the fixture `Poster`s (1, 3, 5 events; long names; no photo; no range).
- `tests/Support/SvgTextBoxes.php` — parses rendered SVG, returns an absolute box per `<text>` (applies ancestor `translate`/`scale`; widens by 8 for rotation).
- `tests/Fixtures/posters/*.svg` — golden snapshots.
- `app/Services/Posters/Extras/Rect.php`, `Place.php`, `Placement.php`, `ExtrasPlan.php`, `ExtrasPlanner.php` — value types and the planner.
- `app/Services/Posters/Layouts/LayoutGeometry.php` (interface) and `StickerGeometry.php`, `TicketsGeometry.php`, `ReceiptGeometry.php`, `MarqueeGeometry.php`, `TransitGeometry.php`, `PolaroidGeometry.php`.
- `app/Services/Posters/PosterDecorations.php` — becomes the set catalogue (behaviours, motifs, sizes); `motifs()` removed.
- `resources/views/posters/partials/extras.blade.php` — draws a part's placements for one layer.
- `resources/views/posters/extras/{walk,hang,grow,ring,trail,peek}.blade.php` — one per behaviour.
- `resources/views/posters/extras/art/*.blade.php` — the large drawings (cat, bird, snail, fishbowl, vine, ivy, monstera, cactus, mushroom, cat-peek). Small pieces keep using `posters/partials/motif.blade.php`.
- Removed: `resources/views/posters/partials/decorations.blade.php` and every layout's `$spots`.

---

### Task 1: Golden snapshots of the six layouts

**Files:**
- Create: `tests/Support/PosterFixtures.php`, `tests/Feature/PosterLayoutSnapshotTest.php`, `tests/Fixtures/posters/{layout}-{fixture}.svg`

**Interfaces:**
- Produces: `PosterFixtures::all(): array<string, Poster>` keyed `one`, `three`, `five`, `five-long`, `five-norange`; `PosterFixtures::render(string $layout, Poster $poster, array $decos = [], string $palette = 'block-party'): string`.

- [ ] **Step 1:** Write `PosterFixtures`. Events built like the old harness (`['id','name','lines','dow','day','month','time','venue','age','photo','url']`, photo `"/p/{id}.jpg"` or null). `five` mixes 1/2/3-line names and one null photo; `five-long` has every name at 3 lines of 24 chars (last ends "…") and venues of 30 chars; `five-norange` is `five` with range `''`. `render()` returns `view(PosterLayouts::view($layout), ['poster'=>…, 'p'=>PosterPalettes::get($palette), 'decos'=>$decos])->render()`.
- [ ] **Step 2:** Write `PosterLayoutSnapshotTest::test_layouts_without_extras_match_their_snapshots` with a data provider over 6 layouts × 5 fixtures: `assertSame(file_get_contents($path), PosterFixtures::render($layout, $poster))`; when env `UPDATE_POSTER_SNAPSHOTS=1`, write the file instead and `markTestSkipped`.
- [ ] **Step 3:** Run `UPDATE_POSTER_SNAPSHOTS=1 ./vendor/bin/phpunit tests/Feature/PosterLayoutSnapshotTest.php` → 30 skipped, 30 files written. Then without the env → 30 pass.
- [ ] **Step 4:** Commit (`Posters: golden snapshots of the layouts`).

### Task 2: Geometry types, text-box checker, Sticker and Tickets geometry

**Files:**
- Create: `app/Services/Posters/Extras/Rect.php`, `Place.php`; `app/Services/Posters/Layouts/LayoutGeometry.php`, `StickerGeometry.php`, `TicketsGeometry.php`; `tests/Support/SvgTextBoxes.php`; `tests/Feature/PosterGeometryTest.php`
- Modify: `app/Services/Posters/PosterLayouts.php`, `resources/views/posters/layouts/sticker.blade.php`, `tickets.blade.php`

**Interfaces:**
- Produces:
  - `final readonly class Rect(float $x, float $y, float $w, float $h)` with `intersects(Rect $o): bool`, `overlap(Rect $o): ?Rect`, `inflate(float $by): Rect`.
  - `final readonly class Place(string $kind, string $part, string $layer, float $x, float $y, float $length, float $max, int $priority, string $side = 'up', float $turn = 0.0)`. `kind` ∈ `walk` (top edge from x to x+length at y), `hang` (corner at x,y; `side` left|right = which way it drapes), `grow` (bottom edge centred at x,y), `ring` (centre x,y, `length` = radius of the shape), `peek` (point on a part's edge; `side` up|down|left|right = which way it shows). `layer` ∈ `behind|on`. `max` = largest drawn size allowed. `turn` = the part's tilt in degrees, pivot (x,y).
  - `interface LayoutGeometry { /** @return list<Place> */ public function places(): array; /** @return list<Rect> */ public function wordZones(): array; /** @return list<Rect> */ public function photoZones(): array; /** @return array<string, array{class: string, delay: float}> */ public function parts(): array; }` — `parts()` maps each part id to its animation class and delay, so the layout and the extras partial use the same values.
  - `PosterLayouts::geometry(string $key, Poster $poster): LayoutGeometry`.
  - `SvgTextBoxes::from(string $svg): list<Rect>` (absolute; width = `textLength` if set, else `mb_strlen × font-size × 0.75`; anchor-aware; height = font-size, top = y − 0.8·size; widened by 8 each side).
- Part ids: `header`, `badge`, `card-{n}` (0-based), `date-{n}`, `photo-{n}`, `footer` (plus per-layout extras named in Tasks 3–4).

- [ ] **Step 1:** Write `PosterGeometryTest::test_every_drawn_text_lies_in_a_word_zone` (provider: layouts done so far × all fixtures): for each box in `SvgTextBoxes::from(render(...))` except the `<title>`, assert some `wordZones()` rect contains its centre and overlaps ≥ 90% of its area.
- [ ] **Step 2:** Write `test_fallback_photo_block_is_a_word_zone`: for `five` (event 1 has no photo) in sticker, `photoZones()` has no rect at that row and `wordZones()` covers the fallback's month text.
- [ ] **Step 3:** Write `test_places_never_start_inside_a_word_zone`: every place's anchor point (x,y) is outside all word zones.
- [ ] **Step 4:** Run → FAIL (classes missing).
- [ ] **Step 5:** Implement the types and `StickerGeometry` / `TicketsGeometry` (constructor `(Poster $poster)`; public readonly numbers the Blade uses: `count, rowH, top, footY`, title/size fields). Move each view's `@php` arithmetic into its class; the view starts `@php $g = \App\Services\Posters\PosterLayouts::geometry('sticker', $poster); @endphp` and reads `$g->…`. Places per layout (best first, `max` in brackets):
  - Sticker: walk on header top edge (x 120–860, y ≈48) [200]; walk on footer top [180]; hang over header top-left and top-right corners [240]; ring around each date block (centre +65,+75 of the block, r 80) [46 per piece]; ring around the count badge (918,150, r 82); peek behind each flyer (up, from its top edge) [130]; grow from footer top at x 900 [160]; peek behind header, side up, at x 300, `max` 320 (the big leaf).
  - Tickets: walk on header top [200]; walk on each card's top edge from x 260 to 760 [150, and ≤ the gap above it + 150]; hang over header corners [220]; ring around the date stamp (860,150, r 130) and each stub's date (x 160, cy, r 70); peek behind each card's right end (side right) [120]; grow from footer top [150].
  - Word zones: every name line, meta line, date text, header text, count text, footer text (use the same numbers the view draws with; for squeezed lines use the squeezed width). Photo zones: each flyer image rect.
- [ ] **Step 6:** Run `PosterGeometryTest` and `PosterLayoutSnapshotTest` → PASS (snapshots unchanged).
- [ ] **Step 7:** Commit (`Posters: layout geometry for sticker and tickets`).

### Task 3: Receipt and Marquee geometry

**Files:** Create `ReceiptGeometry.php`, `MarqueeGeometry.php`; modify `receipt.blade.php`, `marquee.blade.php`, `PosterGeometryTest.php` (add them to the providers).

**Interfaces:** Consumes Task 2's types. Extra parts: receipt `paper`, `stamp`; marquee `sign`, `board`.

- [ ] **Step 1:** Write `test_receipt_zones_follow_its_scale`: with `five-long` the receipt's `$scale < 1`; assert every word zone lies within the paper's drawn rect `(offsetX, offsetY, 800·scale, paperH·scale)` and `SvgTextBoxes` still passes.
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implement both, moving the `@php` blocks as in Task 2 (receipt's rows, `$paperH`, `$scale`, offsets and barcode seed; marquee's `rowH`, `pad`, `boardH`, `boardY`, bulbs). Places:
  - Receipt: peek behind the paper on both long edges (side left/right) at 4 heights each [180]; walk on the paper's top edge [200]; hang over the paper's top corners [260]; ring around the stamp (10,130 in paper space → apply offset and scale, r 92); grow from the paper's torn bottom at two x [170].
  - Marquee: walk on the sign's top edge (x 120–960, y 40) [200]; hang from the sign's bottom corners (side down/left/right) [240]; walk on the board's top edge [170]; ring around each date tile (r 70); peek behind the sign (side up, x 260 and 820) [160]; grow from the footer top [150].
- [ ] **Step 4:** Run geometry + snapshot tests → PASS. Commit (`Posters: layout geometry for receipt and marquee`).

### Task 4: Transit and Polaroid geometry

**Files:** Create `TransitGeometry.php`, `PolaroidGeometry.php`; modify `transit.blade.php`, `polaroid.blade.php`, `PosterGeometryTest.php`.

**Interfaces:** Extra parts: transit `roundel`, `line`, `stop-{n}`; polaroid `range`, `photo-{n}` is the whole polaroid card.

- [ ] **Step 1:** Add both layouts to the providers (tests from Task 2 now cover them) → FAIL.
- [ ] **Step 2:** Implement. Places:
  - Transit: ring around the roundel (160,150, r 72); ring around each stop (lineX, cy, r 25) on the left half only (the right has the name — the planner trims pieces that hit zones anyway); walk on the header top [200]; peek behind each flyer (side right) [120]; grow beside the line at the footer (x 120) [170]; hang over header corners [240].
  - Polaroid: walk on each polaroid's top edge (skip the tape span x 100–210) [150]; peek behind each polaroid (side by row position: outer cards outward, others down) [160]; ring around each date sticker (r 40); hang over the header's corners [260]; grow from the footer top in the free side space (x < 130 or > 950) [200]; in the free side columns of a 2-card row, walk/grow places with `max` up to the column width.
- [ ] **Step 3:** Run geometry + snapshot tests → PASS. Commit (`Posters: layout geometry for transit and polaroid`).

### Task 5: The set catalogue and the planner

**Files:**
- Create: `app/Services/Posters/Extras/Placement.php`, `ExtrasPlan.php`, `ExtrasPlanner.php`, `tests/Unit/ExtrasPlannerTest.php`
- Modify: `app/Services/Posters/PosterDecorations.php`, `tests/Unit/PosterDecorationsTest.php`

**Interfaces:**
- Consumes: `Place`, `Rect`, `LayoutGeometry`.
- Produces:
  - `PosterDecorations::SETS` per set: `label`, `main` (list of behaviours in order), `motifs` (behaviour → list of motif names), `size` (behaviour → preferred drawn size). Values: animals `main [walk]`, motifs walk `[cat, bird, snail, fishbowl]`, peek `[cat-peek]`, size walk 170, peek 150. Plants `main [hang, grow]`, motifs hang `[vine, ivy]`, grow `[cactus, mushroom]`, peek `[monstera]`, size hang 220, grow 160, peek 300. Fruit `main [ring]`, ring `[cherry, lemon, strawberry, pear]`, peek `[lemon]`, size ring 46, peek 110. Sparkles `main [ring]`, ring `[star, sparkle, heart, moon]`, peek `[moon]`, size ring 40, peek 100. Music `main [trail]`, trail `[note, vinyl, note, cassette]`, peek `[vinyl]`, size trail 64, peek 120. `all()`, `parse()`, `toggled()` keep their signatures; `motifs()` is removed.
  - `final readonly class Placement(string $set, string $behaviour, string $motif, Place $place, float $size, bool $flip, int $order)` with `isLarge(): bool` (`size >= 180`), `bounds(): list<Rect>` (visible boxes, below), `pieces(): list<array{x: float, y: float}>` (for ring/trail).
  - `final class ExtrasPlan` with `at(string $part, string $layer): list<Placement>`, `all(): list<Placement>`.
  - `ExtrasPlanner::plan(array $sets, LayoutGeometry $geometry, string $seed): ExtrasPlan`.
- Visible boxes (`s` = size), the contract the artwork in Task 6 is drawn to:
  - walk: `Rect(x, y − s, length, s)` (the whole path the animal walks).
  - hang: `Rect(side=right ? x : x − 0.7s, y − 0.15s, 0.7s, s)`.
  - grow: `Rect(x − 0.4s, y − s, 0.8s, s)`.
  - ring: n = clamp(round(2π(r + 0.6s) / 1.3s), 5, 12) pieces on radius r + 0.6s, starting at −90°, each `Rect(cx − s/2, cy − s/2, s, s)`; pieces hitting a word zone are dropped (a ring with < 3 left is rejected).
  - trail: 3 pieces at (x + 0.6s, y − 0.8s), (x + 1.3s, y − 1.7s), (x + 2.1s, y − 2.5s), mirrored when `flip`.
  - peek: shows 0.45s of the motif beyond the edge, e.g. side up `Rect(x − s/2, y − 0.45s, s, 0.45s)`.

- [ ] **Step 1:** Write tests on a hand-built `LayoutGeometry` fake (a header word zone, two rings, two walk edges, hangs, peeks):
  - `test_no_sets_plans_nothing` → `all() === []`.
  - `test_each_set_uses_its_main_behaviour_first`: `plan(['animals','fruit'])` → an animals `walk` and a fruit `ring` placement.
  - `test_every_turned_on_set_appears` with all five sets on the fake and on a fake with only peeks.
  - `test_no_visible_box_touches_a_word_zone` and `test_a_photo_is_covered_by_at_most_a_corner` (overlap ≤ 25% w and ≤ 25% h).
  - `test_at_most_two_large_extras` with all five sets and many big places.
  - `test_too_big_shrinks_then_falls_back_to_a_peek`: a walk place whose box hits a zone at full size gets size 170×0.85 or less (steps 1, .85, .7, .6); if none fits, that set gets a peek.
  - `test_one_place_holds_one_extra` and `test_total_is_at_most_three_plus_two_per_set`.
  - `test_same_seed_same_plan_other_seed_may_differ` (`assertEquals` on two `plan()` calls with one seed).
  - `test_planning_on_turned_parts_uses_their_turn` (placement keeps `place->turn`).
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implement. Order: sets take turns in picker order; on its turn a set takes its best remaining place of its next main behaviour (trail uses `ring` places as its source), trying sizes `min(place.max, preferred) × [1, .85, .7, .6]` until no box hits a word zone, no photo is covered beyond a corner, and the large cap holds; failing all main behaviours it takes a peek; a set with nothing left drops out. Stop at `min(count(places), 3 + 2·count(sets))`. `flip` and motif choice: `crc32($seed . '|' . $i)`. `order` = placement index, used for delays.
- [ ] **Step 4:** Update `PosterDecorationsTest`: drop the `motifs()` test, add `test_each_set_names_motifs_for_its_behaviours` (every `main` behaviour and `peek` have a motif list and a size).
- [ ] **Step 5:** Run unit tests → PASS. Commit (`Posters: plan extras into a layout's places`).

### Task 6: Artwork, behaviours and motion

**Files:**
- Create: `resources/views/posters/extras/{walk,hang,grow,ring,trail,peek}.blade.php`, `resources/views/posters/extras/art/{cat,bird,snail,fishbowl,cat-peek,vine,ivy,monstera,cactus,mushroom}.blade.php`, `resources/views/posters/partials/extras.blade.php`, `tests/Feature/PosterExtrasArtTest.php`
- Modify: `resources/views/posters/partials/motion.blade.php`

**Interfaces:**
- Consumes: `Placement` (Task 5), `$p` palette.
- Produces: `@include('posters.partials.extras', ['at' => $plan->at($part, $layer), 'anim' => $parts[$part]])` draws `<g class="{anim.class}" style="animation-delay: {anim.delay}s">` then, per placement, `<g data-extra="{set}" data-motif="{motif}">` with the behaviour partial, delay `anim.delay + 0.5 + order × 0.12`. Each behaviour partial receives `$x` (the Placement) and draws its art inside the visible box from Task 5 (`translate`, `rotate(turn)`, `scale(size/100)`, `scale(-1 1)` when flipped).
- Art is drawn in a 100-unit box with the existing sticker outline (`stroke = $p['line']`). Animals and plants keep their own colours and a thicker outline (5); the walker art is side-on with feet at y = 0; hanger art hangs from (0,0) downward; grower art stands on y = 0.
- New keyframes (12 s loop unless noted, all transform/opacity): `pm-walk` (translateX from 0 to `var(--walk)` and back, with a pause to sit; set `--walk` = length − 1.4s), `pm-step` (0.5 s bob of the body, infinite), `pm-sway` (rotate ±4° about `transform-origin: top center`, 3 s alternate), `pm-grow` (scaleY 0→1 from the bottom, then hold), `pm-twinkle` (scale and opacity, 1.2 s), `pm-drift` (translateY −30 and fade, 3 s, staggered), `pm-peek` (translate 40% out from behind toward `side`, then hold).

- [ ] **Step 1:** Write `PosterExtrasArtTest::test_each_behaviour_draws_well_formed_svg_for_each_motif`: for every set × behaviour × motif, render the behaviour partial with a sample `Placement` and assert `simplexml_load_string('<svg xmlns="http://www.w3.org/2000/svg">' . $html . '</svg>')` is not false and contains `data-motif="{motif}"`.
- [ ] **Step 2:** Write `test_extras_look_complete_at_rest`: in the rendered fragment no element has an inline `opacity="0"` or `transform` scale 0 (the at-rest picture is the saved PNG).
- [ ] **Step 3:** Run → FAIL. Implement art, partials and keyframes. Run → PASS.
- [ ] **Step 4:** Visual review: render a contact sheet (the scratchpad harness pattern from PR #2569: build fixtures, render each layout with each set alone and all five, strip the motion style, screenshot) and fix art that reads badly at size or on the dark palettes (`metal`, `rave`).
- [ ] **Step 5:** Commit (`Posters: artwork and motion for woven-in extras`).

### Task 7: Weave extras into the six layouts

**Files:**
- Modify: all six `resources/views/posters/layouts/*.blade.php`, `resources/views/posters/show-tw.blade.php` (Extras copy), `tests/Feature/PosterPageTest.php`
- Delete: `resources/views/posters/partials/decorations.blade.php`
- Create: `tests/Feature/PosterExtrasCoverageTest.php`

**Interfaces:**
- Consumes: `PosterLayouts::geometry()`, `ExtrasPlanner::plan()`, the extras partial.
- Seed: `$poster->filename . '|' . implode(',', array_column($poster->featured, 'id')) . '|' . $layout`.

- [ ] **Step 1:** Write `PosterExtrasCoverageTest` (provider: 6 layouts × fixtures `one`, `three`, `five`, `five-long`, `five-norange`; render with all five sets):
  - `test_no_extra_covers_words`: no placement box from `ExtrasPlan::all()` intersects any `SvgTextBoxes::from($svg)` box.
  - `test_every_set_appears`: the SVG has `data-extra="{set}"` for each of the five.
  - `test_at_most_two_large_extras`.
  - `test_render_is_deterministic`: two renders are identical.
  - `test_without_extras_the_layout_is_unchanged`: equals the Task 1 snapshot.
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** In each layout: build `$plan` from `$decos`; around each part draw `@include('posters.partials.extras', ['at' => $plan->at($part, 'behind'), 'anim' => $g->parts()[$part]])` before it and the `'on'` layer after it; take each part's class/delay from `$g->parts()` so they can't drift apart. Delete the `$spots` blocks and the `decorations` include; delete the partial.
- [ ] **Step 4:** Update `PosterPageTest::test_extras_are_drawn_on_every_layout_when_turned_on` to assert `data-extra="fruit"` / `data-extra="animals"` and no `data-extra="plants"`; change the Extras help copy to "Turn on as many as you like: animals walk along the edges, plants hang over, fruit and sparkles ring the dates, music drifts out." and update any test asserting the old line.
- [ ] **Step 5:** Run poster tests (`tests/Feature/Poster*`, `tests/Unit/Poster*`, `tests/Unit/ExtrasPlannerTest.php`) plus `FormControlsTest`, `CornerRadiusTest`, `ThemeColourTest` → PASS. `composer phpstan` (or the private-tmp neon) → no errors.
- [ ] **Step 6:** Commit (`Posters: weave the extras into each layout`).

### Task 8: Video check, docs and the PR

**Files:** Modify `docs/unreleased/2569-event-posters.md`, `docs/superpowers/specs/2026-12-16-poster-extras-integration-design.md` (an "As built" section with anything that differed).

- [ ] **Step 1:** `npm run build`; in the scratchpad harness record a video of Transit map and Polaroid wall with all five sets; check the frames show walking, swaying and twinkling, the MP4 is ~9 s, and no extra is stuck mid-animation in the first frame of the saved PNG. If an animation doesn't reach the video, extend the baked properties in `posterVideo()` and say so in the design doc.
- [ ] **Step 2:** Update the feature note's Extras sentence to describe the behaviours.
- [ ] **Step 3:** `npx eslint resources/assets/js/posters.js`; rebase on `origin/main`; push `event-posters`; add an Extras line to PR #2569's description.
- [ ] **Step 4:** Commit and push (`Posters: extras woven into the layouts — notes`).
