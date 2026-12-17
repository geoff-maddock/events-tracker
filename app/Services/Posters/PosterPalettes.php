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
 * @phpstan-type Palette array{label: string, scene: string, keywords: array<int, string>, bg: string, ink: string, panel: string, panelText: string, highlight: string, card: string, cardText: string, accents: array<int, array{0: string, 1: string}>, footer: string, footerText: string, footerHighlight: string, line: string, shadow: string, pattern: string}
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
            'line' => '#e9e4d8', 'shadow' => '#8b0000', 'pattern' => 'speckle',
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
            'line' => '#111111', 'shadow' => '#111111', 'pattern' => 'stripes',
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
            'line' => '#f4ead5', 'shadow' => '#c9a227', 'pattern' => 'lines',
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
            'line' => '#2b2a26', 'shadow' => '#2b2a26', 'pattern' => 'dots',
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
            'line' => '#111111', 'shadow' => '#111111', 'pattern' => 'halftone',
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
            'line' => '#f1f1f1', 'shadow' => '#b14dff', 'pattern' => 'grid',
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
            'line' => '#fff1e0', 'shadow' => '#c2185b', 'pattern' => 'stripes',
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
            'line' => '#1b1b1b', 'shadow' => '#1b1b1b', 'pattern' => 'dots',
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

    /** @return Palette */
    public static function get(string $key): array
    {
        return self::PALETTES[$key] ?? self::PALETTES[self::DEFAULT];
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
