<?php

namespace App\Services\Posters;

use App\Services\Posters\Extras\ExtrasPlan;
use App\Services\Posters\Extras\ExtrasPlanner;
use App\Services\Posters\Layouts\LayoutGeometry;
use App\Services\Posters\Layouts\LineupGeometry;
use App\Services\Posters\Layouts\MarqueeGeometry;
use App\Services\Posters\Layouts\MixtapeGeometry;
use App\Services\Posters\Layouts\PolaroidGeometry;
use App\Services\Posters\Layouts\ReceiptGeometry;
use App\Services\Posters\Layouts\StickerGeometry;
use App\Services\Posters\Layouts\TicketsGeometry;
use App\Services\Posters\Layouts\TransitGeometry;
use LogicException;

/**
 * The layouts a poster can take. Each is a Blade view under posters/layouts
 * that draws one 1080×1350 <svg> from a Poster and a palette, with a geometry
 * class (Layouts\*Geometry) that says where it draws things, for its extras.
 */
final class PosterLayouts
{
    public const DEFAULT = 'sticker';

    /** @var array<string, array{label: string, description: string}> */
    private const LAYOUTS = [
        'sticker' => ['label' => 'Sticker wall', 'description' => 'Flyers, big dates and a sticker'],
        'tickets' => ['label' => 'Ticket stubs', 'description' => 'A stack of tickets, one per night out'],
        'receipt' => ['label' => 'Receipt', 'description' => 'Everything you are getting into, itemised'],
        'marquee' => ['label' => 'Marquee', 'description' => 'Lights, a letterboard and the night\'s bill'],
        'transit' => ['label' => 'Transit map', 'description' => 'Every night out a stop on the line'],
        'polaroid' => ['label' => 'Polaroid wall', 'description' => 'Instant photos, taped up'],
        'mixtape' => ['label' => 'Mixtape', 'description' => 'Every night out a tape in the stack'],
        'lineup' => ['label' => 'Lineup', 'description' => 'A festival bill, biggest name first'],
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

    /**
     * Where a layout draws things for a poster: its places for extras, the
     * zones they must leave clear and its animated parts.
     */
    public static function geometry(string $key, Poster $poster): LayoutGeometry
    {
        return match ($key = self::has($key) ? $key : self::DEFAULT) {
            'sticker' => new StickerGeometry($poster),
            'tickets' => new TicketsGeometry($poster),
            'receipt' => new ReceiptGeometry($poster),
            'marquee' => new MarqueeGeometry($poster),
            'transit' => new TransitGeometry($poster),
            'polaroid' => new PolaroidGeometry($poster),
            'mixtape' => new MixtapeGeometry($poster),
            'lineup' => new LineupGeometry($poster),
            default => throw new LogicException("No geometry for layout $key"),
        };
    }

    /**
     * The extras a layout draws for a poster with these sets on. The seed is
     * the poster's own (its file name, its events, the layout), so the same
     * poster always gets the same animals in the same places.
     *
     * @param array<int, string> $sets
     */
    public static function extras(string $key, Poster $poster, array $sets, LayoutGeometry $geometry): ExtrasPlan
    {
        if ($sets === []) {
            return new ExtrasPlan();
        }
        $seed = $poster->filename.'|'.implode(',', array_column($poster->featured, 'id')).'|'.$key;

        return (new ExtrasPlanner())->plan($sets, $geometry, $seed);
    }
}
