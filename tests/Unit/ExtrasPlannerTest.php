<?php

namespace Tests\Unit;

use App\Services\Posters\Extras\ExtrasPlan;
use App\Services\Posters\Extras\ExtrasPlanner;
use App\Services\Posters\Extras\Place;
use App\Services\Posters\Extras\Placement;
use App\Services\Posters\Extras\Rect;
use App\Services\Posters\Layouts\LayoutGeometry;
use App\Services\Posters\PosterLayouts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PosterFixtures;

/**
 * The planner fits the turned-on sets of extras into a layout's places
 * without touching a word or covering more than a flyer's corner.
 */
class ExtrasPlannerTest extends TestCase
{
    private const ALL = ['fruit', 'animals', 'plants', 'sparkles', 'music'];

    public function test_no_sets_plans_nothing(): void
    {
        $this->assertSame([], $this->plan([], $this->standard())->all());
    }

    public function test_each_set_uses_its_main_behaviour_first(): void
    {
        $plan = $this->plan(['animals', 'fruit'], $this->standard());

        $this->assertSame('walk', $this->first($plan, 'animals')->behaviour);
        $this->assertSame('ring', $this->first($plan, 'fruit')->behaviour);
    }

    public function test_every_turned_on_set_appears(): void
    {
        foreach ([$this->standard(), $this->peeksOnly()] as $geometry) {
            $plan = $this->plan(self::ALL, $geometry);
            foreach (self::ALL as $set) {
                $this->assertSame($set, $this->first($plan, $set)->set);
            }
        }
    }

    public function test_no_visible_box_touches_a_word_zone(): void
    {
        $geometry = $this->standard();
        $plan = $this->plan(self::ALL, $geometry);

        $this->assertNotEmpty($plan->all());
        $this->assertWordsClear($plan, $geometry);
    }

    public function test_a_ring_drops_the_pieces_that_would_touch_a_word(): void
    {
        $plan = $this->plan(['fruit'], $this->standard());
        $ring = $this->first($plan, 'fruit');

        $this->assertSame('date-0', $ring->place->part);
        $this->assertGreaterThanOrEqual(3, count($ring->pieces()));
        $this->assertNotEmpty($ring->dropped);
    }

    public function test_a_photo_is_covered_by_at_most_a_corner(): void
    {
        $geometry = $this->standard();
        $this->assertPhotosCornered($this->plan(self::ALL, $geometry), $geometry);
    }

    public function test_at_most_two_large_extras(): void
    {
        $places = [];
        foreach ([200, 400, 600, 800, 1000, 1200] as $n => $y) {
            $places[] = new Place('hang', "card-$n", 'on', 300, $y, 0, 300, 1, 'left');
            $places[] = new Place('peek', "card-$n", 'behind', 1000, $y, 0, 320, 2, 'right');
        }
        $plan = $this->plan(self::ALL, $this->fake($places, [], []));

        $this->assertLessThanOrEqual(2, count(array_filter($plan->all(), fn (Placement $p) => $p->isLarge())));
        $this->assertNotEmpty(array_filter($plan->all(), fn (Placement $p) => $p->isLarge()));
    }

    public function test_too_big_shrinks_then_falls_back_to_a_peek(): void
    {
        $places = [
            new Place('walk', 'card-0', 'on', 100, 400, 400, 200, 1),
            new Place('peek', 'footer', 'behind', 540, 1250, 0, 130, 2),
        ];

        $shrunk = $this->first($this->plan(['animals'], $this->fake($places, [new Rect(100, 100, 400, 150)], [])), 'animals');
        $this->assertSame('walk', $shrunk->behaviour);
        $this->assertEqualsWithDelta(170 * 0.85, $shrunk->size, 0.001);

        $plan = $this->plan(['animals'], $this->fake($places, [new Rect(100, 380, 400, 15)], []));
        $this->assertCount(1, $plan->all());
        $this->assertSame('peek', $plan->all()[0]->behaviour);
        $this->assertSame('footer', $plan->all()[0]->place->part);
    }

    public function test_one_place_holds_one_extra(): void
    {
        $ids = array_map(fn (Placement $p) => spl_object_id($p->place), $this->plan(self::ALL, $this->standard())->all());

        $this->assertSame(array_values(array_unique($ids)), $ids);
    }

    public function test_total_is_at_most_three_plus_two_per_set(): void
    {
        $geometry = $this->standard();
        foreach ([['fruit'], ['fruit', 'plants'], self::ALL] as $sets) {
            $count = count($this->plan($sets, $geometry)->all());
            $this->assertLessThanOrEqual(min(count($geometry->places()), 3 + 2 * count($sets)), $count);
        }
        $this->assertCount(count($geometry->places()), $this->plan(self::ALL, $geometry)->all());
    }

    public function test_same_seed_same_plan_other_seed_may_differ(): void
    {
        $geometry = $this->standard();
        $this->assertEquals($this->plan(self::ALL, $geometry, 'one'), $this->plan(self::ALL, $geometry, 'one'));

        $plans = array_map(fn (string $seed) => serialize($this->plan(self::ALL, $geometry, $seed)), range('a', 'j'));
        $this->assertGreaterThan(1, count(array_unique($plans)));
    }

    public function test_planning_on_turned_parts_uses_their_turn(): void
    {
        $place = new Place('walk', 'card-0', 'on', 200, 600, 400, 170, 1, 'up', 5.0);
        $walk = $this->first($this->plan(['animals'], $this->fake([$place], [], [])), 'animals');

        $this->assertSame(5.0, $walk->place->turn);
        $whole = (new Rect(200, 600 - $walk->size, 400, $walk->size))->rotated(5.0, 200, 600);
        $union = array_reduce($walk->bounds(), fn (?Rect $u, Rect $b) => $u?->union($b) ?? $b);
        $this->assertEqualsWithDelta($whole->x, $union->x, 0.001);
        $this->assertEqualsWithDelta($whole->w, $union->w, 0.001);
        $this->assertGreaterThan(600, $union->y + $union->h);
    }

    public function test_plan_hands_out_placements_by_part_and_layer(): void
    {
        $plan = $this->plan(self::ALL, $this->standard());

        foreach ($plan->all() as $n => $placement) {
            $this->assertSame($n, $placement->order);
            $this->assertContains($placement, $plan->at($placement->place->part, $placement->place->layer));
        }
        $this->assertSame([], $plan->at('nowhere', 'on'));
    }

    public function test_a_trail_may_share_a_ringed_shape_when_nothing_else_is_left(): void
    {
        $ring = new Place('ring', 'badge', 'on', 540, 700, 80, 46, 1);
        $plan = $this->plan(['fruit', 'music'], $this->fake([$ring], [], []));

        $this->assertSame('ring', $this->first($plan, 'fruit')->behaviour);
        $trail = $this->first($plan, 'music');
        $this->assertSame('trail', $trail->behaviour);
        $this->assertSame($ring, $trail->place);
        $this->assertCount(2, $plan->all());
    }

    public function test_only_a_trail_shares_a_place(): void
    {
        $ring = new Place('ring', 'badge', 'on', 540, 700, 80, 46, 1);

        $this->assertCount(1, $this->plan(['fruit', 'sparkles'], $this->fake([$ring], [], []))->all());
        $this->assertCount(1, $this->plan(['music'], $this->fake([$ring], [], []))->all());
    }

    public function test_a_half_ring_only_has_pieces_on_its_side(): void
    {
        $place = new Place('ring', 'stop-0', 'on', 500, 600, 25, 40, 1, 'left');
        $ring = $this->first($this->plan(['sparkles'], $this->fake([$place], [], [])), 'sparkles');

        foreach ($ring->pieces() as $piece) {
            $this->assertLessThanOrEqual(500.001, $piece['x']);
        }
    }

    public function test_an_extra_mostly_off_the_poster_is_shrunk_or_left_out(): void
    {
        $places = [new Place('walk', 'header', 'on', 100, 40, 700, 200, 1)];
        $plan = $this->plan(['animals'], $this->fake($places, [], []));

        $this->assertSame([], $plan->all());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function layoutsAndFixtures(): array
    {
        $cases = [];
        foreach (array_keys(PosterLayouts::all()) as $layout) {
            foreach (array_keys(PosterFixtures::all()) as $fixture) {
                $cases["$layout $fixture"] = [$layout, $fixture];
            }
        }

        return $cases;
    }

    #[DataProvider('layoutsAndFixtures')]
    public function test_every_layout_fits_every_set(string $layout, string $fixture): void
    {
        $geometry = PosterLayouts::geometry($layout, PosterFixtures::all()[$fixture]);
        $plan = $this->plan(self::ALL, $geometry, "$layout|$fixture");

        $this->assertWordsClear($plan, $geometry);
        $this->assertPhotosCornered($plan, $geometry);
        foreach (self::ALL as $set) {
            $this->assertSame($set, $this->first($plan, $set)->set);
            $this->assertNotEmpty($this->plan([$set], $geometry)->all(), "$set alone");
        }
        $this->assertLessThanOrEqual(2, count(array_filter($plan->all(), fn (Placement $p) => $p->isLarge())));
        $this->assertEquals($plan, $this->plan(self::ALL, $geometry, "$layout|$fixture"));
        foreach ($plan->all() as $placement) {
            $this->assertArrayHasKey($placement->place->part, $geometry->parts());
        }
    }

    /**
     * @param list<string> $sets
     */
    private function plan(array $sets, LayoutGeometry $geometry, string $seed = 'seed'): ExtrasPlan
    {
        return (new ExtrasPlanner())->plan($sets, $geometry, $seed);
    }

    private function first(ExtrasPlan $plan, string $set): Placement
    {
        foreach ($plan->all() as $placement) {
            if ($placement->set === $set) {
                return $placement;
            }
        }
        $this->fail("No $set extra planned");
    }

    private function assertWordsClear(ExtrasPlan $plan, LayoutGeometry $geometry): void
    {
        foreach ($plan->all() as $placement) {
            foreach ($placement->bounds() as $box) {
                foreach ($geometry->wordZones() as $zone) {
                    $this->assertFalse($box->intersects($zone), sprintf('%s %s on %s touches a word', $placement->set, $placement->behaviour, $placement->place->part));
                }
            }
        }
    }

    private function assertPhotosCornered(ExtrasPlan $plan, LayoutGeometry $geometry): void
    {
        foreach ($plan->all() as $placement) {
            foreach ($placement->bounds() as $box) {
                foreach ($geometry->photoZones() as $photo) {
                    $o = $box->overlap($photo);
                    if (null === $o) {
                        continue;
                    }
                    $label = sprintf('%s %s on %s covers a photo', $placement->set, $placement->behaviour, $placement->place->part);
                    $this->assertLessThanOrEqual(0.25 * $photo->w + 0.001, $o->w, $label);
                    $this->assertLessThanOrEqual(0.25 * $photo->h + 0.001, $o->h, $label);
                }
            }
        }
    }

    private function standard(): LayoutGeometry
    {
        return $this->fake([
            new Place('walk', 'card-0', 'on', 100, 500, 400, 200, 1),
            new Place('walk', 'card-1', 'on', 100, 1000, 400, 150, 2),
            new Place('hang', 'header', 'on', 300, 260, 0, 240, 3, 'left'),
            new Place('hang', 'header', 'on', 700, 260, 0, 240, 3, 'right'),
            new Place('grow', 'footer', 'behind', 300, 1300, 0, 160, 4),
            new Place('ring', 'date-0', 'on', 250, 700, 60, 46, 5),
            new Place('ring', 'date-1', 'on', 850, 1150, 60, 46, 5),
            new Place('peek', 'footer', 'behind', 540, 1250, 0, 130, 6),
            new Place('peek', 'card-0', 'behind', 1000, 650, 0, 120, 6, 'right'),
            new Place('peek', 'card-1', 'behind', 80, 1000, 0, 120, 6, 'left'),
        ], [
            new Rect(100, 100, 880, 120),
            new Rect(220, 600, 60, 30),
        ], [
            new Rect(600, 500, 300, 300),
            new Rect(820, 420, 200, 200),
        ]);
    }

    private function peeksOnly(): LayoutGeometry
    {
        return $this->fake([
            new Place('peek', 'footer', 'behind', 540, 1250, 0, 130, 1),
            new Place('peek', 'card-0', 'behind', 1000, 650, 0, 120, 1, 'right'),
            new Place('peek', 'card-1', 'behind', 80, 1000, 0, 120, 1, 'left'),
            new Place('peek', 'card-2', 'behind', 540, 400, 0, 130, 1, 'down'),
            new Place('peek', 'card-3', 'behind', 1000, 1100, 0, 120, 1, 'right'),
        ], [new Rect(100, 100, 880, 120)], []);
    }

    /**
     * @param list<Place> $places
     * @param list<Rect> $words
     * @param list<Rect> $photos
     */
    private function fake(array $places, array $words, array $photos): LayoutGeometry
    {
        return new class ($places, $words, $photos) implements LayoutGeometry {
            /**
             * @param list<Place> $places
             * @param list<Rect> $words
             * @param list<Rect> $photos
             */
            public function __construct(private array $places, private array $words, private array $photos)
            {
            }

            public function places(): array
            {
                return $this->places;
            }

            public function wordZones(): array
            {
                return $this->words;
            }

            public function photoZones(): array
            {
                return $this->photos;
            }

            public function parts(): array
            {
                $parts = [];
                foreach ($this->places as $place) {
                    $parts[$place->part] = ['class' => 'pm-pop', 'delay' => 0.5];
                }

                return $parts;
            }
        };
    }
}
