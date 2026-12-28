<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserWrapped;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;

/**
 * When a Wrapped is offered and where it is kept (#2507).
 *
 * Nothing is built ahead of time: a user's Wrapped is computed the first time
 * it is opened and stored in user_wrapped. While its year is still running a
 * stored one is rebuilt when it is more than a day old, so late-December shows
 * land; once the year is over it is left as it is.
 *
 * The year's Wrapped opens on December 1 and is offered (prompt, menu link,
 * banners) through January 7. It can still be opened after that, as can
 * earlier years, and the next one is offered from the next December 1.
 */
class UserWrappedService
{
    /** How long a stored Wrapped of the running year is served before it is rebuilt. */
    private const FRESH_HOURS = 24;

    /** The last day of January on which last year's Wrapped is still offered. */
    public const LAST_OFFER_DAY = 7;

    /**
     * The cookie a closed banner leaves behind, holding the year it was closed
     * for. Set by the page's script, so EncryptCookies leaves it alone.
     */
    public const CLOSED_COOKIE = 'wrapped_closed';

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
     * through the first week of January, otherwise none.
     */
    public function seasonYear(): ?int
    {
        $now = $this->now();

        return match (true) {
            12 === $now->month => $now->year,
            1 === $now->month && $now->day <= self::LAST_OFFER_DAY => $now->year - 1,
            default => null,
        };
    }

    /**
     * Whether this browser closed the Wrapped banners of $year with their ×.
     * Next year's are another year's, so they show again.
     */
    public function bannersClosed(int $year): bool
    {
        return (string) $year === request()->cookie(self::CLOSED_COOKIE);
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
     * views during the season, so a yes is kept for a while; a no is asked
     * again, so the offer appears as soon as they mark their first show.
     */
    public function hasShows(User $user, int $year): bool
    {
        $key = sprintf('wrapped-has-shows:%d:%d', $user->id, $year);
        if (Cache::get($key)) {
            return true;
        }

        $has = $this->builder->hasAttended($user, $year);
        if ($has) {
            Cache::put($key, true, now()->addHours(6));
        }

        return $has;
    }

    /**
     * The stored row for the user and year, new and unsaved when there is none.
     */
    public function row(User $user, int $year): UserWrapped
    {
        return UserWrapped::query()->firstOrNew(['user_id' => $user->id, 'year' => $year]);
    }

    /**
     * Every photo URL in a stored Wrapped: the `img` and `thumb` of a card or
     * of anything listed in it, and the `flyers` lists. The share video reads
     * its photos through the site, and these are the only ones it may ask for.
     * resources/assets/js/wrapped-video.js collects the same keys.
     *
     * @return list<string>
     */
    public function imageUrls(UserWrapped $wrapped): array
    {
        return UserWrappedBuilder::photoUrls($wrapped->payload);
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

        return $this->store($wrapped, ['payload' => $payload, 'generated_at' => now()]);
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

    /**
     * The Wrapped line of the weekly emails (#2583), or null for no line. Only
     * from January 1 to the last day of the season, so it is in one weekly
     * send a year, once the year it is about is complete.
     *
     * Points at the member's own Wrapped while the site would still offer it
     * to them, otherwise at the whole site's, which anyone can open.
     *
     * @return array{year: int, own: bool, url: string}|null
     */
    public function emailLineFor(?User $user): ?array
    {
        $year = $this->seasonYear();
        if (!$user || null === $year || $year === $this->now()->year) {
            return null;
        }

        $offer = $this->promptFor($user);
        // looked up here, as SubjectWrappedService is built with this service
        if (!$offer && app(SubjectWrappedService::class)->offeredYear(null) !== $year) {
            return null;
        }

        return [
            'year' => $year,
            'own' => null !== $offer,
            'url' => Utm::email($offer['watch_url'] ?? route('wrapped.site', ['year' => $year]), Utm::WRAPPED.$year),
        ];
    }

    public function markViewed(UserWrapped $wrapped): void
    {
        if (null === $wrapped->viewed_at) {
            $this->store($wrapped, ['viewed_at' => now()]);
        }
    }

    public function dismiss(User $user, int $year): void
    {
        $wrapped = $this->row($user, $year);
        if (null === $wrapped->dismissed_at) {
            $this->store($wrapped, ['dismissed_at' => now()]);
        }
    }

    /**
     * Save the row. Two first opens at once (a double click, two tabs) both
     * find no row and both insert; the one that loses writes to the winner's.
     *
     * @param array<string, mixed> $attributes
     */
    private function store(UserWrapped $wrapped, array $attributes): UserWrapped
    {
        try {
            $wrapped->forceFill($attributes)->save();

            return $wrapped;
        } catch (UniqueConstraintViolationException) {
            $existing = UserWrapped::query()
                ->where('user_id', $wrapped->user_id)
                ->where('year', $wrapped->year)
                ->firstOrFail();
            $existing->forceFill($attributes)->save();

            return $existing;
        }
    }

    /**
     * Never built, built by an older version of the builder, or more than a
     * day old and not yet the final one: the one built after its year ended.
     */
    private function isStale(UserWrapped $wrapped): bool
    {
        if (!$wrapped->exists || null === $wrapped->payload || null === $wrapped->generated_at) {
            return true;
        }

        if (($wrapped->payload['version'] ?? 0) !== UserWrappedBuilder::VERSION) {
            return true;
        }

        // final once it was built after January 1 of the next year; one built
        // in December and not opened again until later still gets that last build
        $yearOver = CarbonImmutable::create($wrapped->year + 1, 1, 2, 0, 0, 0, EventTime::ZONE);
        $final = $wrapped->generated_at->greaterThanOrEqualTo($yearOver);

        return !$final && $wrapped->generated_at->lt(now()->subHours(self::FRESH_HOURS));
    }
}
