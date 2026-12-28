<?php

namespace App\Services;

use App\Http\Controllers\EventsController;
use App\Models\Entity;
use App\Models\Event;
use App\Models\SearchLog;
use App\Models\Series;
use App\Models\Tag;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class SearchService
{
    /**
     * Minimum keyword length for MATCH...AGAINST. Below this we fall back to LIKE
     * because InnoDB's default ft_min_token_size is 3 (still wider than typical FULLTEXT
     * MyISAM defaults), and BOOLEAN MODE silently ignores tokens that are too short.
     */
    private const FULLTEXT_MIN_LENGTH = 3;

    public function __construct(
        private readonly ModuleRegistry $moduleRegistry = new ModuleRegistry,
        private readonly SpellingFinder $spellingFinder = new SpellingFinder,
    ) {
    }

    /**
     * Run all six section searches and return an associative array of paginators.
     *
     * @return array{
     *   events: LengthAwarePaginator,
     *   eventsCount: int,
     *   series: LengthAwarePaginator,
     *   seriesCount: int,
     *   entities: LengthAwarePaginator,
     *   entitiesCount: int,
     *   tags: Paginator,
     *   tagsCount: int,
     *   users: Paginator,
     *   usersCount: int,
     *   threads: LengthAwarePaginator,
     *   threadsCount: int,
     *   modules: \Illuminate\Support\Collection<int, array{name:string, url:string, icon:string, description:string}>,
     *   modulesCount: int,
     *   spelling: ?string,
     * }
     *
     * `spelling` is set when nothing was called what was typed, and the results
     * are those of the closest spelling instead.
     */
    public function all(string $keyword, ?User $user, int $perPage = 20): array
    {
        $keyword = trim(preg_replace('/\s+/', ' ', $keyword) ?? '');

        $sections = $this->mainSections($keyword, $user, $perPage);
        $spelling = null;
        if (0 === $this->mainSectionsTotal($sections)) {
            $spelling = $this->spellingFinder->closest($keyword, $user);
            if ($spelling !== null) {
                $sections = $this->mainSections($spelling, $user, $perPage);
            }
        }
        ['events' => $events, 'series' => $series, 'entities' => $entities, 'tags' => $tags, 'tagsCount' => $tagsCount] = $sections;

        $users    = $this->users($keyword, $perPage);
        $threads  = $this->threads($keyword, $user, $perPage);
        $modules  = collect($this->moduleRegistry->search($keyword, $user));

        $usersCount   = $this->countLike(User::query(), ['name'], $keyword);

        $this->logSearch($keyword, $user, 'web', $events->total() + $series->total() + $entities->total() + $tagsCount + $usersCount + $threads->total() + $modules->count());

        return [
            'events'        => $events,
            'eventsCount'   => $events->total(),
            'series'        => $series,
            'seriesCount'   => $series->total(),
            'entities'      => $entities,
            'entitiesCount' => $entities->total(),
            'tags'          => $tags,
            'tagsCount'     => $tagsCount,
            'users'         => $users,
            'usersCount'    => $usersCount,
            'threads'       => $threads,
            'threadsCount'  => $threads->total(),
            'modules'       => $modules,
            'modulesCount'  => $modules->count(),
            'spelling'      => $spelling,
        ];
    }

    /**
     * The sections that a misspelled keyword is searched again for.
     *
     * @return array{events: LengthAwarePaginator, series: LengthAwarePaginator, entities: LengthAwarePaginator, tags: Paginator, tagsCount: int}
     */
    private function mainSections(string $keyword, ?User $user, int $perPage): array
    {
        $slug = Str::slug($keyword, '-');

        return [
            'events'    => $this->events($keyword, $slug, $user, $perPage),
            'series'    => $this->series($keyword, $slug, $user, $perPage),
            'entities'  => $this->entities($keyword, $perPage),
            'tags'      => $this->tags($keyword, $perPage),
            'tagsCount' => $this->countLike(Tag::query(), ['name'], $keyword),
        ];
    }

    /**
     * @param  array{events: LengthAwarePaginator, series: LengthAwarePaginator, entities: LengthAwarePaginator, tags: Paginator, tagsCount: int}  $sections
     */
    private function mainSectionsTotal(array $sections): int
    {
        return $sections['events']->total() + $sections['series']->total() + $sections['entities']->total() + $sections['tagsCount'];
    }

    private function events(string $keyword, string $slug, ?User $user, int $perPage): LengthAwarePaginator
    {
        $useFulltext = $this->useFulltext($keyword);
        $lower = mb_strtolower($keyword);
        $name = new SearchName($keyword);
        // the venue or promoter with that name
        $namedIds = $name->whereEquals(DB::table('entities'), 'entities.name')->pluck('id')->all();

        $query = Event::query()
            // what events/card-tw reads per card (#2173)
            ->with(EventsController::cardEventEagerLoad($user))
            ->whereIntegerInRaw('events.id', $this->idsMatchingAny([
                // Text match on event's own columns.
                $this->textMatchIds('events', $keyword, $useFulltext),
                $this->nameMatchIds('events', $name),
                // Related-entity / tag / series matches (case-insensitive).
                // through the model, so an unlisted entity only leads an admin to its events
                DB::table('entity_event')
                    ->whereIn('entity_event.entity_id', Entity::query()->where('entities.slug', strtolower($slug))->select('entities.id'))
                    ->select('entity_event.event_id as id'),
                DB::table('event_tag')
                    ->join('tags', 'tags.id', '=', 'event_tag.tag_id')
                    ->whereRaw('LOWER(tags.name) = ?', [$lower])
                    ->select('event_tag.event_id as id'),
                DB::table('events')->select('id')
                    ->whereIn('series_id', $name->whereEquals(DB::table('series'), 'series.name')->select('id')),
                DB::table('events')->select('id')->whereIntegerInRaw('venue_id', $namedIds),
                DB::table('events')->select('id')->whereIntegerInRaw('promoter_id', $namedIds),
            ]))
            ->visible($user);

        // upcoming events stay first, whatever they are called
        $this->applyRecencyBucketOrder($query, 'events');
        $name->orderByMatch($query, 'events');
        $this->applyDateOrder($query, 'events');
        if ($useFulltext) {
            $query->orderByRaw(
                'MATCH(events.name, events.short, events.description) AGAINST (?) DESC',
                [$keyword]
            );
        }
        $query->orderBy('events.name', 'ASC');

        return $query->paginate($perPage);
    }

    private function series(string $keyword, string $slug, ?User $user, int $perPage): LengthAwarePaginator
    {
        $useFulltext = $this->useFulltext($keyword);
        $name = new SearchName($keyword);

        $query = Series::query()
            ->with(Series::CARD_EAGER_LOAD)
            ->whereIntegerInRaw('series.id', $this->idsMatchingAny([
                $this->textMatchIds('series', $keyword, $useFulltext),
                $this->nameMatchIds('series', $name),
                Series::query()->whereHas('entities', fn ($r) => $r->where('slug', strtolower($slug)))
                    ->select('series.id')->toBase(),
                Series::query()->whereHas('tags', $this->ciNameMatch($keyword))
                    ->select('series.id')->toBase(),
            ]))
            ->visible($user);

        $name->orderByMatch($query, 'series');
        $this->applyRecencyBucketOrder($query, 'series');
        $this->applyDateOrder($query, 'series');
        if ($useFulltext) {
            $query->orderByRaw(
                'MATCH(series.name, series.short, series.description) AGAINST (?) DESC',
                [$keyword]
            );
        }
        $query->orderBy('series.name', 'ASC');

        return $query->paginate($perPage);
    }

    private function entities(string $keyword, int $perPage): LengthAwarePaginator
    {
        $useFulltext = $this->useFulltext($keyword);
        $lower = mb_strtolower($keyword);
        $name = new SearchName($keyword);
        $aliasIds = $this->aliasedEntityIds($name);

        $query = Entity::query()
            ->with(Entity::CARD_EAGER_LOAD)
            ->whereIntegerInRaw('entities.id', $this->idsMatchingAny([
                $this->textMatchIds('entities', $keyword, $useFulltext),
                $this->nameMatchIds('entities', $name),
                DB::table('entity_tag')
                    ->join('tags', 'tags.id', '=', 'entity_tag.tag_id')
                    ->whereRaw('LOWER(tags.name) = ?', [$lower])
                    ->select('entity_tag.entity_id as id'),
                DB::table('entities')->select('id')->whereIntegerInRaw('id', $aliasIds),
            ]));

        $name->orderByMatch($query, 'entities', $aliasIds);
        if ($useFulltext) {
            $query->orderByRaw(
                'MATCH(entities.name, entities.short, entities.description) AGAINST (?) DESC',
                [$keyword]
            );
        }
        $query->orderBy('entity_type_id', 'ASC')->orderBy('name', 'ASC');

        return $query->paginate($perPage);
    }

    private function tags(string $keyword, int $perPage): Paginator
    {
        return Tag::query()
            ->withGridThumbnail()
            ->where('name', 'like', '%' . $keyword . '%')
            ->orderBy('name', 'ASC')
            ->simplePaginate($perPage);
    }

    private function users(string $keyword, int $perPage): Paginator
    {
        return User::query()
            ->where('name', 'like', '%' . $keyword . '%')
            ->orderBy('name', 'ASC')
            ->simplePaginate($perPage);
    }

    private function threads(string $keyword, ?User $user, int $perPage): LengthAwarePaginator
    {
        $useFulltext = $this->useFulltext($keyword);

        $query = Thread::query()
            // threads/card-tw needs the post count and last poster, not every post
            ->with('visibility', 'entities', 'tags', 'event', 'series', 'user.photos', 'lastPost.user')
            ->withCount('posts')
            ->where(function (Builder $q) use ($keyword, $useFulltext) {
                if ($useFulltext) {
                    $q->whereRaw(
                        'MATCH(threads.name, threads.description, threads.body) AGAINST (? IN BOOLEAN MODE)',
                        [$this->booleanQuery($keyword)]
                    );
                } else {
                    $q->where('threads.name', 'like', '%' . $keyword . '%');
                }

                $q->orWhereHas('tags', $this->ciNameMatch($keyword));
            })
            ->visible($user);

        if ($useFulltext) {
            $query->orderByRaw(
                'MATCH(threads.name, threads.description, threads.body) AGAINST (?) DESC',
                [$keyword]
            );
        }
        $query->orderBy('name', 'ASC');

        return $query->paginate($perPage);
    }

    /**
     * Lightweight grouped typeahead results: flat arrays per type.
     *
     * @param  array<int, string>|null  $types  Subset of ['events','entities','series','tags','modules']. Null = all.
     * @return array{
     *   query: string,
     *   spelling: ?string,
     *   results: array<string, list<array{id:int,name:string,slug:?string,subtitle:?string,url:string}>>,
     * }
     */
    public function lite(string $keyword, ?User $user, int $limit = 6, ?array $types = null): array
    {
        $keyword = trim(preg_replace('/\s+/', ' ', $keyword) ?? '');
        $types = $types ?: ['events', 'entities', 'series', 'tags', 'modules'];

        if ($keyword === '') {
            return ['query' => '', 'spelling' => null, 'results' => array_fill_keys($types, [])];
        }

        $results = $this->liteMainSections($keyword, $user, $limit, $types);
        $spelling = null;
        if ([] === array_filter($results)) {
            $spelling = $this->spellingFinder->closest($keyword, $user);
            if ($spelling !== null) {
                $results = $this->liteMainSections($spelling, $user, $limit, $types);
                // the closest name can be of a type that wasn't asked for
                $spelling = [] === array_filter($results) ? null : $spelling;
            }
        }

        if (in_array('modules', $types, true)) {
            $modules = array_slice($this->moduleRegistry->search($keyword, $user), 0, $limit);
            $results['modules'] = array_map(fn ($module, $index) => [
                'id'       => $index,
                'name'     => $module['name'],
                'slug'     => null,
                'subtitle' => $module['description'],
                'url'      => url($module['url']),
            ], $modules, array_keys($modules));
        }

        $totalCount = array_sum(array_map('count', $results));
        $this->logSearch($keyword, $user, 'api', $totalCount);

        return ['query' => $keyword, 'spelling' => $spelling, 'results' => $results];
    }

    /**
     * The typeahead sections that a misspelled keyword is searched again for.
     *
     * @param  array<int, string>  $types
     * @return array<string, list<array{id:int,name:string,slug:?string,subtitle:?string,url:string}>>
     */
    private function liteMainSections(string $keyword, ?User $user, int $limit, array $types): array
    {
        $results = [];
        $useFulltext = $this->useFulltext($keyword);
        $name = new SearchName($keyword);

        if (in_array('events', $types, true)) {
            $q = Event::query()->select('id', 'name', 'slug', 'short', 'start_at')->visible($user);
            $q->whereIntegerInRaw('events.id', $this->idsMatchingAny([
                $this->textMatchIds('events', $keyword, $useFulltext),
                $this->nameMatchIds('events', $name),
            ]));
            $name->orderByMatch($q, 'events');
            if ($useFulltext) {
                $q->orderByRaw('MATCH(events.name, events.short, events.description) AGAINST (?) DESC', [$keyword]);
            }
            $q->orderBy('start_at', 'DESC');
            $results['events'] = $q->limit($limit)->get()->map(fn ($e) => [
                'id'       => $e->id,
                'name'     => $e->name,
                'slug'     => $e->slug,
                'subtitle' => $e->start_at?->format('M j, Y'),
                'url'      => url('/events/' . $e->id),
            ])->all();
        }

        if (in_array('entities', $types, true)) {
            $aliasIds = $this->aliasedEntityIds($name);
            $q = Entity::query()->select('id', 'name', 'slug', 'short');
            $q->whereIntegerInRaw('entities.id', $this->idsMatchingAny([
                $this->textMatchIds('entities', $keyword, $useFulltext),
                $this->nameMatchIds('entities', $name),
                DB::table('entities')->select('id')->whereIntegerInRaw('id', $aliasIds),
            ]));
            $name->orderByMatch($q, 'entities', $aliasIds);
            if ($useFulltext) {
                $q->orderByRaw('MATCH(entities.name, entities.short, entities.description) AGAINST (?) DESC', [$keyword]);
            }
            $q->orderBy('name', 'ASC');
            $results['entities'] = $q->limit($limit)->get()->map(fn ($e) => [
                'id'       => $e->id,
                'name'     => $e->name,
                'slug'     => $e->slug,
                'subtitle' => $e->short,
                'url'      => url('/entities/' . $e->slug),
            ])->all();
        }

        if (in_array('series', $types, true)) {
            $q = Series::query()->select('id', 'name', 'slug', 'short')->visible($user);
            $q->whereIntegerInRaw('series.id', $this->idsMatchingAny([
                $this->textMatchIds('series', $keyword, $useFulltext),
                $this->nameMatchIds('series', $name),
            ]));
            $name->orderByMatch($q, 'series');
            if ($useFulltext) {
                $q->orderByRaw('MATCH(series.name, series.short, series.description) AGAINST (?) DESC', [$keyword]);
            }
            $q->orderBy('name', 'ASC');
            $results['series'] = $q->limit($limit)->get()->map(fn ($s) => [
                'id'       => $s->id,
                'name'     => $s->name,
                'slug'     => $s->slug,
                'subtitle' => $s->short,
                'url'      => url('/series/' . $s->id),
            ])->all();
        }

        if (in_array('tags', $types, true)) {
            $tagResults = Tag::query()
                ->select('id', 'name', 'slug')
                ->where('name', 'like', '%' . $keyword . '%')
                ->orderByRaw('CASE WHEN LOWER(name) = ? THEN 0 ELSE 1 END', [mb_strtolower($keyword)])
                ->orderBy('name', 'ASC')
                ->limit($limit)
                ->get();
            $results['tags'] = $tagResults->map(fn ($t) => [
                'id'       => $t->id,
                'name'     => $t->name,
                'slug'     => $t->slug,
                'subtitle' => null,
                'url'      => url('/tags/' . $t->slug),
            ])->all();
        }

        return $results;
    }

    /**
     * Record a search to the search_logs table for later analytics.
     *
     * Skipped for empty queries (typeahead returns early before any query
     * is actually run). Failures are swallowed and logged to the default
     * channel — telemetry must never break a user-facing search.
     */
    private function logSearch(string $keyword, ?User $user, string $source, int $resultsCount): void
    {
        if ($keyword === '') {
            return;
        }
        try {
            $request = request();
            SearchLog::create([
                'user_id'       => $user?->id,
                'query'         => mb_substr($keyword, 0, 191),
                'results_count' => $resultsCount,
                'source'        => $source,
                'ip_address'    => $request->ip(),
                'user_agent'    => mb_substr((string) $request->userAgent(), 0, 512),
            ]);
        } catch (Throwable $e) {
            Log::warning('search log write failed', ['err' => $e->getMessage()]);
        }
    }

    /**
     * The ids of the rows that match any one of the given queries, each of
     * which selects a single `id` column.
     *
     * A row can match on its own text or through something it is linked to.
     * Written as one WHERE with ORs, MySQL gives up on the FULLTEXT index and
     * reads the whole table, twice with the page count (#2393). As a UNION
     * each part uses its own index. The ids are fetched here and not left as
     * a subquery: given the subquery, MySQL still starts from every visible
     * row and looks each one up in it.
     *
     * @param  non-empty-list<QueryBuilder>  $queries
     * @return list<int>
     */
    private function idsMatchingAny(array $queries): array
    {
        $union = array_shift($queries);
        foreach ($queries as $query) {
            $union->union($query);
        }

        return $union->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * The ids of the rows whose own text (name, short, description) matches the keyword.
     */
    private function textMatchIds(string $table, string $keyword, bool $useFulltext): QueryBuilder
    {
        $query = DB::table($table)->select("$table.id");

        return $useFulltext
            ? $query->whereRaw(
                "MATCH($table.name,$table.short,$table.description) AGAINST (? IN BOOLEAN MODE)",
                [$this->booleanQuery($keyword)]
            )
            : $query->where("$table.name", 'like', '%' . $keyword . '%');
    }

    /**
     * The ids of the rows with the keyword in their name, whatever the
     * punctuation and spacing. A route of its own beside the FULLTEXT one,
     * which only knows whole words.
     */
    private function nameMatchIds(string $table, SearchName $name): QueryBuilder
    {
        return $name->whereContains(DB::table($table)->select("$table.id"), "$table.name");
    }

    /**
     * The ids of the entities that have the keyword as an alias.
     *
     * @return list<int>
     */
    private function aliasedEntityIds(SearchName $name): array
    {
        $query = DB::table('alias_entity')->join('aliases', 'aliases.id', '=', 'alias_entity.alias_id');

        return $name->whereEquals($query, 'aliases.name')
            ->distinct()
            ->pluck('alias_entity.entity_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Order results into three time buckets so upcoming events always come
     * before recent-past, which come before older — keeping discovery of
     * upcoming events as the primary use case for the site.
     *
     * @param  Builder<*>  $query
     */
    private function applyRecencyBucketOrder(Builder $query, string $table): void
    {
        // start_at NULL is treated as "older" so undated rows don't outrank
        // real upcoming events, and sorted after dated rows in that bucket.
        $query->orderByRaw(
            "CASE
                WHEN {$table}.start_at IS NULL                      THEN 2
                WHEN {$table}.start_at >= NOW()                     THEN 0
                WHEN {$table}.start_at >= NOW() - INTERVAL 60 DAY   THEN 1
                ELSE                                                     2
            END ASC"
        );
    }

    /**
     * Order by date within a time bucket: upcoming rows ascending (soonest
     * first), past ones descending (most recent first). Date order outranks
     * fulltext relevance, which callers may append as a tiebreaker.
     *
     * @param  Builder<*>  $query
     */
    private function applyDateOrder(Builder $query, string $table): void
    {
        $query->orderByRaw("{$table}.start_at IS NULL ASC");
        $query->orderByRaw("ABS(TIMESTAMPDIFF(SECOND, NOW(), {$table}.start_at)) ASC");
    }

    /**
     * Case-insensitive name comparison closure for whereHas relationships.
     */
    private function ciNameMatch(string $keyword): \Closure
    {
        return function ($q) use ($keyword) {
            $q->whereRaw('LOWER(name) = ?', [mb_strtolower($keyword)]);
        };
    }

    private function useFulltext(string $keyword): bool
    {
        // Strip non-alphanumeric to estimate token length the FT parser will keep.
        $stripped = preg_replace('/[^\p{L}\p{N}]+/u', '', $keyword) ?? '';
        return mb_strlen($stripped) >= self::FULLTEXT_MIN_LENGTH;
    }

    /**
     * Build a BOOLEAN MODE query string. Each safe token becomes `+token*` so all
     * terms are required and prefix-expanded. The input is split at punctuation,
     * as the index is, which also strips the operators.
     */
    private function booleanQuery(string $keyword): string
    {
        $tokens = preg_split('/[^\p{L}\p{N}_]+/u', $keyword, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $parts = [];
        foreach ($tokens as $token) {
            if (mb_strlen($token) >= self::FULLTEXT_MIN_LENGTH) {
                $parts[] = '+' . $token . '*';
            }
        }
        return implode(' ', $parts === [] ? $tokens : $parts);
    }

    /**
     * Total for simplePaginate'd sections so the search page can show counts.
     *
     * @param  Builder<*>  $base
     * @param  array<int, string>  $columns
     */
    private function countLike(Builder $base, array $columns, string $keyword): int
    {
        $base->where(function (Builder $q) use ($columns, $keyword) {
            foreach ($columns as $col) {
                $q->orWhere($col, 'like', '%' . $keyword . '%');
            }
        });
        return $base->count();
    }
}
