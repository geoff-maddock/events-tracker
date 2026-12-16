<?php

namespace App\Services\Posters;

/**
 * Small drawings a poster can be sprinkled with: sets of motifs (fruit,
 * animals, ...) that the visitor turns on and off (?deco=fruit,plants). Each
 * layout says where they may go (its free corners and gaps); the motifs are
 * drawn by posters/partials/motif.
 */
final class PosterDecorations
{
    /** @var array<string, array{label: string, motifs: array<int, string>}> */
    private const SETS = [
        'fruit' => ['label' => 'Fruit', 'motifs' => ['cherry', 'lemon', 'strawberry', 'pear']],
        'animals' => ['label' => 'Animals', 'motifs' => ['cat', 'bird', 'fish', 'snail']],
        'plants' => ['label' => 'Plants', 'motifs' => ['leaf', 'flower', 'cactus', 'mushroom']],
        'sparkles' => ['label' => 'Sparkles', 'motifs' => ['star', 'sparkle', 'heart', 'moon']],
        'music' => ['label' => 'Music', 'motifs' => ['note', 'vinyl', 'cassette', 'waves']],
    ];

    /** @return array<string, array{label: string, motifs: array<int, string>}> */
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

    /**
     * The motifs to draw for these sets, taking turns between the sets, at most
     * $places of them: two per set and a few more, so one set isn't a crowd.
     *
     * @param array<int, string> $sets
     *
     * @return array<int, string>
     */
    public static function motifs(array $sets, int $places): array
    {
        $sets = array_values(array_filter($sets, fn (string $key) => isset(self::SETS[$key])));
        if ([] === $sets) {
            return [];
        }

        $count = min($places, 3 + 2 * count($sets));
        $motifs = [];
        for ($i = 0; $i < $count; $i++) {
            $set = self::SETS[$sets[$i % count($sets)]]['motifs'];
            $motifs[] = $set[intdiv($i, count($sets)) % count($set)];
        }

        return $motifs;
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
