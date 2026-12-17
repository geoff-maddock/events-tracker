<?php

namespace App\Services\Posters\Layouts;

use App\Services\Posters\Extras\Place;
use App\Services\Posters\Extras\Rect;
use App\Services\Posters\Poster;
use Illuminate\Support\Str;

/**
 * The polaroid wall's geometry: a taped header tilted -1.5° about (540, 150),
 * a date-range label at (830, 262) tilted 4°, a 310×400 polaroid per event in
 * rows of up to three, each tilted about its centre with a date sticker on its
 * top right corner, and a taped footer at y 1196 tilted 1°.
 *
 * @phpstan-type PolaroidCard array{x: int, y: int, tilt: int, delay: float, nameTop: int, meta: string, stickerTilt: int, squeeze: array<int, bool>, side: string}
 * @phpstan-type PolaroidRow array{x0: int, y: int, count: int, first: int}
 */
final class PolaroidGeometry implements LayoutGeometry
{
    public const W = 310;

    public const H = 400;

    public const GAP_X = 35;

    public const GAP_Y = 40;

    public const TILTS = [-4, 3, -2, 4, -3];

    public const HEADER_TILT = -1.5;

    public const RANGE_TILT = 4;

    public const FOOTER_TILT = 1;

    public readonly int $count;

    public readonly int $footY;

    public readonly string $kicker;

    public readonly string $title;

    public readonly int $titleSize;

    public readonly int $titleY;

    /** The range label's words, '' when the poster has no range (no label). */
    public readonly string $range;

    public readonly int $rangeSize;

    public readonly string $footText;

    /** @var list<PolaroidRow> */
    public readonly array $rows;

    /** @var array<int, PolaroidCard> */
    public readonly array $cards;

    public function __construct(private readonly Poster $poster)
    {
        $this->count = count($poster->featured);
        $this->footY = 1196;
        $this->kicker = mb_strtoupper($poster->kicker);
        $this->title = Str::limit(mb_strtoupper($poster->title), 22);
        $this->titleSize = mb_strlen($this->title) <= 13 ? 76 : (mb_strlen($this->title) <= 17 ? 60 : 48);
        $this->titleY = $this->titleSize > 60 ? 210 : 204;
        $this->range = mb_strtoupper($poster->range);
        $this->rangeSize = mb_strlen($poster->range) <= 9 ? 32 : 26;
        $this->footText = $poster->more > 0 ? '+'.$poster->more.' MORE' : 'SEE YOU THERE';

        $counts = $this->count <= 3 ? [$this->count] : ($this->count === 4 ? [2, 2] : [3, $this->count - 3]);
        $blockH = count($counts) * self::H + (count($counts) - 1) * self::GAP_Y;
        $y0 = 300 + intdiv(870 - $blockH, 2);
        $rows = [];
        $cards = [];
        $i = 0;
        foreach ($counts as $r => $inRow) {
            $rowW = $inRow * self::W + ($inRow - 1) * self::GAP_X;
            $x0 = intdiv(1080 - $rowW, 2);
            $rowY = $y0 + $r * (self::H + self::GAP_Y);
            $rows[] = ['x0' => $x0, 'y' => $rowY, 'count' => $inRow, 'first' => $i];
            for ($c = 0; $c < $inRow; $c++) {
                $event = $poster->featured[$i];
                $lines = $event['lines'];
                $cards[$i] = [
                    'x' => $x0 + $c * (self::W + self::GAP_X),
                    'y' => $rowY,
                    'tilt' => self::TILTS[$i % 5],
                    'delay' => 1.0 + $i * 0.3,
                    'nameTop' => 304 + (3 - count($lines)) * 13,
                    'meta' => Str::limit(implode(' · ', array_filter([$event['venue'], $event['time'], $event['age']])), 30),
                    'stickerTilt' => $i % 2 === 0 ? 10 : -8,
                    'squeeze' => array_map(fn (string $line) => mb_strlen($line) * 22 * 0.8 > 276, $lines),
                    'side' => $inRow === 1 ? 'both' : ($c === 0 ? 'left' : ($c === $inRow - 1 ? 'right' : 'down')),
                ];
                $i++;
            }
        }
        $this->rows = $rows;
        $this->cards = $cards;
    }

    public function parts(): array
    {
        $parts = ['header' => ['class' => 'pm-slam', 'delay' => 0.1]];
        if ($this->range !== '') {
            $parts['range'] = ['class' => 'pm-pop', 'delay' => 0.6];
        }
        foreach ($this->cards as $n => $card) {
            $parts["photo-$n"] = ['class' => 'pm-drop', 'delay' => $card['delay']];
            $parts["date-$n"] = ['class' => 'pm-pop', 'delay' => $card['delay'] + 0.3];
        }
        $parts['footer'] = ['class' => 'pm-rise', 'delay' => 1.0 + $this->count * 0.3 + 0.3];

        return $parts;
    }

    public function places(): array
    {
        $places = [];

        // Either side of the tape (x 100–210) on each polaroid's top edge.
        foreach ($this->cards as $n => $card) {
            foreach ([[0, 100], [210, 100]] as [$from, $length]) {
                [$x, $y] = $this->onCard($card, $from, 0);
                $places[] = new Place('walk', "photo-$n", 'on', $x, $y, $length, 150, 1, turn: $card['tilt']);
            }
        }

        // Outer polaroids peek outward, the middle one down from under its caption.
        foreach ($this->cards as $n => $card) {
            $sides = match ($card['side']) {
                'both' => ['left', 'right'],
                default => [$card['side']],
            };
            foreach ($sides as $side) {
                [$x, $y] = match ($side) {
                    'left' => $this->onCard($card, 0, 200),
                    'right' => $this->onCard($card, self::W, 200),
                    default => $this->onCard($card, 155, 420),
                };
                $places[] = new Place('peek', "photo-$n", 'behind', $x, $y, 0, 160, 2, $side, $card['tilt']);
            }
        }

        foreach ($this->cards as $n => $card) {
            $places[] = new Place('ring', "date-$n", 'on', $card['x'] + 268, $card['y'] + 36, 40, 46, 3);
        }

        [$x, $y] = Rect::turn(70, 52, self::HEADER_TILT, 540, 150);
        $places[] = new Place('hang', 'header', 'on', $x, $y, 0, 260, 4, 'left', self::HEADER_TILT);
        [$x, $y] = Rect::turn(1010, 52, self::HEADER_TILT, 540, 150);
        $places[] = new Place('hang', 'header', 'on', $x, $y, 0, 260, 4, 'right', self::HEADER_TILT);

        // Beside the footer, level with its top.
        foreach ([65, 1015] as $x) {
            $places[] = new Place('grow', 'footer', 'behind', $x, $this->footY, 0, 200, 5);
        }

        // The free columns beside a row of one or two polaroids: walk along
        // and grow from just under the row's bottom line (clear of a caption
        // running past its polaroid), as wide as the column allows.
        foreach ($this->rows as $row) {
            if ($row['x0'] <= 140) {
                continue;
            }
            $first = $row['first'];
            $last = $first + $row['count'] - 1;
            $max = min(260, $row['x0'] - 40);
            $floor = $row['y'] + self::H + 24;
            $places[] = new Place('walk', "photo-$first", 'on', 20, $floor, $row['x0'] - 40, $max, 6);
            $places[] = new Place('walk', "photo-$last", 'on', 1060 - ($row['x0'] - 40), $floor, $row['x0'] - 40, $max, 6);
            $places[] = new Place('grow', "photo-$first", 'behind', intdiv($row['x0'], 2), $floor, 0, $max, 6);
            $places[] = new Place('grow', "photo-$last", 'behind', 1080 - intdiv($row['x0'], 2), $floor, 0, $max, 6);
        }

        return $places;
    }

    public function wordZones(): array
    {
        $zones = [
            Rect::text(110, 122, 30, $this->kicker)->zone(self::HEADER_TILT, 540, 150),
            Rect::text(106, $this->titleY, $this->titleSize, $this->title)->zone(self::HEADER_TILT, 540, 150),
        ];
        if ($this->range !== '') {
            $zones[] = Rect::text(830, 274, $this->rangeSize, $this->range, 'middle')->zone(self::RANGE_TILT, 830, 262);
        }

        foreach ($this->poster->featured as $n => $event) {
            $card = $this->cards[$n];
            [$x, $y] = [$card['x'], $card['y']];
            $turn = fn (Rect $box) => $box->translate($x, $y)->zone($card['tilt'], $x + 155, $y + 200);
            if (! $event['photo']) {
                $zones[] = $turn(Rect::text(155, 150, 84, $event['day'], 'middle'));
                $zones[] = $turn(Rect::text(155, 200, 30, $event['month'], 'middle'));
            }
            foreach ($event['lines'] as $k => $line) {
                $zones[] = $turn(Rect::text(17, $card['nameTop'] + $k * 26, 22, $line, 'start', $card['squeeze'][$k] ? 276 : null));
            }
            if ($card['meta'] !== '') {
                $zones[] = $turn(Rect::text(18, 386, 17, $card['meta']));
            }

            $sticker = fn (Rect $box) => $box->translate($x + 268, $y + 36)->zone($card['stickerTilt'], $x + 268, $y + 36);
            $zones[] = $sticker(Rect::text(0, -6, 17, $event['dow'], 'middle'));
            $zones[] = $sticker(Rect::text(0, 24, 32, $event['day'], 'middle'));
        }

        $pivotY = $this->footY + 50;
        // The closing line pulses 8% wider from its left end.
        $zones[] = Rect::text(166, $this->footY + 64, 36, $this->footText, 'start', mb_strlen($this->footText) * 36 * 0.8 * 1.08)
            ->zone(self::FOOTER_TILT, 540, $pivotY);
        $zones[] = Rect::text(914, $this->footY + 64, 36, 'ARCANE.CITY', 'end')->zone(self::FOOTER_TILT, 540, $pivotY);

        return $zones;
    }

    public function photoZones(): array
    {
        $zones = [];
        foreach ($this->poster->featured as $n => $event) {
            if ($event['photo']) {
                $card = $this->cards[$n];
                $zones[] = (new Rect($card['x'] + 15, $card['y'] + 15, 280, 250))->rotated($card['tilt'], $card['x'] + 155, $card['y'] + 200);
            }
        }

        return $zones;
    }

    /**
     * A point given in a polaroid's own coordinates, where it lands on the poster.
     *
     * @param PolaroidCard $card
     * @return array{float, float}
     */
    private function onCard(array $card, float $x, float $y): array
    {
        return Rect::turn($card['x'] + $x, $card['y'] + $y, $card['tilt'], $card['x'] + 155, $card['y'] + 200);
    }
}
