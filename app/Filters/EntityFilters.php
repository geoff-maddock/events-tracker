<?php

namespace App\Filters;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class EntityFilters extends QueryFilter
{

    public function id(?string $value = null): Builder
    {
        $values = array_filter(explode(',', (string) $value));

        if (count($values) > 1) {
            return $this->builder->whereIn('entities.id', $values);
        }

        if (isset($value)) {
            return $this->builder->where('entities.id', '=', $value);
        } else {
            return $this->builder;
        }
    }

    public function created_by(?string $value = null): Builder
    {
        // the "View all entities" link on a user's profile (#2156)
        $id = filter_var($value, FILTER_VALIDATE_INT);

        return $id === false ? $this->builder : $this->builder->where('entities.created_by', '=', $id);
    }

    public function name(?string $value = null): Builder
    {
        if (!isset($value)) {
            return $this->builder;
        }

        return $this->builder->where(function ($query) use ($value) {
            $query->where('entities.name', 'like', '%'.$value.'%')
                ->orWhereHas('aliases', function ($q) use ($value) {
                    $q->where('name', '=', $value);
                });
        });
    }

    public function description(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->where('entities.description', 'like', '%'.$value.'%');
        } else {
            return $this->builder;
        }
    }

    public function entity_status(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->whereHas('entityStatus', function ($q) use ($value) {
                $q->where('name', '=', ucfirst($value));
            });
        } else {
            return $this->builder;
        }
    }

    public function entity_type(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->whereHas('entityType', function ($q) use ($value) {
                $q->where('entity_types.slug', '=', $value);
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

        return $this->builder->whereHas('tags', function ($q) use ($values) {
            $q->whereIn('slug', $values);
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

    public function role(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->whereHas('roles', function ($q) use ($value) {
                $q->where('name', '=', ucfirst($value));
            });
        } else {
            return $this->builder;
        }
    }

    public function created_at(array | string | null $value = null): Builder
    {
        // if not an array, do not process

        if (isset($value)) {
            if (!is_array($value)) {
                return $this->builder;
            }

            if (isset($value['start']) && $start = $value['start']) {
                $this->builder->whereDate('entities.created_at', '>=', $start);
            }

            if (isset($value['end']) && $end = $value['end']) {
                $this->builder->whereDate('entities.created_at', '<=', $end);
            }

            return $this->builder;
        } else {
            return $this->builder;
        }
    }

    public function started_at(array | string | null $value = null): Builder
    {
        // if not an array, do not process

        if (isset($value)) {
            if (!is_array($value)) {
                return $this->builder;
            }

            if (isset($value['start']) && $start = $value['start']) {
                $this->builder->whereDate('entities.started_at', '>=', $start);
            }

            if (isset($value['end']) && $end = $value['end']) {
                $this->builder->whereDate('entities.started_at', '<=', $end);
            }

            return $this->builder;
        } else {
            return $this->builder;
        }
    }

    public function active_range(?string $value = null): Builder
    {
        if (!isset($value)) {
            return $this->builder;
        }

        // For web entity listings, active_range is used to scope popularity score calculations only.
        if (!request()->is('api/*')) {
            return $this->builder;
        }

        // Parse the value to determine the time period
        // Expected formats: "1-month", "1-year", "2-years", "5-years"
        $fromDate = null;

        switch ($value) {
            case '1-day':
                $fromDate = Carbon::now()->subDay();
                break;
            case '1-week':
                $fromDate = Carbon::now()->subWeek();
                break;
            case '1-month':
                $fromDate = Carbon::now()->subMonth();
                break;
            case '3-months':
                $fromDate = Carbon::now()->subMonths(3);
                break;
            case '1-year':
                $fromDate = Carbon::now()->subYear();
                break;
            case '2-years':
                $fromDate = Carbon::now()->subYears(2);
                break;
            case '5-years':
                $fromDate = Carbon::now()->subYears(5);
                break;
            default:
                // If invalid value, return builder without filtering
                return $this->builder;
        }

        // Filter entities that have events with start_at >= fromDate
        return $this->builder->whereHas('events', function ($q) use ($fromDate) {
            $q->where('events.start_at', '>=', $fromDate);
        });
    }

    /**
     * With a photo (1, true, yes) or without one (0, false, no).
     */
    public function has_photo(?string $value = null): Builder
    {
        return HasPhotoFilter::apply($this->builder, $value);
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

        if ($value === 'following') {
            return $this->builder->whereHas('follows', function ($q) use ($user) {
                $q->where('follows.object_type', '=', 'entity')
                    ->where('follows.user_id', '=', $user->id);
            });
        }

        if ($value === 'not_following') {
            return $this->builder->whereDoesntHave('follows', function ($q) use ($user) {
                $q->where('follows.object_type', '=', 'entity')
                    ->where('follows.user_id', '=', $user->id);
            });
        }

        if ($value === 'created') {
            return $this->builder->where('entities.created_by', '=', $user->id);
        }

        if ($value === 'not_created') {
            return $this->builder->where('entities.created_by', '!=', $user->id);
        }

        return $this->builder;
    }
}
