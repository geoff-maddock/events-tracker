<?php

namespace App\Services\Posters;

/**
 * The extras a poster can be woven with: sets (fruit, animals, ...) that the
 * visitor turns on and off (?deco=fruit,plants). Each set has its main
 * behaviours (an animal walks along an edge, a plant hangs over a corner or
 * grows from a bottom edge, fruit and sparkles ring a shape, music trails out
 * of one) and a peek to fall back on, the motifs it draws for each and the
 * size it would like them drawn at. Extras\ExtrasPlanner fits them into a
 * layout's places.
 */
final class PosterDecorations
{
    /**
     * @var array<string, array{label: string, main: list<string>, motifs: array<string, list<string>>, size: array<string, int>}>
     */
    public const SETS = [
        'fruit' => [
            'label' => 'Fruit',
            'main' => ['ring'],
            'motifs' => ['ring' => ['cherry', 'lemon', 'strawberry', 'pear'], 'peek' => ['lemon']],
            'size' => ['ring' => 46, 'peek' => 110],
        ],
        'animals' => [
            'label' => 'Animals',
            'main' => ['walk'],
            'motifs' => ['walk' => ['cat', 'bird', 'snail', 'fishbowl'], 'peek' => ['cat-peek']],
            'size' => ['walk' => 170, 'peek' => 150],
        ],
        'plants' => [
            'label' => 'Plants',
            'main' => ['hang', 'grow'],
            'motifs' => ['hang' => ['vine', 'ivy'], 'grow' => ['cactus', 'mushroom'], 'peek' => ['monstera']],
            'size' => ['hang' => 220, 'grow' => 160, 'peek' => 300],
        ],
        'sparkles' => [
            'label' => 'Sparkles',
            'main' => ['ring'],
            'motifs' => ['ring' => ['star', 'sparkle', 'heart', 'moon'], 'peek' => ['moon']],
            'size' => ['ring' => 40, 'peek' => 100],
        ],
        'music' => [
            'label' => 'Music',
            'main' => ['trail'],
            'motifs' => ['trail' => ['note', 'vinyl', 'note', 'cassette'], 'peek' => ['vinyl']],
            'size' => ['trail' => 64, 'peek' => 120],
        ],
    ];

    /** The motif the picker shows for each set. */
    private const ICONS = ['fruit' => 'cherry', 'animals' => 'cat', 'plants' => 'leaf', 'sparkles' => 'star', 'music' => 'note'];

    /** @return array<string, array{label: string, main: list<string>, motifs: array<string, list<string>>, size: array<string, int>}> */
    public static function all(): array
    {
        return self::SETS;
    }

    /**
     * The sets named in a query value such as "fruit,plants": known ones only,
     * each once, in the order the picker lists them.
     *
     * @return array<int, string>
     */
    public static function parse(mixed $raw): array
    {
        $asked = is_string($raw) ? array_map('trim', explode(',', $raw)) : [];

        return array_values(array_filter(array_keys(self::SETS), fn (string $key) => in_array($key, $asked, true)));
    }

    /** The motif that stands for a set in the picker. */
    public static function icon(string $key): string
    {
        return self::ICONS[$key] ?? 'star';
    }

    /**
     * The query value with $set turned on or off.
     *
     * @param array<int, string> $current
     */
    public static function toggled(array $current, string $set): string
    {
        $next = in_array($set, $current, true)
            ? array_diff($current, [$set])
            : [...$current, $set];

        return implode(',', self::parse(implode(',', $next)));
    }
}
