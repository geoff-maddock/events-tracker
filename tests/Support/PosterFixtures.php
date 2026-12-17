<?php

namespace Tests\Support;

use App\Services\Posters\Poster;
use App\Services\Posters\PosterLayouts;
use App\Services\Posters\PosterPalettes;

/**
 * Hand-built posters for tests that render the layout views without a
 * database, and the helpers to render and compare them.
 */
final class PosterFixtures
{
    /**
     * @return array<string, Poster>
     */
    public static function all(): array
    {
        $five = [
            self::event(1, ['Short Night'], 'Fri', '18', 'Dec', '8:00 PM', 'The Funhouse', '21+', true),
            self::event(2, ['Two Line Night', 'With Guests'], 'Sat', '19', 'Dec', '9:30 PM', 'Mr. Smalls Theatre', 'All ages', true),
            self::event(3, ['A Rather Long Name', 'That Wraps Onto', 'Three Whole Lines'], 'Sun', '20', 'Dec', '7:00 PM', 'Spirit Hall', null, true),
            self::event(4, ['Photoless Gathering'], 'Tue', '22', 'Dec', null, 'Brillobox', '18+', false),
            self::event(5, ['Fifth Event', 'Of The Week'], 'Thu', '24', 'Dec', '10:00 PM', null, null, true),
        ];

        $long = [];
        foreach ([1, 2, 3, 4, 5] as $id) {
            $long[] = self::event(
                $id,
                ['Abcdefghijklmnopqrstuvw'.$id, 'Abcdefghijklmnopqrstuvw'.$id, 'Abcdefghijklmnopqrstuvw…'],
                ['Fri', 'Sat', 'Sun', 'Tue', 'Thu'][$id - 1],
                (string) (17 + $id),
                'Dec',
                '8:00 PM',
                'Venue name of thirty chars xx'.$id,
                '21+',
                true,
            );
        }

        return [
            'one' => self::poster(array_slice($five, 0, 1), 1, 0, 'Dec 18'),
            'three' => self::poster(array_slice($five, 0, 3), 3, 0, 'Dec 18 – Dec 20'),
            'five' => self::poster($five, 9, 4, 'Dec 18 – Dec 24'),
            'five-long' => self::poster($long, 9, 4, 'Dec 18 – Dec 24'),
            'five-norange' => self::poster($five, 9, 4, ''),
        ];
    }

    /** The same poster with no flyers at all, as a list of small shows often is. */
    public static function withoutPhotos(Poster $poster): Poster
    {
        return new Poster(
            $poster->title, $poster->kicker, $poster->range,
            array_map(fn (array $event) => ['photo' => null] + $event, $poster->featured),
            $poster->total, $poster->more, $poster->backUrl, $poster->backLabel, $poster->filename, $poster->tags,
        );
    }

    /**
     * @param array<int, string> $decos
     */
    public static function render(string $layout, Poster $poster, array $decos = [], string $palette = 'block-party'): string
    {
        return view(PosterLayouts::view($layout), [
            'poster' => $poster,
            'p' => PosterPalettes::get($palette),
            'decos' => $decos,
        ])->render();
    }

    /**
     * Whitespace-insensitive form of an SVG, for comparing renders.
     */
    public static function normalise(string $svg): string
    {
        $svg = (string) preg_replace('/\s+/', ' ', $svg);

        return trim((string) preg_replace('/>\s+</', '><', $svg));
    }

    /**
     * @param array<int, string> $lines
     * @return array{id: int, name: string, lines: array<int, string>, dow: string, day: string, month: string, time: ?string, venue: ?string, age: ?string, photo: ?string, url: string}
     */
    private static function event(int $id, array $lines, string $dow, string $day, string $month, ?string $time, ?string $venue, ?string $age, bool $photo): array
    {
        return [
            'id' => $id,
            'name' => implode(' ', $lines),
            'lines' => $lines,
            'dow' => $dow,
            'day' => $day,
            'month' => $month,
            'time' => $time,
            'venue' => $venue,
            'age' => $age,
            'photo' => $photo ? "/p/{$id}.jpg" : null,
            'url' => "/events/{$id}",
        ];
    }

    /**
     * @param array<int, array{id: int, name: string, lines: array<int, string>, dow: string, day: string, month: string, time: ?string, venue: ?string, age: ?string, photo: ?string, url: string}> $featured
     */
    private static function poster(array $featured, int $total, int $more, string $range): Poster
    {
        return new Poster(
            title: 'This Week',
            kicker: 'Arcane City',
            range: $range,
            featured: $featured,
            total: $total,
            more: $more,
            backUrl: '/events',
            backLabel: 'Back to events',
            filename: 'poster',
        );
    }
}
