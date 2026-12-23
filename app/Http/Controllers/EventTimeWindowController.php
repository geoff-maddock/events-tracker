<?php

namespace App\Http\Controllers;

use App\Enums\EventTimeWindow;
use App\Models\Entity;
use App\Models\Event;
use App\Models\Tag;
use App\Services\EventTimeWindowStats;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Stable, crawlable time-window landing pages: /events/tonight,
 * /events/this-weekend, /events/this-week. An optional ?tag={slug} narrows
 * the window to one tag (the drill-down pills); those variants are
 * noindexed via SeoMeta::NOINDEX_PARAMS and canonicalize to the clean path.
 *
 * Deliberately does NOT use ListParameterSessionStore / ListEntityResultBuilder
 * — these pages must render the same content for every visitor and must not
 * inherit session filter/sort/tab state from the main /events listing.
 */
class EventTimeWindowController extends Controller
{
    public function show(Request $request, string $window, EventTimeWindowStats $stats): View
    {
        $timeWindow = EventTimeWindow::tryFrom($window) ?? abort(404);

        $range = $timeWindow->range();

        $activeTag = $this->activeTag($request);

        $inWindow = Event::query()
            ->visible($this->user)
            ->between($range['start'], $range['end'])
            ->when($activeTag, function ($query) use ($activeTag) {
                $query->whereHas('tags', function ($q) use ($activeTag) {
                    $q->where('tags.id', $activeTag->id);
                });
            });

        $playable = (clone $inWindow)->reorder()
            ->whereHas('entities', fn ($query) => $query->whereIn('entities.id', Entity::query()->playable()->select('entities.id')))
            ->exists();

        $events = $inWindow
            ->with(EventsController::cardEventEagerLoad($this->user))
            ->orderBy('events.id')
            ->paginate(48);

        if ($activeTag) {
            $events->appends(['tag' => $activeTag->slug]);
        }

        return view('events.time-window-tw', [
            'window' => $timeWindow,
            'events' => $events,
            'stats' => $stats->stats($timeWindow),
            'activeTag' => $activeTag,
            // the page's own list for the audio player, when someone on it has music linked
            'playerQuery' => $playable
                ? array_filter(['source' => 'window', 'window' => $timeWindow->value, 'tag' => $activeTag?->slug])
                : null,
        ]);
    }

    protected function activeTag(Request $request): ?Tag
    {
        $slug = $request->query('tag');

        if (! is_string($slug) || $slug === '') {
            return null;
        }

        return Tag::where('slug', $slug)->first() ?? abort(404);
    }
}
