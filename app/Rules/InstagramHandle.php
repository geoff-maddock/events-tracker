<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * An Instagram handle as it is stored: the bare name, no "@", no link (#2600).
 *
 * People paste the profile's address, "@name" or "name/", and the places that
 * use the value build https://instagram.com/{handle} and "@{handle}" from it.
 * normalize() turns what was pasted into the bare name before validation, and
 * the rule then refuses anything that still isn't a handle, such as a street
 * address. parse() does both for code that reads a stored value.
 */
class InstagramHandle implements ValidationRule
{
    /** Letters, digits, periods and underscores, at most 30 (Instagram's own limits). */
    public const PATTERN = '/^[A-Za-z0-9._]{1,30}$/';

    public const MESSAGE = 'Enter just the Instagram name, like arcanecity, without the @ or the link.';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value) || 1 !== preg_match(self::PATTERN, $value)) {
            $fail(self::MESSAGE);
        }
    }

    /**
     * What was entered with the profile address, a leading "@" and anything
     * after the name ("/", "?igsh=…") taken off. Blank becomes null; a value
     * that isn't a string is returned as it is, for the rules to refuse.
     */
    public static function normalize(mixed $raw): mixed
    {
        if ($raw === null || !is_string($raw)) {
            return $raw;
        }

        $handle = trim($raw);
        $handle = (string) preg_replace('#^(?:https?://)?(?:(?:www|m)\.)?(?:instagram\.com|instagr\.am)/#i', '', $handle, 1, $fromLink);
        // a full-width ＠ too, which some phone keyboards type
        $handle = (string) preg_replace('/^[@\x{FF20}]+/u', '', $handle);
        // after a profile link, everything past the name; otherwise only a
        // trailing slash or query, so a placeholder like "n/a" isn't cut to "n"
        $handle = $fromLink
            ? (string) preg_replace('#[/?\#].*$#s', '', $handle)
            : (string) preg_replace('#/*(?:[?\#].*)?$#s', '', $handle);
        $handle = trim($handle);

        return $handle === '' ? null : $handle;
    }

    /**
     * The bare handle in a stored or entered value, or null when there is none.
     */
    public static function parse(?string $raw): ?string
    {
        $handle = self::normalize($raw);

        return is_string($handle) && 1 === preg_match(self::PATTERN, $handle) ? $handle : null;
    }

    /**
     * Normalize a request field before validation. The key may name a field
     * of an array input, such as profile.instagram_username.
     */
    public static function normalizeInput(Request $request, string $key = 'instagram_username'): void
    {
        if (!$request->has($key)) {
            return;
        }

        $top = Str::before($key, '.');
        if ($top === $key) {
            $request->merge([$key => self::normalize($request->input($key))]);

            return;
        }

        $value = $request->input($top);
        if (is_array($value)) {
            data_set($value, Str::after($key, '.'), self::normalize(data_get($value, Str::after($key, '.'))));
            $request->merge([$top => $value]);
        }
    }
}
