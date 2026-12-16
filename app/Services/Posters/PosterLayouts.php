<?php

namespace App\Services\Posters;

/**
 * The layouts a poster can take. Each is a Blade view under posters/layouts
 * that draws one 1080×1350 <svg> from a Poster and a palette; a new layout is
 * a view and a line here.
 */
final class PosterLayouts
{
    public const DEFAULT = 'sticker';

    /** @var array<string, array{label: string, description: string}> */
    private const LAYOUTS = [
        'sticker' => ['label' => 'Sticker wall', 'description' => 'Flyers, big dates and a sticker'],
        'tickets' => ['label' => 'Ticket stubs', 'description' => 'A stack of tickets, one per night out'],
        'receipt' => ['label' => 'Receipt', 'description' => 'Everything you are getting into, itemised'],
    ];

    /** @return array<string, array{label: string, description: string}> */
    public static function all(): array
    {
        return self::LAYOUTS;
    }

    public static function has(mixed $key): bool
    {
        return is_string($key) && isset(self::LAYOUTS[$key]);
    }

    public static function view(string $key): string
    {
        return 'posters.layouts.'.(self::has($key) ? $key : self::DEFAULT);
    }
}
