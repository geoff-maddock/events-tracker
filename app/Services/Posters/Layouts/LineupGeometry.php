<?php

namespace App\Services\Posters\Layouts;

use App\Services\Posters\Extras\Place;
use App\Services\Posters\Extras\Rect;
use App\Services\Posters\Poster;
use Illuminate\Support\Str;

/**
 * The lineup's geometry: a header panel (60, 70, 960 × 250) with the title
 * huge across it, then the bill: each event a row, its name centred in a
 * stepped scale (the first biggest) with a date badge at x 100 to its left
 * and a meta line under it, a star between rows, and the first event's
 * flyer tilted 5° at the right of its row, beside its name. A footer at
 * y 1210. Rows are centred in the bill and spread out when there are few.
 *
 * @phpstan-type LineupRow array{top: int, h: int, cy: int, delay: float, lines: array<int, string>, fs: int, lh: int, first: int, cx: int, width: int, meta: string, metaFs: int, metaY: int, metaSqueeze: bool, badge: array{x: int, y: int, size: int, dowY: int, dayY: int, monthY: int, small: int, big: int}}
 */
final class LineupGeometry implements LayoutGeometry
{
    public const HEAD_X = 60;

    public const HEAD_Y = 70;

    public const HEAD_W = 960;

    public const HEAD_H = 250;

    public const BADGE_X = 100;

    public const PHOTO_TILT = 5;

    /** The footer's stars' x. */
    public const FOOT_STARS = [118, 962];

    /** The bill's right edge, and where its names start. */
    public const BILL_LEFT = 224;

    public const BILL_RIGHT = 1010;

    private const BILL_TOP = 344;

    private const BILL_BOTTOM = 1186;

    /** Each row's top size, as a share of the first's. */
    private const SCALE = [1.0, 0.8, 0.68, 0.6, 0.55];

    /** The fewest pixels between rows, where the star goes. */
    private const GAP = 28;

    /** The smallest place worth adding in a free band. */
    private const BAND_MIN = 80;

    public readonly int $count;

    public readonly int $footY;

    public readonly string $kicker;

    public readonly string $title;

    public readonly int $titleSize;

    public readonly int $titleY;

    public readonly string $range;

    /** The footer line before its highlighted part, and the part. */
    public readonly string $footText;

    public readonly string $footLink;

    public readonly int $photoSize;

    /** Whether the headliner's flyer sits above its name (one or two events) rather than beside it. */
    public readonly bool $stacked;

    /** @var array{x: int, y: int, cx: int, cy: int}|null The headliner's flyer, unturned. */
    public readonly ?array $photo;

    /** @var array<int, LineupRow> */
    public readonly array $rows;

    /** @var array<int, array{x: int, y: int, delay: float}> The star before row n, from 1. */
    public readonly array $dividers;

    public function __construct(private readonly Poster $poster)
    {
        $this->count = count($poster->featured);
        $this->footY = 1210;
        $this->kicker = mb_strtoupper($poster->kicker);
        $this->title = Str::limit(mb_strtoupper($poster->title), 20);
        $this->titleSize = (int) min(124, max(54, floor(880 / (max(1, mb_strlen($this->title)) * 0.8))));
        $this->range = mb_strtoupper($poster->range);
        $this->titleY = $this->range !== '' ? 250 : 262;
        $this->footText = $poster->more > 0 ? '+'.$poster->more.' MORE ON ' : '';
        $this->footLink = 'ARCANE.CITY';

        $hasPhoto = (bool) ($poster->featured[0]['photo'] ?? null);
        $top = [1 => 104, 2 => 92, 3 => 84, 4 => 76][$this->count] ?? 72;
        $this->stacked = $hasPhoto && $this->count <= 2;
        $photo0 = $this->stacked ? 340 : 300;
        $avail = self::BILL_BOTTOM - self::BILL_TOP;

        // Shrink everything together until the bill fits. A flyer beside the
        // headliner's name takes what room is left, down to two thirds of its size.
        $rows = [];
        $total = 0;
        $photoSize = 0;
        foreach ([1, 0.92, 0.85, 0.78, 0.72, 0.66, 0.6, 0.55] as $f) {
            $photoSize = $hasPhoto ? (int) round($photo0 * $f) : 0;
            $rows = [];
            foreach ($poster->featured as $n => $event) {
                $rows[$n] = $this->measure($event, $n, (int) round($top * self::SCALE[$n] * $f), 0 === $n ? $photoSize : 0);
            }
            $total = array_sum(array_column($rows, 'h')) + max(0, $this->count - 1) * self::GAP;
            if ($photoSize > 0 && ! $this->stacked) {
                $room = $rows[0]['h'] + $avail - $total - 46;
                $photoSize = (int) min($photoSize, $room);
                $rows[0]['h'] = max($rows[0]['h'], $photoSize + 46);
                $total = array_sum(array_column($rows, 'h')) + max(0, $this->count - 1) * self::GAP;
                if ($photoSize >= round($photo0 * $f * 2 / 3) && $total <= $avail) {
                    break;
                }
            } elseif ($total <= $avail) {
                break;
            }
        }
        if ($photoSize > 0 && ! $this->stacked) {
            // The name takes the width a smaller flyer leaves, if the bill still fits.
            $wider = $this->measure($poster->featured[0], 0, (int) round($top * $f), $photoSize);
            $wider['h'] = max($wider['h'], $photoSize + 46);
            if ($total - $rows[0]['h'] + $wider['h'] <= $avail) {
                $total += $wider['h'] - $rows[0]['h'];
                $rows[0] = $wider;
            }
        }
        $this->photoSize = $photoSize;

        // Few rows spread out, then the bill is centred.
        $gap = self::GAP;
        if ($this->count > 1) {
            $gap += (int) min(70, intdiv(max(0, $avail - $total), $this->count - 1));
        }
        $total = array_sum(array_column($rows, 'h')) + max(0, $this->count - 1) * $gap;
        $y = self::BILL_TOP + intdiv(max(0, $avail - $total), 2);

        $placed = [];
        $dividers = [];
        $photo = null;
        foreach ($rows as $n => $row) {
            if ($n > 0) {
                $dividers[$n] = ['x' => intdiv(self::BILL_LEFT + self::BILL_RIGHT, 2), 'y' => $y - intdiv($gap, 2), 'delay' => 1.0 + $n * 0.3 - 0.15];
            }
            $placed[$n] = $this->place($row, $y, $n);
            if (0 === $n && $photoSize > 0) {
                $x = $this->stacked ? $row['cx'] - intdiv($photoSize, 2) : self::BILL_RIGHT - 10 - $photoSize;
                $py = $this->stacked ? $y + 18 : $placed[$n]['cy'] - intdiv($photoSize, 2);
                $photo = ['x' => $x, 'y' => $py, 'cx' => $x + intdiv($photoSize, 2), 'cy' => $py + intdiv($photoSize, 2)];
            }
            $y += $row['h'] + $gap;
        }
        $this->rows = $placed;
        $this->dividers = $dividers;
        $this->photo = $photo;
    }

    /**
     * A row's name wrapped and sized to its width, and its height.
     *
     * @param array{lines: array<int, string>, venue: ?string, time: ?string, age: ?string} $event
     * @return array{lines: array<int, string>, fs: int, lh: int, cx: int, width: int, meta: string, metaFs: int, metaSqueeze: bool, badge: int, contentH: int, above: int, h: int}
     */
    private function measure(array $event, int $n, int $size, int $photoSize): array
    {
        $left = self::BILL_LEFT;
        $right = $photoSize > 0 && ! $this->stacked ? self::BILL_RIGHT - $photoSize - 46 : self::BILL_RIGHT;
        $width = $right - $left;
        [$lines, $fs] = self::wrap(implode(' ', $event['lines']), $size, $width);
        $lh = (int) round($fs * 1.06);
        $meta = implode('  ·  ', array_filter([$event['venue'], $event['time'], $event['age']]));
        $chars = max(1, mb_strlen($meta));
        $fits = (int) floor($width / ($chars * 0.75));
        $metaFs = max(15, min(22, $fits));
        $badge = 0 === $n ? 120 : 84;
        $contentH = $fs + (count($lines) - 1) * $lh + ($meta !== '' ? 30 : 0);
        $h = max($contentH, $badge) + 16;
        if ($photoSize > 0 && $this->stacked) {
            // The flyer (with its frame) and a gap go above the name.
            $h += $this->above($photoSize);
        }

        return [
            'lines' => $lines,
            'fs' => $fs,
            'lh' => $lh,
            'cx' => intdiv($left + $right, 2),
            'width' => $width,
            'meta' => $meta,
            'metaFs' => $metaFs,
            'metaSqueeze' => $fits < 15,
            'badge' => $badge,
            'contentH' => $contentH,
            'above' => $this->stacked && $photoSize > 0 ? $this->above($photoSize) : 0,
            'h' => $h,
        ];
    }

    /** How far a stacked headliner's name block starts below its row's top. */
    private function above(int $photoSize): int
    {
        return $photoSize + 66;
    }

    /**
     * A name in at most two lines that fit $width (at 0.8 em a character),
     * at $size or smaller; a name too long even at the smallest keeps its
     * first two lines, the second ending in an ellipsis.
     *
     * @return array{array<int, string>, int}
     */
    private static function wrap(string $name, int $size, int $width): array
    {
        $cut = 0;
        foreach ([1, 0.92, 0.85, 0.78, 0.7, 0.62] as $f) {
            $fs = (int) round($size * $f);
            $cut = max(1, (int) floor($width / ($fs * 0.8)));
            $lines = explode("\n", wordwrap($name, $cut, "\n", true));
            if (count($lines) <= 2) {
                return [$lines, $fs];
            }
        }

        $lines = explode("\n", wordwrap($name, $cut, "\n", true));

        return [[$lines[0], rtrim(mb_substr($lines[1], 0, $cut - 1), ' ,.:;-–').'…'], (int) round($size * 0.62)];
    }

    /**
     * @param array{lines: array<int, string>, fs: int, lh: int, cx: int, width: int, meta: string, metaFs: int, metaSqueeze: bool, badge: int, contentH: int, above: int, h: int} $row
     * @return LineupRow
     */
    private function place(array $row, int $top, int $n): array
    {
        // The name block's middle: the row's, or under a stacked flyer.
        $cy = $top + $row['above'] + intdiv($row['h'] - $row['above'], 2);
        $first = (int) round($cy - $row['contentH'] / 2 + $row['fs'] * 0.8);
        $last = $first + (count($row['lines']) - 1) * $row['lh'];
        $b = $row['badge'];
        $k = $b / 96;

        return [
            'top' => $top,
            'h' => $row['h'],
            'cy' => $cy,
            'delay' => 0 === $n ? 0.6 : 1.0 + $n * 0.3,
            'lines' => $row['lines'],
            'fs' => $row['fs'],
            'lh' => $row['lh'],
            'first' => $first,
            'cx' => $row['cx'],
            'width' => $row['width'],
            'meta' => $row['meta'],
            'metaFs' => $row['metaFs'],
            'metaY' => (int) round($last + $row['fs'] * 0.2 + 26),
            'metaSqueeze' => $row['metaSqueeze'],
            'badge' => [
                'x' => self::BADGE_X,
                'y' => $cy - intdiv($b, 2),
                'size' => $b,
                'dowY' => $cy - intdiv($b, 2) + (int) round(26 * $k),
                'dayY' => $cy - intdiv($b, 2) + (int) round(68 * $k),
                'monthY' => $cy - intdiv($b, 2) + (int) round(88 * $k),
                'small' => (int) round(18 * $k),
                'big' => (int) round(44 * $k),
            ],
        ];
    }

    public function part(int $n): string
    {
        return 0 === $n ? 'headliner' : "row-$n";
    }

    public function parts(): array
    {
        $parts = ['header' => ['class' => 'pm-slam', 'delay' => 0.1]];
        foreach ($this->rows as $n => $row) {
            if (isset($this->dividers[$n])) {
                $parts["divider-$n"] = ['class' => 'pm-pop', 'delay' => $this->dividers[$n]['delay']];
            }
            $parts[$this->part($n)] = ['class' => 0 === $n ? 'pm-drop' : 'pm-rise', 'delay' => $row['delay']];
        }
        $parts['footer'] = ['class' => 'pm-rise', 'delay' => 1.0 + $this->count * 0.3 + 0.2];

        return $parts;
    }

    public function places(): array
    {
        // Something strolls along the top of the header.
        $places = [new Place('walk', 'header', 'on', 110, self::HEAD_Y, 860, 170, 1)];

        // Fruit and sparkles go round the left half of each date badge: its
        // name is to the right.
        foreach ($this->rows as $n => $row) {
            $b = $row['badge'];
            $places[] = new Place('ring', $this->part($n), 'on', $b['x'] + $b['size'] / 2, $row['cy'], $b['size'] / 2 + 22, 46, 2, 'left');
        }

        $bottom = self::HEAD_Y + self::HEAD_H;
        $places[] = new Place('hang', 'header', 'on', self::HEAD_X, $bottom, 0, 240, 3, 'left');
        $places[] = new Place('hang', 'header', 'on', self::HEAD_X + self::HEAD_W, $bottom, 0, 240, 3, 'right');

        // Things peep out from behind the headliner's flyer.
        if (null !== $this->photo) {
            $ph = $this->photo;
            $half = $this->photoSize / 2 + 10;
            [$x, $y] = Rect::turn($ph['cx'] + $half, $ph['cy'], self::PHOTO_TILT, $ph['cx'], $ph['cy']);
            $places[] = new Place('peek', 'headliner', 'behind', $x, $y, 0, 140, 4, 'right', self::PHOTO_TILT);
            // Under a flyer beside the name is the next row; under a stacked one, the name.
            if ($this->stacked) {
                [$x, $y] = Rect::turn($ph['cx'] - $half, $ph['cy'], self::PHOTO_TILT, $ph['cx'], $ph['cy']);
                $places[] = new Place('peek', 'headliner', 'behind', $x, $y, 0, 140, 5, 'left', self::PHOTO_TILT);
            } else {
                [$x, $y] = Rect::turn($ph['cx'] + $half * 0.4, $ph['cy'] + $half, self::PHOTO_TILT, $ph['cx'], $ph['cy']);
                $places[] = new Place('peek', 'headliner', 'behind', $x, $y, 0, 140, 5, 'down', self::PHOTO_TILT);
            }
        }

        $places[] = new Place('peek', 'header', 'behind', 540, self::HEAD_Y, 0, 150, 5, 'up');
        foreach ($this->rows as $n => $row) {
            if ($n > 0) {
                $places[] = new Place('peek', $this->part($n), 'behind', 1030, $row['cy'], 0, 110, 6, 'right');
            }
        }

        // Round the footer's stars.
        foreach (self::FOOT_STARS as $x) {
            $places[] = new Place('ring', 'footer', 'on', $x, $this->footY + 50, 20, 40, 5);
        }

        $places[] = new Place('grow', 'footer', 'behind', 56, $this->footY, 0, 150, 6);
        $places[] = new Place('grow', 'footer', 'behind', 1024, $this->footY, 0, 150, 6);

        return [...$places, ...$this->bandPlaces()];
    }

    /**
     * Places in the free bands a short bill leaves above and below it, each
     * sized to its band and left out when the band can't hold it.
     *
     * @return list<Place>
     */
    private function bandPlaces(): array
    {
        $places = [];
        $first = $this->rows[0] ?? null;
        if (null === $first) {
            return $places;
        }
        $last = $this->rows[$this->count - 1];
        $headBottom = self::HEAD_Y + self::HEAD_H;

        $band = (float) ($first['top'] - 10 - $headBottom);
        $this->addIfRoom($places, new Place('peek', 'header', 'behind', 760, $headBottom, 0, min(300.0, floor($band / 0.45)), 4, 'down'));
        $this->addIfRoom($places, new Place('walk', 'headliner', 'on', self::BILL_LEFT, $first['top'] - 4, 500, min(200.0, $band - 4), 3));

        $band = (float) ($this->footY - 10 - $last['top'] - $last['h']);
        $this->addIfRoom($places, new Place('peek', 'footer', 'behind', 640, $this->footY, 0, min(300.0, floor($band / 0.45)), 4, 'up'));
        $this->addIfRoom($places, new Place('walk', 'footer', 'on', 220, $this->footY, 640, min(200.0, $band), 3));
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
            Rect::text(540, 122, 24, $this->kicker, 'middle', mb_strlen($this->kicker) * (24 * 0.8 + 6))->zone(),
            Rect::text(540, $this->titleY, $this->titleSize, $this->title, 'middle')->zone(),
        ];
        if ($this->range !== '') {
            $zones[] = Rect::text(540, 298, 28, $this->range, 'middle')->zone();
        }

        foreach ($this->poster->featured as $n => $event) {
            $row = $this->rows[$n];
            $b = $row['badge'];
            $bx = $b['x'] + $b['size'] / 2;
            $zones[] = Rect::text($bx, $b['dowY'], $b['small'], mb_strtoupper($event['dow']), 'middle')->zone();
            $zones[] = Rect::text($bx, $b['dayY'], $b['big'], $event['day'], 'middle')->zone();
            $zones[] = Rect::text($bx, $b['monthY'], $b['small'], mb_strtoupper($event['month']), 'middle')->zone();
            foreach ($row['lines'] as $k => $line) {
                $zones[] = Rect::text($row['cx'], $row['first'] + $k * $row['lh'], $row['fs'], $line, 'middle')->zone();
            }
            if ($row['meta'] !== '') {
                $zones[] = Rect::text($row['cx'], $row['metaY'], $row['metaFs'], $row['meta'], 'middle', $row['metaSqueeze'] ? $row['width'] : null)->zone();
            }
        }

        $zones[] = Rect::text(540, $this->footY + 64, 38, $this->footText.$this->footLink, 'middle')->zone();

        return $zones;
    }

    public function photoZones(): array
    {
        if (null === $this->photo) {
            return [];
        }
        $ph = $this->photo;

        return [(new Rect($ph['x'], $ph['y'], $this->photoSize, $this->photoSize))->rotated(self::PHOTO_TILT, $ph['cx'], $ph['cy'])];
    }
}
