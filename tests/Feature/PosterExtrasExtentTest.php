<?php

namespace Tests\Feature;

use App\Services\Posters\Extras\Place;
use App\Services\Posters\Extras\Placement;
use App\Services\Posters\PosterPalettes;
use DOMDocument;
use DOMElement;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SvgTextBoxes;
use Tests\TestCase;

/**
 * Each extra's drawing stays inside the box its behaviour gives it in
 * Placement's contract (in the art's 100-unit box), strokes included, so the
 * planner's word check covers everything drawn. Curves are bounded by their
 * control points, so this is a little pessimistic; motion is not checked.
 */
class PosterExtrasExtentTest extends TestCase
{
    private const TOLERANCE = 1.0;

    /**
     * Each drawing, the behaviour that draws it and the side it is drawn to.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function arts(): array
    {
        return [
            'cat' => ['cat', 'walk', 'up'],
            'bird' => ['bird', 'walk', 'up'],
            'snail' => ['snail', 'walk', 'up'],
            'fishbowl' => ['fishbowl', 'walk', 'up'],
            'vine' => ['vine', 'hang', 'right'],
            'ivy' => ['ivy', 'hang', 'right'],
            'cactus' => ['cactus', 'grow', 'up'],
            'mushroom' => ['mushroom', 'grow', 'up'],
            'cat-peek' => ['cat-peek', 'peek', 'up'],
            'monstera' => ['monstera', 'peek', 'up'],
            'notes' => ['notes', 'trail', 'up'],
        ];
    }

    public function test_every_drawing_is_checked(): void
    {
        $files = array_map(
            fn (string $path) => basename($path, '.blade.php'),
            glob(resource_path('views/posters/extras/art/*.blade.php')) ?: [],
        );
        sort($files);
        $listed = array_keys(self::arts());
        sort($listed);

        $this->assertSame($files, $listed);
    }

    /**
     * The art's box [x1, y1, x2, y2] in its 100-unit box, read from
     * Placement's contract at size 100 with the place at the origin: a
     * walker is the size of its path when the path is as long as it is,
     * centred on it; a trail's note is one piece's box about its centre.
     * A peek's box has no bottom (the rest is behind the part).
     *
     * @return array{float, float, float, float}
     */
    private function box(string $behaviour, string $side): array
    {
        $kind = 'trail' === $behaviour ? 'ring' : $behaviour;
        $place = new Place($kind, 'part', 'on', 0, 0, 'walk' === $behaviour ? 100 : 0, 100, 1, $side);
        $placement = new Placement('set', $behaviour, 'art', $place, 100, false, 0);
        $r = $placement->bounds()[0];
        [$dx, $dy] = match ($behaviour) {
            'walk' => [50.0, 0.0],
            'trail' => [$placement->pieces()[0]['x'], $placement->pieces()[0]['y']],
            default => [0.0, 0.0],
        };

        return [$r->x - $dx, $r->y - $dy, $r->x + $r->w - $dx, 'peek' === $behaviour ? INF : $r->y + $r->h - $dy];
    }

    #[DataProvider('arts')]
    public function test_the_art_stays_inside_its_box(string $art, string $behaviour, string $side): void
    {
        $box = $this->box($behaviour, $side);
        $peek = 'peek' === $behaviour;
        $html = view('posters.extras.art.'.$art, ['p' => PosterPalettes::get('block-party')])->render();
        $doc = new DOMDocument();
        $this->assertTrue($doc->loadXML('<svg xmlns="http://www.w3.org/2000/svg"><g>'.$html.'</g></svg>'));

        [$x1, $y1, $x2, $y2] = $box;
        $t = self::TOLERANCE;
        $checked = 0;
        foreach (['path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon'] as $tag) {
            foreach ($doc->getElementsByTagName($tag) as $el) {
                foreach ($this->extent($el) as [$minX, $minY, $maxX, $maxY]) {
                    $checked++;
                    if ($peek && $minY >= 0) {
                        continue; // hidden behind the part
                    }
                    $where = "$art <$tag> ".$doc->saveXML($el);
                    $this->assertGreaterThanOrEqual($x1 - $t, $minX, "left of the box: $where");
                    $this->assertLessThanOrEqual($x2 + $t, $maxX, "right of the box: $where");
                    $this->assertGreaterThanOrEqual($y1 - $t, $minY, "above the box: $where");
                    if (! $peek) {
                        $this->assertLessThanOrEqual($y2 + $t, $maxY, "below the box: $where");
                    }
                }
            }
        }
        $this->assertGreaterThan(0, $checked);
    }

    /**
     * An element's rough extents in the art's coordinates, stroke included:
     * one box per shape (a path's points, control points too, as one box).
     *
     * @return list<array{float, float, float, float}>
     */
    private function extent(DOMElement $el): array
    {
        $m = SvgTextBoxes::transform($el);
        $scale = sqrt(abs($m[0] * $m[3] - $m[1] * $m[2]));
        $pad = $this->stroked($el) ? $this->strokeWidth($el) / 2 * $scale : 0.0;
        $f = fn (string $a) => (float) $el->getAttribute($a);

        if (in_array($el->tagName, ['circle', 'ellipse'], true)) {
            $rx = 'circle' === $el->tagName ? $f('r') : $f('rx');
            $ry = 'circle' === $el->tagName ? $f('r') : $f('ry');
            $cx = $m[0] * $f('cx') + $m[2] * $f('cy') + $m[4];
            $cy = $m[1] * $f('cx') + $m[3] * $f('cy') + $m[5];
            $hw = sqrt(($m[0] * $rx) ** 2 + ($m[2] * $ry) ** 2) + $pad;
            $hh = sqrt(($m[1] * $rx) ** 2 + ($m[3] * $ry) ** 2) + $pad;

            return [[$cx - $hw, $cy - $hh, $cx + $hw, $cy + $hh]];
        }

        $points = match ($el->tagName) {
            'rect' => [[$f('x'), $f('y')], [$f('x') + $f('width'), $f('y')], [$f('x'), $f('y') + $f('height')], [$f('x') + $f('width'), $f('y') + $f('height')]],
            'line' => [[$f('x1'), $f('y1')], [$f('x2'), $f('y2')]],
            'polyline', 'polygon' => array_chunk(array_map('floatval', preg_split('/[\s,]+/', trim($el->getAttribute('points'))) ?: []), 2),
            default => $this->pathPoints($el->getAttribute('d')),
        };

        $xs = $ys = [];
        foreach ($points as [$x, $y]) {
            $xs[] = $m[0] * $x + $m[2] * $y + $m[4];
            $ys[] = $m[1] * $x + $m[3] * $y + $m[5];
        }

        return [] === $xs ? [] : [[min($xs) - $pad, min($ys) - $pad, max($xs) + $pad, max($ys) + $pad]];
    }

    /**
     * Every point and control point of a path written in absolute commands.
     *
     * @return list<array{float, float}>
     */
    private function pathPoints(string $d): array
    {
        preg_match_all('/([A-Za-z])([^A-Za-z]*)/', $d, $segments, PREG_SET_ORDER);
        $points = [];
        $x = $y = 0.0;
        foreach ($segments as [, $cmd, $args]) {
            $this->assertTrue(ctype_upper($cmd) || 'z' === $cmd, "relative path command $cmd in $d: write the art in absolute commands");
            $this->assertNotSame('A', $cmd, "arc in $d: not bounded by this check");
            preg_match_all('/-?(?:\d+\.?\d*|\.\d+)(?:e-?\d+)?/', $args, $found);
            $nums = array_map('floatval', $found[0]);
            if ('H' === $cmd || 'V' === $cmd) {
                foreach ($nums as $n) {
                    'H' === $cmd ? $x = $n : $y = $n;
                    $points[] = [$x, $y];
                }

                continue;
            }
            foreach (array_chunk($nums, 2) as $pair) {
                if (2 === count($pair)) {
                    [$x, $y] = $pair;
                    $points[] = [$x, $y];
                }
            }
        }

        return $points;
    }

    private function stroked(DOMElement $el): bool
    {
        $stroke = $this->inherited($el, 'stroke');

        return null !== $stroke && 'none' !== $stroke;
    }

    private function strokeWidth(DOMElement $el): float
    {
        return (float) ($this->inherited($el, 'stroke-width') ?? 1);
    }

    private function inherited(DOMElement $el, string $attr): ?string
    {
        for ($node = $el; $node instanceof DOMElement; $node = $node->parentNode) {
            if ($node->hasAttribute($attr)) {
                return $node->getAttribute($attr);
            }
        }

        return null;
    }
}
