<?php

namespace App\Services\Posters\Extras;

/**
 * Somewhere on a layout an extra can go, tied to one of its parts.
 *
 * - walk: along a top edge from (x, y) to (x + length, y)
 * - hang: over a corner at (x, y), draping to `side` (left|right)
 * - grow: up from a bottom edge, centred at (x, y)
 * - ring: around a shape centred at (x, y) of radius `length`
 * - peek: from a point on a part's edge, showing to `side` (up|down|left|right)
 *
 * `layer` is behind|on the part, `max` the largest size it may be drawn at,
 * `priority` ranks the places (1 is best; lower comes first) and `turn` is the
 * part's tilt in degrees, pivoting about (x, y).
 */
final readonly class Place
{
    public function __construct(
        public string $kind,
        public string $part,
        public string $layer,
        public float $x,
        public float $y,
        public float $length,
        public float $max,
        public int $priority,
        public string $side = 'up',
        public float $turn = 0.0,
    ) {
    }
}
