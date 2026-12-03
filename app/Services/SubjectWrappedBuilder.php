<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\ResponseType;
use App\Models\Series;
use App\Services\Concerns\FormatsWrapped;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Wrapped of something that isn't a user (#2521): what its builders
 * share. A builder says which events are the subject's (eventQuery()) and
 * puts the cards in order with its own words; the counting is here.
 *
 * The result is the same whoever asks for it, since it is stored once and
 * shown to everyone allowed: public events only, and no unlisted entity is
 * named or pictured, even when an admin runs the build. Attendance is only
 * ever a total.
 *
 * The cards reuse the pictures of the user Wrapped: a card's `type` names the
 * picture (see resources/assets/js/wrapped.js), and every word on it comes
 * from here. `tone` picks the card's colour when a picture is used twice.
 *
 * Built to stay light for a busy tag or the whole site: the year's events are
 * loaded with a few columns, counts come from the link tables, and photos are
 * only fetched for what is shown.
 */
abstract class SubjectWrappedBuilder
{
    use FormatsWrapped;

    /** Fewer public events than this in the year and there is no Wrapped. */
    public const MIN_EVENTS = 5;

    /** The colour that stands in for the user Wrapped's pink, per kind of subject. */
    private const ACCENTS = ['tag' => '#2ee6a6', 'entity' => '#ff7a1a', 'series' => '#b58cff'];

    /**
     * The year's events, by id: each has a night in the year.
     *
     * @var Collection<int, Event>
     */
    protected Collection $events;

    /**
     * One row per night of the year's events.
     *
     * @var Collection<int, array{event: int, date: string, at: string}>
     */
    protected Collection $nights;

    /** @var array<string, mixed> what was already worked out for this build */
    private array $memo = [];

    /**
     * The subject's events of every year and any visibility.
     *
     * @return Builder<Event>
     */
    abstract protected function eventQuery(): Builder;

    /**
     * @return Builder<Event>
     */
    protected function publicEvents(): Builder
    {
        return $this->eventQuery()->public()->whereNotNull('events.start_at');
    }

    /**
     * Load the year. Every build starts here.
     */
    protected function begin(int $year, ?CarbonImmutable $now = null): void
    {
        $this->year = $year;
        $this->now = $now ?? CarbonImmutable::now(EventTime::ZONE);
        $this->memo = [];

        $events = $this->publicEvents()
            ->occurringBetween($year.'-01-01 00:00:00', $year.'-12-31 23:59:59')
            ->with('showings')
            ->orderBy('events.start_at')
            ->get(['events.id', 'events.name', 'events.start_at', 'events.last_start_at', 'events.venue_id', 'events.promoter_id', 'events.series_id'])
            ->keyBy('id')
            ->toBase();

        $this->nights = $this->occurrences($events)
            ->filter(fn (array $night) => $this->yearOf($night['date']) === $year)
            ->values();
        $this->events = $events->only($this->nights->pluck('event')->unique()->all());
    }

    /**
     * How many public events the subject has in the year, without building
     * anything: what decides whether a Wrapped is offered.
     */
    protected function countIn(int $year): int
    {
        return $this->publicEvents()
            ->occurringBetween($year.'-01-01 00:00:00', $year.'-12-31 23:59:59')
            ->count();
    }

    /**
     * @param array<string, mixed>             $subject type, id, name and page URL
     * @param list<array<string, mixed>|null> $cards
     *
     * @return array<string, mixed>
     */
    protected function payload(int $version, array $subject, array $cards): array
    {
        return [
            'version' => $version,
            'year' => $this->year,
            'name' => $subject['name'],
            'subject' => $subject,
            // each kind of Wrapped has its own accent, and each subject its own take on the tune
            'accent' => self::ACCENTS[$subject['type']] ?? null,
            'seed' => (int) ($subject['id'] ?? 0),
            'shows' => $this->events->count(),
            'through' => $this->now->format('M j, Y'),
            'flyers' => $this->flyers(),
            'cards' => array_values(array_filter($cards)),
        ];
    }

    // ----------------------------------------------------------------- data

    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    protected function once(string $key, \Closure $work): mixed
    {
        if (!array_key_exists($key, $this->memo)) {
            $this->memo[$key] = $work();
        }

        return $this->memo[$key];
    }

    /**
     * Public events per year, up to this one. An event is counted in the year
     * it starts; this year's is the exact count of events with a night in it.
     *
     * @return Collection<int, int>
     */
    protected function perYear(): Collection
    {
        return $this->once('perYear', function () {
            $years = $this->publicEvents()->toBase()
                ->selectRaw('YEAR(events.start_at) as y, COUNT(*) as n')
                ->groupBy('y')
                ->pluck('n', 'y')
                ->mapWithKeys(fn ($n, $y) => [(int) $y => (int) $n])
                ->filter(fn (int $n, int $y) => $y < $this->year);
            $years->put($this->year, $this->events->count());

            return $years->sortKeys();
        });
    }

    /**
     * Whether the subject has a public event from before this year: without
     * one nothing can be called new or a first.
     */
    protected function hasHistory(): bool
    {
        return $this->perYear()->keys()->first() < $this->year;
    }

    /**
     * Thumbnails of the given events' flyers, by event id. Events without a
     * flyer are left out.
     *
     * @param iterable<int, int> $ids
     *
     * @return array<int, string>
     */
    protected function thumbs(iterable $ids): array
    {
        $ids = collect($ids)->unique()->values()->all();
        if (!$ids) {
            return [];
        }

        return Event::query()
            ->whereKey($ids)
            ->with(['photos' => fn ($photos) => $photos->where('photos.is_primary', 1)])
            ->get(['id'])
            ->mapWithKeys(fn (Event $event) => [(int) $event->id => $event->getPrimaryPhotoThumbnailPath()])
            ->filter()
            ->all();
    }

    /**
     * Flyers of the year's events, newest first, for the backgrounds.
     *
     * @return list<string>
     */
    protected function flyers(int $limit = 36): array
    {
        if ($this->events->isEmpty()) {
            return [];
        }

        return Event::query()
            ->whereKey($this->events->keys()->all())
            ->whereHas('photos', fn ($photos) => $photos->where('photos.is_primary', 1))
            ->with(['photos' => fn ($photos) => $photos->where('photos.is_primary', 1)])
            ->latest('start_at')
            ->limit($limit)
            ->get(['id'])
            ->map(fn (Event $event) => $event->getPrimaryPhotoThumbnailPath())
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Entities by id, whoever is asking, without the unlisted ones.
     *
     * @param iterable<int, int|string|null> $ids
     * @param list<string>                   $with
     *
     * @return Collection<int, Entity>
     */
    protected function entities(iterable $ids, array $with = []): Collection
    {
        $ids = collect($ids)->filter()->unique()->values()->all();
        if (!$ids) {
            return collect();
        }

        $relations = [];
        foreach ($with as $relation) {
            $relations[$relation] = 'photos' === $relation
                ? fn ($photos) => $photos->where('photos.is_primary', 1)
                : fn ($query) => $query;
        }

        // withUnlisted() and then our own check: the global scope goes by who is signed in
        return Entity::withUnlisted()
            ->whereKey($ids)
            ->where('entity_status_id', '!=', EntityStatus::UNLISTED)
            ->with($relations)
            ->get()
            ->keyBy('id')
            ->toBase();
    }

    /**
     * Who was on the year's bills: per entity, the ids of the events it was
     * on, most first. Not an event's own venue or promoter, not an entity
     * that is only ever a venue, and not the ones in $except.
     *
     * @param list<int> $except
     *
     * @return Collection<int, non-empty-list<int>>
     */
    protected function bills(array $except = []): Collection
    {
        $all = $this->once('bills', function () {
            $byEntity = [];
            foreach ($this->events->keys()->chunk(1000) as $ids) {
                foreach (DB::table('entity_event')->whereIn('event_id', $ids->all())->get(['entity_id', 'event_id']) as $row) {
                    $event = $this->events->get((int) $row->event_id);
                    if (!$event || (int) $row->entity_id === (int) $event->venue_id || (int) $row->entity_id === (int) $event->promoter_id) {
                        continue;
                    }
                    $byEntity[(int) $row->entity_id][(int) $row->event_id] = true;
                }
            }

            $known = $this->entities(array_keys($byEntity), ['roles']);

            return collect($byEntity)
                ->filter(fn (array $events, int $id) => $known->has($id) && !$known->get($id)->isVenueOnly())
                ->map(fn (array $events) => array_keys($events))
                ->sortByDesc(fn (array $events) => count($events));
        });

        return $all->except($except);
    }

    /**
     * Of the entities on the year's bills, the ones never on one of the
     * subject's public bills before this year. Empty when the subject has no
     * earlier year.
     *
     * @param list<int> $except
     *
     * @return Collection<int, non-empty-list<int>> as bills()
     */
    protected function firstTimers(array $except = []): Collection
    {
        $bills = $this->bills($except);
        if ($bills->isEmpty() || !$this->hasHistory()) {
            return collect();
        }

        $before = DB::table('entity_event')
            ->join('events', 'events.id', '=', 'entity_event.event_id')
            ->whereIn('entity_event.event_id', $this->publicEvents()->select('events.id'))
            ->where('events.start_at', '<', $this->year.'-01-01 00:00:00')
            ->whereIn('entity_event.entity_id', $bills->keys()->all())
            ->distinct()
            ->pluck('entity_event.entity_id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        return $bills->reject(fn (array $events, int $id) => $before->has($id));
    }

    /**
     * Tag names of the year's events with how many carry each, most first.
     *
     * @param list<int> $except tag ids left out
     *
     * @return Collection<string, int>
     */
    protected function tagCounts(array $except = []): Collection
    {
        $counts = [];
        foreach ($this->events->keys()->chunk(1000) as $ids) {
            $rows = DB::table('event_tag')
                ->join('tags', 'tags.id', '=', 'event_tag.tag_id')
                ->whereIn('event_tag.event_id', $ids->all())
                ->whereNotIn('tags.id', $except ?: [0])
                ->selectRaw('tags.name as name, COUNT(DISTINCT event_tag.event_id) as n')
                ->groupBy('tags.name')
                ->get();
            foreach ($rows as $row) {
                $counts[(string) $row->name] = ($counts[(string) $row->name] ?? 0) + (int) $row->n;
            }
        }

        return collect($counts)->sortDesc();
    }

    /**
     * How many people marked each of the year's events as attending.
     *
     * @return Collection<int, int> by event id, most first
     */
    protected function attendance(): Collection
    {
        return $this->once('attendance', function () {
            $counts = [];
            foreach ($this->events->keys()->chunk(1000) as $ids) {
                $rows = DB::table('event_responses')
                    ->whereIn('event_id', $ids->all())
                    ->where('response_type_id', ResponseType::ATTENDING)
                    ->selectRaw('event_id, COUNT(*) as n')
                    ->groupBy('event_id')
                    ->get();
                foreach ($rows as $row) {
                    $counts[(int) $row->event_id] = (int) $row->n;
                }
            }

            return collect($counts)->sortDesc();
        });
    }

    // ---------------------------------------------------------------- cards

    /**
     * @return array<string, mixed>
     */
    protected function introCard(string $label, string $lede): array
    {
        return ['type' => 'intro', 'label' => $label, 'lede' => $lede];
    }

    /**
     * The big number over a bar per year.
     *
     * @return array<string, mixed>
     */
    protected function showsCard(string $label, string $firstYear = 'Its first year on the list.', string $one = 'show this year', string $many = 'shows this year'): array
    {
        $count = $this->events->count();
        $years = $this->perYear();
        $earlier = $years->except([$this->year]);
        $first = (int) $years->keys()->first();

        $nowAt = $this->now->format('Y-m-d H:i:s');
        $toGo = $this->nights->filter(fn (array $night) => $night['at'] >= $nowAt)->pluck('event')->unique()->count();

        $lede = [];
        if ($toGo > 0 && $toGo < $count) {
            $lede[] = sprintf('%s down, %s to go.', number_format($count - $toGo), number_format($toGo));
        }
        $last = (int) $years->get($this->year - 1, 0);
        if ($last > 0 && $count !== $last) {
            $lede[] = sprintf('%s from %s last year.', $count > $last ? 'Up' : 'Down', number_format($last));
        }
        $lede[] = $first < $this->year
            ? sprintf('%s on Arcane City since %d.', number_format($years->sum()), $first)
            : $firstYear;

        $filled = [];
        if ($earlier->isNotEmpty()) {
            for ($year = $first; $year <= $this->year; ++$year) {
                $filled[] = [$year, (int) $years->get($year, 0)];
            }
        }

        return [
            'type' => 'shows',
            'label' => $label,
            'count' => $count,
            'title' => 1 === $count ? $one : $many,
            'lede' => implode(' ', $lede),
            'years' => $filled,
            'record' => $earlier->isNotEmpty() && $count > $earlier->max(),
        ];
    }

    /**
     * The dot calendar of the year.
     *
     * @param array{0: string, 1: string, 2: string} $keys what a dot, a busy dot and the streak are called
     *
     * @return array<string, mixed>|null
     */
    protected function nightsCard(string $label, string $title, array $keys = ['A show', 'Two or more', 'The longest run']): ?array
    {
        $days = $this->nights->countBy('date')->sortKeys();
        if ($days->isEmpty()) {
            return null;
        }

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
            $lede[] = 'More nights on than off.';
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
            'label' => $label,
            'count' => $days->count(),
            'title' => sprintf($title, number_format($days->count())),
            'lede' => implode(' ', $lede),
            'days' => $days->mapWithKeys(fn (int $n, string $date) => [substr($date, 5, 2).substr($date, 8, 2) => $n])->all(),
            'streak' => array_map(fn (string $date) => substr($date, 5, 2).substr($date, 8, 2), $streak),
            'leap' => CarbonImmutable::create($this->year, 1, 1)->isLeapYear(),
            'keys' => $keys,
        ];
    }

    /**
     * The night with the most shows, as a fan of its flyers.
     *
     * @return array<string, mixed>|null
     */
    protected function busiestCard(string $label, string $labelMany): ?array
    {
        $days = $this->nights->countBy('date');
        $most = (int) $days->max();
        if ($most < 2) {
            return null;
        }

        $tied = $days->filter(fn (int $n) => $n === $most)->keys()->sort()->values();
        $today = $this->now->format('Y-m-d');
        $shown = $tied->filter(fn (string $date) => $date <= $today)->last() ?? $tied->first();

        if (1 === $tied->count()) {
            $lede = sprintf('%s. Here\'s how it went.', $this->shortDate($shown));
        } elseif ($tied->count() <= 4) {
            $lede = sprintf(
                '%s times: %s. Here\'s %s.',
                ucfirst($this->word($tied->count())),
                $tied->map(fn (string $date) => $this->shortDate($date))->join(', ', ' and '),
                $this->shortDate($shown)
            );
        } else {
            $lede = sprintf('%s times. Here\'s %s.', ucfirst($this->word($tied->count())), $this->shortDate($shown));
        }

        // the ones with a flyer first: five is all the fan holds
        $ids = $this->nights->where('date', $shown)->pluck('event');
        $thumbs = $this->thumbs($ids);
        $picked = $ids->sortBy(fn (int $id) => isset($thumbs[$id]) ? 0 : 1)->take(5);

        return [
            'type' => 'busiest',
            'label' => 1 === $tied->count() ? $label : $labelMany,
            'title' => ucfirst($this->word($most)).' shows, one night',
            'lede' => $lede,
            'events' => $picked
                ->map(fn (int $id) => ['name' => (string) $this->events->get($id)?->name, 'img' => $thumbs[$id] ?? null])
                ->values()
                ->all(),
        ];
    }

    /**
     * Ranked bars with a photo each: the top five of $counts, which holds an
     * entity id and how many.
     *
     * @param Collection<int, covariant int> $counts by entity id; unlisted ones must already be gone
     * @param array<int, bool>     $new    entity ids that get the "new" sticker
     * @param array{before: string, hl: string, after: string}|null $foot
     *
     * @return array<string, mixed>|null
     */
    protected function rankedCard(string $label, string $title, string $lede, Collection $counts, array $new = [], ?array $foot = null, ?string $tone = null): ?array
    {
        $top = $counts->sortDesc()->take(5);
        $known = $this->entities($top->keys(), ['photos']);
        $rows = $top
            ->filter(fn (int $n, int $id) => $known->has($id))
            ->map(fn (int $n, int $id) => [
                'name' => (string) $known->get($id)->name,
                'count' => $n,
                'img' => $known->get($id)->getPrimaryPhotoThumbnailPath(),
                'new' => $new[$id] ?? false,
            ])
            ->values();
        if ($rows->isEmpty()) {
            return null;
        }

        return array_filter([
            'type' => 'venues',
            'tone' => $tone,
            'label' => $label,
            'count' => $counts->count(),
            'title' => sprintf($title, number_format($counts->count())),
            'lede' => sprintf($lede, $rows[0]['name'], number_format($rows[0]['count'])),
            'venues' => $rows->all(),
            'new_label' => 'New in '.substr((string) $this->year, 2),
            'foot' => $foot,
        ], fn ($value) => null !== $value);
    }

    /**
     * How many of the year's events each venue held, without the unlisted.
     *
     * @return Collection<int, int> by entity id
     */
    protected function venueCounts(): Collection
    {
        return $this->once('venueCounts', function () {
            $counts = $this->events->pluck('venue_id')->filter()->countBy();
            $known = $this->venues();

            return $counts->filter(fn (int $n, int $id) => $known->has($id))->sortDesc();
        });
    }

    /**
     * The year's venues, with their locations.
     *
     * @return Collection<int, Entity>
     */
    protected function venues(): Collection
    {
        return $this->once('venues', fn () => $this->entities($this->events->pluck('venue_id'), ['locations']));
    }

    /**
     * How many of the year's events each promoter put on, without the unlisted.
     *
     * @return Collection<int, int> by entity id
     */
    protected function promoterCounts(): Collection
    {
        return $this->once('promoterCounts', function () {
            $counts = $this->events->pluck('promoter_id')->filter()->countBy();
            $known = $this->entities($counts->keys());

            return $counts->filter(fn (int $n, int $id) => $known->has($id))->sortDesc();
        });
    }

    /**
     * Of the year's venues, the ones that never held one of the subject's
     * public events before this year. Empty when the subject has no earlier
     * year.
     *
     * @return array<int, bool> by entity id
     */
    protected function newVenues(): array
    {
        $venues = $this->venueCounts()->keys();
        if ($venues->isEmpty() || !$this->hasHistory()) {
            return [];
        }

        $before = $this->publicEvents()
            ->where('events.start_at', '<', $this->year.'-01-01 00:00:00')
            ->whereIn('events.venue_id', $venues->all())
            ->distinct()
            ->pluck('events.venue_id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        return $venues
            ->reject(fn (int $id) => $before->has($id))
            ->mapWithKeys(fn (int $id) => [$id => true])
            ->all();
    }

    /**
     * A ruled list of a number and a name per line, with no pictures.
     *
     * @param Collection<string, covariant (int|string)> $rows name => what stands before it
     *
     * @return array<string, mixed>|null
     */
    protected function listCard(string $label, string $title, string $lede, Collection $rows, string $tone = 'p'): ?array
    {
        if ($rows->isEmpty()) {
            return null;
        }

        return [
            'type' => 'ahead',
            'tone' => $tone,
            'label' => $label,
            'title' => $title,
            'lede' => $lede,
            'events' => $rows->take(7)->map(fn (int|string $n, string $name) => ['date' => (string) $n, 'name' => $name, 'img' => null])->values()->all(),
        ];
    }

    /**
     * The public series the year's events belong to, with how many of the
     * events each has.
     *
     * @return Collection<string, int> series name => events, most first
     */
    protected function seriesCounts(): Collection
    {
        $counts = $this->events->pluck('series_id')->filter()->countBy()->sortDesc();
        if ($counts->isEmpty()) {
            return collect();
        }

        $names = Series::query()->public()->whereKey($counts->keys()->all())->pluck('name', 'id');

        return $counts
            ->filter(fn (int $n, int $id) => $names->has($id))
            ->mapWithKeys(fn (int $n, int $id) => [(string) $names->get($id) => $n]);
    }

    /**
     * The neighbourhoods of the year's events as a footnote: "Lawrenceville
     * had 40 of them. Bloomfield 22, Millvale 9."
     *
     * @return array{before: string, hl: string, after: string}|null
     */
    protected function neighbourhoodFoot(string $noun = 'of them'): ?array
    {
        $venues = $this->venues();
        $hoods = $this->events
            ->map(fn (Event $event) => $venues->has((int) $event->venue_id) ? $this->neighbourhood($venues->get((int) $event->venue_id)) : null)
            ->filter()
            ->countBy()
            ->sortDesc()
            ->take(4);
        if ($hoods->isEmpty()) {
            return null;
        }

        $rest = $hoods->slice(1)->map(fn (int $n, string $hood) => $hood.' '.$n)->values();

        return [
            'before' => $hoods->keys()->first().' had ',
            'hl' => (string) $hoods->first(),
            'after' => ' '.$noun.'.'.($rest->isNotEmpty() ? ' '.$rest->join(', ').'.' : ''),
        ];
    }

    /**
     * Stickers over an EQ: names and how many.
     *
     * @param Collection<string, int> $tags
     *
     * @return array<string, mixed>|null
     */
    protected function genresCard(string $label, string $title, string $lede, Collection $tags): ?array
    {
        if ($tags->isEmpty()) {
            return null;
        }

        return [
            'type' => 'genres',
            'label' => $label,
            'count' => $tags->count(),
            'title' => sprintf($title, number_format($tags->count())),
            'lede' => sprintf($lede, (string) $tags->keys()->first(), number_format((int) $tags->first())),
            'tags' => $tags->take(14)->map(fn (int $n, string $name) => [$name, $n])->values()->all(),
        ];
    }

    /**
     * One photo revealed, with the runners-up under it: the entity on the
     * most of the year's bills. Needs someone on at least two.
     *
     * @param Collection<int, non-empty-list<int>> $bills as bills()
     *
     * @return array<string, mixed>|null
     */
    protected function actCard(string $label, Collection $bills): ?array
    {
        $ranked = $bills->filter(fn (array $events) => count($events) >= 2);
        if ($ranked->isEmpty()) {
            return null;
        }

        $known = $this->entities($ranked->keys()->take(6), ['photos']);
        $topId = (int) $ranked->keys()->first();
        $top = $known->get($topId);
        if (!$top) {
            return null;
        }

        $played = collect($ranked->first())->map(fn (int $id) => $this->events->get($id))->filter()->sortBy(fn (Event $event) => (string) $event->getRawOriginal('start_at'))->values();
        $venues = $this->venues();
        $placed = $played->filter(fn (Event $event) => $venues->has((int) $event->venue_id))->values();
        $places = $placed->unique('venue_id');

        if ($places->count() > 1) {
            $lede = sprintf(
                'At %s different places, from %s in %s to %s in %s.',
                $this->word($places->count()),
                $venues->get((int) $placed->first()->venue_id)->name,
                $placed->first()->start_at->format('F'),
                $venues->get((int) $placed->last()->venue_id)->name,
                $placed->last()->start_at->format('F')
            );
        } elseif (1 === $places->count()) {
            $lede = sprintf('Every time at %s.', $venues->get((int) $placed->first()->venue_id)->name);
        } else {
            $lede = sprintf('On %s of the bills.', $this->word($played->count()));
        }

        return [
            'type' => 'act',
            'label' => $label,
            'name' => (string) $top->name,
            'count' => $played->count(),
            'img' => $top->getPrimaryPhotoPath(),
            'thumb' => $top->getPrimaryPhotoThumbnailPath(),
            'lede' => $lede,
            'runners' => $ranked->slice(1, 5)
                ->filter(fn (array $events, int $id) => $known->has($id))
                ->map(fn (array $events, int $id) => [
                    'name' => (string) $known->get($id)->name,
                    'count' => count($events),
                    'img' => $known->get($id)->getPrimaryPhotoThumbnailPath(),
                ])
                ->values()
                ->all(),
            'me' => null,
        ];
    }

    /**
     * Names scrolling past: who or what was new this year.
     *
     * @param Collection<int, mixed> $bills keyed by entity id, in the order to name them
     *
     * @return array<string, mixed>|null
     */
    protected function rollCard(string $label, string $title, string $lede, Collection $bills, ?string $tone = null): ?array
    {
        if ($bills->count() < 3) {
            return null;
        }

        $names = $this->entities($bills->keys()->take(40))
            ->sortBy(fn (Entity $entity) => $bills->keys()->search((int) $entity->id))
            ->map(fn (Entity $entity) => (string) $entity->name)
            ->values();

        return array_filter([
            'type' => 'roll',
            'tone' => $tone,
            'label' => $label,
            'count' => $bills->count(),
            'title' => sprintf($title, number_format($bills->count())),
            'lede' => $lede,
            'names' => $names->all(),
        ], fn ($value) => null !== $value);
    }

    /**
     * The weekday EQ with the usual start time on a ticket stub.
     *
     * @return array<string, mixed>|null
     */
    protected function weekCard(string $label, string $title = '%s nights'): ?array
    {
        if ($this->nights->isEmpty()) {
            return null;
        }

        $names = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $counts = array_fill(0, 7, 0);
        $hours = [];
        foreach ($this->nights as $night) {
            $at = CarbonImmutable::parse($night['at']);
            ++$counts[$at->dayOfWeekIso - 1];
            $hours[$at->hour] = ($hours[$at->hour] ?? 0) + 1;
        }

        $ranked = $counts;
        arsort($ranked);
        $order = array_keys($ranked);
        $long = fn (int $day): string => CarbonImmutable::create(2024, 1, 1 + $day)->format('l');

        $lede = sprintf('%s %s', number_format($counts[$order[0]]), $long($order[0]).(1 === $counts[$order[0]] ? '' : 's'));
        if ($counts[$order[1]] > 0) {
            $lede .= sprintf(' and %s %s', number_format($counts[$order[1]]), $long($order[1]).(1 === $counts[$order[1]] ? '' : 's'));
        }
        $lede .= '.';
        $quiet = array_keys(array_filter($counts, fn (int $n) => $n * 10 <= $counts[$order[0]]));
        if ($quiet && count($quiet) <= 3) {
            $lede .= sprintf(' %s barely got a look.', collect($quiet)->map(fn (int $day) => $long($day).'s')->join(', ', ' and '));
        }

        arsort($hours);

        return [
            'type' => 'week',
            'label' => $label,
            'title' => sprintf($title, $long($order[0])),
            'lede' => $lede,
            'days' => array_map(fn (int $day) => [$names[$day], $counts[$day]], range(0, 6)),
            'top' => $order[0],
            'usual' => $this->hourLabel((int) array_key_first($hours)),
            'stub' => 'Usual start',
        ];
    }

    /**
     * A bar per month with the biggest one lit, under an optional big number.
     *
     * @param array<int, int> $months 1 to 12 => how many
     *
     * @return array<string, mixed>|null
     */
    protected function monthsCard(string $label, string $title, string $lede, array $months, ?int $count = null, ?string $tone = null): ?array
    {
        $bars = [];
        foreach (['J', 'F', 'M', 'A', 'M', 'J', 'J', 'A', 'S', 'O', 'N', 'D'] as $i => $letter) {
            $bars[] = [$letter, (int) ($months[$i + 1] ?? 0)];
        }
        $max = max(array_column($bars, 1));
        if ($max < 1) {
            return null;
        }

        $peak = (int) array_search($max, array_column($bars, 1), true);
        $month = CarbonImmutable::create(2024, $peak + 1, 1)->format('F');

        return array_filter([
            'type' => 'months',
            'tone' => $tone,
            'label' => $label,
            'count' => $count,
            'title' => sprintf($title, $month),
            'lede' => '' === $lede ? null : sprintf($lede, $month, number_format($max)),
            'months' => $bars,
            'top' => $peak,
        ], fn ($value) => null !== $value);
    }

    /**
     * How many of the year's events fall in each month, by their nights.
     *
     * @return array<int, int> 1 to 12
     */
    protected function eventsByMonth(): array
    {
        $months = array_fill(1, 12, 0);
        foreach ($this->nights as $night) {
            ++$months[(int) substr($night['date'], 5, 2)];
        }

        return $months;
    }

    /**
     * Who followed the subject this year, as a count and a bar per month.
     * No names: a follow is the follower's business.
     *
     * @return array<string, mixed>|null
     */
    protected function followersCard(string $objectType, int $objectId, string $label = 'New followers'): ?array
    {
        $follows = DB::table('follows')->where('object_type', $objectType)->where('object_id', $objectId);
        $total = (clone $follows)->count();
        $rows = (clone $follows)
            ->where('created_at', '>=', $this->year.'-01-01 00:00:00')
            ->where('created_at', '<', ($this->year + 1).'-01-01 00:00:00')
            ->selectRaw('MONTH(created_at) as m, COUNT(*) as n')
            ->groupBy('m')
            ->pluck('n', 'm')
            ->map(fn ($n) => (int) $n);
        $gained = (int) $rows->sum();
        if ($gained < 1) {
            return null;
        }

        // a month is only singled out when it clearly led
        $most = (int) $rows->max();
        $led = $most >= 3 && 1 === $rows->filter(fn (int $n) => $n === $most)->count();
        $now = $total > $gained ? sprintf('%s follow it now.', number_format($total)) : '';

        return $this->monthsCard(
            $label,
            1 === $gained ? 'person followed this year' : 'people followed this year',
            trim($now.($led ? ' %s brought the most: %s.' : '')),
            $rows->all(),
            $gained,
            'y'
        );
    }

    /**
     * How many said they'd be there, with the shows most of them picked.
     *
     * @return array<string, mixed>|null
     */
    protected function crowdCard(string $label = 'The crowd'): ?array
    {
        $attendance = $this->attendance();
        $total = (int) $attendance->sum();
        if ($total < 10) {
            return null;
        }

        $top = $attendance->take(5);
        $thumbs = $this->thumbs($top->keys());

        return [
            'type' => 'ahead',
            'tone' => 'k',
            'label' => $label,
            'title' => number_format($total).' said they\'d be there',
            'lede' => sprintf('Across %s of the year\'s shows. These drew the most.', $this->word($attendance->count())),
            'events' => $top
                ->map(fn (int $n, int $id) => [
                    'date' => number_format($n),
                    'name' => (string) $this->events->get($id)?->name,
                    'img' => $thumbs[$id] ?? null,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * What is still to come this year: flyers on a rail over a dated list.
     *
     * @return array<string, mixed>|null
     */
    protected function aheadCard(string $label = 'Still on the calendar', string $title = 'Not done yet'): ?array
    {
        $nowAt = $this->now->format('Y-m-d H:i:s');
        $ahead = $this->nights->filter(fn (array $night) => $night['at'] >= $nowAt)->unique('event')->values();
        if ($ahead->isEmpty()) {
            return null;
        }

        $shown = $ahead->take(7);
        $thumbs = $this->thumbs($shown->pluck('event'));

        return [
            'type' => 'ahead',
            'label' => $label,
            'title' => $title,
            'lede' => sprintf('%s more before New Year\'s.', ucfirst($this->word($ahead->count()))),
            'events' => $shown->map(fn (array $night) => [
                'date' => $this->shortDate($night['date']),
                'name' => (string) $this->events->get($night['event'])?->name,
                'img' => $thumbs[$night['event']] ?? null,
            ])->all(),
        ];
    }

    /**
     * The ticket at the end: up to six numbers, and where the subject lives.
     *
     * @param list<array{0: int|string|null, 1: string, 2?: string}> $stats value, label, and the label for exactly one; a null or zero value is left out
     *
     * @return array<string, mixed>
     */
    protected function summaryCard(string $who, array $stats, string $counted, ?string $url): array
    {
        $shown = [];
        foreach ($stats as $stat) {
            if (null === $stat[0] || 0 === $stat[0] || '' === $stat[0]) {
                continue;
            }
            $shown[] = is_int($stat[0])
                ? [number_format($stat[0]), 1 === $stat[0] ? ($stat[2] ?? $stat[1]) : $stat[1]]
                : [$stat[0], $stat[1]];
        }

        return [
            'type' => 'summary',
            'who' => $who.', '.$this->year,
            'stats' => array_slice($shown, 0, 6),
            'foot' => sprintf('Counted from %s on arcane.city through %s.', $counted, $this->now->format('M j, Y')),
            'url' => $url ? preg_replace('#^https?://(www\.)?#', '', $url) : null,
        ];
    }
}
