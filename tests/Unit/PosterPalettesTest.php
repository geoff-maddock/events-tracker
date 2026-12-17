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
            'synthwave' => [['synthwave'], 'vapor'],
            'reggae' => [['reggae'], 'sunset'],
            'darkwave' => [['darkwave'], 'afterglow'],
            'psych' => [['psych'], 'aurora'],
            'soul stays disco' => [['soul'], 'disco'],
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

    public function test_a_dim_accent_gives_way_to_one_that_stands_out(): void
    {
        $doom = PosterPalettes::get('metal');
        // Doom's grey on near-black barely shows; its cream does.
        $this->assertSame('#e9e4d8', PosterPalettes::standOut($doom, '#5c5c5c'));
        $this->assertSame('#e9e4d8', PosterPalettes::standOut($doom, '#e9e4d8'));

        foreach (array_keys(PosterPalettes::all()) as $key) {
            $palette = PosterPalettes::get($key);
            $bg = $palette['gradients']['bg'][0] ?? $palette['bg'];
            foreach ($palette['accents'] as [$fill]) {
                $chosen = PosterPalettes::standOut($palette, $fill);
                $this->assertGreaterThanOrEqual(min(3.0, PosterPalettes::contrast($fill, $bg)), PosterPalettes::contrast($chosen, $bg), "$key $fill");
            }
        }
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

    public function test_a_gradient_palette_draws_its_gradients_and_keeps_text_solid(): void
    {
        $vapor = PosterPalettes::get('vapor');

        $this->assertSame('url(#pg-bg)', $vapor['bg']);
        $this->assertSame('url(#pg-panel)', $vapor['panel']);
        $this->assertSame('url(#pg-footer)', $vapor['footer']);
        foreach (['ink', 'panelText', 'highlight', 'cardText', 'footerText', 'footerHighlight', 'line'] as $solid) {
            $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $vapor[$solid], $solid);
        }
        // the plain colour stays for the picker
        $this->assertSame('#2d1b69', PosterPalettes::all()['vapor']['bg']);
        $this->assertStringContainsString('linear-gradient(180deg, #2d1b69, #b5179e)', PosterPalettes::swatchCss('#2d1b69', PosterPalettes::all()['vapor']['gradients']['bg']));
        $this->assertSame('background-color: #ffffff', PosterPalettes::swatchCss('#ffffff', null));
    }
}
