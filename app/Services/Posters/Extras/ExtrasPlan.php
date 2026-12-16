<?php

namespace App\Services\Posters\Extras;

/**
 * The extras planned into one poster, handed out by part and layer as the
 * layout draws each part.
 */
final class ExtrasPlan
{
    /**
     * @param list<Placement> $placements
     */
    public function __construct(private readonly array $placements = [])
    {
    }

    /**
     * The extras drawn behind or on one part, in plan order.
     *
     * @return list<Placement>
     */
    public function at(string $part, string $layer): array
    {
        return array_values(array_filter(
            $this->placements,
            fn (Placement $p) => $p->place->part === $part && $p->place->layer === $layer,
        ));
    }

    /** @return list<Placement> */
    public function all(): array
    {
        return $this->placements;
    }
}
