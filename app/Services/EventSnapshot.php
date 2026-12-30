<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventShowing;
use Carbon\Carbon;

/**
 * What someone going to an event needs to know, as it was at one moment: when,
 * where, and whether it is on. AttendeeNotifier compares two of them (#2621).
 */
final readonly class EventSnapshot
{
    private const FORMAT = 'Y-m-d H:i:s';

    /**
     * @param string            $since the moment that decides which dates are still to come
     * @param array<int, string> $dates the starts at or after it, earliest first
     */
    public function __construct(
        public string $since,
        public array $dates,
        public ?int $venueId,
        public ?string $venue,
        public bool $cancelled,
    ) {
    }

    /**
     * Give $since to compare with an earlier snapshot, so that a date which has
     * begun in the meantime doesn't look like one that was dropped.
     */
    public static function of(Event $event, ?string $since = null): self
    {
        $since ??= Carbon::now()->format(self::FORMAT);

        return new self(
            $since,
            $event->occurrences()
                ->map(fn (EventShowing $showing): string => $showing->start_at->format(self::FORMAT))
                ->filter(fn (string $start): bool => $start >= $since)
                ->values()
                ->all(),
            $event->venue_id === null ? null : (int) $event->venue_id,
            $event->venueLabel(),
            $event->isCancelled(),
        );
    }

    public function isUpcoming(): bool
    {
        return $this->dates !== [];
    }

    /** A date to come is no longer one of the dates. One added to a run moves nobody. */
    public function dateMoved(self $now): bool
    {
        return array_diff($this->dates, $now->dates) !== [];
    }

    public function venueMoved(self $now): bool
    {
        return $this->venueId !== $now->venueId;
    }

    /** Whether the people going should hear about the difference. */
    public function differsFrom(self $now): bool
    {
        if (!$this->isUpcoming()) {
            return false;
        }

        if ($this->cancelled || $now->cancelled) {
            return $this->cancelled !== $now->cancelled;
        }

        return $this->dateMoved($now) || $this->venueMoved($now);
    }

    /** @return array<int, string> the dates as an email writes them */
    public function dateLabels(): array
    {
        return array_map(fn (string $date): string => Carbon::parse($date)->format('l F jS Y, g:i A'), $this->dates);
    }
}
