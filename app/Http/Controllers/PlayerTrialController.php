<?php

namespace App\Http\Controllers;

use App\Models\Entity;
use App\Models\Link;
use App\Services\Embeds\OembedExtractor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Trial of a player that keeps playing across page changes (#2607, phase 0).
 *
 * A handful of plain pages, off unless config('player.trial') is set. The bar
 * itself is resources/assets/js/player-trial.js.
 */
class PlayerTrialController extends Controller
{
    public const PAGES = 4;

    public const BANDCAMP_RELEASES = 3;

    /**
     * Played when none of the site's own links could be read. The browser loads
     * the embed itself, so whether Bandcamp serves our server doesn't matter.
     */
    public const BANDCAMP_FALLBACK = [
        'provider' => 'bandcamp',
        'url' => 'https://kwata.bandcamp.com/album/give-u-space',
        'src' => 'https://bandcamp.com/EmbeddedPlayer/v=2/album=1450821438/size=large/tracklist=false/artwork=small/transparent=true/',
        'title' => 'Give U Space',
        'artist' => 'K Wata',
    ];

    public function show(int $page = 1): View
    {
        $this->abortUnlessAvailable($page);

        return view('player.trial-tw', [
            'page' => $page,
            'next' => $page % self::PAGES + 1,
        ]);
    }

    /**
     * A form save, which answers with a redirect as the site's own forms do.
     */
    public function store(int $page): RedirectResponse
    {
        $this->abortUnlessAvailable($page);

        return redirect()->route('player.trial', ['page' => $page % self::PAGES + 1]);
    }

    /**
     * A few Bandcamp releases to play, from links that name an album or track.
     * Bandcamp answers our request for an artist's front page, which most links
     * are, with a 403; it does serve the release pages.
     */
    public function bandcamp(OembedExtractor $extractor): JsonResponse
    {
        $this->abortUnlessAvailable(1);

        $links = Link::query()
            ->where(fn (Builder $q) => $q
                ->where('url', 'like', '%bandcamp.com/album/%')
                ->orWhere('url', 'like', '%bandcamp.com/track/%'))
            ->whereHas('entities')
            ->with('entities')
            ->latest('id')
            ->take(self::BANDCAMP_RELEASES * 3)
            ->get();

        $sources = [];

        foreach ($links as $link) {
            $source = $extractor->getSourcesForUrl((string) $link->url)[0] ?? null;

            if ($source !== null) {
                /** @var Entity|null $entity */
                $entity = $link->entities->first();
                $sources[] = $source + ['artist' => $entity?->name];
            }

            if (count($sources) >= self::BANDCAMP_RELEASES) {
                break;
            }
        }

        return response()->json([
            'links' => $links->count(),
            'readable' => count($sources),
            'sources' => $sources ?: [self::BANDCAMP_FALLBACK],
        ]);
    }

    private function abortUnlessAvailable(int $page): void
    {
        abort_unless((bool) config('player.trial') && $page >= 1 && $page <= self::PAGES, 404);
    }
}
