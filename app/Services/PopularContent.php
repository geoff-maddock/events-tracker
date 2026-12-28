<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\Event;
use App\Models\Tag;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The site's popularity ranking, shared by the onboarding picker and the
 * weekly digest's Essential Events fallback (#2102), so there is one
 * definition of "popular" rather than one per caller.
 */
class PopularContent
{
    /** an artist or venue with no event for this long has gone quiet and isn't suggested */
    private const QUIET_AFTER_MONTHS = 12;

    /**
     * Upcoming, uncancelled events the viewer can see, most attendees first.
     *
     * Not via Event::future(): that scope orders by date first, so an attendee
     * ordering after it only broke ties between same-time events. A short run
     * counts until its last showing, and as before $before by its next one.
     *
     * @return Collection<int, Event>
     */
    public function events(?User $viewer, int $limit, ?Carbon $before = null): Collection
    {
        return Event::query()
            ->when(
                $before,
                fn ($q) => $q->occurringBetween(Carbon::today()->startOfDay(), $before->copy()->subSecond()),
                fn ($q) => $q->occurringBetween(Carbon::today()->startOfDay())
            )
            ->whereNull('cancelled_at')
            ->visible($viewer)
            ->withCount('attendees')
            ->with(['venue', 'eventType', 'series'])
            ->orderByDesc('attendees_count')
            ->orderByNextStart(Carbon::today()->startOfDay())
            ->limit($limit)
            ->get();
    }

    /**
     * Active entities by follows plus events, of those with a public event in the
     * last year or coming up. The ranking counts every event ever, so without
     * that a closed venue still marked Active stayed near the top (#2631).
     *
     * @return Collection<int, Entity>
     */
    public function entities(int $limit): Collection
    {
        return Entity::query()
            ->active()
            ->whereHas('events', fn ($q) => $q
                ->where(Event::visibleTo(null))
                ->whereNull('events.cancelled_at')
                ->where('events.last_start_at', '>=', Carbon::now()->subMonths(self::QUIET_AFTER_MONTHS)))
            ->withCount(['follows', 'events'])
            ->with(['photos', 'entityType'])
            ->orderByDesc(DB::raw('follows_count + events_count'))
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    /**
     * Tags by events plus follows.
     *
     * @return Collection<int, Tag>
     */
    public function tags(int $limit): Collection
    {
        return Tag::query()
            ->withCount(['events', 'follows'])
            ->orderByDesc(DB::raw('events_count + follows_count'))
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }
}
