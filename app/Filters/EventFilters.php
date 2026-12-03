<?php

namespace App\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class EventFilters extends QueryFilter
{
    /**
     * The signed-in user's "Display Type" options, as filter value => label.
     */
    public const DISPLAY_TYPES = [
        'all' => 'All Events',
        'recommended' => 'Recommended Events',
        'attending' => 'Events Attending',
        'not_attending' => 'Events Not Attending',
        'created' => 'Events Created',
        'not_created' => 'Events Not Created',
    ];

    public function id(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->where('events.id', '=', $value);
        } else {
            return $this->builder;
        }
    }

    public function name(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->where('events.name', 'like', '%'.$value.'%');
        } else {
            return $this->builder;
        }
    }

    public function description(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->where('events.description', 'like', '%'.$value.'%');
        } else {
            return $this->builder;
        }
    }

    public function venue(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->whereHas('venue', function ($q) use ($value) {
                $q->where('slug','like', '%'.$value.'%');
            });
        } else {
            return $this->builder;
        }
    }

    public function promoter(?string $value = null): Builder
    {
        if (isset($value)) {
            // exact: a partial match let "inter" pull in "winterforge" (#2361)
            return $this->builder->whereHas('promoter', function ($q) use ($value) {
                $q->where('slug', '=', $value);
            });
        } else {
            return $this->builder;
        }
    }

    public function tag(mixed $value = null): Builder
    {
        if (!isset($value)) {
            return $this->builder;
        }

        $values = collect(is_array($value) ? $value : explode(',', (string) $value))
            ->map(fn ($item) => trim((string) $item))
            ->filter(fn ($item) => $item !== '')
            ->values()
            ->all();

        if (empty($values)) {
            return $this->builder;
        }

        if (count($values) > 1) {
            return $this->builder->whereHas('tags', function ($q) use ($values) {
                $q->whereIn('slug', $values);
            });
        }

        return $this->builder->whereHas('tags', function ($q) use ($values) {
            $q->where('slug', '=', $values[0]);
        });
    }

    public function tag_all(mixed $value = null): Builder
    {
        if (!isset($value)) {
            return $this->builder;
        }

        $values = collect(is_array($value) ? $value : explode(',', (string) $value))
            ->map(fn ($item) => trim((string) $item))
            ->filter(fn ($item) => $item !== '')
            ->values()
            ->all();

        if (empty($values)) {
            return $this->builder;
        }

        foreach ($values as $val) {
            $this->builder->whereHas('tags', function ($q) use ($val) {
                $q->where('slug', '=', $val);
            });
        }

        return $this->builder;
    }

    public function related(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->whereHas('entities', function ($q) use ($value) {
                $q->where('slug', '=', $value);
            });
        } else {
            return $this->builder;
        }
    }

    public function series(?string $value = null): Builder
    {
        if (isset($value)) {
            // the panel sends the slug; API callers may still send the name
            return $this->builder->whereHas('series', function ($q) use ($value) {
                $q->where(function ($q) use ($value) {
                    $q->where('series.slug', '=', $value)
                        ->orWhere('series.name', '=', ucfirst($value));
                });
            });
        } else {
            return $this->builder;
        }
    }

    public function event_type(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->whereHas('eventType', function ($q) use ($value) {
                $q->where('event_types.slug', '=', $value);
            });
        } else {
            return $this->builder;
        }
    }

    public function start_at(mixed $value = null): Builder
    {
        // if not an array, do not process

        if (isset($value)) {
            if (!is_array($value)) {
                return $this->builder;
            }
        
            // any of the event's dates counts, so a short run matches on each
            // showing and stays in an "upcoming" list until its last one (#2375)
            $bound = fn (string $key) => isset($value[$key]) && is_string($value[$key]) && '' !== $value[$key] ? $value[$key] : null;
            $start = $bound('start');
            $end = $bound('end');

            $this->builder->scopes(['occurringBetween' => [$start, $end]]);
            if (null !== $start) {
                // shown, and sorted, by its first date on or after the start
                $this->builder->scopes(['withNextStart' => [$start]]);
            }

            return $this->builder;
        } else {
            return $this->builder;
        }
    }


    public function end_at(mixed $value = null): Builder
    {
        // if not an array, do not process

        if (isset($value)) {
            if (!is_array($value)) {
                return $this->builder;
            }

            if (isset($value['start']) && $start = $value['start']) {
                $this->builder->where('end_at', '>=', $start);
            }

            if (isset($value['end']) && $end = $value['end']) {
                $this->builder->where('end_at', '<=', $end);
            }

            return $this->builder;
        } else {
            return $this->builder;
        }
    }

    public function ages(?string $value = null): Builder
    {
        // digits only: MySQL reads "abc" as 0, which matched every all-ages event
        if (isset($value) && ctype_digit($value)) {
            return $this->builder->where('events.min_age', '=', (int) $value);
        }

        return $this->builder;
    }

    /**
     * An age policy from AudienceFilter::AGE_OPTIONS, e.g. all_ages or 21_plus.
     */
    public function age(?string $value = null): Builder
    {
        return AudienceFilter::applyAge($this->builder, 'events.min_age', $value);
    }

    /**
     * "free", or the most the door price may be in dollars.
     */
    public function price(?string $value = null): Builder
    {
        return AudienceFilter::applyPrice($this->builder, 'events.door_price', $value);
    }

    public function has_tickets(?string $value = null): Builder
    {
        if (!$value) {
            return $this->builder;
        }

        return $this->builder->whereNotNull('events.ticket_link')->where('events.ticket_link', '!=', '');
    }

    /**
     * With a photo (1, true, yes) or without one (0, false, no).
     */
    public function has_photo(?string $value = null): Builder
    {
        return HasPhotoFilter::apply($this->builder, $value);
    }

    public function is_benefit(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->where('events.is_benefit', '=', $value);
        } else {
            return $this->builder;
        }
    }

    public function door_price(mixed $value = null): Builder
    {
        if (!isset($value) || !is_array($value)) {
            return $this->builder;
        }

        if (array_key_exists('min', $value) && is_numeric($value['min'])) {
            $this->builder->where('events.door_price', '>=', (float) $value['min']);
        }

        if (array_key_exists('max', $value) && is_numeric($value['max'])) {
            $this->builder->where('events.door_price', '<=', (float) $value['max']);
        }

        return $this->builder;
    }

    public function min_age(mixed $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->where('events.min_age', '<=', $value);
        }

        return $this->builder;
    }

    public function my_events(?string $value = null): Builder
    {
        if (!isset($value) || !$value) {
            return $this->builder;
        }

        return $this->applyAttendingFilter();
    }

    public function display_type(?string $value = null): Builder
    {
        if (!isset($value) || !$value || $value === 'all') {
            return $this->builder;
        }

        $user = Auth::user();
        if (!$user) {
            return $this->builder;
        }

        if ($value === 'attending') {
            return $this->applyAttendingFilter();
        }

        if ($value === 'not_attending') {
            return $this->builder->whereNotIn('events.id', function ($query) use ($user) {
                $query->select('event_responses.event_id')
                    ->from('event_responses')
                    ->join('response_types', 'event_responses.response_type_id', '=', 'response_types.id')
                    ->where('response_types.name', '=', 'Attending')
                    ->where('event_responses.user_id', '=', $user->id);
            });
        }

        if ($value === 'recommended') {
            return $this->builder->scopes(['recommendedFor' => [$user]]);
        }

        if ($value === 'created') {
            return $this->builder->where('events.created_by', '=', $user->id);
        }

        if ($value === 'not_created') {
            return $this->builder->where('events.created_by', '!=', $user->id);
        }

        return $this->builder;
    }

    private function applyAttendingFilter(): Builder
    {
        $user = Auth::user();
        if (!$user) {
            return $this->builder;
        }

        return $this->builder->whereIn('events.id', function ($query) use ($user) {
            $query->select('event_responses.event_id')
                ->from('event_responses')
                ->join('response_types', 'event_responses.response_type_id', '=', 'response_types.id')
                ->where('response_types.name', '=', 'Attending')
                ->where('event_responses.user_id', '=', $user->id);
        });
    }
}
