<?php

namespace Tests\Unit;

use App\Services\Posters\Layouts\LineupGeometry;
use App\Services\Posters\Poster;
use App\Services\Posters\PosterLayouts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PosterFixtures;

/**
 * The lineup is a bill, biggest name first: the headliner is never cut
 * short or out-sized by a later row, and the names step down.
 */
class LineupGeometryTest extends TestCase
{
    /**
     * @return array<string, array{int}>
     */
    public static function counts(): array
    {
        return ['three events' => [3], 'five events' => [5]];
    }

    #[DataProvider('counts')]
    public function test_a_long_headliner_with_a_flyer_stays_whole_and_biggest(int $count): void
    {
        $names = [
            ['THE MIDNIGHT COLLECTIVE'],
            ['TWO LINE NIGHT', 'WITH GUESTS'],
            ['SPIRIT HALL', 'SUNDAY'],
            ['PHOTOLESS GATHERING'],
            ['FIFTH EVENT'],
        ];
        $featured = [];
        foreach (array_slice($names, 0, $count) as $n => $lines) {
            $featured[] = $this->event($n + 1, $lines, true);
        }
        $geometry = $this->geometry($featured);

        $headliner = $geometry->rows[0];
        $this->assertNotNull($geometry->photo, 'The flyer is still shown');
        $this->assertSame('THE MIDNIGHT COLLECTIVE', implode(' ', $headliner['lines']));
        foreach ($headliner['lines'] as $line) {
            $this->assertStringNotContainsString('…', $line);
        }
        foreach ($geometry->rows as $n => $row) {
            $this->assertGreaterThanOrEqual($row['fs'], $headliner['fs'], "Row $n is bigger than the headliner");
        }
        $this->assertGreaterThanOrEqual($geometry->rows[1]['fs'], $headliner['fs']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function fixtures(): array
    {
        return ['five' => ['five'], 'five-long' => ['five-long'], 'five-norange' => ['five-norange'], 'three' => ['three']];
    }

    #[DataProvider('fixtures')]
    public function test_row_sizes_never_go_up(string $fixture): void
    {
        $geometry = PosterLayouts::geometry('lineup', PosterFixtures::all()[$fixture]);
        $this->assertInstanceOf(LineupGeometry::class, $geometry);

        $sizes = array_column($geometry->rows, 'fs');
        for ($n = 1; $n < count($sizes); $n++) {
            $this->assertLessThanOrEqual($sizes[$n - 1], $sizes[$n], 'Sizes '.implode(' / ', $sizes));
        }
    }

    #[DataProvider('fixtures')]
    public function test_supporting_names_stay_readable(string $fixture): void
    {
        $geometry = PosterLayouts::geometry('lineup', PosterFixtures::all()[$fixture]);
        $this->assertInstanceOf(LineupGeometry::class, $geometry);

        foreach (array_slice($geometry->rows, 1) as $row) {
            $this->assertGreaterThanOrEqual(26, $row['fs'], "$fixture: a long name is cut short, not shrunk below 26");
            $this->assertLessThanOrEqual(2, count($row['lines']));
        }
    }

    public function test_a_lone_headliners_badge_sits_beside_its_name(): void
    {
        $geometry = PosterLayouts::geometry('lineup', PosterFixtures::all()['one']);
        $this->assertInstanceOf(LineupGeometry::class, $geometry);

        $row = $geometry->rows[0];
        $nameLeft = $row['cx'] - max(array_map('mb_strlen', $row['lines'])) * $row['fs'] * 0.8 / 2;
        $badgeRight = $row['badge']['x'] + $row['badge']['size'];
        $this->assertLessThanOrEqual(60, $nameLeft - $badgeRight);
        $this->assertGreaterThanOrEqual(0, $nameLeft - $badgeRight);
    }

    /**
     * @param array<int, array{id: int, name: string, lines: array<int, string>, dow: string, day: string, month: string, time: ?string, venue: ?string, age: ?string, photo: ?string, url: string}> $featured
     */
    private function geometry(array $featured): LineupGeometry
    {
        return new LineupGeometry(new Poster(
            title: 'This Week',
            kicker: 'Arcane City',
            range: 'Dec 18 – Dec 24',
            featured: $featured,
            total: 9,
            more: 9 - count($featured),
            backUrl: '/events',
            backLabel: 'Back to events',
            filename: 'poster',
        ));
    }

    /**
     * @param array<int, string> $lines
     * @return array{id: int, name: string, lines: array<int, string>, dow: string, day: string, month: string, time: ?string, venue: ?string, age: ?string, photo: ?string, url: string}
     */
    private function event(int $id, array $lines, bool $photo): array
    {
        return [
            'id' => $id,
            'name' => implode(' ', $lines),
            'lines' => $lines,
            'dow' => 'Fri',
            'day' => (string) (17 + $id),
            'month' => 'Dec',
            'time' => '8:00 PM',
            'venue' => 'Mr. Smalls Theatre',
            'age' => '21+',
            'photo' => $photo ? "/p/{$id}.jpg" : null,
            'url' => "/events/{$id}",
        ];
    }
}
