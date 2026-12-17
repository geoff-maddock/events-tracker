<?php

namespace Tests\Unit;

use App\Services\Posters\Extras\Rect;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\SvgTextBoxes;

class SvgTextBoxesTest extends TestCase
{
    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350">%s</svg>';

    #[Test]
    public function it_measures_plain_text_by_its_anchor_and_size(): void
    {
        // 10 chars × 40 × 0.75 = 300 wide, centred on 540; top 200 − 32.
        [$box] = SvgTextBoxes::from(sprintf(self::SVG, '<text x="540" y="200" font-size="40" text-anchor="middle">ABCDEFGHIJ</text>'));

        $this->assertBox(new Rect(390 - 8, 168 - 8, 300 + 16, 40 + 16), $box);
    }

    #[Test]
    public function it_applies_translate_and_scale_up_the_ancestors(): void
    {
        $svg = sprintf(self::SVG, '<g transform="translate(100 50)"><g transform="scale(2)"><text x="10" y="40" font-size="20" textLength="50">x</text></g></g>');
        [$box] = SvgTextBoxes::from($svg);

        // Local box (10, 24, 50, 20), doubled then moved by (100, 50).
        $this->assertBox(new Rect(120 - 8, 98 - 8, 100 + 16, 40 + 16), $box);
    }

    #[Test]
    public function it_takes_the_bounds_of_text_rotated_about_the_origin(): void
    {
        $svg = sprintf(self::SVG, '<g transform="translate(10 130)"><g transform="rotate(-14 0 0)"><text x="0" y="0" font-size="40" textLength="400">x</text></g></g>');
        [$box] = SvgTextBoxes::from($svg);

        $this->assertBox($this->expected(new Rect(0, -32, 400, 40), -14, 0, 0)->translate(10, 130)->inflate(8), $box);
        // The right end has risen by about 400 × sin 14° ≈ 97.
        $this->assertLessThan(130 - 32 - 90, $box->y);
    }

    #[Test]
    public function it_takes_the_bounds_of_text_rotated_about_a_centre(): void
    {
        // The sticker header's title.
        $svg = sprintf(self::SVG, '<g transform="rotate(-2 540 130)"><text x="100" y="118" font-size="40" textLength="800">x</text></g>');
        [$box] = SvgTextBoxes::from($svg);

        $this->assertBox($this->expected(new Rect(100, 86, 800, 40), -2, 540, 130)->inflate(8), $box);
        // The left end has dropped by about 440 × sin 2° ≈ 15, so the box is taller than the text.
        $this->assertGreaterThan(40 + 16 + 25, $box->h);
    }

    private function expected(Rect $local, float $degrees, float $cx, float $cy): Rect
    {
        return $local->rotated($degrees, $cx, $cy);
    }

    private function assertBox(Rect $expected, Rect $actual): void
    {
        foreach (['x', 'y', 'w', 'h'] as $k) {
            $this->assertEqualsWithDelta($expected->$k, $actual->$k, 0.01, "Box $k");
        }
    }
}
