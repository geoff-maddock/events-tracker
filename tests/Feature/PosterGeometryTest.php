<?php

namespace Tests\Feature;

use App\Services\Posters\Extras\Rect;
use App\Services\Posters\Layouts\LineupGeometry;
use App\Services\Posters\Layouts\MarqueeGeometry;
use App\Services\Posters\Layouts\MixtapeGeometry;
use App\Services\Posters\Layouts\PolaroidGeometry;
use App\Services\Posters\Layouts\ReceiptGeometry;
use App\Services\Posters\Layouts\StickerGeometry;
use App\Services\Posters\Layouts\TicketsGeometry;
use App\Services\Posters\Layouts\TransitGeometry;
use App\Services\Posters\PosterLayouts;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PosterFixtures;
use Tests\Support\SvgTextBoxes;
use Tests\TestCase;

/**
 * Each layout's geometry describes the poster it draws: every word lies in a
 * word zone, and the places extras go start outside them.
 */
class PosterGeometryTest extends TestCase
{
    private const LAYOUTS = ['sticker', 'tickets', 'receipt', 'marquee', 'transit', 'polaroid', 'mixtape', 'lineup'];

    private const GEOMETRIES = [
        'sticker' => StickerGeometry::class,
        'tickets' => TicketsGeometry::class,
        'receipt' => ReceiptGeometry::class,
        'marquee' => MarqueeGeometry::class,
        'transit' => TransitGeometry::class,
        'polaroid' => PolaroidGeometry::class,
        'mixtape' => MixtapeGeometry::class,
        'lineup' => LineupGeometry::class,
    ];

    /**
     * @return array<string, array{string, string}>
     */
    public static function layoutsAndFixtures(): array
    {
        $cases = [];
        foreach (self::LAYOUTS as $layout) {
            foreach (array_keys(PosterFixtures::all()) as $fixture) {
                $cases["$layout-$fixture"] = [$layout, $fixture];
            }
        }

        return $cases;
    }

    #[DataProvider('layoutsAndFixtures')]
    public function test_every_drawn_text_lies_in_a_word_zone(string $layout, string $fixture): void
    {
        $poster = PosterFixtures::all()[$fixture];
        $zones = PosterLayouts::geometry($layout, $poster)->wordZones();
        $boxes = SvgTextBoxes::from(PosterFixtures::render($layout, $poster));

        $this->assertNotEmpty($boxes);
        foreach ($boxes as $box) {
            $this->assertTrue($this->covered($box, $zones), sprintf(
                'Text box (%.0f, %.0f, %.0f × %.0f) is not in a word zone',
                $box->x, $box->y, $box->w, $box->h,
            ));
        }
    }

    public function test_fallback_photo_block_is_a_word_zone(): void
    {
        $poster = PosterFixtures::all()['five'];
        $geometry = PosterLayouts::geometry('sticker', $poster);
        $this->assertInstanceOf(StickerGeometry::class, $geometry);

        $row = null;
        foreach ($poster->featured as $n => $event) {
            if ($event['photo'] === null) {
                $row = $n;
            }
        }
        $this->assertNotNull($row);

        $top = $geometry->top + $row * $geometry->rowH;
        foreach ($geometry->photoZones() as $zone) {
            $middle = $zone->y + $zone->h / 2;
            $this->assertFalse($middle >= $top && $middle < $top + $geometry->rowH, 'A photo zone sits on the row without a photo');
        }
        $this->assertCount(count($poster->featured) - 1, $geometry->photoZones());

        $month = array_filter(
            SvgTextBoxes::from(PosterFixtures::render('sticker', $poster)),
            fn (Rect $box) => $box->x + $box->w / 2 < 240
                && $box->y + $box->h / 2 >= $top && $box->y + $box->h / 2 < $top + $geometry->rowH,
        );
        $this->assertCount(1, $month);
        foreach ($month as $box) {
            $this->assertTrue($this->covered($box, $geometry->wordZones()));
        }
    }

    public function test_receipt_zones_follow_its_scale(): void
    {
        $poster = PosterFixtures::all()['five-long'];
        $geometry = PosterLayouts::geometry('receipt', $poster);
        $this->assertInstanceOf(ReceiptGeometry::class, $geometry);
        $this->assertLessThan(1, $geometry->scale);

        $paper = new Rect($geometry->offsetX, $geometry->offsetY, 800 * $geometry->scale, $geometry->paperH * $geometry->scale);
        [$sx, $sy] = [$geometry->offsetX + 10 * $geometry->scale, $geometry->offsetY + 130 * $geometry->scale];
        $zones = $geometry->wordZones();
        $onPaper = 0;
        foreach ($zones as $zone) {
            // The GO OUT! stamp hangs off the paper's left edge on purpose.
            if ($sx >= $zone->x && $sx <= $zone->x + $zone->w && $sy >= $zone->y && $sy <= $zone->y + $zone->h) {
                continue;
            }
            $onPaper++;
            $this->assertTrue(
                $zone->x >= $paper->x && $zone->y >= $paper->y
                    && $zone->x + $zone->w <= $paper->x + $paper->w && $zone->y + $zone->h <= $paper->y + $paper->h,
                sprintf('Word zone (%.0f, %.0f, %.0f × %.0f) is off the paper', $zone->x, $zone->y, $zone->w, $zone->h),
            );
        }
        $this->assertGreaterThan(20, $onPaper);

        foreach (SvgTextBoxes::from(PosterFixtures::render('receipt', $poster)) as $box) {
            $this->assertTrue($this->covered($box, $zones), sprintf(
                'Text box (%.0f, %.0f, %.0f × %.0f) is not in a word zone',
                $box->x, $box->y, $box->w, $box->h,
            ));
        }
    }

    public function test_an_unknown_layout_gets_the_default_layouts_geometry(): void
    {
        $this->assertInstanceOf(StickerGeometry::class, PosterLayouts::geometry('nope', PosterFixtures::all()['one']));
    }

    public function test_every_layout_has_its_own_geometry(): void
    {
        $this->assertSame(array_keys(PosterLayouts::all()), self::LAYOUTS);
        $poster = PosterFixtures::all()['three'];
        foreach (PosterLayouts::all() as $key => $layout) {
            $this->assertInstanceOf(self::GEOMETRIES[$key], PosterLayouts::geometry($key, $poster), "Layout $key");
        }
    }

    #[DataProvider('layoutsAndFixtures')]
    public function test_places_never_start_inside_a_word_zone(string $layout, string $fixture): void
    {
        $geometry = PosterLayouts::geometry($layout, PosterFixtures::all()[$fixture]);
        $parts = $geometry->parts();

        $this->assertNotEmpty($geometry->places());
        foreach ($geometry->places() as $place) {
            $this->assertArrayHasKey($place->part, $parts, "Place on unknown part {$place->part}");
            if ($place->kind === 'ring') {
                continue;
            }
            foreach ($geometry->wordZones() as $zone) {
                $inside = $place->x >= $zone->x && $place->x <= $zone->x + $zone->w
                    && $place->y >= $zone->y && $place->y <= $zone->y + $zone->h;
                $this->assertFalse($inside, sprintf(
                    '%s place on %s at (%.0f, %.0f) starts inside a word zone',
                    $place->kind, $place->part, $place->x, $place->y,
                ));
            }
        }
    }

    #[DataProvider('layoutsAndFixtures')]
    public function test_parts_match_the_animated_groups_drawn(string $layout, string $fixture): void
    {
        $poster = PosterFixtures::all()[$fixture];
        $svg = PosterFixtures::render($layout, $poster);

        foreach (PosterLayouts::geometry($layout, $poster)->parts() as $id => $part) {
            $delay = ltrim((string) $part['delay'], '0');
            $this->assertStringContainsString(
                sprintf('class="%s" style="animation-delay: %ss"', $part['class'], $delay),
                $svg,
                "Part $id",
            );
        }
    }

    /**
     * @param list<Rect> $zones
     */
    private function covered(Rect $box, array $zones): bool
    {
        $cx = $box->x + $box->w / 2;
        $cy = $box->y + $box->h / 2;
        foreach ($zones as $zone) {
            $contains = $cx >= $zone->x && $cx <= $zone->x + $zone->w && $cy >= $zone->y && $cy <= $zone->y + $zone->h;
            $overlap = $zone->overlap($box);
            if ($contains && $overlap !== null && $overlap->w * $overlap->h >= 0.9 * $box->w * $box->h) {
                return true;
            }
        }

        return false;
    }
}
