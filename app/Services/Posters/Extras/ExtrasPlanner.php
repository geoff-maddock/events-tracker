<?php

namespace App\Services\Posters\Extras;

use App\Services\Posters\Layouts\LayoutGeometry;
use App\Services\Posters\PosterDecorations;

/**
 * Fits the turned-on sets of extras into a layout's places.
 *
 * The sets take turns in picker order. On its turn a set takes the best place
 * left for its next main behaviour (a trail starts from a ring place), trying
 * it at its preferred size and then smaller until it touches no word, covers
 * no more than a corner of a flyer photo, stays mostly on the poster and keeps
 * to two large extras; failing every main behaviour it takes a peek, and with
 * nothing left it drops out. One place holds one extra, except that a trail
 * with nowhere else to go may rise out of a shape another set rings; there
 * are at most three extras plus two per set. Motifs and mirroring vary only with the seed.
 */
final class ExtrasPlanner
{
    public const WIDTH = 1080;

    public const HEIGHT = 1350;

    /** The sizes tried, as fractions of the preferred one. */
    private const STEPS = [1, 0.85, 0.7, 0.6];

    /** A peek is the last resort, so it may go smaller before a set gives up. */
    private const PEEK_STEPS = [1, 0.85, 0.7, 0.6, 0.5, 0.4];

    private const MAX_LARGE = 2;

    /** How much of each visible box must be on the poster. */
    private const ON_POSTER = 0.6;

    /** How much of a photo's width and height an extra may cover, at a corner. */
    private const PHOTO_CORNER = 0.25;

    /** The length of the bits a walk's edge is checked in for a clear stretch. */
    private const STRETCH_STEP = 10;

    /** The fewest pieces a ring may keep. */
    private const RING_MIN = 3;

    /** @var list<Rect> */
    private array $words = [];

    /** @var list<Rect> */
    private array $photos = [];

    private string $seed;

    /** @var array<int, true> */
    private array $used = [];

    /** @var array<int, true> Ring places holding a ring, which a trail may share. */
    private array $ringed = [];

    private int $large = 0;

    /** @var array<string, bool> clear() by box, for this plan's zones */
    private array $clearCache = [];

    /** @var array<string, ?Placement> fit() by its inputs, for this plan */
    private array $fitCache = [];

    /**
     * @param array<int, string> $sets
     */
    public function plan(array $sets, LayoutGeometry $geometry, string $seed): ExtrasPlan
    {
        $sets = array_values(array_filter(array_keys(PosterDecorations::SETS), fn (string $key) => in_array($key, $sets, true)));
        $places = $geometry->places();
        if ([] === $sets || [] === $places) {
            return new ExtrasPlan();
        }

        $this->words = $geometry->wordZones();
        $this->photos = $geometry->photoZones();
        $this->clearCache = [];
        $this->fitCache = [];
        $this->seed = $seed;

        $ranked = array_keys($places);
        usort($ranked, fn (int $a, int $b) => [$places[$a]->priority, $a] <=> [$places[$b]->priority, $b]);
        // A shared trail holds no place of its own.
        $sharing = in_array('music', $sets, true) && [] !== array_filter($places, fn (Place $p) => 'ring' === $p->kind) ? 1 : 0;
        $limit = min(count($places) + $sharing, 3 + 2 * count($sets));

        // A set left out goes first next time, until every set is in or the
        // order has had as many goes as there are sets.
        $order = $sets;
        $best = null;
        $fewest = PHP_INT_MAX;
        for ($go = 0; $go < count($sets); $go++) {
            $placements = $this->round($order, $places, $ranked, $limit);
            $missing = array_values(array_diff($sets, array_map(fn (Placement $p) => $p->set, $placements)));
            if (count($missing) < $fewest) {
                [$best, $fewest] = [$placements, count($missing)];
            }
            if ([] === $missing) {
                break;
            }
            $order = [...$missing, ...array_values(array_diff($order, $missing))];
        }

        return new ExtrasPlan($best ?? []);
    }

    /**
     * The sets taking turns in this order until the places or the sets run out.
     *
     * @param list<string> $sets
     * @param list<Place> $places
     * @param list<int> $ranked
     *
     * @return list<Placement>
     */
    private function round(array $sets, array $places, array $ranked, int $limit): array
    {
        $this->used = [];
        $this->ringed = [];
        $this->large = 0;
        $next = array_fill_keys($sets, 0);
        $placements = [];
        $active = $sets;
        while ([] !== $active) {
            foreach ($active as $k => $set) {
                if (count($placements) >= $limit) {
                    break 2;
                }
                $first = [] === array_filter($placements, fn (Placement $p) => $p->set === $set);
                $placement = $this->take($set, $next[$set], $places, $ranked, count($placements), $first);
                if (null === $placement) {
                    unset($active[$k]);

                    continue;
                }
                $placements[] = $placement;
            }
        }

        return $placements;
    }

    /**
     * The set's next extra: its main behaviours in turn from $next, then a
     * peek, then (for a trail, if the set has nothing yet) a ringed shape.
     *
     * @param list<Place> $places
     * @param list<int> $ranked
     */
    private function take(string $set, int &$next, array $places, array $ranked, int $order, bool $first): ?Placement
    {
        $main = PosterDecorations::SETS[$set]['main'];
        $tries = [];
        for ($j = 0; $j < count($main); $j++) {
            $tries[] = [($next + $j) % count($main), $main[($next + $j) % count($main)]];
        }
        $tries[] = [null, 'peek'];

        foreach ($tries as [$m, $behaviour]) {
            $kind = 'trail' === $behaviour ? 'ring' : $behaviour;
            foreach ($ranked as $i) {
                if (isset($this->used[$i]) || $places[$i]->kind !== $kind) {
                    continue;
                }
                $placement = $this->fit($set, $behaviour, $places[$i], $order);
                if (null !== $placement) {
                    $this->used[$i] = true;
                    if ('ring' === $behaviour) {
                        $this->ringed[$i] = true;
                    }
                    $this->large += $placement->isLarge() ? 1 : 0;
                    if (null !== $m) {
                        $next = $m + 1;
                    }

                    return $placement;
                }
            }
        }

        // Last of all, so the set appears at all, its notes may drift out of
        // a shape another set rings (each ring shares with one trail at most).
        if ($first && in_array('trail', $main, true)) {
            foreach ($ranked as $i) {
                if (! isset($this->ringed[$i])) {
                    continue;
                }
                $placement = $this->fit($set, 'trail', $places[$i], $order);
                if (null !== $placement) {
                    unset($this->ringed[$i]);

                    return $placement;
                }
            }
        }

        return null;
    }

    /**
     * The set's behaviour at this place at the largest size that keeps the rules.
     */
    private function fit(string $set, string $behaviour, Place $place, int $order): ?Placement
    {
        // Each round of plan() asks again; only whether the large extras ran out changes the answer.
        $key = $set.'|'.$behaviour.'|'.spl_object_id($place).'|'.$order.'|'.($this->large >= self::MAX_LARGE ? 1 : 0);
        if (array_key_exists($key, $this->fitCache)) {
            return $this->fitCache[$key];
        }

        return $this->fitCache[$key] = $this->fitNow($set, $behaviour, $place, $order);
    }

    private function fitNow(string $set, string $behaviour, Place $place, int $order): ?Placement
    {
        $config = PosterDecorations::SETS[$set];
        $motifs = $config['motifs'][$behaviour];
        $hash = crc32($this->seed.'|'.$order);
        $motif = $motifs[$hash % count($motifs)];
        $flip = 1 === intdiv($hash, 16) % 2;
        $preferred = min($place->max, $config['size'][$behaviour], 'walk' === $behaviour ? $place->length : INF);

        foreach ('peek' === $behaviour ? self::PEEK_STEPS : self::STEPS as $step) {
            $size = $preferred * $step;
            if ($size >= 180 && $this->large >= self::MAX_LARGE) {
                continue;
            }

            if ('ring' === $behaviour) {
                $ring = new Placement($set, $behaviour, $motif, $place, $size, $flip, $order);
                $dropped = [];
                $boxes = $ring->bounds();
                foreach ($boxes as $n => $box) {
                    if (! $this->clear($box)) {
                        $dropped[] = $n;
                    }
                }
                if (count($boxes) - count($dropped) >= self::RING_MIN) {
                    return new Placement($set, $behaviour, $motif, $place, $size, $flip, $order, $dropped);
                }

                continue;
            }

            // A trail that can't rise one way may rise the other.
            foreach ('trail' === $behaviour ? [$flip, ! $flip] : [$flip] as $way) {
                $placement = new Placement($set, $behaviour, $motif, $place, $size, $way, $order);
                if ($this->allClear($placement->bounds())) {
                    return $placement;
                }
            }

            // A walk whose edge runs into a word may walk the clear stretch of it.
            $path = 'walk' === $behaviour ? $this->clearStretch($place, $size) : null;
            if (null !== $path) {
                $placement = new Placement($set, $behaviour, $motif, $path, $size, $flip, $order);
                if ($this->allClear($placement->bounds())) {
                    return $placement;
                }
            }
        }

        return null;
    }

    /**
     * The longest clear stretch of a walk's edge at this size, as a walk place
     * of its own (on a turned part starting where that stretch lands, so it
     * turns the same), if it is long enough for the animal to stand on.
     */
    private function clearStretch(Place $place, float $size): ?Place
    {
        $steps = (int) floor($place->length / self::STRETCH_STEP);
        $best = [0, 0];
        $start = 0;
        for ($k = 0; $k <= $steps; $k++) {
            $box = new Rect($place->x + $k * self::STRETCH_STEP, $place->y - $size, self::STRETCH_STEP, $size);
            $clear = $k < $steps && $this->clear(0.0 === $place->turn ? $box : $box->rotated($place->turn, $place->x, $place->y));
            if (! $clear) {
                if ($k - $start > $best[1] - $best[0]) {
                    $best = [$start, $k];
                }
                $start = $k + 1;
            }
        }

        $length = ($best[1] - $best[0]) * self::STRETCH_STEP;
        if ($length < min($place->length, $size) || $length >= $place->length) {
            return null;
        }

        [$x, $y] = Rect::turn($place->x + $best[0] * self::STRETCH_STEP, $place->y, $place->turn, $place->x, $place->y);

        return new Place('walk', $place->part, $place->layer, $x, $y, $length, $place->max, $place->priority, $place->side, $place->turn);
    }

    /**
     * @param list<Rect> $boxes
     */
    private function allClear(array $boxes): bool
    {
        foreach ($boxes as $box) {
            if (! $this->clear($box)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether a visible box touches no word, covers at most a corner of each
     * photo and lies mostly on the poster.
     */
    private function clear(Rect $box): bool
    {
        // The rounds retry the same boxes many times over.
        return $this->clearCache[$box->x.','.$box->y.','.$box->w.','.$box->h] ??= $this->clearNow($box);
    }

    private function clearNow(Rect $box): bool
    {
        foreach ($this->words as $zone) {
            if ($box->intersects($zone)) {
                return false;
            }
        }

        foreach ($this->photos as $photo) {
            if (! $this->cornerAtMost($box, $photo)) {
                return false;
            }
        }

        $on = $box->overlap(new Rect(0, 0, self::WIDTH, self::HEIGHT));

        return null !== $on && $on->w * $on->h >= self::ON_POSTER * $box->w * $box->h;
    }

    private function cornerAtMost(Rect $box, Rect $photo): bool
    {
        $o = $box->overlap($photo);
        if (null === $o) {
            return true;
        }

        $e = 0.001;
        $atCornerX = abs($o->x - $photo->x) < $e || abs($o->x + $o->w - $photo->x - $photo->w) < $e;
        $atCornerY = abs($o->y - $photo->y) < $e || abs($o->y + $o->h - $photo->y - $photo->h) < $e;

        return $atCornerX && $atCornerY
            && $o->w <= self::PHOTO_CORNER * $photo->w + $e
            && $o->h <= self::PHOTO_CORNER * $photo->h + $e;
    }
}
