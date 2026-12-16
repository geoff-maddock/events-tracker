<?php

namespace Tests\Feature;

use App\Services\Posters\PosterLayouts;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PosterFixtures;
use Tests\TestCase;

/**
 * With no extras on, each layout draws the same SVG it did before extras were
 * woven in. Regenerate with UPDATE_POSTER_SNAPSHOTS=1 when a layout changes on
 * purpose.
 */
class PosterLayoutSnapshotTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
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

    #[DataProvider('layoutsAndFixtures')]
    public function test_layouts_without_extras_match_their_snapshots(string $layout, string $fixture): void
    {
        $svg = PosterFixtures::render($layout, PosterFixtures::all()[$fixture]);
        $path = base_path("tests/Fixtures/posters/{$layout}-{$fixture}.svg");

        if (getenv('UPDATE_POSTER_SNAPSHOTS') === '1') {
            file_put_contents($path, $svg);
            $this->markTestSkipped("Wrote $path");
        }

        $this->assertFileExists($path);
        $this->assertSame(
            PosterFixtures::normalise((string) file_get_contents($path)),
            PosterFixtures::normalise($svg),
        );
    }
}
