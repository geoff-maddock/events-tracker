<?php

namespace Tests\Feature;

use App\Services\Posters\PosterDecorations;
use App\Services\Posters\PosterLayouts;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PosterFixtures;
use Tests\Support\SvgTextBoxes;
use Tests\TestCase;

/**
 * Every layout with every set of extras on: each set shows up, none covers a
 * word the poster draws, at most two are large, and the same poster always
 * comes out the same. (With extras off, PosterLayoutSnapshotTest holds each
 * layout to its snapshot.)
 */
class PosterExtrasCoverageTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function layoutsAndFixtures(): array
    {
        $cases = [];
        foreach (array_keys(PosterLayouts::all()) as $layout) {
            foreach (array_keys(PosterFixtures::all()) as $fixture) {
                $cases["$layout-$fixture"] = [$layout, $fixture];
            }
        }

        return $cases;
    }

    /** @return array<int, string> */
    private static function sets(): array
    {
        return array_keys(PosterDecorations::all());
    }

    #[DataProvider('layoutsAndFixtures')]
    public function test_every_set_appears_and_no_extra_covers_words(string $layout, string $fixture): void
    {
        $poster = PosterFixtures::all()[$fixture];
        $svg = PosterFixtures::render($layout, $poster, self::sets());

        foreach (self::sets() as $set) {
            $this->assertStringContainsString('data-extra="'.$set.'"', $svg, "$layout/$fixture: $set");
        }

        $plan = PosterLayouts::extras($layout, $poster, self::sets(), PosterLayouts::geometry($layout, $poster));
        // SvgTextBoxes pads each word by 8 for the zone checks; here the words themselves count
        $words = array_map(fn ($box) => $box->inflate(-8), SvgTextBoxes::from($svg));
        $large = 0;
        foreach ($plan->all() as $x) {
            $large += $x->isLarge() ? 1 : 0;
            foreach ($x->bounds() as $box) {
                foreach ($words as $word) {
                    $this->assertFalse($box->intersects($word), "$layout/$fixture: {$x->set} {$x->behaviour} at {$x->place->part} covers a word");
                }
            }
        }
        $this->assertLessThanOrEqual(2, $large, "$layout/$fixture: too many large extras");
        $this->assertSame(substr_count($svg, 'data-extra="'), count($plan->all()), "$layout/$fixture: the drawing and the plan disagree");
    }

    #[DataProvider('layoutsAndFixtures')]
    public function test_render_is_deterministic(string $layout, string $fixture): void
    {
        $poster = PosterFixtures::all()[$fixture];

        $this->assertSame(
            PosterFixtures::render($layout, $poster, self::sets()),
            PosterFixtures::render($layout, $poster, self::sets()),
        );
    }

    public function test_extras_are_drawn_beside_their_part_with_its_motion(): void
    {
        $poster = PosterFixtures::all()['five'];
        foreach (array_keys(PosterLayouts::all()) as $layout) {
            $svg = PosterFixtures::render($layout, $poster, self::sets());
            $doc = new \DOMDocument();
            $doc->loadXML((string) preg_replace('/\sdata-poster-motion(?=[\s>])/', ' data-poster-motion=""', $svg));
            $xpath = new \DOMXPath($doc);
            $parts = PosterLayouts::geometry($layout, $poster)->parts();
            $plan = PosterLayouts::extras($layout, $poster, self::sets(), PosterLayouts::geometry($layout, $poster));
            foreach ($plan->all() as $x) {
                $this->assertArrayHasKey($x->place->part, $parts, "$layout: {$x->place->part}");
                $class = $parts[$x->place->part]['class'];
                $riders = $xpath->query('//*[local-name()="g"][@class="'.$class.'"]/*[local-name()="g"][@data-extra="'.$x->set.'"]');
                $this->assertGreaterThan(0, $riders === false ? 0 : $riders->length, "$layout: {$x->set} rides with {$x->place->part}");
            }
            $this->assertStringNotContainsString('data-poster-decorations', $svg, "$layout still draws the old stickers");
        }
    }
}
