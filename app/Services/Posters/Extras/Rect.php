<?php

namespace App\Services\Posters\Extras;

/**
 * An axis-aligned rectangle in poster coordinates (1080×1350).
 */
final readonly class Rect
{
    public function __construct(
        public float $x,
        public float $y,
        public float $w,
        public float $h,
    ) {
    }

    /**
     * The estimated box of one line of text: as wide as $width (its
     * textLength) or its characters at 0.8 em each, from y − 0.8 em to y + 0.2 em.
     */
    public static function text(float $x, float $y, float $size, string $text, string $anchor = 'start', ?float $width = null): self
    {
        $w = $width ?? mb_strlen($text) * $size * 0.8;
        $left = match ($anchor) {
            'middle' => $x - $w / 2,
            'end' => $x - $w,
            default => $x,
        };

        return new self($left, $y - 0.8 * $size, $w, $size);
    }

    /**
     * A word zone around this text box on a part turned $degrees about
     * ($cx, $cy): the box itself with room to spare, and where it lands
     * once turned.
     */
    public function zone(float $degrees = 0.0, float $cx = 0.0, float $cy = 0.0): Rect
    {
        return $this->inflate(10)->union($this->rotated($degrees, $cx, $cy)->inflate(6));
    }

    public function intersects(Rect $o): bool
    {
        return $this->x < $o->x + $o->w && $o->x < $this->x + $this->w
            && $this->y < $o->y + $o->h && $o->y < $this->y + $this->h;
    }

    public function overlap(Rect $o): ?Rect
    {
        if (! $this->intersects($o)) {
            return null;
        }
        $x = max($this->x, $o->x);
        $y = max($this->y, $o->y);

        return new self($x, $y, min($this->x + $this->w, $o->x + $o->w) - $x, min($this->y + $this->h, $o->y + $o->h) - $y);
    }

    public function inflate(float $by): Rect
    {
        return new self($this->x - $by, $this->y - $by, $this->w + 2 * $by, $this->h + 2 * $by);
    }

    public function translate(float $dx, float $dy): Rect
    {
        return new self($this->x + $dx, $this->y + $dy, $this->w, $this->h);
    }

    public function union(Rect $o): Rect
    {
        $x = min($this->x, $o->x);
        $y = min($this->y, $o->y);

        return new self($x, $y, max($this->x + $this->w, $o->x + $o->w) - $x, max($this->y + $this->h, $o->y + $o->h) - $y);
    }

    /**
     * The bounds of this rectangle turned $degrees (SVG sense, clockwise)
     * about ($cx, $cy).
     */
    public function rotated(float $degrees, float $cx, float $cy): Rect
    {
        $xs = [];
        $ys = [];
        foreach ([[$this->x, $this->y], [$this->x + $this->w, $this->y], [$this->x, $this->y + $this->h], [$this->x + $this->w, $this->y + $this->h]] as [$px, $py]) {
            [$xs[], $ys[]] = self::turn($px, $py, $degrees, $cx, $cy);
        }

        return new self(min($xs), min($ys), max($xs) - min($xs), max($ys) - min($ys));
    }

    /**
     * A point turned $degrees (SVG sense, clockwise) about ($cx, $cy).
     *
     * @return array{float, float}
     */
    public static function turn(float $x, float $y, float $degrees, float $cx, float $cy): array
    {
        $a = deg2rad($degrees);
        $dx = $x - $cx;
        $dy = $y - $cy;

        return [$cx + $dx * cos($a) - $dy * sin($a), $cy + $dx * sin($a) + $dy * cos($a)];
    }
}
