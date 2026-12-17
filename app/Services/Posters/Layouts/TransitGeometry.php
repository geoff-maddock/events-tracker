<?php

namespace App\Services\Posters\Layouts;

use App\Services\Posters\Extras\Place;
use App\Services\Posters\Extras\Rect;
use App\Services\Posters\Poster;
use Illuminate\Support\Str;

/**
 * The transit map's geometry: a header panel (60, 50, 960 × 200) with a line
 * roundel at (160, 150), a line down x 222 from y 284 with a stop per event
 * (date left of the line, name right of it, flyer tilted ±3° about (942, cy))
 * and a terminal footer at y 1210. Only the flyers are tilted.
 *
 * The train (pm-ride) has no animation delay, so it is not a part.
 *
 * @phpstan-type TransitRow array{cy: int, delay: float, fs: int, lh: int, first: int, meta: string, textRight: int, tilt: int, squeeze: array<int, bool>}
 */
final class TransitGeometry implements LayoutGeometry
{
    public const LINE_X = 222;

    public const LINE_TOP = 284;

    public const ROUNDEL_X = 160;

    public const ROUNDEL_Y = 150;

    public const ROUNDEL_R = 72;

    /** The smallest place worth adding in a free band. */
    private const BAND_MIN = 80;

    public readonly int $count;

    public readonly int $rowH;

    public readonly int $top;

    public readonly int $footY;

    public readonly string $kicker;

    public readonly string $range;

    public readonly string $title;

    public readonly int $titleSize;

    public readonly int $titleY;

    public readonly int $totalSize;

    public readonly string $footText;

    /** @var array<int, TransitRow> */
    public readonly array $rows;

    public function __construct(private readonly Poster $poster)
    {
        $this->count = count($poster->featured);
        $this->rowH = max(172, min(260, intdiv(880, max(1, $this->count))));
        $this->top = 312 + intdiv(880 - $this->count * $this->rowH, 2);
        $this->footY = 1210;
        $this->kicker = mb_strtoupper($poster->kicker);
        $this->range = mb_strtoupper($poster->range);
        $this->title = Str::limit(mb_strtoupper($poster->title), 20);
        $this->titleSize = mb_strlen($this->title) <= 12 ? 72 : (mb_strlen($this->title) <= 16 ? 58 : 46);
        $this->titleY = $this->titleSize > 60 ? 204 : 198;
        $this->totalSize = $poster->total > 99 ? 44 : 60;
        $this->footText = $poster->more > 0 ? '+'.$poster->more.' MORE STOPS' : 'END OF THE LINE';

        $rows = [];
        foreach ($poster->featured as $n => $event) {
            $cy = $this->top + $n * $this->rowH + intdiv($this->rowH, 2);
            $lines = $event['lines'];
            $L = count($lines);
            $fs = [1 => 40, 2 => 32, 3 => 26][$L];
            $lh = (int) round($fs * 1.15);
            $textRight = $event['photo'] ? 856 : 1010;
            $rows[$n] = [
                'cy' => $cy,
                'delay' => 1.4 + $n * 0.25,
                'fs' => $fs,
                'lh' => $lh,
                'first' => (int) round($cy - ($L * $lh + 34) / 2 + $fs * 0.85),
                'meta' => implode('  ·  ', array_filter([$event['venue'], $event['time'], $event['age']])),
                'textRight' => $textRight,
                'tilt' => $n % 2 === 0 ? 3 : -3,
                'squeeze' => array_map(fn (string $line) => mb_strlen($line) * $fs * 0.8 > $textRight - 276, $lines),
            ];
        }
        $this->rows = $rows;
    }

    public function parts(): array
    {
        $parts = [
            'header' => ['class' => 'pm-slam', 'delay' => 0.1],
            'roundel' => ['class' => 'pm-pop', 'delay' => 0.5],
            'line' => ['class' => 'pm-draw', 'delay' => 0.5],
        ];
        foreach ($this->rows as $n => $row) {
            $parts["date-$n"] = ['class' => 'pm-slide-left', 'delay' => $row['delay']];
            $parts["stop-$n"] = ['class' => 'pm-pop', 'delay' => $row['delay']];
            $parts["text-$n"] = ['class' => 'pm-slide', 'delay' => $row['delay'] + 0.1];
        }
        $parts['footer'] = ['class' => 'pm-rise', 'delay' => 1.4 + $this->count * 0.25 + 0.3];

        return $parts;
    }

    public function places(): array
    {
        $places = [];

        $places[] = new Place('ring', 'roundel', 'on', self::ROUNDEL_X, self::ROUNDEL_Y, self::ROUNDEL_R, 46, 1);
        // Only the left half of a stop is free: the name sits to its right.
        foreach ($this->rows as $n => $row) {
            $places[] = new Place('ring', "stop-$n", 'on', self::LINE_X, $row['cy'], 25, 40, 2, 'left');
        }

        $places[] = new Place('walk', 'header', 'on', 260, 50, 700, 200, 3);

        foreach ($this->poster->featured as $n => $event) {
            if ($event['photo']) {
                $row = $this->rows[$n];
                [$x, $y] = Rect::turn(1008, $row['cy'], $row['tilt'], 942, $row['cy']);
                $places[] = new Place('peek', "text-$n", 'behind', $x, $y, 0, 120, 4, 'right', $row['tilt']);
            } else {
                // no flyer to peep round: peep in from the poster's right edge, level with the row
                $places[] = new Place('peek', "text-$n", 'behind', 1080, $this->rows[$n]['cy'], 0, 120, 4, 'left');
            }
        }

        $places[] = new Place('grow', 'footer', 'behind', 120, $this->footY, 0, 170, 5);

        $places[] = new Place('hang', 'header', 'on', 60, 50, 0, 240, 6, 'left');
        $places[] = new Place('hang', 'header', 'on', 1020, 50, 0, 240, 6, 'right');

        return [...$places, ...$this->bandPlaces()];
    }

    /**
     * Places in the free bands a short poster leaves: its rows are centred,
     * so with fewer events there is room between the header (bottom 250)
     * and the first row, and between the last row and the footer. Each is
     * sized to its band and left out when the band can't hold it.
     *
     * @return list<Place>
     */
    private function bandPlaces(): array
    {
        $places = [];
        $rowsTop = $this->top;
        $rowsBottom = $this->top + $this->count * $this->rowH;

        $this->addIfRoom($places, new Place('peek', 'header', 'behind', 640, 250, 0, min(300.0, floor(($rowsTop - 12 - 250) / 0.45)), 4, 'down'));

        // The first flyer's top edge.
        $first = $this->rows[0] ?? null;
        if (null !== $first && ($this->poster->featured[0]['photo'] ?? null)) {
            $top = $first['cy'] - 66;
            [$x, $y] = Rect::turn(876, $top, $first['tilt'], 942, $first['cy']);
            $this->addIfRoom($places, new Place('walk', 'text-0', 'on', $x, $y, 132, min(200.0, (float) ($top - 10 - 250)), 3, 'up', $first['tilt']));
        }

        // The footer's top edge.
        $band = (float) ($this->footY - 10 - $rowsBottom);
        $this->addIfRoom($places, new Place('peek', 'footer', 'behind', 640, $this->footY, 0, min(300.0, floor($band / 0.45)), 4, 'up'));
        $this->addIfRoom($places, new Place('walk', 'footer', 'on', 290, $this->footY, 700, min(200.0, $band), 3));
        $this->addIfRoom($places, new Place('grow', 'footer', 'behind', 940, $this->footY, 0, min(200.0, $band), 5));

        return $places;
    }

    /**
     * @param list<Place> $places
     */
    private function addIfRoom(array &$places, Place $place): void
    {
        if ($place->max >= self::BAND_MIN) {
            $places[] = $place;
        }
    }

    public function wordZones(): array
    {
        $zones = [
            Rect::text(262, 118, 28, $this->kicker)->zone(),
            Rect::text(258, $this->titleY, $this->titleSize, $this->title)->zone(),
            Rect::text(self::ROUNDEL_X, self::ROUNDEL_Y + 14, $this->totalSize, (string) $this->poster->total, 'middle')->zone(),
            Rect::text(self::ROUNDEL_X, self::ROUNDEL_Y + 44, 18, 'STOPS', 'middle')->zone(),
        ];
        if ($this->range !== '') {
            $zones[] = Rect::text(990, 118, 26, $this->range, 'end')->zone();
        }

        foreach ($this->poster->featured as $n => $event) {
            $row = $this->rows[$n];
            $cy = $row['cy'];
            $zones[] = Rect::text(176, $cy - 22, 22, $event['dow'], 'end')->zone();
            $zones[] = Rect::text(176, $cy + 26, 50, $event['day'], 'end')->zone();
            $zones[] = Rect::text(176, $cy + 50, 18, $event['month'], 'end')->zone();
            foreach ($event['lines'] as $k => $line) {
                $zones[] = Rect::text(276, $row['first'] + $k * $row['lh'], $row['fs'], $line, 'start', $row['squeeze'][$k] ? $row['textRight'] - 276 : null)->zone();
            }
            if ($row['meta'] !== '') {
                $zones[] = Rect::text(278, $row['first'] + (count($event['lines']) - 1) * $row['lh'] + 36, 24, $row['meta'])->zone();
            }
        }

        // The closing line pulses 8% wider from its left end.
        $zones[] = Rect::text(290, $this->footY + 63, 34, $this->footText, 'start', mb_strlen($this->footText) * 34 * 0.8 * 1.08)->zone();
        $zones[] = Rect::text(986, $this->footY + 63, 34, 'ARCANE.CITY', 'end')->zone();

        return $zones;
    }

    public function photoZones(): array
    {
        $zones = [];
        foreach ($this->poster->featured as $n => $event) {
            if ($event['photo']) {
                $row = $this->rows[$n];
                $zones[] = (new Rect(882, $row['cy'] - 60, 120, 120))->rotated($row['tilt'], 942, $row['cy']);
            }
        }

        return $zones;
    }
}
