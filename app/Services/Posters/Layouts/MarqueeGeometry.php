<?php

namespace App\Services\Posters\Layouts;

use App\Services\Posters\Extras\Place;
use App\Services\Posters\Extras\Rect;
use App\Services\Posters\Poster;
use Illuminate\Support\Str;

/**
 * The marquee's geometry: a lit sign (60, 40, 960 × 290) ringed with bulbs, a
 * letterboard below it with a row per event (date tile, name, flyer at the
 * right end) and a box-office footer at y 1210. Nothing is tilted.
 *
 * @phpstan-type MarqueeRow array{y: int, delay: float, fs: int, ys: array<int, int>, meta: string, metaY: int, textRight: int, squeeze: array<int, bool>}
 */
final class MarqueeGeometry implements LayoutGeometry
{
    public const SIGN_X = 60;

    public const SIGN_Y = 40;

    public const SIGN_W = 960;

    public const SIGN_H = 290;

    public readonly int $count;

    public readonly int $rowH;

    /** How far each row's content sits below its slot's top, so rows fill a short board. */
    public readonly int $pad;

    public readonly int $boardH;

    public readonly int $boardY;

    public readonly int $footY;

    public readonly string $kicker;

    public readonly string $title;

    public readonly int $titleSize;

    public readonly int $titleY;

    public readonly string $range;

    public readonly string $footText;

    /** @var list<array{int, int}> The bulbs round the sign: x and y. */
    public readonly array $bulbs;

    /** @var array<int, MarqueeRow> y is where the row's content is drawn from (slot top + pad). */
    public readonly array $rows;

    public function __construct(private readonly Poster $poster)
    {
        $this->count = count($poster->featured);
        // rows stretch to fill the board when there are few of them
        $this->rowH = $this->count >= 5 ? 150 : min(190, intdiv(760, max(1, $this->count)));
        $this->pad = intdiv($this->rowH - 150, 2);
        $this->boardH = $this->count * $this->rowH + 50;
        $this->boardY = 372 + intdiv(810 - $this->boardH, 2);
        $this->kicker = mb_strtoupper($poster->kicker);
        $this->title = Str::limit(mb_strtoupper($poster->title), 20);
        $this->titleSize = mb_strlen($this->title) <= 12 ? 84 : (mb_strlen($this->title) <= 16 ? 66 : 54);
        $this->titleY = $poster->range !== '' ? 226 : 240;
        $this->range = mb_strtoupper($poster->range);
        $this->footY = 1210;
        $this->footText = $poster->more > 0 ? '+'.$poster->more.' MORE SHOWING' : 'NOW SHOWING';

        $bulbs = [];
        for ($x = 84; $x <= 996; $x += 48) {
            $bulbs[] = [$x, 62];
            $bulbs[] = [$x, 308];
        }
        for ($y = 112; $y <= 262; $y += 50) {
            $bulbs[] = [82, $y];
            $bulbs[] = [998, $y];
        }
        $this->bulbs = $bulbs;

        $rows = [];
        foreach ($poster->featured as $n => $event) {
            $lines = $event['lines'];
            $fs = [1 => 40, 2 => 32, 3 => 26][count($lines)];
            $textRight = $event['photo'] ? 852 : 990;
            $rows[$n] = [
                'y' => $this->boardY + 25 + $n * $this->rowH + $this->pad,
                'delay' => 1.0 + $n * 0.3,
                'fs' => $fs,
                'ys' => [1 => [76], 2 => [58, 94], 3 => [44, 74, 104]][count($lines)],
                'meta' => implode('  ·  ', array_filter([$event['venue'], $event['time'], $event['age']])),
                'metaY' => count($lines) === 3 ? 130 : 126,
                'textRight' => $textRight,
                'squeeze' => array_map(fn (string $line) => mb_strlen($line) * $fs * 0.8 > $textRight - 244, $lines),
            ];
        }
        $this->rows = $rows;
    }

    public function parts(): array
    {
        $parts = [
            'sign' => ['class' => 'pm-slam', 'delay' => 0.1],
            'board' => ['class' => 'pm-rise', 'delay' => 0.5],
        ];
        foreach ($this->rows as $n => $row) {
            $parts["card-$n"] = ['class' => 'pm-slide', 'delay' => $row['delay']];
            $parts["date-$n"] = ['class' => 'pm-pop', 'delay' => $row['delay'] + 0.15];
        }
        $parts['footer'] = ['class' => 'pm-rise', 'delay' => 1.0 + $this->count * 0.3 + 0.3];

        return $parts;
    }

    public function places(): array
    {
        $signBottom = self::SIGN_Y + self::SIGN_H;
        $places = [
            new Place('walk', 'sign', 'on', 120, self::SIGN_Y, 840, 200, 1),
            new Place('hang', 'sign', 'on', self::SIGN_X, $signBottom, 0, 240, 2, 'left'),
            new Place('hang', 'sign', 'on', self::SIGN_X + self::SIGN_W, $signBottom, 0, 240, 2, 'right'),
            new Place('walk', 'board', 'on', 120, $this->boardY, 840, 170, 3),
        ];
        foreach ($this->rows as $n => $row) {
            $places[] = new Place('ring', "date-$n", 'on', 152, $row['y'] + 65, 70, 46, 4);
        }
        foreach ([260, 820] as $x) {
            $places[] = new Place('peek', 'sign', 'behind', $x, self::SIGN_Y, 0, 160, 5);
        }
        $places[] = new Place('grow', 'footer', 'behind', 900, $this->footY, 0, 150, 6);

        return $places;
    }

    public function wordZones(): array
    {
        $zones = [
            Rect::text(540, 138, 28, $this->kicker, 'middle', mb_strlen($this->kicker) * (28 * 0.8 + 8))->zone(),
            Rect::text(540, $this->titleY, $this->titleSize, $this->title, 'middle')->zone(),
        ];
        if ($this->range !== '') {
            $zones[] = Rect::text(540, 266, 26, $this->range, 'middle', mb_strlen($this->range) * (26 * 0.8 + 4))->zone();
        }

        foreach ($this->poster->featured as $n => $event) {
            $row = $this->rows[$n];
            $y = $row['y'];
            // The date tile pops (grows 18%) about its own box.
            $zones[] = Rect::text(152, $y + 42, 24, $event['dow'], 'middle')->inflate(6)->zone();
            $zones[] = Rect::text(152, $y + 104, 58, $event['day'], 'middle')->inflate(6)->zone();
            foreach ($event['lines'] as $k => $line) {
                $zones[] = Rect::text(244, $y + $row['ys'][$k], $row['fs'], $line, 'start', $row['squeeze'][$k] ? $row['textRight'] - 244 : null)->zone();
            }
            if ($row['meta'] !== '') {
                $zones[] = Rect::text(246, $y + $row['metaY'], 22, $event['month'].' '.$event['day'].'  ·  '.$row['meta'])->zone();
            }
        }

        // The closing line pulses 8% wider from its left end.
        $zones[] = Rect::text(100, $this->footY + 64, 36, $this->footText, 'start', mb_strlen($this->footText) * 36 * 0.8 * 1.08)->zone();
        $zones[] = Rect::text(980, $this->footY + 64, 36, 'ARCANE.CITY', 'end')->zone();

        return $zones;
    }

    public function photoZones(): array
    {
        $zones = [];
        foreach ($this->poster->featured as $n => $event) {
            if ($event['photo']) {
                $zones[] = new Rect(872, $this->rows[$n]['y'] + 8, 116, 116);
            }
        }

        return $zones;
    }
}
