<?php

namespace Tests\Feature;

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
     * The art and its box [x1, y1, x2, y2]; a peek only counts what shows
     * above its edge (y < 0).
     *
     * @return array<string, array{string, array{float, float, float, float}, bool}>
     */
    public static function arts(): array
    {
        $walk = [-50.0, -100.0, 50.0, 0.0];
        $hang = [0.0, -15.0, 70.0, 85.0];
        $grow = [-40.0, -100.0, 40.0, 0.0];
        $peek = [-50.0, -45.0, 50.0, INF];

        return [
            'cat' => ['cat', $walk, false],
            'bird' => ['bird', $walk, false],
            'snail' => ['snail', $walk, false],
            'fishbowl' => ['fishbowl', $walk, false],
            'vine' => ['vine', $hang, false],
            'ivy' => ['ivy', $hang, false],
            'cactus' => ['cactus', $grow, false],
            'mushroom' => ['mushroom', $grow, false],
            'cat-peek' => ['cat-peek', $peek, true],
            'monstera' => ['monstera', $peek, true],
            'notes' => ['notes', [-50.0, -50.0, 50.0, 50.0], false],
        ];
    }

    /**
     * @param array{float, float, float, float} $box
     */
    #[DataProvider('arts')]
    public function test_the_art_stays_inside_its_box(string $art, array $box, bool $peek): void
    {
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
