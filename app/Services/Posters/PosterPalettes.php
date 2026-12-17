<?php

namespace App\Services\Posters;

/**
 * The colour palettes a poster can be drawn in, each after a scene. A list's
 * genre tags pick the first one shown; the visitor can switch.
 *
 * Every palette has the same keys, so any layout can draw in any palette:
 * bg/ink the ground and its text, panel/panelText/highlight the header,
 * card/cardText a paper or frame, accents five [fill, text] pairs, footer/
 * footerText/footerHighlight the closing bar, line the outlines, shadow the
 * offset shadow, and pattern the texture on the ground.
 *
 * A palette can give bg, panel, card and footer a gradient instead
 * (gradients: key => [from, to, direction], direction v, h or d); the plain
 * colour stays as the fallback and for the picker. Text, outline and accent
 * colours are always solid, so words read the same on any palette.
 *
 * @phpstan-type Gradient array{0: string, 1: string, 2: string}
 * @phpstan-type Palette array{label: string, scene: string, keywords: array<int, string>, bg: string, ink: string, panel: string, panelText: string, highlight: string, card: string, cardText: string, accents: array<int, array{0: string, 1: string}>, footer: string, footerText: string, footerHighlight: string, line: string, shadow: string, pattern: string, gradients: array<string, Gradient>}
 */
final class PosterPalettes
{
    public const DEFAULT = 'block-party';

    /**
     * In matching order: the first palette with a keyword found in a tag wins,
     * so the narrower scenes (post-punk before punk) come first.
     *
     * @var array<string, Palette>
     */
    private const PALETTES = [
        'metal' => [
            'label' => 'Doom',
            'scene' => 'Metal, doom and heavy nights',
            'keywords' => ['metal', 'doom', 'sludge', 'thrash', 'grind', 'stoner', 'heavy'],
            'bg' => '#0e0d0d', 'ink' => '#e9e4d8',
            'panel' => '#8b0000', 'panelText' => '#e9e4d8', 'highlight' => '#c9c2b2',
            'card' => '#e9e4d8', 'cardText' => '#0e0d0d',
            'accents' => [['#8b0000', '#e9e4d8'], ['#5c5c5c', '#e9e4d8'], ['#e9e4d8', '#0e0d0d'], ['#8b0000', '#e9e4d8'], ['#5c5c5c', '#e9e4d8']],
            'footer' => '#8b0000', 'footerText' => '#e9e4d8', 'footerHighlight' => '#c9c2b2',
            'line' => '#e9e4d8', 'shadow' => '#8b0000', 'pattern' => 'speckle', 'gradients' => [],
        ],
        'boombox' => [
            'label' => 'Boombox',
            'scene' => 'Hip-hop, rap and R&B',
            'keywords' => ['hip-hop', 'hiphop', 'rap', 'r-b', 'rnb', 'trap', 'boom-bap', 'grime'],
            'bg' => '#ffd400', 'ink' => '#111111',
            'panel' => '#111111', 'panelText' => '#ffd400', 'highlight' => '#ff3b30',
            'card' => '#ffffff', 'cardText' => '#111111',
            'accents' => [['#ff3b30', '#ffffff'], ['#1e4bff', '#ffffff'], ['#111111', '#ffd400'], ['#ffffff', '#111111'], ['#ff3b30', '#ffffff']],
            'footer' => '#1e4bff', 'footerText' => '#ffffff', 'footerHighlight' => '#ffd400',
            'line' => '#111111', 'shadow' => '#111111', 'pattern' => 'stripes', 'gradients' => [],
        ],
        'jazz' => [
            'label' => 'Late Set',
            'scene' => 'Jazz, improv, experimental and ambient',
            'keywords' => ['jazz', 'improv', 'experimental', 'ambient', 'classical', 'blues', 'drone', 'avant'],
            'bg' => '#101c33', 'ink' => '#f4ead5',
            'panel' => '#c9a227', 'panelText' => '#101c33', 'highlight' => '#6b1f2a',
            'card' => '#f4ead5', 'cardText' => '#101c33',
            'accents' => [['#c9a227', '#101c33'], ['#2a9d8f', '#101c33'], ['#f4ead5', '#101c33'], ['#6b1f2a', '#f4ead5'], ['#c9a227', '#101c33']],
            'footer' => '#6b1f2a', 'footerText' => '#f4ead5', 'footerHighlight' => '#c9a227',
            'line' => '#f4ead5', 'shadow' => '#c9a227', 'pattern' => 'lines', 'gradients' => [],
        ],
        'indie' => [
            'label' => 'Basement',
            'scene' => 'Indie, folk, rock and shoegaze',
            'keywords' => ['post-punk', 'shoegaze', 'indie', 'folk', 'rock', 'americana', 'country', 'singer', 'emo', 'pop'],
            'bg' => '#e8dcc4', 'ink' => '#2b2a26',
            'panel' => '#2f4f3a', 'panelText' => '#f3ead6', 'highlight' => '#e0a526',
            'card' => '#fbf6ea', 'cardText' => '#2b2a26',
            'accents' => [['#c8553d', '#f3ead6'], ['#e0a526', '#2b2a26'], ['#2f4f3a', '#f3ead6'], ['#284b63', '#f3ead6'], ['#c8553d', '#f3ead6']],
            'footer' => '#284b63', 'footerText' => '#f3ead6', 'footerHighlight' => '#e0a526',
            'line' => '#2b2a26', 'shadow' => '#2b2a26', 'pattern' => 'dots', 'gradients' => [],
        ],
        'punk' => [
            'label' => 'Xerox',
            'scene' => 'Punk, hardcore and noise',
            'keywords' => ['punk', 'hardcore', 'noise', 'garage', 'crust', 'oi'],
            'bg' => '#f2f2ee', 'ink' => '#111111',
            'panel' => '#111111', 'panelText' => '#f2f2ee', 'highlight' => '#ff2e88',
            'card' => '#ffffff', 'cardText' => '#111111',
            'accents' => [['#ff2e88', '#111111'], ['#ffe600', '#111111'], ['#111111', '#f2f2ee'], ['#ff2e88', '#111111'], ['#ffe600', '#111111']],
            'footer' => '#111111', 'footerText' => '#f2f2ee', 'footerHighlight' => '#ffe600',
            'line' => '#111111', 'shadow' => '#111111', 'pattern' => 'halftone', 'gradients' => [],
        ],
        'rave' => [
            'label' => 'Warehouse',
            'scene' => 'Techno, rave, bass and industrial',
            'keywords' => ['techno', 'rave', 'industrial', 'bass', 'dubstep', 'drum', 'jungle', 'electronic', 'trance', 'edm', 'breaks'],
            'bg' => '#0b0b12', 'ink' => '#f1f1f1',
            'panel' => '#c6ff00', 'panelText' => '#0b0b12', 'highlight' => '#7a00ff',
            'card' => '#1d1d29', 'cardText' => '#f1f1f1',
            'accents' => [['#c6ff00', '#0b0b12'], ['#00e5ff', '#0b0b12'], ['#b14dff', '#0b0b12'], ['#ff3df2', '#0b0b12'], ['#c6ff00', '#0b0b12']],
            'footer' => '#b14dff', 'footerText' => '#ffffff', 'footerHighlight' => '#c6ff00',
            'line' => '#f1f1f1', 'shadow' => '#b14dff', 'pattern' => 'grid', 'gradients' => [],
        ],
        'disco' => [
            'label' => 'Disco',
            'scene' => 'House, disco, funk and dance parties',
            'keywords' => ['house', 'disco', 'funk', 'dance', 'italo', 'soul', 'club', 'dj'],
            'bg' => '#2a0f3d', 'ink' => '#fff1e0',
            'panel' => '#ffb000', 'panelText' => '#2a0f3d', 'highlight' => '#c2185b',
            'card' => '#fff1e0', 'cardText' => '#2a0f3d',
            'accents' => [['#ff4fa3', '#2a0f3d'], ['#ffb000', '#2a0f3d'], ['#ff6a3d', '#2a0f3d'], ['#c77dff', '#2a0f3d'], ['#ffd166', '#2a0f3d']],
            'footer' => '#ff4fa3', 'footerText' => '#2a0f3d', 'footerHighlight' => '#fff1e0',
            'line' => '#fff1e0', 'shadow' => '#c2185b', 'pattern' => 'stripes', 'gradients' => [],
        ],
        'sunset' => [
            'label' => 'Golden Hour',
            'scene' => 'Reggae, dub, latin and day parties',
            'keywords' => ['reggae', 'dub', 'ska', 'afrobeat', 'afrobeats', 'latin', 'cumbia', 'salsa', 'world', 'dancehall'],
            'bg' => '#ff8a5c', 'ink' => '#2b1430',
            'panel' => '#6a0572', 'panelText' => '#fff4e0', 'highlight' => '#ffd166',
            'card' => '#fff4e0', 'cardText' => '#2b1430',
            'accents' => [['#ff5e62', '#ffffff'], ['#ffd166', '#2b1430'], ['#6a0572', '#fff4e0'], ['#2ec4b6', '#2b1430'], ['#ff9f1c', '#2b1430']],
            'footer' => '#2b1430', 'footerText' => '#fff4e0', 'footerHighlight' => '#ffd166',
            'line' => '#2b1430', 'shadow' => '#6a0572', 'pattern' => 'dots',
            'gradients' => ['bg' => ['#ff7e5f', '#feb47b', 'v'], 'panel' => ['#6a0572', '#c2185b', 'h'], 'footer' => ['#2b1430', '#6a0572', 'h']],
        ],
        'vapor' => [
            'label' => 'Vapor',
            'scene' => 'Synthwave, lo-fi, chiptune and hyperpop',
            'keywords' => ['synthwave', 'vaporwave', 'chillwave', 'lo-fi', 'lofi', 'city-pop', 'hyperpop', 'chiptune', 'retrowave'],
            'bg' => '#2d1b69', 'ink' => '#fdf4ff',
            'panel' => '#7b2ff7', 'panelText' => '#ffffff', 'highlight' => '#00f0ff',
            'card' => '#fdf4ff', 'cardText' => '#2d1b69',
            'accents' => [['#00f0ff', '#1a0b3d'], ['#f72585', '#ffffff'], ['#7b2ff7', '#ffffff'], ['#ffe66d', '#1a0b3d'], ['#00f0ff', '#1a0b3d']],
            'footer' => '#1a0b3d', 'footerText' => '#fdf4ff', 'footerHighlight' => '#00f0ff',
            'line' => '#1a0b3d', 'shadow' => '#f72585', 'pattern' => 'grid',
            'gradients' => ['bg' => ['#2d1b69', '#b5179e', 'v'], 'panel' => ['#7b2ff7', '#f72585', 'h'], 'footer' => ['#1a0b3d', '#3a0ca3', 'h']],
        ],
        'aurora' => [
            'label' => 'Aurora',
            'scene' => 'Psych, space rock, new age and dream states',
            'keywords' => ['psych', 'psychedelic', 'kraut', 'krautrock', 'space', 'new-age', 'meditation', 'dream', 'cosmic'],
            'bg' => '#061a2b', 'ink' => '#e6fff8',
            'panel' => '#1d4350', 'panelText' => '#f0fff8', 'highlight' => '#a8ff78',
            'card' => '#f0fff8', 'cardText' => '#0b2027',
            'accents' => [['#a8ff78', '#0b2027'], ['#78ffd6', '#0b2027'], ['#c084fc', '#0b2027'], ['#f0fff8', '#0b2027'], ['#38bdf8', '#0b2027']],
            'footer' => '#0b2027', 'footerText' => '#f0fff8', 'footerHighlight' => '#a8ff78',
            'line' => '#e6fff8', 'shadow' => '#78ffd6', 'pattern' => 'speckle',
            'gradients' => ['bg' => ['#061a2b', '#0f5257', 'v'], 'panel' => ['#1d4350', '#2c7a6a', 'h'], 'footer' => ['#0b2027', '#1d4350', 'h']],
        ],
        'afterglow' => [
            'label' => 'Afterglow',
            'scene' => 'Goth, darkwave, coldwave and EBM',
            'keywords' => ['goth', 'gothic', 'darkwave', 'coldwave', 'ebm', 'witch-house', 'deathrock', 'post-rock'],
            'bg' => '#0d0221', 'ink' => '#f5e9ff',
            'panel' => '#ff3864', 'panelText' => '#0d0221', 'highlight' => '#2de2e6',
            'card' => '#f5e9ff', 'cardText' => '#0d0221',
            'accents' => [['#ff3864', '#0d0221'], ['#2de2e6', '#0d0221'], ['#ff9e00', '#0d0221'], ['#f5e9ff', '#0d0221'], ['#7a04eb', '#f5e9ff']],
            'footer' => '#7a04eb', 'footerText' => '#f5e9ff', 'footerHighlight' => '#2de2e6',
            'line' => '#f5e9ff', 'shadow' => '#2de2e6', 'pattern' => 'lines',
            'gradients' => ['bg' => ['#0d0221', '#261447', 'v'], 'panel' => ['#ff3864', '#ff9e00', 'h'], 'footer' => ['#ff3864', '#7a04eb', 'h']],
        ],
        'block-party' => [
            'label' => 'Block Party',
            'scene' => 'A bit of everything, all ages',
            'keywords' => [],
            'bg' => '#f6eedb', 'ink' => '#1b1b1b',
            'panel' => '#1b1b1b', 'panelText' => '#f6eedb', 'highlight' => '#ffc93c',
            'card' => '#ffffff', 'cardText' => '#1b1b1b',
            'accents' => [['#ff4f8b', '#1b1b1b'], ['#2f6bff', '#1b1b1b'], ['#ffc93c', '#1b1b1b'], ['#19c37d', '#1b1b1b'], ['#ff7a2f', '#1b1b1b']],
            'footer' => '#2f6bff', 'footerText' => '#f6eedb', 'footerHighlight' => '#ffc93c',
            'line' => '#1b1b1b', 'shadow' => '#1b1b1b', 'pattern' => 'dots', 'gradients' => [],
        ],
    ];

    /** @return array<string, Palette> in the order the picker shows them */
    public static function all(): array
    {
        $palettes = self::PALETTES;
        $default = [self::DEFAULT => $palettes[self::DEFAULT]];
        unset($palettes[self::DEFAULT]);

        return $default + $palettes;
    }

    /**
     * The palette to draw with: a colour that has a gradient is a reference to
     * it (url(#pg-bg)), which posters/partials/ground defines from 'gradients'.
     *
     * @return Palette
     */
    public static function get(string $key): array
    {
        $palette = self::PALETTES[$key] ?? self::PALETTES[self::DEFAULT];
        foreach (array_keys($palette['gradients']) as $part) {
            $palette[$part] = 'url(#'.self::gradientId($part).')';
        }

        return $palette;
    }

    public static function gradientId(string $part): string
    {
        return 'pg-'.$part;
    }

    /**
     * The gradient's end points in its box, by direction: down, across, or
     * corner to corner.
     *
     * @return array{x1: int, y1: int, x2: int, y2: int}
     */
    public static function gradientVector(string $direction): array
    {
        return match ($direction) {
            'h' => ['x1' => 0, 'y1' => 0, 'x2' => 1, 'y2' => 0],
            'd' => ['x1' => 0, 'y1' => 0, 'x2' => 1, 'y2' => 1],
            default => ['x1' => 0, 'y1' => 0, 'x2' => 0, 'y2' => 1],
        };
    }

    /**
     * The same gradient for the picker's swatches, as CSS.
     *
     * @param Gradient|null $gradient
     */
    public static function swatchCss(string $colour, ?array $gradient): string
    {
        if ($gradient === null) {
            return 'background-color: '.$colour;
        }
        $angle = ['h' => '90deg', 'd' => '135deg'][$gradient[2]] ?? '180deg';

        return 'background-image: linear-gradient('.$angle.', '.$gradient[0].', '.$gradient[1].')';
    }

    /**
     * $colour, or, when it would barely show against the palette's background
     * (contrast under 3), the accent fill that stands out most: sparkles in a
     * dim accent, like Doom's grey on near-black, vanish. A gradient
     * background counts as its first colour.
     *
     * @param Palette $palette
     */
    public static function standOut(array $palette, string $colour): string
    {
        $bg = $palette['gradients']['bg'][0] ?? $palette['bg'];
        if (self::contrast($colour, $bg) >= 3) {
            return $colour;
        }
        $fills = array_map(fn (array $a) => $a[0], $palette['accents']);
        usort($fills, fn (string $a, string $b) => self::contrast($b, $bg) <=> self::contrast($a, $bg));

        return $fills[0] ?? $colour;
    }

    /** WCAG contrast ratio of two #rrggbb colours, 1 to 21. */
    public static function contrast(string $a, string $b): float
    {
        $l = [self::luminance($a), self::luminance($b)];

        return (max($l) + 0.05) / (min($l) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        $lin = function (int $v): float {
            $c = $v / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        [$r, $g, $b] = array_map('hexdec', str_split(substr(str_pad($hex, 6, '0'), 0, 6), 2));

        return 0.2126 * $lin((int) $r) + 0.7152 * $lin((int) $g) + 0.0722 * $lin((int) $b);
    }

    public static function has(mixed $key): bool
    {
        return is_string($key) && isset(self::PALETTES[$key]);
    }

    /**
     * The palette for a list's tags, most used first: the first tag that
     * names a scene decides; none does, the default.
     *
     * @param array<int, string> $tagSlugs
     */
    public static function forTags(array $tagSlugs): string
    {
        foreach ($tagSlugs as $slug) {
            $slug = strtolower($slug);
            foreach (self::PALETTES as $key => $palette) {
                foreach ($palette['keywords'] as $keyword) {
                    if ($slug === $keyword || preg_match('/(^|-)'.preg_quote($keyword, '/').'($|-)/', $slug)) {
                        return $key;
                    }
                }
            }
        }

        return self::DEFAULT;
    }
}
