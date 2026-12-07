<?php

namespace App\Services;

use App\Models\Event;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Provides the date range covered by real event data, used to clamp
 * date-navigable listings (/events/upcoming/{date}, /events/add/{date})
 * so crawlers can't walk day-by-day into decades with no events.
 */
class EventDateRange
{
    protected const CACHE_KEY = 'event-date-range';
    protected const CACHE_TTL = 3600;

    /**
     * @return array{min: Carbon, max: Carbon}
     */
    public function bounds(): array
    {
        $bounds = Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function (): array {
            $row = Event::query()
                ->selectRaw('MIN(start_at) as min_start, MAX(COALESCE(last_start_at, start_at)) as max_start')
                ->toBase()
                ->first();

            return [
                'min' => $row && $row->min_start ? (string) $row->min_start : null,
                'max' => $row && $row->max_start ? (string) $row->max_start : null,
            ];
        });

        return [
            'min' => $bounds['min'] ? Carbon::parse($bounds['min']) : Carbon::now(),
            'max' => $bounds['max'] ? Carbon::parse($bounds['max']) : Carbon::now(),
        ];
    }

    /**
     * Drop the cached range, so a new event outside it is reachable straight away (#2344).
     */
    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * The days of the home page's date strip: a week of days that have a
     * page, starting today, or at $base once it is outside this week.
     *
     * @return list<Carbon>
     */
    public function strip(Carbon|string $base, int $days = 7): array
    {
        $today = Carbon::now('America/New_York')->startOfDay();
        $base = Carbon::parse(Carbon::parse($base)->format('Y-m-d'), 'America/New_York');
        $start = $base->between($today, $today->copy()->addDays($days - 1)) ? $today : $base;

        $strip = [];
        for ($offset = 0; $offset < $days; $offset++) {
            $day = $start->copy()->addDays($offset);
            if ($this->contains(Carbon::parse($day->format('Y-m-d')))) {
                $strip[] = $day;
            }
        }

        return $strip;
    }

    public function contains(Carbon $date): bool
    {
        $bounds = $this->bounds();

        return $date->between($bounds['min']->copy()->startOfDay(), $bounds['max']->copy()->endOfDay());
    }
}
