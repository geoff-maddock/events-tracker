<?php

namespace App\Http\Controllers;

use App\Enums\EventTimeWindow;
use App\Models\Entity;
use App\Models\Event;
use App\Rules\VisibleEntity;
use App\Services\PendingActions;
use App\Services\PopularContent;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The page the site's Instagram bio link opens (#2580): pick artists and venues
 * to follow, then today's events and the weekend's. Made for a phone and for
 * someone who has never seen the site.
 */
class InstagramLandingController extends Controller
{
    /** how many artists and venues are offered; the first few show, the rest open on a tap */
    private const PICKS = 24;

    /** events listed per day before the link to the whole day */
    private const EVENTS_PER_DAY = 6;

    private const TIMEZONE = 'America/New_York';

    public function show(PopularContent $popular): View
    {
        $today = CarbonImmutable::now(self::TIMEZONE)->startOfDay();
        $weekend = $this->weekend($today);

        return view('pages.instagram-tw', [
            'picks' => $this->picks($popular),
            'days' => $this->days($today, 1),
            'weekendDays' => $this->days($weekend['from'], $weekend['days']),
            'weekendLabel' => $weekend['label'],
            'perDay' => self::EVENTS_PER_DAY,
        ]);
    }

    /**
     * Follow the picked pages. A guest's picks are remembered and followed once
     * they have an account and a verified email, like any guest follow (#2578).
     */
    public function follow(Request $request, PendingActions $pending): RedirectResponse
    {
        $validated = $request->validate([
            'entities' => ['required', 'array', 'max:'.self::PICKS],
            'entities.*' => ['integer', new VisibleEntity()],
        ], [
            'entities.required' => 'Pick at least one artist or venue to follow.',
        ]);

        $landing = route('instagram.landing', absolute: false);

        if (!$pending->rememberFollows($request, array_map('intval', $validated['entities']), $landing)) {
            return redirect()->to($landing);
        }

        if (null === $this->user) {
            // most people from Instagram are new here; the page links to sign in
            return redirect()->route('register');
        }

        return $pending->complete($request, $this->user) ?? redirect()->to($landing);
    }

    /**
     * The rest of the weekend after today, so no day is on the page twice; on a
     * Sunday that is the next one.
     *
     * @return array{from: CarbonImmutable, days: int, label: string}
     */
    private function weekend(CarbonImmutable $today): array
    {
        $isSunday = $today->isSunday();
        // from noon: the window's own "before 3am is still last night" doesn't apply to a list by day
        $from = $isSunday ? $today->addDay() : $today;
        $friday = CarbonImmutable::parse(EventTimeWindow::ThisWeekend->range($from->setTime(12, 0))['start'], self::TIMEZONE)->startOfDay();
        $first = $friday->greaterThan($today) ? $friday : $today->addDay();

        return [
            'from' => $first,
            'days' => (int) $first->diffInDays($friday->addDays(3)),
            'label' => $isSunday ? 'Next weekend' : 'This weekend',
        ];
    }

    /**
     * @return array<string, Collection<int, Event>> the day's events by Y-m-d, days with none included
     */
    private function days(CarbonImmutable $first, int $count): array
    {
        $events = Event::cardsByDay($first->format('Y-m-d'), $count, $this->user);
        $days = [];

        for ($offset = 0; $offset < $count; $offset++) {
            $key = $first->addDays($offset)->format('Y-m-d');
            $days[$key] = $events->get($key, collect());
        }

        return $days;
    }

    /**
     * The most popular artists and venues, without those a member follows already.
     * The ranking counts every follow and event, so its ids are kept for an hour.
     *
     * @return Collection<int, Entity>
     */
    private function picks(PopularContent $popular): Collection
    {
        $ids = Cache::remember(
            'instagram-landing-picks',
            Carbon::now()->addHour(),
            fn (): array => $popular->entities(self::PICKS)->pluck('id')->all()
        );

        $followed = $this->user?->getFollowingEntities()->pluck('entities.id')->all() ?? [];

        return Entity::query()
            ->whereKey(array_diff($ids, $followed))
            ->with(['photos', 'entityType'])
            ->get()
            ->sortBy(fn (Entity $entity) => array_search($entity->id, $ids, true))
            ->values();
    }
}
