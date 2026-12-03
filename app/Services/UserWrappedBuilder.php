<?php

namespace App\Services;

use App\Models\Action;
use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\ResponseType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Computes a user's Wrapped for a year (#2507): an ordered list of story
 * cards built from the shows they marked as attending and what they added to
 * the site. UserWrappedService stores the result; nothing here writes.
 *
 * Everything is counted as the Wrapped's owner sees the site: events through
 * visible($owner), entities without the unlisted ones unless the owner is an
 * admin, whoever happens to be running the build.
 *
 * A card is only in the list when the user has something for it. With fewer
 * than MIN_SHOWS attended shows the attendance cards give way to one short
 * "quiet year" card.
 *
 * Dates: events.start_at and event_showings.start_at are naive Pittsburgh
 * wall-clock values (see EventTime), so a show's night is the date as stored.
 * activities.created_at is written in the app timezone, a fixed UTC-5, and is
 * moved to real local time for the editing-hours card.
 */
class UserWrappedBuilder
{
    /** Bumped when the payload's shape changes, so stored ones are rebuilt. */
    public const VERSION = 1;

    /** Fewer attended shows than this and the year gets the short version. */
    public const MIN_SHOWS = 3;

    /** Fewer edits than this say nothing about when someone edits. */
    private const MIN_EDITS = 20;

    /** A day of listings only counts as a spike from this many. */
    private const MIN_SPIKE = 200;

    private const NUMBER_WORDS = [1 => 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten'];

    private User $user;

    private int $year;

    private CarbonImmutable $now;

    /** Whether unlisted entities are left out, as they are for the owner. */
    private bool $hideUnlisted;

    /**
     * @return array<string, mixed>
     */
    public function build(User $user, int $year, ?CarbonImmutable $now = null): array
    {
        $this->user = $user;
        $this->year = $year;
        $this->now = $now ?? CarbonImmutable::now(EventTime::ZONE);
        $this->hideUnlisted = !$user->isAdmin();

        $attended = $this->attendedEvents();
        // one row per night of an attended show: [event id, 'Y-m-d', 'Y-m-d H:i:s']
        $nights = $this->occurrences($attended);
        $yearNights = $nights->filter(fn (array $night) => $this->yearOf($night['date']) === $year)->values();
        $events = $this->detailed($yearNights->pluck('event')->unique()->values());
        $count = $events->count();

        $contributions = $this->contributions($events);
        $spike = $this->spike();
        $full = $count >= self::MIN_SHOWS;

        $shows = $this->showsCard($nights, $yearNights, $count);
        $nightsCard = $this->nightsCard($yearNights);
        $venues = $this->venuesCard($events, $attended, $nights);
        $genres = $this->genresCard($events);
        $act = $this->actCard($events);
        $built = $this->builtCard($contributions, $spike, $count);
        $spikeCard = $this->spikeCard($spike);

        $cards = [$this->introCard($events, $contributions)];

        if ($full) {
            $cards[] = $shows;
            $cards[] = $nightsCard;
            $cards[] = $this->busiestCard($yearNights, $events);
            $cards[] = $venues;
            $cards[] = $genres;
            $cards[] = $act;
            $cards[] = $this->weekCard($yearNights);
        } elseif ($count > 0) {
            $cards[] = $this->quietCard($events, $yearNights);
        }

        $cards[] = $built;
        $cards[] = $spikeCard;
        $cards[] = $this->clockCard($spike);
        $cards[] = $this->aheadCard($yearNights, $events);
        $cards[] = $this->summaryCard($count, $full, $nightsCard, $venues, $genres, $act, $built, $spikeCard);

        return [
            'version' => self::VERSION,
            'year' => $year,
            'name' => (string) $user->name,
            'shows' => $count,
            'through' => $this->now->format('M j, Y'),
            'flyers' => $this->flyers($events),
            'cards' => array_values(array_filter($cards)),
        ];
    }

    /**
     * Whether the user marked a show with a night in the year as attending,
     * without building anything: what decides whether a Wrapped is offered.
     */
    public function hasAttended(User $user, int $year): bool
    {
        return $this->attendedQuery($user)
            ->occurringBetween($year.'-01-01 00:00:00', $year.'-12-31 23:59:59')
            ->exists();
    }

    /**
     * The years in which the user has an attended show, newest first. Read
     * off the first and last dates, so it stays one small query on a profile.
     *
     * @return list<int>
     */
    public function attendedYears(User $user): array
    {
        $years = [];
        $spans = $this->attendedQuery($user)
            ->whereNotNull('start_at')
            ->selectRaw('DISTINCT YEAR(events.start_at) as first_year, YEAR(events.last_start_at) as last_year')
            ->toBase()
            ->get();

        foreach ($spans as $span) {
            foreach (range((int) $span->first_year, max((int) $span->first_year, (int) $span->last_year)) as $year) {
                $years[$year] = true;
            }
        }

        krsort($years);

        return array_keys($years);
    }

    /**
     * A few flyers of the year's attended shows, to sit behind the prompt.
     *
     * @return list<string>
     */
    public function promptFlyers(User $user, int $year, int $limit = 8): array
    {
        return $this->attendedQuery($user)
            ->occurringBetween($year.'-01-01 00:00:00', $year.'-12-31 23:59:59')
            ->whereHas('photos', fn ($photos) => $photos->where('photos.is_primary', 1))
            ->with('photos')
            ->latest('start_at')
            ->limit($limit)
            ->get()
            ->map(fn (Event $event) => $event->getPrimaryPhotoThumbnailPath())
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<Event>
     */
    private function attendedQuery(User $user): \Illuminate\Database\Eloquent\Builder
    {
        return Event::query()
            ->visible($user)
            ->whereHas('eventResponses', fn ($responses) => $responses
                ->where('user_id', $user->id)
                ->where('response_type_id', ResponseType::ATTENDING));
    }

    /**
     * Every show the user marked as attending, of any year, with just the
     * columns the counts need.
     *
     * @return Collection<int, Event>
     */
    private function attendedEvents(): Collection
    {
        return $this->attendedQuery($this->user)
            ->whereNotNull('start_at')
            ->with('showings')
            ->get(['id', 'start_at', 'end_at', 'door_at', 'last_start_at', 'venue_id', 'created_by'])
            ->toBase();
    }

    /**
     * @param Collection<int, Event> $events
     *
     * @return Collection<int, array{event: int, date: string, at: string}>
     */
    private function occurrences(Collection $events): Collection
    {
        // the stored strings, not Event::occurrences(): the wall-clock digits are
        // all that is needed, and a long-time member has thousands of these
        $nights = [];
        foreach ($events as $event) {
            $starts = [(string) $event->getRawOriginal('start_at')];
            if ($event->isMultiDate()) {
                foreach ($event->showings as $showing) {
                    $starts[] = (string) $showing->getRawOriginal('start_at');
                }
            }
            // one night per date: a matinee and an evening showing are still one show that day
            sort($starts);
            $dates = [];
            foreach ($starts as $at) {
                $date = substr($at, 0, 10);
                if (!isset($dates[$date])) {
                    $dates[$date] = true;
                    $nights[] = ['event' => (int) $event->id, 'date' => $date, 'at' => substr($at, 0, 19)];
                }
            }
        }

        return collect($nights)->sortBy('at')->values();
    }

    /**
     * The year's shows with what the cards show of them.
     *
     * @param Collection<int, int> $ids
     *
     * @return Collection<int, Event>
     */
    private function detailed(Collection $ids): Collection
    {
        if ($ids->isEmpty()) {
            return collect();
        }

        // only the primary photo of anything is shown
        $primary = fn ($photos) => $photos->where('photos.is_primary', 1);

        return Event::query()
            ->whereKey($ids->all())
            ->with([
                'photos' => $primary,
                'tags',
                'venue' => fn ($venue) => $venue->select('id', 'name', 'entity_status_id'),
                'venue.photos' => $primary,
                'venue.locations',
                'entities' => fn ($entities) => $entities->select('entities.id', 'entities.name', 'entities.entity_status_id'),
                'entities.photos' => $primary,
                'entities.roles',
            ])
            ->orderBy('start_at')
            ->get(['id', 'name', 'start_at', 'venue_id', 'promoter_id', 'created_by'])
            ->keyBy('id')
            ->toBase();
    }

    // ---------------------------------------------------------------- cards

    /**
     * @param Collection<int, Event> $events
     * @param array<string, int>     $contributions
     *
     * @return array<string, mixed>
     */
    private function introCard(Collection $events, array $contributions): array
    {
        $parts = [];
        if ($events->isNotEmpty()) {
            $parts[] = 'Every show you said you\'d be at';
        }
        if (($contributions['listings'] ?? 0) > 0) {
            $parts[] = $parts ? 'every flyer you typed in' : 'Every flyer you typed in';
        }
        $parts[] = $parts ? 'every night out' : 'Your year';

        return [
            'type' => 'intro',
            'label' => $this->user->name.', your year on Arcane City',
            'lede' => implode(', ', $parts).'.',
        ];
    }

    /**
     * @param Collection<int, array{event: int, date: string, at: string}> $nights     every year
     * @param Collection<int, array{event: int, date: string, at: string}> $yearNights
     *
     * @return array<string, mixed>
     */
    private function showsCard(Collection $nights, Collection $yearNights, int $count): array
    {
        // an event counts once for each year it has a night in
        $years = $nights
            ->groupBy(fn (array $night) => $this->yearOf($night['date']))
            ->map(fn (Collection $group) => $group->pluck('event')->unique()->count())
            ->filter(fn (int $n, int $year) => $year <= $this->year)
            ->sortKeys();

        $nowAt = $this->now->format('Y-m-d H:i:s');
        $toGo = $yearNights->filter(fn (array $night) => $night['at'] >= $nowAt)->pluck('event')->unique()->count();
        $earlier = $years->except([$this->year]);
        $first = (int) $years->keys()->first();

        $lede = [];
        if ($toGo > 0 && $toGo < $count) {
            $lede[] = sprintf('%s down, %s to go.', number_format($count - $toGo), number_format($toGo));
        }
        if ($first < $this->year) {
            $lede[] = sprintf('%s on Arcane City since %d.', number_format($years->sum()), $first);
        } else {
            $lede[] = 'Your first year on the list.';
        }

        $filled = [];
        if ($earlier->isNotEmpty()) {
            for ($year = $first; $year <= $this->year; ++$year) {
                $filled[] = [$year, (int) $years->get($year, 0)];
            }
        }

        return [
            'type' => 'shows',
            'label' => 'You marked',
            'count' => $count,
            'title' => 1 === $count ? 'show this year' : 'shows this year',
            'lede' => implode(' ', $lede),
            'years' => $filled,
            'record' => $earlier->isNotEmpty() && $count > $earlier->max(),
        ];
    }

    /**
     * @param Collection<int, array{event: int, date: string, at: string}> $yearNights
     *
     * @return array<string, mixed>|null
     */
    private function nightsCard(Collection $yearNights): ?array
    {
        $days = $yearNights->countBy('date')->sortKeys();
        if ($days->isEmpty()) {
            return null;
        }

        // the longest run of consecutive nights
        $best = $run = [];
        $previous = null;
        foreach ($days->keys() as $date) {
            $run = (null !== $previous && CarbonImmutable::parse($previous)->addDay()->format('Y-m-d') === $date)
                ? [...$run, $date]
                : [$date];
            if (count($run) > count($best)) {
                $best = $run;
            }
            $previous = $date;
        }
        $streak = count($best) >= 3 ? $best : [];

        $lede = [];
        $elapsed = $this->daysElapsed();
        $every = (int) round($elapsed / $days->count());
        if ($days->count() * 2 >= $elapsed) {
            $lede[] = 'More nights out than in.';
        } elseif ($every <= 10) {
            $lede[] = sprintf('One night in every %s.', $this->word($every));
        }
        if ($streak) {
            $lede[] = sprintf(
                'Longest run: %s nights straight, %s.',
                $this->word(count($streak)),
                $this->dateRange($streak[0], $streak[count($streak) - 1])
            );
        }

        return [
            'type' => 'nights',
            'label' => 'Nights out',
            'count' => $days->count(),
            'title' => $days->count().' of them',
            'lede' => implode(' ', $lede),
            // 'mmdd' => shows that night
            'days' => $days->mapWithKeys(fn (int $n, string $date) => [substr($date, 5, 2).substr($date, 8, 2) => $n])->all(),
            'streak' => array_map(fn (string $date) => substr($date, 5, 2).substr($date, 8, 2), $streak),
            'leap' => CarbonImmutable::create($this->year, 1, 1)->isLeapYear(),
        ];
    }

    /**
     * @param Collection<int, array{event: int, date: string, at: string}> $yearNights
     * @param Collection<int, Event>                                       $events
     *
     * @return array<string, mixed>|null
     */
    private function busiestCard(Collection $yearNights, Collection $events): ?array
    {
        $days = $yearNights->countBy('date');
        $most = (int) $days->max();
        if ($most < 2) {
            return null;
        }

        $tied = $days->filter(fn (int $n) => $n === $most)->keys()->sort()->values();
        // the latest one that has happened, so the flyers are of a night they remember
        $today = $this->now->format('Y-m-d');
        $shown = $tied->filter(fn (string $date) => $date <= $today)->last() ?? $tied->first();

        $tiedLabels = $tied->map(fn (string $date) => $this->shortDate($date));
        if (1 === $tied->count()) {
            $lede = sprintf('%s. Here\'s how it went.', $this->shortDate($shown));
        } elseif ($tied->count() <= 4) {
            $lede = sprintf('%s times: %s. Here\'s %s.', ucfirst($this->word($tied->count())), $tiedLabels->join(', ', ' and '), $this->shortDate($shown));
        } else {
            $lede = sprintf('%s times. Here\'s %s.', ucfirst($this->word($tied->count())), $this->shortDate($shown));
        }

        return [
            'type' => 'busiest',
            'label' => 1 === $tied->count() ? 'Your busiest night' : 'Your busiest nights',
            'title' => ucfirst($this->word($most)).' shows, one night',
            'lede' => $lede,
            'events' => $yearNights->where('date', $shown)
                ->map(fn (array $night) => $events->get($night['event']))
                ->filter()
                ->take(5)
                ->map(fn (Event $event) => ['name' => (string) $event->name, 'img' => $event->getPrimaryPhotoThumbnailPath()])
                ->values()
                ->all(),
        ];
    }

    /**
     * @param Collection<int, Event>                                       $events   the year's
     * @param Collection<int, Event>                                       $attended every year's
     * @param Collection<int, array{event: int, date: string, at: string}> $nights   every year's
     *
     * @return array<string, mixed>|null
     */
    private function venuesCard(Collection $events, Collection $attended, Collection $nights): ?array
    {
        $byVenue = $events
            ->filter(fn (Event $event) => $this->shown($event->venue))
            ->groupBy('venue_id');
        if ($byVenue->isEmpty()) {
            return null;
        }

        // a venue is new when no earlier year has a night there; only said when there is an earlier year
        $venueOf = $attended->pluck('venue_id', 'id');
        $firstYear = [];
        foreach ($nights as $night) {
            $venueId = $venueOf->get($night['event']);
            $year = $this->yearOf($night['date']);
            if ($venueId && $year < ($firstYear[$venueId] ?? PHP_INT_MAX)) {
                $firstYear[$venueId] = $year;
            }
        }
        $hasHistory = $nights->contains(fn (array $night) => $this->yearOf($night['date']) < $this->year);
        $isNew = fn (int|string $venueId): bool => $hasHistory && ($firstYear[$venueId] ?? 0) === $this->year;
        $newCount = $byVenue->keys()->filter($isNew)->count();

        $top = $byVenue->sortByDesc(fn (Collection $group) => $group->count())->take(5);
        $rows = $top->map(function (Collection $group, int|string $venueId) use ($isNew) {
            /** @var Entity $venue */
            $venue = $group->first()->venue;

            return [
                'name' => (string) $venue->name,
                'count' => $group->count(),
                'img' => $venue->getPrimaryPhotoThumbnailPath(),
                'new' => $isNew($venueId),
            ];
        })->values();

        $hoods = $events
            ->map(fn (Event $event) => $this->shown($event->venue) ? $this->neighbourhood($event->venue) : null)
            ->filter()
            ->countBy()
            ->sortDesc()
            ->take(4);

        $lede = [];
        if ($newCount > 0) {
            $lede[] = sprintf('%s new to you.', ucfirst($this->word($newCount)));
            $newTop = $rows->firstWhere('new', true);
            if ($newTop) {
                $lede[] = sprintf('%s was one, and it made your top %s.', $newTop['name'], $this->word($rows->count()));
            }
        } elseif ($byVenue->count() > 1) {
            $lede[] = sprintf('%s saw you most.', $rows[0]['name']);
        }

        $foot = null;
        if ($hoods->isNotEmpty()) {
            $rest = $hoods->slice(1)->map(fn (int $n, string $hood) => $hood.' '.$n)->values();
            $foot = [
                'before' => $hoods->keys()->first().' got ',
                'hl' => (string) $hoods->first(),
                'after' => ' of your shows.'.($rest->isNotEmpty() ? ' '.$rest->join(', ').'.' : ''),
            ];
        }

        return [
            'type' => 'venues',
            'label' => 'Where you went',
            'count' => $byVenue->count(),
            'title' => 1 === $byVenue->count() ? 'One room' : $byVenue->count().' rooms',
            'lede' => implode(' ', $lede),
            'venues' => $rows->all(),
            'new_label' => 'New in '.substr((string) $this->year, 2),
            'foot' => $foot,
        ];
    }

    /**
     * @param Collection<int, Event> $events
     *
     * @return array<string, mixed>|null
     */
    private function genresCard(Collection $events): ?array
    {
        $tags = $events->flatMap(fn (Event $event) => $event->tags->pluck('name'))->countBy()->sortDesc();
        if ($tags->isEmpty()) {
            return null;
        }

        $top = (string) $tags->keys()->first();

        return [
            'type' => 'genres',
            'label' => 'What you heard',
            'count' => $tags->count(),
            'title' => 1 === $tags->count() ? 'One genre' : $tags->count().' genres',
            'lede' => sprintf('%s was on %s of your shows.', $top, number_format((int) $tags->first())),
            'tags' => $tags->take(14)->map(fn (int $n, string $name) => [$name, $n])->values()->all(),
        ];
    }

    /**
     * The act on the most attended bills: not the show's own venue or
     * promoter, and not the user's own project, which gets a line of its own.
     *
     * @param Collection<int, Event> $events
     *
     * @return array<string, mixed>|null
     */
    private function actCard(Collection $events): ?array
    {
        $own = DB::table('entity_owners')->where('user_id', $this->user->id)->pluck('entity_id')->flip();

        /** @var array<int, array{entity: Entity, events: list<Event>}> $acts */
        $acts = [];
        foreach ($events as $event) {
            foreach ($event->entities as $entity) {
                if ((int) $entity->id === (int) $event->venue_id || (int) $entity->id === (int) $event->promoter_id) {
                    continue;
                }
                if (!$this->shown($entity) || $entity->isVenueOnly()) {
                    continue;
                }
                $acts[$entity->id] ??= ['entity' => $entity, 'events' => []];
                $acts[$entity->id]['events'][] = $event;
            }
        }

        $ranked = collect($acts)->sortByDesc(fn (array $act) => count($act['events']));
        $mine = $ranked->first(fn (array $act) => $own->has($act['entity']->id));
        $others = $ranked->reject(fn (array $act) => $own->has($act['entity']->id))
            ->filter(fn (array $act) => count($act['events']) >= 2)
            ->values();

        $top = $others->first();
        if (!$top) {
            return null;
        }

        /** @var Entity $entity */
        $entity = $top['entity'];
        $played = collect($top['events'])->sortBy(fn (Event $event) => $event->start_at->getTimestamp())->values();
        $places = $played->filter(fn (Event $event) => $this->shown($event->venue))->unique('venue_id')->values();

        if ($places->count() > 1) {
            $first = $played->first(fn (Event $event) => $this->shown($event->venue));
            $last = $played->last(fn (Event $event) => $this->shown($event->venue));
            $lede = sprintf(
                'At %s different places, from %s in %s to %s in %s.',
                $this->word($places->count()),
                $first->venue->name,
                $first->start_at->format('F'),
                $last->venue->name,
                $last->start_at->format('F')
            );
        } elseif (1 === $places->count()) {
            $lede = sprintf('Every time at %s.', $places->first()->venue->name);
        } else {
            $lede = sprintf('On %s of the bills you went to.', $this->word($played->count()));
        }

        return [
            'type' => 'act',
            'label' => 'Your most-seen act',
            'name' => (string) $entity->name,
            'count' => $played->count(),
            'img' => $entity->getPrimaryPhotoPath(),
            'thumb' => $entity->getPrimaryPhotoThumbnailPath(),
            'lede' => $lede,
            'runners' => $others->slice(1, 5)->map(fn (array $act) => [
                'name' => (string) $act['entity']->name,
                'count' => count($act['events']),
                'img' => $act['entity']->getPrimaryPhotoThumbnailPath(),
            ])->values()->all(),
            'me' => $mine ? [
                'text' => sprintf(
                    'And you were on the bill %s as %s.',
                    1 === count($mine['events']) ? 'once' : $this->word(count($mine['events'])).' times',
                    $mine['entity']->name
                ),
                'img' => $mine['entity']->getPrimaryPhotoThumbnailPath(),
            ] : null,
        ];
    }

    /**
     * @param Collection<int, array{event: int, date: string, at: string}> $yearNights
     *
     * @return array<string, mixed>|null
     */
    private function weekCard(Collection $yearNights): ?array
    {
        if ($yearNights->isEmpty()) {
            return null;
        }

        $names = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $counts = array_fill(0, 7, 0);
        $hours = [];
        foreach ($yearNights as $night) {
            $at = CarbonImmutable::parse($night['at']);
            ++$counts[$at->dayOfWeekIso - 1];
            $hours[$at->hour] = ($hours[$at->hour] ?? 0) + 1;
        }

        $ranked = $counts;
        arsort($ranked);
        $order = array_keys($ranked);
        $long = fn (int $day): string => CarbonImmutable::create(2024, 1, 1 + $day)->format('l');

        $lede = sprintf('%d %s', $counts[$order[0]], $long($order[0]).(1 === $counts[$order[0]] ? '' : 's'));
        if ($counts[$order[1]] > 0) {
            $lede .= sprintf(' and %d %s', $counts[$order[1]], $long($order[1]).(1 === $counts[$order[1]] ? '' : 's'));
        }
        $lede .= '.';
        $quiet = array_keys(array_filter($counts, fn (int $n) => $n * 10 <= $counts[$order[0]]));
        if ($quiet && count($quiet) <= 3) {
            $lede .= sprintf(' %s barely got a look.', collect($quiet)->map(fn (int $day) => $long($day).'s')->join(', ', ' and '));
        }

        arsort($hours);
        $usual = (int) array_key_first($hours);

        return [
            'type' => 'week',
            'label' => 'When you went',
            'title' => $long($order[0]).' people',
            'lede' => $lede,
            'days' => array_map(fn (int $day) => [$names[$day], $counts[$day]], range(0, 6)),
            'top' => $order[0],
            'usual' => $this->hourLabel($usual),
        ];
    }

    /**
     * The short version for a year with one or two shows.
     *
     * @param Collection<int, Event>                                       $events
     * @param Collection<int, array{event: int, date: string, at: string}> $yearNights
     *
     * @return array<string, mixed>
     */
    private function quietCard(Collection $events, Collection $yearNights): array
    {
        $nowAt = $this->now->format('Y-m-d H:i:s');
        $coming = $yearNights->contains(fn (array $night) => $night['at'] >= $nowAt);

        return [
            'type' => 'quiet',
            'label' => 'You marked',
            'title' => sprintf('%s %s', ucfirst($this->word($events->count())), 1 === $events->count() ? 'show' : 'shows'),
            'lede' => 'Not much this year.'.($coming ? ' Here\'s what\'s coming up.' : ''),
            'events' => $events->take(5)->map(fn (Event $event) => [
                'date' => $event->start_at->format('M j'),
                'name' => (string) $event->name,
                'img' => $event->getPrimaryPhotoThumbnailPath(),
            ])->values()->all(),
        ];
    }

    /**
     * @param array<string, int>        $contributions
     * @param array<string, mixed>|null $spike
     *
     * @return array<string, mixed>|null
     */
    private function builtCard(array $contributions, ?array $spike, int $count): ?array
    {
        $listings = $contributions['listings'] - ($spike['total'] ?? 0);
        $stats = array_values(array_filter([
            [$listings, $spike ? 'new listings, not counting '.$spike['name'] : 'new listings'],
            [$contributions['entities'], 'artists, venues and crews added'],
            [$contributions['instagram'], 'Instagram posts sent'],
            [$contributions['discord'], 'Discord posts sent'],
            [$contributions['series'], 'series started'],
            [$contributions['details'], 'links and contacts added'],
        ], fn (array $stat) => $stat[0] > 0));

        if (!$stats) {
            return null;
        }

        $self = $contributions['self_listed'];
        $builtIt = $count >= self::MIN_SHOWS && $self * 2 >= $count;

        return [
            'type' => 'built',
            'label' => 'What you gave back',
            'title' => $builtIt ? 'You built the map' : 'You pitched in',
            'lede' => $builtIt
                ? sprintf('%s of the %s shows you went to, you listed yourself.', number_format($self), number_format($count))
                : 'What you added to Arcane City this year.',
            'stats' => $stats,
            'listings' => $listings,
            'flyers' => $this->listedFlyers(),
        ];
    }

    /**
     * @param array<string, mixed>|null $spike
     *
     * @return array<string, mixed>|null
     */
    private function spikeCard(?array $spike): ?array
    {
        if (!$spike) {
            return null;
        }

        $archive = null !== $spike['oldest'] && $spike['oldest'] <= $this->year - 2;

        return [
            'type' => 'spike',
            'label' => $this->dateRange($spike['from'], $spike['to']),
            'title' => ucfirst($spike['name']),
            'count' => $spike['total'],
            'lede' => $archive
                ? sprintf('shows from the past brought back, going all the way to %d.', $spike['oldest'])
                : sprintf('listings added in %s.', 1 === count($spike['days']) ? 'one day' : $this->word(count($spike['days'])).' days'),
            'days' => array_map(fn (array $day) => [$this->shortDate($day[0]), $day[1]], $spike['days']),
            'dig' => $archive ? ['from' => $this->year, 'to' => $spike['oldest']] : null,
            'stat' => $archive ? 'shows rescued' : 'listings in one go',
        ];
    }

    /**
     * When the user edits: creates, updates and deletes by local hour and
     * weekday, leaving out the days of a bulk import.
     *
     * @param array<string, mixed>|null $spike
     *
     * @return array<string, mixed>|null
     */
    private function clockCard(?array $spike): ?array
    {
        $rows = $this->activity()
            ->whereIn('action_id', [Action::CREATE, Action::UPDATE, Action::DELETE])
            ->selectRaw('DATE(created_at) as day, HOUR(created_at) as hour, COUNT(*) as total')
            ->groupBy('day', 'hour')
            ->get();

        $skip = array_flip(array_column($spike['days'] ?? [], 0));
        $hours = array_fill(0, 24, 0);
        $weekdays = array_fill(1, 7, 0);
        foreach ($rows as $row) {
            if (isset($skip[$row->day])) {
                continue;
            }
            // stored in the app's fixed UTC-5; an hour later on the wall in daylight-saving months
            $local = CarbonImmutable::parse(sprintf('%s %02d:00:00', $row->day, $row->hour), config('app.timezone'))
                ->setTimezone(EventTime::ZONE);
            $hours[$local->hour] += (int) $row->total;
            $weekdays[$local->dayOfWeekIso] += (int) $row->total;
        }

        $total = array_sum($hours);
        if ($total < self::MIN_EDITS) {
            return null;
        }

        $peak = (int) array_search(max($hours), $hours, true);
        $weekday = CarbonImmutable::create(2024, 1, (int) array_search(max($weekdays), $weekdays, true))->format('l');
        $late = array_sum(array_slice($hours, 0, 5));

        return [
            'type' => 'clock',
            'label' => 'When you edit',
            'title' => $this->editorTitle($peak),
            'lede' => sprintf(
                '%sost of your editing happened around %s, mostly on %ss.',
                $spike ? 'Leave out '.$spike['name'].' and m' : 'M',
                $this->hourLabel($peak),
                $weekday
            ),
            'hours' => $hours,
            'peak' => $peak,
            'peak_label' => $this->hourLabel($peak),
            'foot' => $late > 0 ? ['before' => 'Still, ', 'hl' => number_format($late), 'after' => 1 === $late ? ' edit after midnight.' : ' edits after midnight.'] : null,
        ];
    }

    /**
     * @param Collection<int, array{event: int, date: string, at: string}> $yearNights
     * @param Collection<int, Event>                                       $events
     *
     * @return array<string, mixed>|null
     */
    private function aheadCard(Collection $yearNights, Collection $events): ?array
    {
        $nowAt = $this->now->format('Y-m-d H:i:s');
        $ahead = $yearNights->filter(fn (array $night) => $night['at'] >= $nowAt)->unique('event')->values();
        if ($ahead->isEmpty()) {
            return null;
        }

        return [
            'type' => 'ahead',
            'label' => 'Still on the calendar',
            'title' => 'You\'re not done yet',
            'lede' => sprintf('%s more before New Year\'s.', ucfirst($this->word($ahead->count()))),
            'events' => $ahead->take(7)->map(fn (array $night) => [
                'date' => $this->shortDate($night['date']),
                'name' => (string) $events->get($night['event'])?->name,
                'img' => $events->get($night['event'])?->getPrimaryPhotoThumbnailPath(),
            ])->all(),
        ];
    }

    /**
     * @param array<string, mixed>|null ...$cards
     *
     * @return array<string, mixed>
     */
    private function summaryCard(int $count, bool $full, ?array ...$cards): array
    {
        [$nights, $venues, $genres, $act, $built, $spike] = $cards;

        $stats = [];
        if ($count > 0) {
            $stats[] = [number_format($count), 1 === $count ? 'show' : 'shows'];
        }
        if ($full) {
            if ($nights) {
                $stats[] = [number_format($nights['count']), 1 === $nights['count'] ? 'night out' : 'nights out'];
            }
            if ($venues) {
                $stats[] = [number_format($venues['count']), 1 === $venues['count'] ? 'venue' : 'venues'];
            }
            if ($genres) {
                $stats[] = [number_format($genres['count']), 1 === $genres['count'] ? 'genre' : 'genres'];
            }
            if ($act) {
                $stats[] = [$act['name'], 'most seen'];
            }
        }
        if ($spike) {
            $stats[] = [number_format($spike['count']), $spike['stat']];
        } elseif ($built && $built['listings'] > 0) {
            $stats[] = [number_format($built['listings']), 1 === $built['listings'] ? 'show listed' : 'shows listed'];
        }

        return [
            'type' => 'summary',
            'who' => $this->user->name.', '.$this->year,
            'stats' => array_slice($stats, 0, 6),
            'foot' => sprintf('Counted from your attending list and activity log on arcane.city through %s.', $this->now->format('M j, Y')),
        ];
    }

    // ----------------------------------------------------------------- data

    /**
     * The user's activity log rows of the year.
     */
    private function activity(): \Illuminate\Database\Query\Builder
    {
        return DB::table('activities')
            ->where('user_id', $this->user->id)
            ->where('created_at', '>=', $this->year.'-01-01 00:00:00')
            ->where('created_at', '<', ($this->year + 1).'-01-01 00:00:00');
    }

    /**
     * What the user added, from the activity log.
     *
     * @param Collection<int, Event> $events the year's attended shows
     *
     * @return array<string, int>
     */
    private function contributions(Collection $events): array
    {
        $rows = $this->activity()
            ->whereIn('action_id', [Action::CREATE, Action::INSTAGRAM_POST, Action::DISCORD_POST])
            ->selectRaw('object_table, action_id, COUNT(*) as total')
            ->groupBy('object_table', 'action_id')
            ->get();

        $created = fn (string ...$tables): int => (int) $rows
            ->where('action_id', Action::CREATE)
            ->whereIn('object_table', $tables)
            ->sum('total');

        return [
            'listings' => $created('Event'),
            'entities' => $created('Entity'),
            'series' => $created('Series'),
            'details' => $created('Link', 'Contact', 'Location'),
            'instagram' => (int) $rows->where('action_id', Action::INSTAGRAM_POST)->sum('total'),
            'discord' => (int) $rows->where('action_id', Action::DISCORD_POST)->sum('total'),
            'self_listed' => $events->where('created_by', $this->user->id)->count(),
        ];
    }

    /**
     * A run of days when the user listed far more shows than they usually
     * do, such as a bulk import: its days, total and the oldest show touched.
     *
     * @return array{name: string, from: string, to: string, total: int, days: list<array{0: string, 1: int}>, oldest: int|null}|null
     */
    private function spike(): ?array
    {
        $days = $this->activity()
            ->where('object_table', 'Event')
            ->where('action_id', Action::CREATE)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day')
            ->map(fn ($total) => (int) $total);

        if ($days->isEmpty() || $days->max() < self::MIN_SPIKE) {
            return null;
        }

        $median = (float) $days->median();
        if ($days->max() <= 10 * $median) {
            return null;
        }

        // widen from the biggest day over neighbouring days that are well above normal
        $peak = (string) $days->search($days->max());
        $busy = fn (string $day): bool => $days->get($day, 0) > 3 * $median && $days->get($day, 0) >= self::MIN_SPIKE / 5;
        $from = $to = CarbonImmutable::parse($peak);
        while ($busy($from->subDay()->format('Y-m-d')) && $from->diffInDays($to) < 6) {
            $from = $from->subDay();
        }
        while ($busy($to->addDay()->format('Y-m-d')) && $from->diffInDays($to) < 6) {
            $to = $to->addDay();
        }

        $window = [];
        for ($day = $from; $day <= $to; $day = $day->addDay()) {
            $window[] = [$day->format('Y-m-d'), (int) $days->get($day->format('Y-m-d'), 0)];
        }

        $oldest = Event::query()
            ->visible($this->user)
            ->where('created_by', $this->user->id)
            ->where('created_at', '>=', $from->format('Y-m-d 00:00:00'))
            ->where('created_at', '<', $to->addDay()->format('Y-m-d 00:00:00'))
            ->min('start_at');
        $oldestYear = $oldest ? (int) substr((string) $oldest, 0, 4) : null;

        return [
            'name' => null !== $oldestYear && $oldestYear <= $this->year - 2 ? 'the archive dig' : 'the big upload',
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'total' => array_sum(array_column($window, 1)),
            'days' => $window,
            'oldest' => $oldestYear,
        ];
    }

    /**
     * Flyers of the year's attended shows, for the backgrounds.
     *
     * @param Collection<int, Event> $events
     *
     * @return list<string>
     */
    private function flyers(Collection $events): array
    {
        return $events
            ->map(fn (Event $event) => $event->getPrimaryPhotoThumbnailPath())
            ->filter()
            ->unique()
            ->take(36)
            ->values()
            ->all();
    }

    /**
     * Flyers of shows the user listed this year.
     *
     * @return list<string>
     */
    private function listedFlyers(): array
    {
        return Event::query()
            ->visible($this->user)
            ->where('created_by', $this->user->id)
            ->where('created_at', '>=', $this->year.'-01-01 00:00:00')
            ->where('created_at', '<', ($this->year + 1).'-01-01 00:00:00')
            ->whereHas('photos', fn ($photos) => $photos->where('photos.is_primary', 1))
            ->with('photos')
            ->latest('start_at')
            ->limit(18)
            ->get()
            ->map(fn (Event $event) => $event->getPrimaryPhotoThumbnailPath())
            ->filter()
            ->values()
            ->all();
    }

    // -------------------------------------------------------------- helpers

    /**
     * Whether an entity may appear: it loaded, and it isn't an unlisted one
     * the owner can't see (an admin running the build loads those too).
     */
    private function shown(?Entity $entity): bool
    {
        return null !== $entity
            && !($this->hideUnlisted && EntityStatus::UNLISTED === (int) $entity->entity_status_id);
    }

    /**
     * A venue's neighbourhood, unless its address is withheld.
     */
    private function neighbourhood(Entity $venue): ?string
    {
        $location = $venue->getPrimaryLocation();
        if (!$location || $location->isAddressGuarded()) {
            return null;
        }

        return trim((string) $location->neighborhood) ?: null;
    }

    private function yearOf(string $date): int
    {
        return (int) substr($date, 0, 4);
    }

    /**
     * Days of the year so far: all of it once the year is over.
     */
    private function daysElapsed(): int
    {
        $start = CarbonImmutable::create($this->year, 1, 1, 0, 0, 0, EventTime::ZONE);
        if ($this->now->year > $this->year) {
            return $start->daysInYear;
        }

        return max(1, $this->now->dayOfYear);
    }

    private function word(int $n): string
    {
        return self::NUMBER_WORDS[$n] ?? number_format($n);
    }

    private function shortDate(string $date): string
    {
        return CarbonImmutable::parse($date)->format('M j');
    }

    /**
     * "Jan 13 to 18", or "Jan 30 to Feb 2" across a month end.
     */
    private function dateRange(string $from, string $to): string
    {
        $start = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);
        if ($start->equalTo($end)) {
            return $start->format('M j');
        }

        return $start->format('M j').' to '.$end->format($start->month === $end->month ? 'j' : 'M j');
    }

    private function hourLabel(int $hour): string
    {
        return match ($hour) {
            0 => 'midnight',
            12 => 'noon',
            default => CarbonImmutable::createFromTime($hour)->format('g A'),
        };
    }

    private function editorTitle(int $hour): string
    {
        return match (true) {
            $hour >= 5 && $hour <= 8 => 'Early-bird editor',
            $hour >= 9 && $hour <= 10 => 'Morning curator',
            $hour >= 11 && $hour <= 13 => 'Lunch-hour curator',
            $hour >= 14 && $hour <= 17 => 'Afternoon curator',
            $hour >= 18 && $hour <= 22 => 'After-dinner curator',
            default => 'Night-shift curator',
        };
    }
}
