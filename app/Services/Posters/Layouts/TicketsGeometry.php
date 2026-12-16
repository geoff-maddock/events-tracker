<?php

namespace App\Services\Posters\Layouts;

use App\Services\Posters\Extras\Place;
use App\Services\Posters\Extras\Rect;
use App\Services\Posters\Poster;
use Illuminate\Support\Str;

/**
 * The ticket stubs' geometry: a header tilted -1.5° about (540, 150) with a
 * date stamp at (860, 150), a 960×150 ticket per event tilted ±1.2° about its
 * centre (date on the stub, flyer at the right end) and a closing ticket
 * tilted 1°.
 *
 * @phpstan-type TicketRow array{y: int, tilt: float, class: string, delay: float, fs: int, ys: array<int, int>, meta: string, textRight: int, squeeze: array<int, bool>}
 */
final class TicketsGeometry implements LayoutGeometry
{
    public const HEADER_TILT = -1.5;

    public const STAMP_TILT = -9.0;

    public const FOOTER_TILT = 1.0;

    public const STUB = 'M14,0 H200 V150 H14 A14,14 0 0 1 0,136 V14 A14,14 0 0 1 14,0 Z';

    public readonly int $count;

    public readonly int $rowH;

    public readonly int $top;

    public readonly int $footY;

    public readonly string $kicker;

    public readonly string $title;

    public readonly int $titleSize;

    public readonly int $titleY;

    /** The date stamp's words, '' when the poster has no range (no stamp). */
    public readonly string $stamp;

    public readonly int $stampSize;

    public readonly string $footCount;

    public readonly string $footText;

    /** @var array<int, TicketRow> */
    public readonly array $rows;

    public function __construct(private readonly Poster $poster)
    {
        $this->count = count($poster->featured);
        $this->rowH = 178;
        $this->top = 290 + intdiv(890 - $this->count * $this->rowH, 2);
        $this->kicker = mb_strtoupper($poster->kicker);
        $this->title = Str::limit(mb_strtoupper($poster->title), 18);
        $this->titleSize = mb_strlen($this->title) <= 13 ? 64 : 48;
        $this->titleY = $this->titleSize > 50 ? 206 : 196;
        $this->footY = $this->top + $this->count * $this->rowH + 20;
        $this->stamp = mb_strtoupper($poster->range);
        $this->stampSize = mb_strlen($poster->range) <= 9 ? 40 : 28;
        $this->footCount = $poster->more > 0 ? '+'.$poster->more : '♥';
        $this->footText = $poster->more > 0 ? 'MORE AT' : 'SEE YOU AT';

        $rows = [];
        foreach ($poster->featured as $n => $event) {
            $lines = $event['lines'];
            $fs = [1 => 34, 2 => 30, 3 => 24][count($lines)];
            $textRight = $event['photo'] ? 800 : 930;
            $rows[$n] = [
                'y' => $this->top + $n * $this->rowH,
                'tilt' => $n % 2 === 0 ? -1.2 : 1.2,
                'class' => $n % 2 === 0 ? 'pm-slide-left' : 'pm-slide',
                'delay' => 1.0 + $n * 0.3,
                'fs' => $fs,
                'ys' => [1 => [92], 2 => [76, 108], 3 => [62, 88, 114]][count($lines)],
                'meta' => implode('  ·  ', array_filter([$event['venue'], $event['time'], $event['age']])),
                'textRight' => $textRight,
                'squeeze' => array_map(fn (string $line) => mb_strlen($line) * $fs * 0.8 > $textRight - 232, $lines),
            ];
        }
        $this->rows = $rows;
    }

    public function parts(): array
    {
        $parts = ['header' => ['class' => 'pm-slam', 'delay' => 0.1]];
        if ($this->stamp !== '') {
            $parts['badge'] = ['class' => 'pm-pop', 'delay' => 0.7];
        }
        foreach ($this->rows as $n => $row) {
            $parts["card-$n"] = ['class' => $row['class'], 'delay' => $row['delay']];
        }
        $parts['footer'] = ['class' => 'pm-rise', 'delay' => 1.0 + $this->count * 0.3 + 0.3];

        return $parts;
    }

    public function places(): array
    {
        $places = [];

        [$x, $y] = Rect::turn(120, 56, self::HEADER_TILT, 540, 150);
        $places[] = new Place('walk', 'header', 'on', $x, $y, 740, 200, 1, turn: self::HEADER_TILT);
        foreach ($this->rows as $n => $row) {
            $gap = $n === 0 ? $this->top - 246 : $this->rowH - 150;
            [$x, $y] = Rect::turn(260, $row['y'], $row['tilt'], 540, $row['y'] + 75);
            $places[] = new Place('walk', "card-$n", 'on', $x, $y, 500, min(150, $gap + 150), 2, turn: $row['tilt']);
        }

        [$x, $y] = Rect::turn(60, 56, self::HEADER_TILT, 540, 150);
        $places[] = new Place('hang', 'header', 'on', $x, $y, 0, 220, 3, 'left', self::HEADER_TILT);
        [$x, $y] = Rect::turn(1020, 56, self::HEADER_TILT, 540, 150);
        $places[] = new Place('hang', 'header', 'on', $x, $y, 0, 220, 3, 'right', self::HEADER_TILT);

        if ($this->stamp !== '') {
            $places[] = new Place('ring', 'badge', 'on', 860, 150, 130, 46, 4);
        }
        foreach ($this->rows as $n => $row) {
            [$x, $y] = Rect::turn(160, $row['y'] + 75, $row['tilt'], 540, $row['y'] + 75);
            $places[] = new Place('ring', "card-$n", 'on', $x, $y, 70, 46, 4);
        }

        foreach ($this->rows as $n => $row) {
            [$x, $y] = Rect::turn(1020, $row['y'] + 75, $row['tilt'], 540, $row['y'] + 75);
            $places[] = new Place('peek', "card-$n", 'behind', $x, $y, 0, 120, 5, 'right', $row['tilt']);
        }

        [$x, $y] = Rect::turn(900, $this->footY, self::FOOTER_TILT, 540, $this->footY + 55);
        $places[] = new Place('grow', 'footer', 'behind', $x, $y, 0, 150, 6, turn: self::FOOTER_TILT);

        return $places;
    }

    public function wordZones(): array
    {
        $zones = [
            Rect::text(100, 118, 32, $this->kicker)->zone(self::HEADER_TILT, 540, 150),
            Rect::text(96, $this->titleY, $this->titleSize, $this->title)->zone(self::HEADER_TILT, 540, 150),
        ];
        if ($this->stamp !== '') {
            $zones[] = (new Rect(730, 98, 260, 104))->rotated(self::STAMP_TILT, 860, 150)->inflate(6)
                ->union(Rect::text(860, 164, $this->stampSize, $this->stamp, 'middle')->zone(self::STAMP_TILT, 860, 150));
        }

        foreach ($this->poster->featured as $n => $event) {
            $row = $this->rows[$n];
            $y = $row['y'];
            $turn = fn (Rect $box) => $box->zone($row['tilt'], 540, $y + 75);
            $zones[] = $turn(Rect::text(160, $y + 44, 26, $event['dow'], 'middle'));
            $zones[] = $turn(Rect::text(160, $y + 110, 66, $event['day'], 'middle'));
            $zones[] = $turn(Rect::text(160, $y + 136, 20, $event['month'], 'middle'));
            $zones[] = $turn(Rect::text(292, $y + 34, 16, 'ADMIT ONE · No. '.str_pad((string) ($n + 1), 3, '0', STR_PAD_LEFT)));
            foreach ($event['lines'] as $k => $line) {
                $zones[] = $turn(Rect::text(292, $y + $row['ys'][$k], $row['fs'], $line, 'start', $row['squeeze'][$k] ? $row['textRight'] - 232 : null));
            }
            if ($row['meta'] !== '') {
                $zones[] = $turn(Rect::text(292, $y + 138, 20, $row['meta']));
            }
        }

        $pivotY = $this->footY + 55;
        // The count pulses 8% wider from its left end.
        $countWidth = mb_strlen($this->footCount) * 40 * 0.8;
        $zones[] = (new Rect(160 - $countWidth / 2, $this->footY + 70 - 32, $countWidth * 1.08, 40))->zone(self::FOOTER_TILT, 540, $pivotY);
        $zones[] = Rect::text(296, $this->footY + 68, 36, $this->footText)->zone(self::FOOTER_TILT, 540, $pivotY);
        $zones[] = Rect::text(980, $this->footY + 68, 36, 'ARCANE.CITY', 'end')->zone(self::FOOTER_TILT, 540, $pivotY);

        return $zones;
    }

    public function photoZones(): array
    {
        $zones = [];
        foreach ($this->poster->featured as $n => $event) {
            if ($event['photo']) {
                $row = $this->rows[$n];
                $zones[] = (new Rect(882, $row['y'] + 17, 116, 116))->rotated($row['tilt'], 540, $row['y'] + 75);
            }
        }

        return $zones;
    }
}
