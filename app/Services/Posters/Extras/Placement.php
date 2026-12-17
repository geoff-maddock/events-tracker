<?php

namespace App\Services\Posters\Extras;

/**
 * One extra planned into a layout: a set's motif doing one behaviour (walk,
 * hang, grow, ring, trail, peek) at a place, drawn at $size, mirrored when
 * $flip. $order is its index in the plan, for staggering its entrance.
 *
 * bounds() are the boxes the drawing may cover, the contract the artwork is
 * drawn to (s = size):
 *
 * - walk: (x, y − s, length, s), the whole path the animal walks (in
 *   stretches on a turned part)
 * - hang: (x or x − 0.7s by side, y − 0.15s, 0.7s, s)
 * - grow: (x − 0.4s, y − s, 0.8s, s)
 * - ring: an s × s box at each piece, on radius length + 0.6s round (x, y)
 * - trail: an s × s box at each of three pieces rising from (x, y)
 * - peek: the 0.45s of the motif showing beyond the edge, to `side`
 *
 * pieces() and the boxes are laid out unturned; bounds() turns them with the
 * place's part by `turn` degrees about (x, y). $dropped lists the ring pieces
 * the planner left out (they would touch a word or fall off the poster).
 *
 * The art stays inside these boxes at rest, strokes included
 * (PosterExtrasExtentTest); motion (a step's lift, a grow's overshoot, a
 * sway, a drift) may briefly move it a little past them. A hang mirrors by
 * its place's `side` and ignores $flip, which would take it out of its box.
 */
final readonly class Placement
{
    /** The longest stretch of a turned walk's path given its own box. */
    public const PATH_STEP = 50;

    /**
     * @param list<int> $dropped
     */
    public function __construct(
        public string $set,
        public string $behaviour,
        public string $motif,
        public Place $place,
        public float $size,
        public bool $flip,
        public int $order,
        public array $dropped = [],
    ) {
    }

    public function isLarge(): bool
    {
        return $this->size >= 180;
    }

    /**
     * The motif drawn at each of pieces(), taking turns through the set's
     * motifs for this behaviour from $motif; just $motif for a single drawing.
     *
     * @return list<string>
     */
    public function drawn(): array
    {
        $count = count($this->pieces());
        if (0 === $count) {
            return [$this->motif];
        }
        $motifs = \App\Services\Posters\PosterDecorations::SETS[$this->set]['motifs'][$this->behaviour] ?? [$this->motif];
        $first = (int) array_search($this->motif, $motifs, true);

        return array_map(fn (int $i) => $motifs[($first + $i) % count($motifs)], range(0, $count - 1));
    }

    /**
     * The centres of a ring's or trail's pieces, before the part's turn.
     *
     * @return list<array{x: float, y: float}>
     */
    public function pieces(): array
    {
        $p = $this->place;
        $s = $this->size;

        if ('trail' === $this->behaviour) {
            $dir = $this->flip ? -1 : 1;

            return [
                ['x' => $p->x + $dir * 0.6 * $s, 'y' => $p->y - 0.8 * $s],
                ['x' => $p->x + $dir * 1.3 * $s, 'y' => $p->y - 1.7 * $s],
                ['x' => $p->x + $dir * 2.1 * $s, 'y' => $p->y - 2.5 * $s],
            ];
        }

        if ('ring' !== $this->behaviour) {
            return [];
        }

        $r = $p->length + 0.6 * $s;
        $n = (int) max(5, min(12, round(2 * M_PI * $r / (1.3 * $s))));
        $pieces = [];
        for ($i = 0; $i < $n; $i++) {
            $a = deg2rad(-90 + 360 * $i / $n);
            $cos = cos($a);
            // A half ring (side left or right) only goes round that half.
            if (('left' === $p->side && $cos > 1e-9) || ('right' === $p->side && $cos < -1e-9)) {
                continue;
            }
            $pieces[] = ['x' => $p->x + $r * $cos, 'y' => $p->y + $r * sin($a)];
        }

        $kept = [];
        foreach ($pieces as $i => $piece) {
            if (! in_array($i, $this->dropped, true)) {
                $kept[] = $piece;
            }
        }

        return $kept;
    }

    /**
     * The boxes the drawing covers, turned with its part.
     *
     * @return list<Rect>
     */
    public function bounds(): array
    {
        $p = $this->place;

        return array_map(
            fn (Rect $box) => 0.0 === $p->turn ? $box : $box->rotated($p->turn, $p->x, $p->y),
            $this->boxes(),
        );
    }

    /**
     * @return list<Rect>
     */
    private function boxes(): array
    {
        $p = $this->place;
        $s = $this->size;

        return match ($this->behaviour) {
            'walk' => $this->path(),
            'hang' => [new Rect('right' === $p->side ? $p->x : $p->x - 0.7 * $s, $p->y - 0.15 * $s, 0.7 * $s, $s)],
            'grow' => [new Rect($p->x - 0.4 * $s, $p->y - $s, 0.8 * $s, $s)],
            'peek' => [match ($p->side) {
                'down' => new Rect($p->x - $s / 2, $p->y, $s, 0.45 * $s),
                'left' => new Rect($p->x - 0.45 * $s, $p->y - $s / 2, 0.45 * $s, $s),
                'right' => new Rect($p->x, $p->y - $s / 2, 0.45 * $s, $s),
                default => new Rect($p->x - $s / 2, $p->y - 0.45 * $s, $s, 0.45 * $s),
            }],
            default => array_map(fn (array $c) => new Rect($c['x'] - $s / 2, $c['y'] - $s / 2, $s, $s), $this->pieces()),
        };
    }

    /**
     * A walk's path: one box, or on a turned part stretches of at most
     * PATH_STEP, so the turned bounds hug the tilted edge.
     *
     * @return list<Rect>
     */
    private function path(): array
    {
        $p = $this->place;
        if (0.0 === $p->turn) {
            return [new Rect($p->x, $p->y - $this->size, $p->length, $this->size)];
        }

        $steps = max(1, (int) ceil($p->length / self::PATH_STEP));
        $w = $p->length / $steps;
        $boxes = [];
        for ($i = 0; $i < $steps; $i++) {
            $boxes[] = new Rect($p->x + $i * $w, $p->y - $this->size, $w, $this->size);
        }

        return $boxes;
    }
}
