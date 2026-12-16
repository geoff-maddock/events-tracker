<?php

namespace App\Services\Posters\Layouts;

use App\Services\Posters\Extras\Place;
use App\Services\Posters\Extras\Rect;
use App\Services\Posters\Poster;
use Illuminate\Support\Str;

/**
 * The sticker wall's geometry: a header tilted -2° about (540, 130), a count
 * badge at (918, 150), a row per event (flyer, date block, name) and a footer
 * tilted 1.5°.
 *
 * @phpstan-type StickerRow array{y: int, tilt: int, delay: float, fs: int, lh: int, ty: int, meta: string, squeeze: array<int, bool>}
 */
final class StickerGeometry implements LayoutGeometry
{
    public const HEADER_TILT = -2.0;

    public const FOOTER_TILT = 1.5;

    /** The smallest place worth adding in a free band. */
    private const BAND_MIN = 80;

    public readonly int $count;

    public readonly int $rowH;

    public readonly int $top;

    public readonly int $footY;

    /** The header's first line. */
    public readonly string $title;

    /** The header's big line: the date range or COMING UP. */
    public readonly string $big;

    public readonly int $bigSize;

    public readonly int $countSize;

    public readonly string $footText;

    /** @var array<int, StickerRow> */
    public readonly array $rows;

    public function __construct(private readonly Poster $poster)
    {
        $this->count = count($poster->featured);
        $this->rowH = 178;
        $this->top = 300 + intdiv(890 - $this->count * $this->rowH, 2);
        $this->title = Str::limit(mb_strtoupper($poster->title), 30);
        $this->big = $poster->range !== '' ? mb_strtoupper($poster->range) : 'COMING UP';
        $this->bigSize = mb_strlen($this->big) <= 9 ? 96 : (mb_strlen($this->big) <= 12 ? 76 : 60);
        $this->footY = $this->top + $this->count * $this->rowH + 30;
        $this->countSize = $poster->total > 99 ? 44 : 58;
        $this->footText = $poster->more > 0 ? '+'.$poster->more.' MORE' : 'SEE YOU THERE';

        $rows = [];
        foreach ($poster->featured as $n => $event) {
            $lines = $event['lines'];
            $fs = [1 => 38, 2 => 34, 3 => 30][count($lines)];
            $y = $this->top + $n * $this->rowH;
            $rows[$n] = [
                'y' => $y,
                'tilt' => $n % 2 === 0 ? -3 : 3,
                'delay' => 1.0 + $n * 0.35,
                'fs' => $fs,
                'lh' => [1 => 42, 2 => 40, 3 => 34][count($lines)],
                'ty' => $y + [1 => 62, 2 => 50, 3 => 36][count($lines)],
                'meta' => implode('  ·  ', array_filter([$event['venue'], $event['time'], $event['age']])),
                'squeeze' => array_map(fn (string $line) => mb_strlen($line) * $fs * 0.8 > 608, $lines),
            ];
        }
        $this->rows = $rows;
    }

    public function parts(): array
    {
        $parts = [
            'header' => ['class' => 'pm-slam', 'delay' => 0.1],
            'badge' => ['class' => 'pm-pop', 'delay' => 0.6],
        ];
        foreach ($this->rows as $n => $row) {
            $parts["card-$n"] = ['class' => 'pm-drop', 'delay' => $row['delay']];
            $parts["date-$n"] = ['class' => 'pm-pop', 'delay' => $row['delay'] + 0.12];
            $parts["text-$n"] = ['class' => 'pm-slide', 'delay' => $row['delay'] + 0.2];
        }
        $parts['footer'] = ['class' => 'pm-rise', 'delay' => 1.0 + $this->count * 0.35 + 0.3];

        return $parts;
    }

    public function places(): array
    {
        $places = [];
        $footPivotY = $this->footY + 60;

        [$x, $y] = Rect::turn(120, 48, self::HEADER_TILT, 540, 130);
        $places[] = new Place('walk', 'header', 'on', $x, $y, 740, 200, 1, turn: self::HEADER_TILT);
        [$x, $y] = Rect::turn(120, $this->footY, self::FOOTER_TILT, 540, $footPivotY);
        $places[] = new Place('walk', 'footer', 'on', $x, $y, 740, 180, 2, turn: self::FOOTER_TILT);

        [$x, $y] = Rect::turn(60, 48, self::HEADER_TILT, 540, 130);
        $places[] = new Place('hang', 'header', 'on', $x, $y, 0, 240, 3, 'left', self::HEADER_TILT);
        [$x, $y] = Rect::turn(1020, 48, self::HEADER_TILT, 540, 130);
        $places[] = new Place('hang', 'header', 'on', $x, $y, 0, 240, 3, 'right', self::HEADER_TILT);

        foreach ($this->rows as $n => $row) {
            $places[] = new Place('ring', "date-$n", 'on', 335, $row['y'] + 79, 80, 46, 4);
        }
        $places[] = new Place('ring', 'badge', 'on', 918, 150, 82, 46, 5);

        foreach ($this->rows as $n => $row) {
            [$x, $y] = Rect::turn(150, $row['y'], $row['tilt'], 150, $row['y'] + 80);
            $places[] = new Place('peek', "card-$n", 'behind', $x, $y, 0, 130, 6, 'up', $row['tilt']);
        }

        [$x, $y] = Rect::turn(900, $this->footY, self::FOOTER_TILT, 540, $footPivotY);
        $places[] = new Place('grow', 'footer', 'behind', $x, $y, 0, 160, 7, turn: self::FOOTER_TILT);

        [$x, $y] = Rect::turn(300, 48, self::HEADER_TILT, 540, 130);
        $places[] = new Place('peek', 'header', 'behind', $x, $y, 0, 320, 8, 'up', self::HEADER_TILT);

        return [...$places, ...$this->bandPlaces()];
    }

    /**
     * Places in the free bands a short poster leaves: its rows are centred,
     * so with fewer than five there is room between the header and the
     * first row, and below the footer. Each is sized to its band and left
     * out when the band can't hold it.
     *
     * @return list<Place>
     */
    private function bandPlaces(): array
    {
        $places = [];
        $first = $this->rows[0] ?? null;
        if (null !== $first) {
            // The header's lowest point is its bottom-left corner, the badge's 232.
            $headerBottom = (int) ceil(Rect::turn(60, 236, self::HEADER_TILT, 540, 130)[1]);
            $band = $first['y'] - 10 - $headerBottom;

            // Just below the panel's edge, clear of the big line's word zone.
            [$x, $y] = Rect::turn(640, 236, self::HEADER_TILT, 540, 130);
            foreach ($this->wordZones() as $zone) {
                if ($x >= $zone->x && $x <= $zone->x + $zone->w && $y >= $zone->y && $y <= $zone->y + $zone->h) {
                    $y = $zone->y + $zone->h + 1;
                }
            }
            $this->addIfRoom($places, new Place('peek', 'header', 'behind', $x, $y, 0, min(300.0, floor(($first['y'] - 12 - $y) / 0.45)), 6, 'down', self::HEADER_TILT));

            // The first flyer's top edge: walked along, or grown from near its right end.
            [$x, $y] = Rect::turn(70, $first['y'], $first['tilt'], 150, $first['y'] + 80);
            $this->addIfRoom($places, new Place('walk', 'card-0', 'on', $x, $y, 160, min(200.0, (float) $band), 2, 'up', $first['tilt']));
            [$x, $y] = Rect::turn(200, $first['y'], $first['tilt'], 150, $first['y'] + 80);
            $this->addIfRoom($places, new Place('grow', 'card-0', 'on', $x, $y, 0, min(200.0, (float) $band), 7, 'up', $first['tilt']));
        }

        // Below the footer, whose lowest point is its bottom-right corner.
        $footPivotY = $this->footY + 60;
        [$x, $y] = Rect::turn(700, $this->footY + 118, self::FOOTER_TILT, 540, $footPivotY);
        $this->addIfRoom($places, new Place('peek', 'footer', 'behind', $x, $y, 0, min(300.0, floor((1350 - 10 - $y) / 0.45)), 6, 'down', self::FOOTER_TILT));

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
            Rect::text(100, 118, 40, $this->title)->zone(self::HEADER_TILT, 540, 130),
            Rect::text(96, 208, $this->bigSize, $this->big)->zone(self::HEADER_TILT, 540, 130),
            // The badge spins ±10° and grows 6%, so its whole disc is kept clear.
            new Rect(918 - 100, 150 - 100, 200, 200),
        ];

        foreach ($this->poster->featured as $n => $event) {
            $row = $this->rows[$n];
            $y = $row['y'];
            if (! $event['photo']) {
                $zones[] = Rect::text(150, $y + 100, 44, $event['month'], 'middle')->zone($row['tilt'], 150, $y + 80);
            }
            // The date block bobs up 6px.
            $zones[] = (new Rect(270, $y - 2, 130, 156))->inflate(8)
                ->union(Rect::text(335, $y + 50, 30, $event['dow'], 'middle')->zone())
                ->union(Rect::text(335, $y + 130, 78, $event['day'], 'middle')->zone());
            foreach ($event['lines'] as $k => $line) {
                $zones[] = Rect::text(432, $row['ty'] + $k * $row['lh'], $row['fs'], $line, 'start', $row['squeeze'][$k] ? 608 : null)->zone();
            }
            if ($row['meta'] !== '') {
                $zones[] = Rect::text(434, $row['ty'] + (count($event['lines']) - 1) * $row['lh'] + 48, 30, $row['meta'])->zone();
            }
        }

        $footPivotY = $this->footY + 60;
        // The closing line pulses 8% wider from its left end.
        $zones[] = Rect::text(100, $this->footY + 74, 44, $this->footText, 'start', mb_strlen($this->footText) * 44 * 0.8 * 1.08)
            ->zone(self::FOOTER_TILT, 540, $footPivotY);
        $zones[] = Rect::text(980, $this->footY + 74, 40, 'ARCANE.CITY', 'end')->zone(self::FOOTER_TILT, 540, $footPivotY);

        return $zones;
    }

    public function photoZones(): array
    {
        $zones = [];
        foreach ($this->poster->featured as $n => $event) {
            if ($event['photo']) {
                $y = $this->rows[$n]['y'];
                $zones[] = (new Rect(78, $y + 8, 144, 144))->rotated($this->rows[$n]['tilt'], 150, $y + 80);
            }
        }

        return $zones;
    }
}
