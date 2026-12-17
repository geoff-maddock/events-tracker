<?php

namespace App\Services\Posters\Layouts;

use App\Services\Posters\Extras\Place;
use App\Services\Posters\Extras\Rect;
use App\Services\Posters\Poster;
use Illuminate\Support\Str;

/**
 * The mixtape's geometry: a J-card header strip (80, 84, 920 × 156) tilted
 * −2° about (540, 162), the first event as a cassette (900 × 520 at x 90:
 * label with the name, a window with two turning reels, a head cover), the
 * other events as tape spines stacked under it, each tilted ±1° about its
 * centre, and a tape-label footer at y 1210. The stack is centred between
 * the header and the footer, so a short poster leaves free bands.
 *
 * Cassette coordinates are drawn from its top-left corner (CASS_X, top).
 *
 * @phpstan-type MixtapeSpine array{y: int, cy: int, h: int, tilt: int, delay: float, name: string, fs: int, nameY: int, squeeze: bool, meta: string, metaFs: int, metaY: int, metaSqueeze: bool}
 */
final class MixtapeGeometry implements LayoutGeometry
{
    public const HEAD_X = 80;

    public const HEAD_Y = 84;

    public const HEAD_W = 920;

    public const HEAD_H = 156;

    public const HEAD_TILT = -2;

    public const HEAD_CX = 540;

    public const HEAD_CY = 162;

    public const CASS_X = 90;

    public const CASS_W = 900;

    public const CASS_H = 520;

    /** The reels' centres and radius, in cassette coordinates. */
    public const REEL_LEFT = 310;

    public const REEL_RIGHT = 590;

    public const REEL_Y = 366;

    public const REEL_R = 40;

    /** The head cover's top edge, in cassette coordinates. */
    public const HEAD_COVER_Y = 456;

    public const HEAD_COVER_X1 = 222;

    public const HEAD_COVER_X2 = 678;

    /** The right end of a spine's words, and its end cap's hub. */
    public const SPINE_TEXT_RIGHT = 918;

    public const SPINE_HUB_X = 966;

    /** Where the stack may go: under the header's lowest corner, over the footer. */
    private const STACK_TOP = 268;

    private const STACK_BOTTOM = 1190;

    private const CASS_GAP = 24;

    private const SPINE_GAP = 16;

    /** The smallest place worth adding in a free band. */
    private const BAND_MIN = 80;

    /** The header's lowest point once turned (its bottom-left corner). */
    private const HEAD_LOW = 262;

    public readonly int $count;

    public readonly int $top;

    public readonly int $spineH;

    public readonly int $bottom;

    public readonly int $footY;

    public readonly string $kicker;

    public readonly string $range;

    public readonly string $title;

    public readonly int $titleSize;

    public readonly string $footText;

    public readonly string $footRight;

    /** The cassette label's date, e.g. "FRI 18 DEC". */
    public readonly string $date;

    public readonly int $textLeft;

    /** @var array<int, int> The name lines' baselines, in cassette coordinates. */
    public readonly array $nameYs;

    public readonly int $nameFs;

    /** @var array<int, bool> */
    public readonly array $nameSqueeze;

    public readonly string $meta;

    public readonly int $metaFs;

    public readonly bool $metaSqueeze;

    public readonly bool $photo;

    /** @var array<int, MixtapeSpine> keyed by event index, from 1 */
    public readonly array $spines;

    public function __construct(private readonly Poster $poster)
    {
        $this->count = count($poster->featured);
        // spines stretch when there are few of them
        $this->spineH = $this->count >= 5 ? 78 : ($this->count === 4 ? 88 : 100);
        $spines = max(0, $this->count - 1);
        $total = self::CASS_H + ($spines > 0 ? self::CASS_GAP + $spines * $this->spineH + ($spines - 1) * self::SPINE_GAP : 0);
        $this->top = self::STACK_TOP + intdiv(self::STACK_BOTTOM - self::STACK_TOP - $total, 2);
        $this->bottom = $this->top + $total;
        $this->footY = 1210;

        $this->kicker = mb_strtoupper($poster->kicker);
        $this->range = mb_strtoupper($poster->range);
        $this->title = Str::limit(mb_strtoupper($poster->title), 20);
        $this->titleSize = mb_strlen($this->title) <= 12 ? 72 : (mb_strlen($this->title) <= 16 ? 60 : 48);
        $this->footText = $poster->more > 0 ? '+'.$poster->more.' MORE TAPES' : 'ARCANE.CITY';
        $this->footRight = $poster->more > 0 ? 'ARCANE.CITY' : 'PRESS PLAY';

        $first = $poster->featured[0] ?? null;
        $this->photo = (bool) ($first['photo'] ?? null);
        $this->date = null === $first ? '' : mb_strtoupper($first['dow'].' '.$first['day'].' '.$first['month']);
        $this->textLeft = $this->photo ? 244 : 76;
        $lines = $first['lines'] ?? [];
        $L = max(1, min(3, count($lines)));
        $this->nameFs = [1 => 58, 2 => 46, 3 => 34][$L];
        $this->nameYs = [1 => [180], 2 => [150, 200], 3 => [138, 178, 218]][$L];
        $avail = 826 - $this->textLeft;
        $this->nameSqueeze = array_map(fn (string $line) => mb_strlen($line) * $this->nameFs * 0.8 > $avail, $lines);
        $this->meta = null === $first ? '' : self::meta($first);
        [$this->metaFs, $this->metaSqueeze] = self::fit($this->meta, 22, 16, $avail);

        $rows = [];
        foreach ($poster->featured as $n => $event) {
            if (0 === $n) {
                continue;
            }
            $y = $this->top + self::CASS_H + self::CASS_GAP + ($n - 1) * ($this->spineH + self::SPINE_GAP);
            $cy = $y + intdiv($this->spineH, 2);
            $tall = $this->spineH >= 88;
            $max = $tall ? 38 : 32;
            $min = $tall ? 26 : 24;
            $width = self::SPINE_TEXT_RIGHT - 262;
            // Smaller before squeezed, and squeezed at most to 85% of its
            // width at the smallest size (more reads as stretched type).
            $name = Str::limit(implode(' ', $event['lines']), (int) floor($width / ($min * 0.8 * 0.85)), '…');
            $fs = max($min, min($max, (int) floor($width / (max(1, mb_strlen($name)) * 0.8))));
            $meta = self::meta($event);
            [$metaFs, $metaSqueeze] = self::fit($meta, $tall ? 20 : 18, 14, $width);
            $rows[$n] = [
                'y' => $y,
                'cy' => $cy,
                'h' => $this->spineH,
                'tilt' => $n % 2 === 1 ? 1 : -1,
                'delay' => 1.0 + ($n - 1) * 0.25,
                'name' => $name,
                'fs' => $fs,
                'nameY' => $cy + ($tall ? 4 : 2),
                'squeeze' => mb_strlen($name) * $fs * 0.8 > $width,
                'meta' => $meta,
                'metaFs' => $metaFs,
                'metaY' => $cy + ($tall ? 32 : 27),
                'metaSqueeze' => $metaSqueeze,
            ];
        }
        $this->spines = $rows;
    }

    /**
     * @param array{venue: ?string, time: ?string, age: ?string} $event
     */
    private static function meta(array $event): string
    {
        return implode('  ·  ', array_filter([$event['venue'], $event['time'], $event['age']]));
    }

    /**
     * A small line's size, shrunk until it fits $width (at 0.75 em a
     * character), and whether it still needs squeezing at the smallest.
     *
     * @return array{int, bool}
     */
    private static function fit(string $text, int $size, int $min, int $width): array
    {
        $chars = max(1, mb_strlen($text));
        $fits = (int) floor($width / ($chars * 0.75));

        return [max($min, min($size, $fits)), $fits < $min];
    }

    /** The meta line's width when squeezed, the label's text width. */
    public function labelWidth(): int
    {
        return 826 - $this->textLeft;
    }

    public function spineWidth(): int
    {
        return self::SPINE_TEXT_RIGHT - 262;
    }

    public function parts(): array
    {
        $parts = [
            'header' => ['class' => 'pm-slam', 'delay' => 0.1],
            'cassette' => ['class' => 'pm-drop', 'delay' => 0.5],
            'reel-left' => ['class' => 'pm-reel', 'delay' => 0.2],
            'reel-right' => ['class' => 'pm-reel', 'delay' => 0.2],
        ];
        foreach ($this->spines as $n => $spine) {
            $parts["spine-$n"] = ['class' => 'pm-slide', 'delay' => $spine['delay']];
        }
        $parts['footer'] = ['class' => 'pm-rise', 'delay' => 1.0 + $this->count * 0.25 + 0.2];

        return $parts;
    }

    public function places(): array
    {
        $cx = self::CASS_X;
        $top = $this->top;
        $t = self::HEAD_TILT;

        // A cat strolls across the head cover, in front of the reels.
        $places = [new Place('walk', 'cassette', 'on', $cx + self::HEAD_COVER_X1, $top + self::HEAD_COVER_Y, self::HEAD_COVER_X2 - self::HEAD_COVER_X1, 170, 1)];

        // Fruit and sparkles go round the reels (the cassette's, so they don't turn with them).
        foreach ([self::REEL_LEFT, self::REEL_RIGHT] as $x) {
            $places[] = new Place('ring', 'cassette', 'on', $cx + $x, $top + self::REEL_Y, 62, 46, 2);
        }

        // Plants hang off the J-card's bottom corners; something walks its top.
        [$x, $y] = $this->onHeader(self::HEAD_X, self::HEAD_Y + self::HEAD_H);
        $places[] = new Place('hang', 'header', 'on', $x, $y, 0, 220, 3, 'left', $t);
        [$x, $y] = $this->onHeader(self::HEAD_X + self::HEAD_W, self::HEAD_Y + self::HEAD_H);
        $places[] = new Place('hang', 'header', 'on', $x, $y, 0, 220, 3, 'right', $t);
        [$x, $y] = $this->onHeader(150, self::HEAD_Y);
        $places[] = new Place('walk', 'header', 'on', $x, $y, 720, 170, 3, 'up', $t);

        // Half rings round each spine's end-cap hub: its words are to the left.
        foreach ($this->spines as $n => $spine) {
            $places[] = new Place('ring', "spine-$n", 'on', self::SPINE_HUB_X, $spine['cy'], 14, 40, 4, 'right', $spine['tilt']);
        }

        [$x, $y] = $this->onHeader(540, self::HEAD_Y);
        $places[] = new Place('peek', 'header', 'behind', $x, $y, 0, 150, 5, 'up', $t);
        $places[] = new Place('peek', 'cassette', 'behind', $cx + self::CASS_W, $top + 200, 0, 150, 5, 'right');
        $places[] = new Place('peek', 'cassette', 'behind', $cx, $top + 330, 0, 150, 5, 'left');
        foreach ($this->spines as $n => $spine) {
            if ($n % 2 === 0) {
                $places[] = new Place('peek', "spine-$n", 'behind', $cx - 6, $spine['cy'], 0, 130, 6, 'left', $spine['tilt']);
            }
        }

        $places[] = new Place('grow', 'footer', 'behind', 1006, $this->footY, 0, 150, 6);

        return [...$places, ...$this->bandPlaces()];
    }

    /**
     * A point on the header strip, where it lands once turned.
     *
     * @return array{float, float}
     */
    private function onHeader(float $x, float $y): array
    {
        return Rect::turn($x, $y, self::HEAD_TILT, self::HEAD_CX, self::HEAD_CY);
    }

    /**
     * Places in the free bands a short poster leaves: the stack is centred,
     * so with fewer events there is room between the header and the
     * cassette, and between the stack and the footer. Each is sized to its
     * band and left out when the band can't hold it.
     *
     * @return list<Place>
     */
    private function bandPlaces(): array
    {
        $places = [];

        $band = (float) ($this->top - 10 - self::HEAD_LOW);
        $this->addIfRoom($places, new Place('walk', 'cassette', 'on', self::CASS_X + 40, $this->top, 820, min(200.0, $band), 2));
        [$x, $y] = $this->onHeader(720, self::HEAD_Y + self::HEAD_H);
        $this->addIfRoom($places, new Place('peek', 'header', 'behind', $x, $y, 0, min(300.0, floor($band / 0.45)), 4, 'down', self::HEAD_TILT));

        $band = (float) ($this->footY - 10 - $this->bottom);
        $this->addIfRoom($places, new Place('peek', 'footer', 'behind', 640, $this->footY, 0, min(300.0, floor($band / 0.45)), 4, 'up'));
        $this->addIfRoom($places, new Place('walk', 'footer', 'on', 300, $this->footY, 640, min(200.0, $band), 3));
        $this->addIfRoom($places, new Place('grow', 'footer', 'behind', 120, $this->footY, 0, min(200.0, $band), 5));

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
        $t = self::HEAD_TILT;
        $hx = self::HEAD_CX;
        $hy = self::HEAD_CY;
        $zones = [
            Rect::text(112, 132, 24, $this->kicker, 'start', mb_strlen($this->kicker) * (24 * 0.8 + 4))->zone($t, $hx, $hy),
            Rect::text(112, 212, $this->titleSize, $this->title)->zone($t, $hx, $hy),
        ];
        if ($this->range !== '') {
            $zones[] = Rect::text(968, 132, 24, $this->range, 'end')->zone($t, $hx, $hy);
        }

        $first = $this->poster->featured[0] ?? null;
        if (null !== $first) {
            $x = self::CASS_X;
            $y = $this->top;
            $zones[] = Rect::text($x + 74, $y + 72, 26, 'SIDE A', 'start', 6 * (26 * 0.8 + 3))->zone();
            $zones[] = Rect::text($x + 826, $y + 72, 26, $this->date, 'end')->zone();
            $avail = $this->labelWidth();
            foreach ($first['lines'] as $k => $line) {
                $zones[] = Rect::text($x + $this->textLeft, $y + $this->nameYs[$k], $this->nameFs, $line, 'start', ($this->nameSqueeze[$k] ?? false) ? $avail : null)->zone();
            }
            if ($this->meta !== '') {
                $zones[] = Rect::text($x + $this->textLeft, $y + 254, $this->metaFs, $this->meta, 'start', $this->metaSqueeze ? $avail : null)->zone();
            }
        }

        foreach ($this->poster->featured as $n => $event) {
            if (0 === $n) {
                continue;
            }
            $s = $this->spines[$n];
            $cy = $s['cy'];
            $turn = [$s['tilt'], 540, $cy];
            $zones[] = Rect::text(136, $cy + 17, 46, $event['day'], 'middle')->zone(...$turn);
            $zones[] = Rect::text(206, $cy - 5, 20, mb_strtoupper($event['dow']), 'middle')->zone(...$turn);
            $zones[] = Rect::text(206, $cy + 21, 20, mb_strtoupper($event['month']), 'middle')->zone(...$turn);
            $zones[] = Rect::text(262, $s['nameY'], $s['fs'], $s['name'], 'start', $s['squeeze'] ? $this->spineWidth() : null)->zone(...$turn);
            if ($s['meta'] !== '') {
                $zones[] = Rect::text(264, $s['metaY'], $s['metaFs'], $s['meta'], 'start', $s['metaSqueeze'] ? $this->spineWidth() : null)->zone(...$turn);
            }
        }

        // The tape label's line pulses 8% wider from its left end.
        $zones[] = Rect::text(110, $this->footY + 63, 34, $this->footText, 'start', mb_strlen($this->footText) * 34 * 0.8 * 1.08)->zone();
        $zones[] = Rect::text(990, $this->footY + 63, 34, $this->footRight, 'end')->zone();

        return $zones;
    }

    public function photoZones(): array
    {
        if (! $this->photo) {
            return [];
        }

        return [new Rect(self::CASS_X + 70, $this->top + 108, 146, 146)];
    }
}
