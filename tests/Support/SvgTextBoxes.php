<?php

namespace Tests\Support;

use App\Services\Posters\Extras\Rect;
use DOMDocument;
use DOMElement;
use RuntimeException;

/**
 * Estimated boxes of every <text> an SVG draws, in the SVG's own coordinates:
 * as wide as its textLength, or its characters at 0.75 em each, placed by its
 * text-anchor, from y − 0.8 em to y + 0.2 em. The box is mapped through the
 * text's own transform and every ancestor's (translate, scale, rotate with an
 * optional centre, matrix), its corners' bounding box taken, then widened by
 * 8 on each side.
 */
final class SvgTextBoxes
{
    /**
     * @return list<Rect>
     */
    public static function from(string $svg): array
    {
        // The motion <style> carries a bare data-poster-motion attribute, which XML refuses.
        $svg = (string) preg_replace('/\sdata-poster-motion(?=[\s>])/', ' data-poster-motion=""', $svg);
        $doc = new DOMDocument();
        if (! @$doc->loadXML($svg)) {
            throw new RuntimeException('The SVG is not well-formed XML');
        }

        $boxes = [];
        foreach ($doc->getElementsByTagNameNS('*', 'text') as $text) {
            $size = (float) $text->getAttribute('font-size');
            $length = $text->getAttribute('textLength');
            $w = $length !== '' ? (float) $length : mb_strlen($text->textContent) * $size * 0.75;
            $x = (float) $text->getAttribute('x');
            $left = match ($text->getAttribute('text-anchor')) {
                'middle' => $x - $w / 2,
                'end' => $x - $w,
                default => $x,
            };
            $top = (float) $text->getAttribute('y') - 0.8 * $size;

            [$a, $b, $c, $d, $e, $f] = self::transform($text);
            $xs = [];
            $ys = [];
            foreach ([[$left, $top], [$left + $w, $top], [$left, $top + $size], [$left + $w, $top + $size]] as [$px, $py]) {
                $xs[] = $a * $px + $c * $py + $e;
                $ys[] = $b * $px + $d * $py + $f;
            }
            $boxes[] = (new Rect(min($xs), min($ys), max($xs) - min($xs), max($ys) - min($ys)))->inflate(8);
        }

        return $boxes;
    }

    /**
     * The matrix [a, b, c, d, e, f] (x' = ax + cy + e, y' = bx + dy + f) that
     * takes the element's coordinates to the document's, from its own
     * transform and its ancestors'.
     *
     * @return array{float, float, float, float, float, float}
     */
    public static function transform(DOMElement $element): array
    {
        $m = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];
        for ($node = $element; $node instanceof DOMElement; $node = $node->parentNode) {
            preg_match_all('/(translate|scale|rotate|matrix)\s*\(([^)]*)\)/', $node->getAttribute('transform'), $found, PREG_SET_ORDER);
            // The rightmost transform in a list applies first; a parent's applies after its child's.
            foreach (array_reverse($found) as [, $name, $args]) {
                $m = self::multiply(self::step($name, array_map('floatval', preg_split('/[\s,]+/', trim($args)) ?: [])), $m);
            }
        }

        return $m;
    }

    /**
     * @param array<int, float> $n
     * @return array{float, float, float, float, float, float}
     */
    private static function step(string $name, array $n): array
    {
        switch ($name) {
            case 'translate':
                return [1.0, 0.0, 0.0, 1.0, $n[0] ?? 0.0, $n[1] ?? 0.0];
            case 'scale':
                return [$n[0] ?? 1.0, 0.0, 0.0, $n[1] ?? $n[0] ?? 1.0, 0.0, 0.0];
            case 'matrix':
                return [$n[0] ?? 1.0, $n[1] ?? 0.0, $n[2] ?? 0.0, $n[3] ?? 1.0, $n[4] ?? 0.0, $n[5] ?? 0.0];
            default:
                $r = deg2rad($n[0] ?? 0.0);
                $cx = $n[1] ?? 0.0;
                $cy = $n[2] ?? 0.0;
                $cos = cos($r);
                $sin = sin($r);

                // translate(cx cy) rotate(r) translate(-cx -cy)
                return [$cos, $sin, -$sin, $cos, $cx - $cos * $cx + $sin * $cy, $cy - $sin * $cx - $cos * $cy];
        }
    }

    /**
     * $p · $q: $q applies first.
     *
     * @param array{float, float, float, float, float, float} $p
     * @param array{float, float, float, float, float, float} $q
     * @return array{float, float, float, float, float, float}
     */
    private static function multiply(array $p, array $q): array
    {
        return [
            $p[0] * $q[0] + $p[2] * $q[1],
            $p[1] * $q[0] + $p[3] * $q[1],
            $p[0] * $q[2] + $p[2] * $q[3],
            $p[1] * $q[2] + $p[3] * $q[3],
            $p[0] * $q[4] + $p[2] * $q[5] + $p[4],
            $p[1] * $q[4] + $p[3] * $q[5] + $p[5],
        ];
    }
}
