<?php

namespace Tests\Support;

use App\Services\Posters\Extras\Rect;
use DOMDocument;
use DOMElement;
use RuntimeException;

/**
 * Estimated boxes of every <text> an SVG draws, in the SVG's own coordinates:
 * as wide as its textLength, or its characters at 0.75 em each, placed by its
 * text-anchor, from y − 0.8 em to y + 0.2 em, then widened by 8 on each side.
 * The translate() and scale() of the text and its ancestors are applied;
 * rotate() is ignored, which the widening allows for.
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

            [$sx, $sy, $tx, $ty] = self::transform($text);
            $boxes[] = (new Rect($tx + $sx * $left, $ty + $sy * $top, $sx * $w, $sy * $size))->inflate(8);
        }

        return $boxes;
    }

    /**
     * The scale and translation that take the element's coordinates to the
     * document's, from its own transform and its ancestors'.
     *
     * @return array{float, float, float, float} sx, sy, tx, ty
     */
    private static function transform(DOMElement $element): array
    {
        $m = [1.0, 1.0, 0.0, 0.0];
        for ($node = $element; $node instanceof DOMElement; $node = $node->parentNode) {
            preg_match_all('/(translate|scale)\s*\(([^)]*)\)/', $node->getAttribute('transform'), $found, PREG_SET_ORDER);
            // The rightmost transform in a list applies first.
            foreach (array_reverse($found) as [, $name, $args]) {
                $n = array_map('floatval', preg_split('/[\s,]+/', trim($args)) ?: []);
                $step = $name === 'translate'
                    ? [1.0, 1.0, $n[0] ?? 0.0, $n[1] ?? 0.0]
                    : [$n[0] ?? 1.0, $n[1] ?? $n[0] ?? 1.0, 0.0, 0.0];
                $m = [$step[0] * $m[0], $step[1] * $m[1], $step[0] * $m[2] + $step[2], $step[1] * $m[3] + $step[3]];
            }
        }

        return $m;
    }
}
