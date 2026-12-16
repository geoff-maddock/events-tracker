<?php

namespace Tests\Unit;

use App\Services\Posters\PosterPalettes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A list's tags pick the palette of its scene.
 */
class PosterPalettesTest extends TestCase
{
    /** @return array<string, array{0: array<int, string>, 1: string}> */
    public static function scenes(): array
    {
        return [
            'techno' => [['techno'], 'rave'],
            'drum and bass' => [['drum-and-bass'], 'rave'],
            'post-punk is indie, not punk' => [['post-punk'], 'indie'],
            'punk' => [['punk'], 'punk'],
            'black metal' => [['black-metal'], 'metal'],
            'hip-hop' => [['hip-hop'], 'boombox'],
            'house' => [['house'], 'disco'],
            'jazz' => [['jazz'], 'jazz'],
            'first tag that names a scene wins' => [['comedy', 'jazz', 'techno'], 'jazz'],
            'no scene' => [['comedy', 'workshop'], PosterPalettes::DEFAULT],
            'no tags' => [[], PosterPalettes::DEFAULT],
            'a word inside another is not a match' => [['grapple'], PosterPalettes::DEFAULT],
        ];
    }

    /** @param array<int, string> $tags */
    #[DataProvider('scenes')]
    public function test_tags_pick_a_palette(array $tags, string $palette): void
    {
        $this->assertSame($palette, PosterPalettes::forTags($tags));
    }

    public function test_every_palette_has_every_colour_and_five_accents(): void
    {
        $keys = array_keys(PosterPalettes::get(PosterPalettes::DEFAULT));
        foreach (PosterPalettes::all() as $name => $palette) {
            $this->assertSame($keys, array_keys($palette), $name);
            $this->assertCount(5, $palette['accents'], $name);
        }
        $this->assertSame(PosterPalettes::DEFAULT, array_key_first(PosterPalettes::all()));
    }
}
