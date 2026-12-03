<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserWrapped;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * When a Wrapped is offered and where it is kept (#2507).
 *
 * Nothing is built ahead of time: a user's Wrapped is computed the first time
 * it is opened and stored in user_wrapped. While its year is still running a
 * stored one is rebuilt when it is more than a day old, so late-December shows
 * land; once the year is over it is left as it is.
 *
 * The year's Wrapped opens on December 1 and is offered (prompt, menu link)
 * until January 31. Earlier years stay open for good.
 */
class UserWrappedService
{
    /** How long a stored Wrapped of the running year is served before it is rebuilt. */
    private const FRESH_HOURS = 24;

    public function __construct(private UserWrappedBuilder $builder)
    {
    }

    /**
     * Now in Pittsburgh, which is what the season and "still to come" go by.
     */
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now(EventTime::ZONE);
    }

    /**
     * The year being offered right now: this year from December 1, last year
     * through January 31, otherwise none.
     */
    public function seasonYear(): ?int
    {
        $now = $this->now();

        return match ($now->month) {
            12 => $now->year,
            1 => $now->year - 1,
            default => null,
        };
    }

    /**
     * Whether $year could have a Wrapped at all: a year the site has shows
     * for, up to this one. Routes take any digits, so they check this first.
     */
    public function isYear(int $year): bool
    {
        return $year >= 1970 && $year <= $this->now()->year;
    }

    /**
     * Whether $year's Wrapped can be opened yet: from December 1 of that year.
     */
    public function isOpen(int $year): bool
    {
        $now = $this->now();

        return $year < $now->year || ($year === $now->year && 12 === $now->month);
    }

    /**
     * The years the user has a Wrapped for, newest first: open years in which
     * they marked at least one show as attending.
     *
     * @return list<int>
     */
    public function availableYears(User $user): array
    {
        return array_values(array_filter(
            $this->builder->attendedYears($user),
            fn (int $year) => $this->isOpen($year)
        ));
    }

    /**
     * Whether the user marked any show of the year as attending. Asked on page
     * views during the season, so the answer is kept for a while.
     */
    public function hasShows(User $user, int $year): bool
    {
        return (bool) Cache::remember(
            sprintf('wrapped-has-shows:%d:%d', $user->id, $year),
            now()->addHours(6),
            fn () => $this->builder->attendedCount($user, $year) > 0
        );
    }

    /**
     * The stored row for the user and year, new and unsaved when there is none.
     */
    public function row(User $user, int $year): UserWrapped
    {
        return UserWrapped::query()->firstOrNew(['user_id' => $user->id, 'year' => $year]);
    }

    /**
     * The user's Wrapped for the year, built now if it was never built or has
     * gone stale. Null when they marked no show of that year.
     */
    public function get(User $user, int $year): ?UserWrapped
    {
        $wrapped = $this->row($user, $year);

        if (!$this->isStale($wrapped)) {
            return $wrapped;
        }

        return $this->generate($user, $year, $wrapped);
    }

    /**
     * Build and store the Wrapped, replacing what was stored. Keeps the
     * watched and dismissed marks. Null, and nothing stored, when the user
     * marked no show of that year.
     */
    public function generate(User $user, int $year, ?UserWrapped $wrapped = null): ?UserWrapped
    {
        $wrapped ??= $this->row($user, $year);
        $payload = $this->builder->build($user, $year, $this->now());

        if (0 === $payload['shows']) {
            return null;
        }

        $wrapped->payload = $payload;
        $wrapped->generated_at = now();
        $wrapped->save();

        return $wrapped;
    }

    /**
     * What the "Watch your Wrapped?" prompt needs, or null when it isn't due:
     * in season, the user has shows for the year, and they have neither
     * watched it nor dismissed the prompt.
     *
     * @return array{year: int, watch_url: string, dismiss_url: string, flyers: list<string>}|null
     */
    public function promptFor(?User $user): ?array
    {
        $year = $this->seasonYear();
        if (!$user || null === $year) {
            return null;
        }

        $wrapped = UserWrapped::query()->where('user_id', $user->id)->where('year', $year)->first();
        if ($wrapped && ($wrapped->viewed_at || $wrapped->dismissed_at)) {
            return null;
        }

        if (!$this->hasShows($user, $year)) {
            return null;
        }

        return [
            'year' => $year,
            'watch_url' => route('users.wrapped', ['user' => $user->id, 'year' => $year]),
            'dismiss_url' => route('users.wrapped.dismiss', ['user' => $user->id, 'year' => $year]),
            'flyers' => $this->builder->promptFlyers($user, $year),
        ];
    }

    public function markViewed(UserWrapped $wrapped): void
    {
        if (null === $wrapped->viewed_at) {
            $wrapped->viewed_at = now();
            $wrapped->save();
        }
    }

    public function dismiss(User $user, int $year): void
    {
        $wrapped = $this->row($user, $year);
        if (null === $wrapped->dismissed_at) {
            $wrapped->dismissed_at = now();
            $wrapped->save();
        }
    }

    /**
     * Never built, built by an older version of the builder, or more than a
     * day old while its year can still change.
     */
    private function isStale(UserWrapped $wrapped): bool
    {
        if (!$wrapped->exists || null === $wrapped->payload || null === $wrapped->generated_at) {
            return true;
        }

        if (($wrapped->payload['version'] ?? 0) !== UserWrappedBuilder::VERSION) {
            return true;
        }

        // frozen after January 1 of the next year
        $frozen = $this->now()->format('Y-m-d') > ($wrapped->year + 1).'-01-01';

        return !$frozen && $wrapped->generated_at->lt(now()->subHours(self::FRESH_HOURS));
    }
}
