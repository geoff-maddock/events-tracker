<?php

namespace App\Services\Posters;

/**
 * What a poster shows: a few featured events from a list and how many more
 * there are. Every word drawn on a poster design comes from here.
 *
 * @phpstan-type FeaturedEvent array{id: int, name: string, lines: array<int, string>, dow: string, day: string, month: string, time: ?string, venue: ?string, age: ?string, photo: ?string, url: string}
 */
final class Poster
{
    /**
     * @param array<int, FeaturedEvent> $featured soonest first
     * @param array<int, string> $tags the featured events' tag slugs, most used first
     */
    public function __construct(
        public readonly string $title,
        public readonly string $kicker,
        public readonly string $range,
        public readonly array $featured,
        public readonly int $total,
        public readonly int $more,
        public readonly string $backUrl,
        public readonly string $backLabel,
        public readonly string $filename,
        public readonly array $tags = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return 0 === $this->total;
    }
}
