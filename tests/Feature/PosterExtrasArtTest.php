<?php

namespace Tests\Feature;

use App\Services\Posters\Extras\Delay;
use App\Services\Posters\Extras\Place;
use App\Services\Posters\Extras\Placement;
use App\Services\Posters\PosterDecorations;
use App\Services\Posters\PosterPalettes;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The extras' artwork: every set's motifs drawn by every behaviour they use,
 * as well-formed SVG that looks finished without its motion.
 */
class PosterExtrasArtTest extends TestCase
{
    /**
     * Every set × behaviour × motif, on a light, a dark and a gradient palette.
     *
     * @return array<string, array{string, string, string, string}>
     */
    public static function motifs(): array
    {
        $cases = [];
        foreach (PosterDecorations::SETS as $set => $def) {
            foreach ($def['motifs'] as $behaviour => $motifs) {
                foreach (array_unique($motifs) as $motif) {
                    foreach (['block-party', 'metal', 'aurora'] as $palette) {
                        $cases["$set $behaviour $motif $palette"] = [$set, $behaviour, $motif, $palette];
                    }
                }
            }
        }

        return $cases;
    }

    #[DataProvider('motifs')]
    public function test_each_behaviour_draws_well_formed_svg_for_each_motif(string $set, string $behaviour, string $motif, string $palette): void
    {
        foreach ($this->samples($set, $behaviour, $motif) as $placement) {
            $html = $this->drawn($placement, $palette);

            $svg = simplexml_load_string('<svg xmlns="http://www.w3.org/2000/svg">'.$html.'</svg>');
            $this->assertNotFalse($svg, "$set $behaviour $motif {$placement->place->side}");
            $this->assertStringContainsString('data-motif="'.$motif.'"', $html);
            $this->assertStringContainsString('data-extra="'.$set.'"', $html);
        }
    }

    #[DataProvider('motifs')]
    public function test_extras_look_complete_at_rest(string $set, string $behaviour, string $motif, string $palette): void
    {
        foreach ($this->samples($set, $behaviour, $motif) as $placement) {
            $html = $this->drawn($placement, $palette);

            $this->assertDoesNotMatchRegularExpression('/\bopacity="0(\.0*)?"/', $html);
            $this->assertDoesNotMatchRegularExpression('/opacity:\s*0(\.0*)?\s*[;"]/', $html);
            $this->assertDoesNotMatchRegularExpression('/scale\(\s*0(\.0*)?\s*[ ,)]/', $html);
            $this->assertDoesNotMatchRegularExpression('/scale(Y|X)\(\s*0(\.0*)?\s*\)/', $html);
        }
    }

    public function test_the_extras_partial_moves_with_its_part_and_staggers_each_extra(): void
    {
        $place = new Place('walk', 'card-1', 'on', 100, 400, 500, 200, 1);
        $at = [
            new Placement('animals', 'walk', 'cat', $place, 170, false, 0),
            new Placement('fruit', 'peek', 'lemon', new Place('peek', 'card-1', 'on', 700, 400, 0, 110, 2), 110, false, 2),
        ];

        $html = view('posters.partials.extras', [
            'at' => $at,
            'anim' => ['class' => 'pm-slide', 'delay' => 0.4],
            'p' => PosterPalettes::get('block-party'),
        ])->render();

        $this->assertMatchesRegularExpression('/^<g class="pm-slide" style="animation-delay: \.4s">/', trim($html));
        $this->assertStringContainsString('data-extra="animals" data-motif="cat"', $html);
        $this->assertStringContainsString('data-extra="fruit" data-motif="lemon"', $html);
        // The walk enters at the part's delay + .5, the peek (order 2) .24 later.
        $this->assertStringContainsString('animation-delay: .9s', $html);
        $this->assertStringContainsString('animation-delay: 1.14s', $html);
        $this->assertNotFalse(simplexml_load_string('<svg xmlns="http://www.w3.org/2000/svg">'.$html.'</svg>'));
    }

    public function test_the_extras_partial_draws_nothing_for_no_extras(): void
    {
        $html = view('posters.partials.extras', [
            'at' => [],
            'anim' => ['class' => 'pm-slide', 'delay' => 0.4],
            'p' => PosterPalettes::get('block-party'),
        ])->render();

        $this->assertSame('', trim($html));
    }

    public function test_a_walk_keeps_its_animal_on_its_path(): void
    {
        $place = new Place('walk', 'card-1', 'on', 100, 400, 500, 200, 1);
        $html = $this->drawn(new Placement('animals', 'walk', 'cat', $place, 100, false, 0), 'block-party');

        // Starts .2 of its size in, walks the length less its body and both margins.
        $this->assertStringContainsString('--walk: 360px', $html);
        $this->assertStringContainsString('translate(70 0) scale(1)', $html);
    }

    public function test_delays_print_without_a_leading_zero(): void
    {
        $this->assertSame('0s', Delay::css(0));
        $this->assertSame('0s', Delay::css(0.0));
        $this->assertSame('.4s', Delay::css(0.4));
        $this->assertSame('1.2s', Delay::css(1.2));
        $this->assertSame('1.14s', Delay::css(1.14));
        $this->assertSame('2s', Delay::css(2.0));
        $this->assertSame('.33s', Delay::css(0.3333));
    }

    /**
     * The placements to draw a motif with: a peek to each side, a hang to
     * each side, a half ring, a turned part, a flipped one.
     *
     * @return list<Placement>
     */
    private function samples(string $set, string $behaviour, string $motif): array
    {
        $size = PosterDecorations::SETS[$set]['size'][$behaviour];
        $kind = 'trail' === $behaviour ? 'ring' : $behaviour;
        $sides = match ($behaviour) {
            'peek' => ['up', 'down', 'left', 'right'],
            'hang' => ['left', 'right'],
            'ring' => ['up', 'left'],
            default => ['up'],
        };

        $samples = [];
        foreach ($sides as $i => $side) {
            $length = match ($kind) {
                'walk' => 520.0,
                'ring' => 80.0,
                default => 0.0,
            };
            $place = new Place($kind, 'card-1', 'peek' === $kind ? 'behind' : 'on', 500, 600, $length, $size, 1, $side, 0 === $i ? 0.0 : -4.0);
            $samples[] = new Placement($set, $behaviour, $motif, $place, $size, 1 === $i % 2, $i, 'ring' === $behaviour ? [1] : []);
        }
        $samples[] = new Placement($set, $behaviour, $motif, new Place($kind, 'card-1', 'on', 500, 600, 'walk' === $kind ? 120.0 : 60.0, $size, 1, $sides[0]), $size * 0.6, true, 5);

        return $samples;
    }

    private function drawn(Placement $placement, string $palette): string
    {
        return view('posters.partials.extras', [
            'at' => [$placement],
            'anim' => ['class' => 'pm-rise', 'delay' => 0.2],
            'p' => PosterPalettes::get($palette),
        ])->render();
    }
}
