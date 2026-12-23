<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Which pages change without a full reload (#2607), from config/page_visits.php.
 * The browser gets the same rule as a regular expression, so a link to any other
 * page is left to load as usual.
 */
class PageVisits
{
    /** Sent by the browser with each page it fetches this way (resources/assets/js/page-visits.js). */
    public const HEADER = 'X-Page-Visit';

    public static function enabled(): bool
    {
        return (bool) config('page_visits.enabled');
    }

    public static function covers(string $path): bool
    {
        return self::enabled() && preg_match('~'.self::pattern().'~', '/'.trim($path, '/')) === 1;
    }

    /** Matches a path with its leading slash. Written in what PHP and JavaScript both read. */
    public static function pattern(): string
    {
        return '^/(?!(?:'.self::alternatives('except').')/?$)(?:'.self::alternatives('pages').')/?$';
    }

    private static function alternatives(string $key): string
    {
        return implode('|', array_map(
            // no other character of a path pattern means anything in a regular expression
            fn (string $path): string => str_replace(['**', '*', '#'], ['#', '[^/]+', '.+'], $path),
            config('page_visits.'.$key),
        ));
    }
}
