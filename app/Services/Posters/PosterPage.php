<?php

namespace App\Services\Posters;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The poster page for any list: the poster in the layout and palette the
 * visitor picked (?layout=, ?palette=), or the palette the list's tags
 * suggest, with any extras they turned on (?deco=fruit,plants).
 */
class PosterPage
{
    public function view(Request $request, Poster $poster, ?string $leadTag = null): View
    {
        $layout = PosterLayouts::has($request->query('layout')) ? (string) $request->query('layout') : PosterLayouts::DEFAULT;
        $suggested = PosterPalettes::forTags(array_values(array_filter([$leadTag, ...$poster->tags])));
        $palette = PosterPalettes::has($request->query('palette')) ? (string) $request->query('palette') : $suggested;

        return view('posters.show-tw', [
            'poster' => $poster,
            'layout' => $layout,
            'layouts' => PosterLayouts::all(),
            'paletteKey' => $palette,
            'palette' => PosterPalettes::get($palette),
            'palettes' => PosterPalettes::all(),
            'suggested' => $suggested,
            'decos' => PosterDecorations::parse($request->query('deco')),
            'decorations' => PosterDecorations::all(),
        ]);
    }
}
