<?php

namespace App\Services\Posters\Extras;

/**
 * An animation delay as CSS: "0s", ".4s", "1.2s" (to the hundredth).
 */
final class Delay
{
    public static function css(float|int $seconds): string
    {
        $text = rtrim(rtrim(number_format(round((float) $seconds, 2), 2, '.', ''), '0'), '.');
        if ('' === $text || '0' === $text || '-0' === $text) {
            return '0s';
        }

        return preg_replace('/^(-?)0\./', '$1.', $text).'s';
    }
}
