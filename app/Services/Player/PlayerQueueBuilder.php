<?php

namespace App\Services\Player;

use App\Enums\EventTimeWindow;
use App\Filters\EntityFilters;
use App\Filters\EventFilters;
use App\Models\AudioSource;
use App\Models\Entity;
use App\Models\Event;
use App\Models\Follow;
use App\Models\Link;
use App\Models\Series;
use App\Models\Tag;
use App\Models\User;
use App\Services\Embeds\OembedExtractor;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/**
 * Builds the audio player's queue (#2366): the artists on a set of events who
 * have a SoundCloud or Bandcamp link, one item per entity, in event order, and
 * after an event's artists the links in its description that aren't theirs.
 *
 * Only entity metadata is returned here. Each item's playable sources are
 * resolved separately (and lazily) through OembedExtractor::getSourcesForUrl(),
 * because a Bandcamp artist page can take several fetches to resolve.
 */
class PlayerQueueBuilder
{
    // the whole queue; the player fetches it PAGE_SIZE items at a time
    public const MAX_ITEMS = 200;

    public const PAGE_SIZE = 20;

    // events scanned per pass; enough to fill MAX_ITEMS on a busy listing
    public const MAX_EVENTS = 1000;

    // the entity list's sort options (EntitiesController::getListControlOptions)
    public const ENTITY_SORTS = ['entities.name', 'entity_types.name', 'entities.created_at', 'popularity_score'];

    public function __construct(protected OembedExtractor $extractor)
    {
    }

    /**
     * Events visible to $user. Unfiltered, that's upcoming shows only. With
     * event-list filters (a tag page, a filtered list) it mirrors the list,
     * which includes past events: artists on upcoming matching events first
     * (soonest first), then artists from past ones (most recent first).
     *
     * @param array<array-key, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    public function upcoming(?User $user, EventFilters $eventFilters, array $filters = []): array
    {
        $filters = $eventFilters->normalizeFilters($filters);
        $items = [];
        $seen = [];

        $upcoming = Event::query()->visible($user)->future();
        $this->collect($filters === [] ? $upcoming : $eventFilters->applyFilters($upcoming, $filters), $items, $seen);

        if ($filters !== []) {
            $this->collect($eventFilters->applyFilters(Event::query()->visible($user)->past(), $filters), $items, $seen, 'desc');
        }

        return $items;
    }

    /**
     * The shows of a time window page (/events/tonight, this-week, this-weekend),
     * all with one tag when given.
     *
     * @return list<array<string, mixed>>|null null when there's no such tag
     */
    public function window(EventTimeWindow $window, ?User $user, ?string $tag = null): ?array
    {
        $range = $window->range();
        $events = Event::query()->visible($user)->occurringBetween($range['start'], $range['end']);

        if ($tag !== null) {
            $tagId = Tag::where('slug', $tag)->value('id');

            if ($tagId === null) {
                return null;
            }

            $events->whereHas('tags', fn (Builder $q) => $q->where('tags.id', $tagId));
        }

        return $this->fromEvents($events, $range['start']);
    }

    /**
     * Events the user is attending, like /events/attending: upcoming ones
     * first (soonest first), then past ones (most recent first).
     *
     * @return list<array<string, mixed>>
     */
    public function attending(User $user): array
    {
        $ids = $user->getAttending()->pluck('events.id');
        $items = [];
        $seen = [];

        $this->collect(Event::query()->visible($user)->future()->whereIn('events.id', $ids), $items, $seen);
        $this->collect(Event::query()->visible($user)->past()->whereIn('events.id', $ids), $items, $seen, 'desc');

        return $items;
    }

    /**
     * Events at a venue, like /events/venue/{slug}: upcoming first, then past.
     *
     * @return list<array<string, mixed>>|null null when there's no such venue
     */
    public function venue(string $slug, ?User $user): ?array
    {
        $slug = strtolower($slug);

        if (!Entity::where('slug', $slug)->exists()) {
            return null;
        }

        $items = [];
        $seen = [];

        $this->collect(Event::getByVenue($slug)->visible($user)->future(), $items, $seen);
        $this->collect(Event::getByVenue($slug)->visible($user)->past(), $items, $seen, 'desc');

        return $items;
    }

    /**
     * The user's radar, in the radar page's order: the lineups of upcoming
     * events they're attending first, then events matching what they follow.
     * Each group is in date order; an artist in both stays in the first.
     *
     * @return list<array<string, mixed>>
     */
    public function radar(User $user): array
    {
        $attendingIds = $user->getAttendingFuture()->pluck('id');
        $recommendedIds = $user->getRecommendedEvents()->reorder()->select('events.id');

        $items = [];
        $seen = [];

        $this->collect(Event::query()->visible($user)->future()->whereIn('events.id', $attendingIds), $items, $seen);
        $this->collect(
            Event::query()->visible($user)->future()
                ->whereIn('events.id', $recommendedIds)
                ->whereNotIn('events.id', $attendingIds),
            $items,
            $seen
        );

        return $items;
    }

    /**
     * One event's lineup, past or future, if $user can see the event.
     *
     * @return list<array<string, mixed>>|null null when the event isn't visible
     */
    public function event(int $id, ?User $user): ?array
    {
        $query = Event::query()->visible($user)->whereKey($id);

        if (!$query->exists()) {
            return null;
        }

        return $this->fromEvents($query);
    }

    /**
     * A series' own entities, then the lineups of its upcoming visible events.
     *
     * @return list<array<string, mixed>>|null null when the series isn't visible
     */
    public function series(int $id, ?User $user): ?array
    {
        $series = Series::query()->visible($user)->whereKey($id)
            ->with(['entities' => fn (Relation $q) => $this->withAudioLinks($q)])
            ->first();

        if (!$series) {
            return null;
        }

        $items = [];
        $seen = [];

        foreach ($series->entities as $entity) {
            $this->push($items, $seen, $entity, null);
        }

        $events = Event::query()->visible($user)->future()->where('events.series_id', $series->id);

        $this->collect($events, $items, $seen);

        return $items;
    }

    /**
     * The playable entities on an entity list (#2366), with the list's filters
     * and sort: the same EntityFilters the list applies, including the page's
     * own role, type or tag. Each comes with its next upcoming visible event.
     *
     * @param array<array-key, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    public function entities(?User $user, EntityFilters $entityFilters, array $filters = [], ?string $sort = null, ?string $direction = null): array
    {
        $filters = $entityFilters->normalizeFilters($filters);
        $activeRange = is_string($filters['active_range'] ?? null) ? $filters['active_range'] : null;

        $query = Entity::query()
            ->leftJoin('entity_types', 'entities.entity_type_id', '=', 'entity_types.id')
            ->select('entities.*')
            ->withPopularityScore($activeRange)
            ->playable();

        // applyFilters() adds its wheres to $query itself
        if ($filters !== []) {
            $entityFilters->applyFilters($query, $filters);
        }

        $entities = $query
            ->orderBy(in_array($sort, self::ENTITY_SORTS, true) ? $sort : 'entities.name', $direction === 'desc' ? 'desc' : 'asc')
            ->orderBy('entities.id')
            ->with([
                'links',
                'roles',
                // limit() on the relation itself, so it's one event per entity
                'events' => fn (Relation $q) => $q
                    ->without(['visibility', 'entities'])
                    ->with('venue')
                    ->where(Event::visibleTo($user))
                    ->where('events.last_start_at', '>=', Carbon::today()->startOfDay())
                    ->reorder('events.start_at')
                    ->limit(1),
            ])
            ->take(self::MAX_ITEMS)
            ->get();

        $items = [];
        $seen = [];

        foreach ($entities as $entity) {
            $this->push($items, $seen, $entity, $entity->events->first());
        }

        return $items;
    }

    /**
     * A single entity, with its next upcoming visible event as context.
     *
     * @return list<array<string, mixed>>
     */
    public function entity(Entity $entity, ?User $user): array
    {
        $entity->loadMissing(['links', 'roles']);

        $nextEvent = $entity->events()->getQuery()
            ->visible($user)->future()
            ->first();

        $items = [];
        $seen = [];
        $this->push($items, $seen, $entity, $nextEvent, false);

        return $items;
    }

    /**
     * Playable sources for every audio link on $entity: SoundCloud first, since
     * the player can start, seek and auto-advance those, while Bandcamp's embed
     * only plays from its own button. Link order within each provider.
     *
     * `buy_url` is where the music can be bought: a release's own Bandcamp page, or
     * for SoundCloud the artist's Bandcamp page when they have one linked.
     *
     * @return list<array{provider: string, url: string, src: string, title: ?string, artist: ?string, artwork: ?string, buy_url: ?string}>
     */
    public function sourcesFor(Entity $entity): array
    {
        $sources = [];
        $seen = [];
        $bandcamp = $this->audioLinks($entity)
            ->map(fn (Link $link) => OembedExtractor::bandcampUrl((string) $link->url))
            ->filter()->first();

        foreach ($this->audioLinks($entity) as $link) {
            foreach ($this->extractor->getSourcesForUrl((string) $link->url) as $source) {
                if (isset($seen[$source['src']])) {
                    continue;
                }
                $seen[$source['src']] = true;
                $sources[] = $source + ['buy_url' => $source['provider'] === 'bandcamp' ? $source['url'] : $bandcamp];
            }
        }

        // usort is stable, so link order holds within each provider
        usort($sources, fn (array $a, array $b) => ($a['provider'] !== 'soundcloud') <=> ($b['provider'] !== 'soundcloud'));

        return $sources;
    }

    /**
     * Where to hear $entity when nothing can be played here: its Bandcamp page, or
     * its SoundCloud page.
     *
     * @return array{provider: string, url: string}|null
     */
    public function pageFor(Entity $entity): ?array
    {
        $links = $this->audioLinks($entity);

        foreach (['bandcamp' => OembedExtractor::bandcampUrl(...), 'soundcloud' => OembedExtractor::soundcloudUrl(...)] as $provider => $normalise) {
            $url = $links->map(fn (Link $link) => $normalise((string) $link->url))->filter()->first();

            if ($url !== null) {
                return ['provider' => $provider, 'url' => $url];
            }
        }

        return null;
    }

    /**
     * @param Builder<Event> $events
     *
     * @return list<array<string, mixed>>
     */
    protected function fromEvents(Builder $events, ?string $from = null): array
    {
        $items = [];
        $seen = [];

        $this->collect($events, $items, $seen, 'asc', $from);

        return $items;
    }

    /**
     * Append the audio entities of $events (by start time, $direction) to $items.
     * Soonest first, a short run goes by its next date on or after $from (today).
     *
     * @param Builder<Event> $events
     * @param list<array<string, mixed>> $items
     * @param array<int|string, true> $seen
     */
    protected function collect(Builder $events, array &$items, array &$seen, string $direction = 'asc', ?string $from = null): void
    {
        if (count($items) >= self::MAX_ITEMS) {
            return;
        }

        if ($direction === 'desc') {
            $events->reorder('events.start_at', 'desc');
        } else {
            $from ??= Carbon::today()->toDateTimeString();
            $events->reorder()->withNextStart($from)->orderByNextStart($from);
        }

        $events = $events
            ->orderBy('events.id')
            ->with(['venue', 'entities' => fn (Relation $q) => $this->withAudioLinks($q)])
            ->take(self::MAX_EVENTS)
            ->get();

        $links = $events->mapWithKeys(fn (Event $event) => [$event->id => $this->descriptionLinks($event)]);
        $saved = AudioSource::whereIn('url_hash', $links->flatMap(fn (array $urls) => array_keys($urls))->unique()->values())->get()->keyBy('url_hash');

        foreach ($events as $event) {
            foreach ($event->entities as $entity) {
                if (count($items) >= self::MAX_ITEMS) {
                    break 2;
                }
                $this->push($items, $seen, $entity, $event);
            }

            foreach ($links[$event->id] as $hash => $url) {
                if (count($items) >= self::MAX_ITEMS) {
                    break 2;
                }
                $this->pushLink($items, $seen, $hash, $url, $event, $saved->get($hash));
            }
        }
    }

    /**
     * The music links in an event's description, by hash, without those to an act
     * on the event that is in the queue with its own links.
     *
     * @return array<string, string>
     */
    protected function descriptionLinks(Event $event): array
    {
        $urls = OembedExtractor::audioUrlsIn($event->description);

        if ($urls === []) {
            return [];
        }

        $acts = $event->entities
            ->reject(fn (Entity $entity) => $entity->isVenueOnly())
            ->flatMap(fn (Entity $entity) => $this->audioLinks($entity))
            ->map(fn (Link $link) => self::accountOf((string) OembedExtractor::audioUrl((string) $link->url)))
            ->flip();

        $links = [];

        foreach ($urls as $url) {
            if (!$acts->has(self::accountOf($url))) {
                $links[AudioSource::hashFor($url)] = $url;
            }
        }

        return $links;
    }

    /**
     * Whose page an address is on: artist.bandcamp.com, or soundcloud.com/artist. The
     * addresses that don't say (a Bandcamp player, a SoundCloud short link) stand for themselves.
     */
    private static function accountOf(string $url): string
    {
        $parts = parse_url($url);
        $host = (string) preg_replace('/^(www|m)\./', '', (string) ($parts['host'] ?? ''));

        if ($host === 'on.soundcloud.com') {
            return $url;
        }

        if (($player = OembedExtractor::bandcampPlayer($url)) !== null) {
            return $player;
        }

        return $host === 'soundcloud.com' || $host === 'bandcamp.com'
            ? $host.'/'.strtolower(explode('/', trim($parts['path'] ?? '', '/'))[0])
            : $host;
    }

    /** The address in an event's description with this hash. */
    public function descriptionUrl(Event $event, string $hash): ?string
    {
        foreach (OembedExtractor::audioUrlsIn($event->description) as $url) {
            if (AudioSource::hashFor($url) === $hash) {
                return $url;
            }
        }

        return null;
    }

    /**
     * Playable sources for one address, as sourcesFor() gives them.
     *
     * @return list<array{provider: string, url: string, src: string, title: ?string, artist: ?string, artwork: ?string, buy_url: ?string}>
     */
    public function sourcesForUrl(string $url): array
    {
        return array_map(
            fn (array $source) => $source + ['buy_url' => $source['provider'] === 'bandcamp' ? $source['url'] : null],
            $this->extractor->getSourcesForUrl($url)
        );
    }

    /**
     * Limit an entities relation to entities with an audio link, loading what push() reads.
     *
     * @param Relation<*, *, *> $query
     */
    protected function withAudioLinks(Relation $query): void
    {
        $query
            ->whereHas('links', fn (Builder $q) => $q->where(function (Builder $w) {
                $w->where('url', 'like', '%soundcloud.com%')->orWhere('url', 'like', '%bandcamp.com%');
            }))
            ->with(['links', 'roles'])
            ->orderBy('entities.name');
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param array<int|string, true> $seen
     */
    protected function push(array &$items, array &$seen, Entity $entity, ?Event $event, bool $skipVenues = true): void
    {
        if (isset($seen[$entity->id]) || $this->audioLinks($entity)->isEmpty()) {
            return;
        }

        // a venue's Bandcamp/SoundCloud isn't the act playing; keep venues that also perform
        if ($skipVenues && $entity->isVenueOnly()) {
            return;
        }

        $seen[$entity->id] = true;

        $items[] = [
            'entity' => [
                'id' => $entity->id,
                'name' => $entity->name,
                'slug' => $entity->slug,
                'url' => route('entities.show', ['entity' => $entity->slug]),
                'followed' => false,
            ],
            'event' => $event ? $this->describeEvent($event) : null,
            'providers' => $this->audioLinks($entity)
                ->map(fn (Link $link) => OembedExtractor::soundcloudUrl((string) $link->url) !== null ? 'soundcloud' : 'bandcamp')
                ->unique()->sortBy(fn (string $provider) => $provider !== 'soundcloud')->values()->all(),
            'sources_url' => route('player.sources', ['entity' => $entity->slug]),
        ];
    }

    /**
     * A link from a description, as an item of its own. It has no page on the site,
     * so `entity` stands for it: `kind` is "link", its id is no entity's, and its
     * name is who the saved result credits, or else the event.
     *
     * @param list<array<string, mixed>> $items
     * @param array<int|string, true> $seen
     */
    protected function pushLink(array &$items, array &$seen, string $hash, string $url, Event $event, ?AudioSource $saved): void
    {
        // the same link on every date of a weekly night plays once, and one known to have no music not at all
        if (isset($seen['link-'.$hash]) || in_array($saved?->status, [AudioSource::STATUS_EMPTY, AudioSource::STATUS_GONE], true)) {
            return;
        }

        $seen['link-'.$hash] = true;

        $items[] = [
            'entity' => [
                'id' => 'link-'.$hash,
                'kind' => 'link',
                'name' => $saved?->sources[0]['artist'] ?? $event->name,
                'slug' => null,
                'url' => route('events.show', ['event' => $event->slug]),
                'followed' => false,
            ],
            'event' => $this->describeEvent($event),
            'providers' => [AudioSource::providerOf($url)],
            'sources_url' => route('player.link-sources', ['event' => $event->slug, 'hash' => $hash]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function describeEvent(Event $event): array
    {
        $startAt = $event->display_start_at ?? $event->start_at;

        return [
            'id' => $event->id,
            'name' => $event->name,
            'slug' => $event->slug,
            'start_at' => $startAt?->toIso8601String(),
            'past' => $startAt !== null && $startAt->lt(Carbon::today()->startOfDay()),
            // null for a viewer who can't see the venue (unlisted); the queue is cached per user
            'venue' => $event->venue?->name,
            'url' => route('events.show', ['event' => $event->slug]),
        ];
    }

    /**
     * Fill in whether $user follows each item's entity. Run on the page being
     * returned, so a cached queue never carries one user's follows to another.
     *
     * @param list<array<string, mixed>> $items
     *
     * @return list<array<string, mixed>>
     */
    public function finish(array $items, ?User $user): array
    {
        if (!$user || $items === []) {
            return $items;
        }

        $followed = Follow::query()
            ->where('user_id', $user->id)
            ->where('object_type', 'entity')
            ->whereIn('object_id', array_values(array_filter(array_map(fn (array $item) => $item['entity']['id'], $items), is_int(...))))
            ->pluck('object_id')
            ->flip();

        foreach ($items as $i => $item) {
            $items[$i]['entity']['followed'] = $followed->has($item['entity']['id']);
        }

        return $items;
    }

    /**
     * @return Collection<int, Link>
     */
    protected function audioLinks(Entity $entity): Collection
    {
        return $entity->links
            ->filter(fn (Link $link) => OembedExtractor::isAudioUrl((string) $link->url))
            ->sortBy('created_at')
            ->values();
    }
}
