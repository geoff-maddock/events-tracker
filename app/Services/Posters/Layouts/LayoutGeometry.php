<?php

namespace App\Services\Posters\Layouts;

use App\Services\Posters\Extras\Place;
use App\Services\Posters\Extras\Rect;

/**
 * Where a layout draws things: the places extras can go, the zones they must
 * leave clear (words) or may only nick (flyer photos), and each animated part's
 * class and delay, so the layout and its extras move together.
 */
interface LayoutGeometry
{
    /** @return list<Place> */
    public function places(): array;

    /** @return list<Rect> */
    public function wordZones(): array;

    /** @return list<Rect> */
    public function photoZones(): array;

    /** @return array<string, array{class: string, delay: float}> */
    public function parts(): array;
}
