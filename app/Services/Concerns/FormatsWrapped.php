<?php

namespace App\Services\Concerns;

use App\Models\Entity;
use App\Models\Event;
use App\Services\EventTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What every Wrapped builder needs (#2521): the nights of a list of events,
 * and how dates, hours and small numbers are written on a card.
 */
trait FormatsWrapped
{
    /** The year the Wrapped is of. */
    protected int $year;

    /** Now in Pittsburgh: what "so far" and "still to come" go by. */
    protected CarbonImmutable $now;

    /**
     * One row per night of each event: [event id, 'Y-m-d', 'Y-m-d H:i:s'],
     * in order. The events need `start_at`, `last_start_at` and `showings`.
     *
     * @param iterable<int, Event> $events
     *
     * @return Collection<int, array{event: int, date: string, at: string}>
     */
    protected function occurrences(iterable $events): Collection
    {
        // the stored strings, not Event::occurrences(): the wall-clock digits are
        // all that is needed, and there can be thousands of these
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
     * A venue's neighbourhood, unless its address is withheld.
     */
    protected function neighbourhood(Entity $venue): ?string
    {
        $location = $venue->getPrimaryLocation();
        if (!$location || $location->isAddressGuarded()) {
            return null;
        }

        return trim((string) $location->neighborhood) ?: null;
    }

    protected function yearOf(string $date): int
    {
        return (int) substr($date, 0, 4);
    }

    /**
     * Days of the year so far: all of it once the year is over.
     */
    protected function daysElapsed(): int
    {
        $start = CarbonImmutable::create($this->year, 1, 1, 0, 0, 0, EventTime::ZONE);
        if ($this->now->year > $this->year) {
            return $start->daysInYear;
        }

        return max(1, $this->now->dayOfYear);
    }

    protected function word(int $n): string
    {
        return [1 => 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten'][$n] ?? number_format($n);
    }

    protected function shortDate(string $date): string
    {
        return CarbonImmutable::parse($date)->format('M j');
    }

    /**
     * "Jan 13 to 18", or "Jan 30 to Feb 2" across a month end.
     */
    protected function dateRange(string $from, string $to): string
    {
        $start = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);
        if ($start->equalTo($end)) {
            return $start->format('M j');
        }

        return $start->format('M j').' to '.$end->format($start->month === $end->month ? 'j' : 'M j');
    }

    protected function hourLabel(int $hour): string
    {
        return match ($hour) {
            0 => 'midnight',
            12 => 'noon',
            default => CarbonImmutable::createFromTime($hour)->format('g A'),
        };
    }

    /**
     * Every photo URL in a payload: the `img` and `thumb` of a card or of
     * anything listed in it, and the `flyers` lists. The share video reads its
     * photos through the site, and these are the only ones it may ask for.
     * resources/assets/js/wrapped-video.js collects the same keys.
     *
     * @param array<string, mixed>|null $payload
     *
     * @return list<string>
     */
    public static function photoUrls(?array $payload): array
    {
        $urls = [];
        $walk = function (mixed $value, int|string $key) use (&$walk, &$urls): void {
            if (is_array($value)) {
                foreach ($value as $k => $v) {
                    // the items of a list belong to the key the list is under
                    $walk($v, is_int($k) ? $key : $k);
                }
            } elseif (is_string($value) && $value !== '' && in_array($key, ['img', 'thumb', 'flyers'], true)) {
                $urls[$value] = true;
            }
        };
        $walk($payload ?? [], '');

        return array_map('strval', array_keys($urls));
    }
}
