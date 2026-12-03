<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\Series;
use App\Models\SubjectWrapped;
use App\Models\Tag;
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
     */
    public function get(Entity|Tag|Series|null $subject, int $year): ?SubjectWrapped
    {
        $wrapped = $this->row($subject, $year);

        return $this->isStale($wrapped) ? $this->generate($subject, $year, $wrapped) : $wrapped;
    }

    /**
     * Build and store the Wrapped, replacing what was stored. Null, and
     * nothing new stored, when the subject has too little in that year.
     */
    public function generate(Entity|Tag|Series|null $subject, int $year, ?SubjectWrapped $wrapped = null): ?SubjectWrapped
    {
        $wrapped ??= $this->row($subject, $year);
        $payload = $this->build($subject, $year);

        if ($payload['shows'] < SubjectWrappedBuilder::MIN_EVENTS) {
            return null;
        }

        return $this->store($wrapped, ['payload' => $payload, 'generated_at' => now()]);
    }

    /**
     * The year whose Wrapped the subject's page should offer right now, or
     * null: in season, and the subject has enough public events. Asked on
     * page views, so the answer is kept for a few hours.
     */
    public function offeredYear(Entity|Tag|Series|null $subject): ?int
    {
        $year = $this->season->seasonYear();
        if (null === $year) {
            return null;
        }

        $key = sprintf('subject-wrapped-offered:%s:%d:%d', $this->typeOf($subject), $subject ? $subject->getKey() : 0, $year);
        $enough = Cache::remember($key, now()->addHours(6), fn () => $this->count($subject, $year) >= SubjectWrappedBuilder::MIN_EVENTS);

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
     * @return array<string, mixed>
     */
    private function build(Entity|Tag|Series|null $subject, int $year): array
    {
        $now = $this->season->now();

        return match (true) {
            $subject instanceof Tag => $this->tags->build($subject, $year, $now),
            default => throw new \LogicException('No Wrapped is built for this yet.'),
        };
    }

    private function count(Entity|Tag|Series|null $subject, int $year): int
    {
        return match (true) {
            $subject instanceof Tag => $this->tags->count($subject, $year),
            default => 0,
        };
    }

    private function version(SubjectWrapped $wrapped): int
    {
        return match ($wrapped->subject_type) {
            SubjectWrapped::TAG => TagWrappedBuilder::VERSION,
            default => 0,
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
