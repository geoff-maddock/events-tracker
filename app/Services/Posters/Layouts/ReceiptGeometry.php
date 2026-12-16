<?php

namespace App\Services\Posters\Layouts;

use App\Services\Posters\Extras\Place;
use App\Services\Posters\Extras\Rect;
use App\Services\Posters\Poster;
use Illuminate\Support\Str;

/**
 * The receipt's geometry: an 800-wide till receipt (one item per event,
 * totalled, a barcode), tilted -0.5° about its centre, with a GO OUT! stamp at
 * (10, 130). Both are drawn in paper space, then scaled by `scale` (to fit
 * 1250 high) and moved by (offsetX, offsetY) to stay centred; everything here
 * that isn't a row is in poster space.
 *
 * @phpstan-type ReceiptRow array{t: string, y: float, text?: string, size?: int, n?: int, left?: string, right?: string}
 */
final class ReceiptGeometry implements LayoutGeometry
{
    public const PAPER_TILT = -0.5;

    public const STAMP_TILT = -14.0;

    public const STAMP_X = 10;

    public const STAMP_Y = 130;

    public const STAMP_R = 92;

    public readonly int $paperW;

    public readonly float $paperH;

    public readonly float $scale;

    public readonly float $offsetX;

    public readonly float $offsetY;

    /** The paper's outline, with a zigzag torn edge along the bottom. */
    public readonly string $paper;

    /** @var list<ReceiptRow> */
    public readonly array $rows;

    /** @var list<array{int, int}> The barcode's bars: x and width. */
    public readonly array $bars;

    public function __construct(private readonly Poster $poster)
    {
        $rows = [];
        $y = 0;
        $add = function (float $gap, array $row) use (&$rows, &$y) {
            $y += $gap;
            $rows[] = $row + ['y' => $y];
        };
        $add(70, ['t' => 'brand', 'text' => 'ARCANE.CITY']);
        $add(42, ['t' => 'center', 'text' => mb_strtoupper($poster->kicker), 'size' => 24]);
        $add(36, ['t' => 'center', 'text' => '*** '.Str::limit(mb_strtoupper($poster->title), 26).' ***', 'size' => 28]);
        if ($poster->range !== '') {
            $add(32, ['t' => 'center', 'text' => mb_strtoupper($poster->range), 'size' => 24]);
        }
        $add(26, ['t' => 'rule']);
        foreach ($poster->featured as $n => $event) {
            $add(40, ['t' => 'item', 'n' => $n, 'left' => $event['dow'].' '.$event['month'].' '.$event['day'], 'right' => $event['time'] ?? '']);
            foreach ($event['lines'] as $line) {
                $add(34, ['t' => 'name', 'text' => $line]);
            }
            $at = implode(' · ', array_filter([$event['venue'] ? '@ '.mb_strtoupper($event['venue']) : null, $event['age']]));
            if ($at !== '') {
                $add(30, ['t' => 'small', 'text' => Str::limit($at, 40)]);
            }
            $add(10, ['t' => 'gap']);
        }
        $add(18, ['t' => 'rule']);
        $add(38, ['t' => 'pair', 'left' => 'ON THIS LIST', 'right' => (string) $poster->total]);
        $add(32, ['t' => 'pair', 'left' => 'SHOWN HERE', 'right' => (string) count($poster->featured)]);
        $add(32, ['t' => 'pair', 'left' => 'MORE AT ARCANE.CITY', 'right' => '+'.$poster->more]);
        $add(22, ['t' => 'rule']);
        $add(46, ['t' => 'total', 'left' => 'TOTAL', 'right' => $poster->total.' TO DO']);
        $add(26, ['t' => 'barcode']);
        $add(108, ['t' => 'center', 'text' => 'THANK YOU · SEE YOU OUT THERE', 'size' => 22]);
        /** @var list<ReceiptRow> $rows */
        $this->rows = $rows;
        $this->paperH = $y + 50;

        // fit the paper on the poster: never taller than 1250, kept centred
        $this->scale = min(1, 1250 / $this->paperH);
        $this->paperW = 800;
        $this->offsetX = (1080 - $this->paperW * $this->scale) / 2;
        $this->offsetY = (1350 - $this->paperH * $this->scale) / 2;

        // a zigzag torn edge along the bottom
        $points = [];
        for ($x = $this->paperW; $x >= 0; $x -= 24) {
            $points[] = $x.','.($this->paperH + (intdiv($x, 24) % 2 === 0 ? 0 : 14));
        }
        $this->paper = 'M0,0 H'.$this->paperW.' V'.$this->paperH.' L'.implode(' L', $points).' Z';

        // a barcode drawn from the list itself, so each poster's differs
        $seed = crc32($poster->title.'|'.implode(',', array_column($poster->featured, 'id')));
        $bars = [];
        $bx = 0;
        while ($bx < 600) {
            $seed = ($seed * 1103515245 + 12345) & 0x7fffffff;
            $w = 2 + ($seed >> 16) % 7;
            if (($seed >> 8) % 3 !== 0) {
                $bars[] = [$bx, $w];
            }
            $bx += $w + 2;
        }
        $this->bars = $bars;
    }

    public function parts(): array
    {
        return [
            'paper' => ['class' => 'pm-print', 'delay' => 0.1],
            'stamp' => ['class' => 'pm-pop', 'delay' => 2.4],
        ];
    }

    public function places(): array
    {
        $places = [];
        $w = $this->paperW;
        $h = $this->paperH;

        // Peeks behind both long edges, below the stamp (which ends near y 230).
        foreach ([0, 1, 2, 3] as $k) {
            $py = 260 + ($h - 320) * ($k + 0.5) / 4;
            [$x, $y] = $this->onPaper(0, $py);
            $places[] = new Place('peek', 'paper', 'behind', $x, $y, 0, 180, 1, 'left', self::PAPER_TILT);
            [$x, $y] = $this->onPaper($w, $py);
            $places[] = new Place('peek', 'paper', 'behind', $x, $y, 0, 180, 1, 'right', self::PAPER_TILT);
        }

        [$x, $y] = $this->onPaper(40, 0);
        $places[] = new Place('walk', 'paper', 'on', $x, $y, ($w - 80) * $this->scale, 200, 2, turn: self::PAPER_TILT);

        [$x, $y] = $this->onPaper(0, 0);
        $places[] = new Place('hang', 'paper', 'on', $x, $y, 0, 260, 3, 'left', self::PAPER_TILT);
        [$x, $y] = $this->onPaper($w, 0);
        $places[] = new Place('hang', 'paper', 'on', $x, $y, 0, 260, 3, 'right', self::PAPER_TILT);

        [$x, $y] = $this->map(self::STAMP_X, self::STAMP_Y);
        $places[] = new Place('ring', 'stamp', 'on', $x, $y, self::STAMP_R * $this->scale, 46, 4);

        foreach ([60, $w - 60] as $px) {
            [$x, $y] = $this->onPaper($px, $h);
            $places[] = new Place('grow', 'paper', 'on', $x, $y, 0, 170, 5, turn: self::PAPER_TILT);
        }

        return $places;
    }

    public function wordZones(): array
    {
        $w = $this->paperW;
        $boxes = [];
        foreach ($this->rows as $row) {
            $y = $row['y'];
            switch ($row['t']) {
                case 'brand':
                    $text = $row['text'] ?? '';
                    $boxes[] = Rect::text($w / 2, $y, 52, $text, 'middle', mb_strlen($text) * (52 * 0.8 + 2));
                    break;
                case 'center':
                    $boxes[] = Rect::text($w / 2, $y, $row['size'] ?? 24, $row['text'] ?? '', 'middle');
                    break;
                case 'item':
                    $boxes[] = Rect::text(76, $y, 28, $row['left'] ?? '');
                    // drawn even when there's no time, as an empty text
                    $boxes[] = Rect::text($w - 40, $y, 28, $row['right'] ?? '', 'end');
                    break;
                case 'name':
                    $boxes[] = Rect::text(76, $y, 31, $row['text'] ?? '');
                    break;
                case 'small':
                    $boxes[] = Rect::text(76, $y, 22, $row['text'] ?? '');
                    break;
                case 'pair':
                case 'total':
                    $size = $row['t'] === 'pair' ? 24 : 34;
                    $boxes[] = Rect::text(40, $y, $size, $row['left'] ?? '');
                    $boxes[] = Rect::text($w - 40, $y, $size, $row['right'] ?? '', 'end');
                    break;
            }
        }

        [$cx, $cy] = $this->map($w / 2, $this->paperH / 2);
        $zones = array_map(fn (Rect $box) => $this->mapRect($box)->zone(self::PAPER_TILT, $cx, $cy), $boxes);

        // The stamp pops (grows 18%) and turns, so its whole disc is kept clear.
        $zones[] = $this->mapRect(new Rect(self::STAMP_X - 100, self::STAMP_Y - 100, 200, 200));

        return $zones;
    }

    public function photoZones(): array
    {
        return [];
    }

    /**
     * A point in paper space, once scaled and moved onto the poster.
     *
     * @return array{float, float}
     */
    private function map(float $x, float $y): array
    {
        return [$this->offsetX + $x * $this->scale, $this->offsetY + $y * $this->scale];
    }

    /**
     * A point on the paper (inside its tilt), on the poster.
     *
     * @return array{float, float}
     */
    private function onPaper(float $x, float $y): array
    {
        return $this->map(...Rect::turn($x, $y, self::PAPER_TILT, $this->paperW / 2, $this->paperH / 2));
    }

    private function mapRect(Rect $r): Rect
    {
        [$x, $y] = $this->map($r->x, $r->y);

        return new Rect($x, $y, $r->w * $this->scale, $r->h * $this->scale);
    }
}
