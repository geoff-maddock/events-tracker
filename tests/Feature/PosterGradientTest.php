<?php

namespace Tests\Feature;

use App\Services\Posters\PosterLayouts;
use App\Services\Posters\PosterPalettes;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PosterFixtures;
use Tests\TestCase;

/**
 * The gradient palettes draw on every layout, defining each gradient they use
 * in the poster itself, and the flat ones define none.
 */
class PosterGradientTest extends TestCase
{
    /** @return array<string, array{0: string}> */
    public static function layouts(): array
    {
        return array_combine(array_keys(PosterLayouts::all()), array_map(fn ($key) => [$key], array_keys(PosterLayouts::all())));
    }

    #[DataProvider('layouts')]
    public function test_every_gradient_a_poster_uses_is_defined_in_it(string $layout): void
    {
        $poster = PosterFixtures::all()['five'];
        foreach (PosterPalettes::all() as $key => $palette) {
            $svg = PosterFixtures::render($layout, $poster, [], $key);

            preg_match_all('/url\(#(pg-[a-z]+)\)/', $svg, $used);
            foreach (array_unique($used[1]) as $id) {
                $this->assertStringContainsString('<linearGradient id="'.$id.'"', $svg, "$layout / $key");
            }
            if ($palette['gradients'] === []) {
                $this->assertStringNotContainsString('<linearGradient', $svg, "$layout / $key");
            } else {
                $this->assertStringContainsString('url(#pg-bg)', $svg, "$layout / $key");
            }
        }
    }
}
