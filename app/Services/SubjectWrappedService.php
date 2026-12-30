<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Series;
use App\Models\SubjectWrapped;
use App\Models\Tag;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;

/**
 * Where the Wrapped of an entity, tag, series or the site is kept, and when
 * it is offered (#2521). Like a user's (UserWrappedService, which owns the
 * season) it is built the first time it is opened, rebuilt at most once a day
 * while its year is running, and left alone once the year is over.
 */
class SubjectWrappedService
{
    /** How long a stored Wrapped of the running year is served before it is rebuilt. */
    private const FRESH_HOURS = 24;

    public function __construct(
        private UserWrappedService $season,
        private TagWrappedBuilder $tags,
        private EntityWrappedBuilder $entities,
        private SeriesWrappedBuilder $series,
        private SiteWrappedBuilder $site,
    ) {
    }

    /**
     * The stored row for the subject and year, new and unsaved when there is
     * none. Null for the site.
     */
    public function row(Entity|Tag|Series|null $subject, int $year): SubjectWrapped
    {
        return SubjectWrapped::query()->firstOrNew([
            'subject_type' => $this->typeOf($subject),
            'subject_id' => $subject ? (int) $subject->getKey() : 0,
            'year' => $year,
        ]);
    }

    /**
     * The subject's Wrapped for the year, built now if it was never built or
     * has gone stale. Null when the subject has too little in that year.
     *
     * @phpstan-impure
     */
    public function get(Entity|Tag|Series|null $subject, int $year): ?SubjectWrapped
    {
        $wrapped = $this->row($subject, $year);

        if (!$this->isStale($wrapped)) {
            return $wrapped;
        }

        if (!$wrapped->exists || null === $wrapped->payload) {
            return $this->generate($subject, $year, $wrapped);
        }

        // one request rebuilds a stale one; the others get what is stored meanwhile
        $lock = Cache::lock('subject-wrapped-build:'.$wrapped->id, 120);
        if (!$lock->get()) {
            return $wrapped;
        }

        try {
            return $this->generate($subject, $year, $wrapped);
        } finally {
            $lock->release();
        }
    }

    /**
     * Build and store the Wrapped, replacing what was stored. Null, and
     * nothing new stored, when the subject has too little in that year.
     */
    public function generate(Entity|Tag|Series|null $subject, int $year, ?SubjectWrapped $wrapped = null): ?SubjectWrapped
    {
        $wrapped ??= $this->row($subject, $year);
        $payload = $this->build($subject, $year);

        if ($payload['shows'] < $this->minimum($subject)) {
            return null;
        }

        return $this->store($wrapped, ['payload' => $payload, 'generated_at' => now()]);
    }

    /**
     * The year whose Wrapped the subject's page (the home page, for the site)
     * should offer right now, or null: in season, and enough public events. Asked on
     * page views, so the answer is kept for a few hours.
     */
    public function offeredYear(Entity|Tag|Series|null $subject): ?int
    {
        $year = $this->season->seasonYear();
        if (null === $year) {
            return null;
        }

        $key = sprintf('subject-wrapped-offered:%s:%d:%d', $this->typeOf($subject), $subject ? $subject->getKey() : 0, $year);
        $enough = Cache::remember($key, now()->addHours(6), fn () => $this->count($subject, $year) >= $this->minimum($subject));

        return $enough ? $year : null;
    }

    /**
     * Make an entity's or a series' Wrapped public, or private again.
     */
    public function setPublic(SubjectWrapped $wrapped, bool $public): void
    {
        $this->store($wrapped, ['public_at' => $public ? ($wrapped->public_at ?? now()) : null]);
    }

    /**
     * What an entity's or a series' own page shows the viewer about its
     * Wrapped, or null for nothing: in season, enough public events, and
     * either the viewer can edit the subject or its Wrapped is public.
     *
     * @return array{year: int, url: string, name: string, note: string}|null
     */
    public function offerFor(Entity|Series $subject, ?User $viewer): ?array
    {
        $year = $this->offeredYear($subject);
        if (null === $year) {
            return null;
        }

        $public = $this->row($subject, $year)->isPublic();
        $mine = $viewer && $viewer->can('update', $subject);
        if (!$public && !$mine) {
            return null;
        }

        return [
            'year' => $year,
            'url' => $subject instanceof Entity
                ? route('entities.wrapped', ['entity' => $subject->slug, 'year' => $year])
                : route('series.wrapped', ['series' => $subject->slug, 'year' => $year]),
            'name' => (string) $subject->name,
            'note' => match (true) {
                !$mine => 'The year in shows, as a story you can save as a video.',
                $subject instanceof Entity && EntityStatus::UNLISTED === (int) $subject->entity_status_id => 'Only admins can see it: an unlisted entity\'s Wrapped can\'t be made public.',
                $public => 'Public: anyone can watch it. You can make it private again on its last card.',
                default => 'Only the people who can edit this page can see it. You can make it public on its last card.',
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function build(Entity|Tag|Series|null $subject, int $year): array
    {
        $now = $this->season->now();

        return match (true) {
            $subject instanceof Tag => $this->tags->build($subject, $year, $now),
            $subject instanceof Entity => $this->entities->build($subject, $year, $now),
            $subject instanceof Series => $this->series->build($subject, $year, $now),
            default => $this->site->build($year, $now),
        };
    }

    private function count(Entity|Tag|Series|null $subject, int $year): int
    {
        return match (true) {
            $subject instanceof Tag => $this->tags->count($subject, $year),
            $subject instanceof Entity => $this->entities->count($subject, $year),
            $subject instanceof Series => $this->series->count($subject, $year),
            default => $this->site->count($year),
        };
    }

    private function minimum(Entity|Tag|Series|null $subject): int
    {
        return $subject instanceof Series ? SeriesWrappedBuilder::MIN_EVENTS : SubjectWrappedBuilder::MIN_EVENTS;
    }

    private function version(SubjectWrapped $wrapped): int
    {
        return match ($wrapped->subject_type) {
            SubjectWrapped::TAG => TagWrappedBuilder::VERSION,
            SubjectWrapped::ENTITY => EntityWrappedBuilder::VERSION,
            SubjectWrapped::SERIES => SeriesWrappedBuilder::VERSION,
            default => SiteWrappedBuilder::VERSION,
        };
    }

    private function typeOf(Entity|Tag|Series|null $subject): string
    {
        return match (true) {
            $subject instanceof Entity => SubjectWrapped::ENTITY,
            $subject instanceof Tag => SubjectWrapped::TAG,
            $subject instanceof Series => SubjectWrapped::SERIES,
            default => SubjectWrapped::SITE,
        };
    }

    /**
     * Save the row. Two first opens at once both find no row and both
     * insert; the one that loses writes to the winner's.
     *
     * @param array<string, mixed> $attributes
     */
    private function store(SubjectWrapped $wrapped, array $attributes): SubjectWrapped
    {
        try {
            $wrapped->forceFill($attributes)->save();

            return $wrapped;
        } catch (UniqueConstraintViolationException) {
            $existing = SubjectWrapped::query()
                ->where('subject_type', $wrapped->subject_type)
                ->where('subject_id', $wrapped->subject_id)
                ->where('year', $wrapped->year)
                ->firstOrFail();
            $existing->forceFill($attributes)->save();

            return $existing;
        }
    }

    /**
     * Never built, built by an older version of its builder, or more than a
     * day old and not yet the final one: the one built after its year ended.
     */
    private function isStale(SubjectWrapped $wrapped): bool
    {
        if (!$wrapped->exists || null === $wrapped->payload || null === $wrapped->generated_at) {
            return true;
        }

        if (($wrapped->payload['version'] ?? 0) !== $this->version($wrapped)) {
            return true;
        }

        $yearOver = CarbonImmutable::create($wrapped->year + 1, 1, 2, 0, 0, 0, EventTime::ZONE);
        $final = $wrapped->generated_at->greaterThanOrEqualTo($yearOver);

        return !$final && $wrapped->generated_at->lt(now()->subHours(self::FRESH_HOURS));
    }
}
