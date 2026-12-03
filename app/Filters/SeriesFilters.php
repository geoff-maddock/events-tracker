<?php

namespace App\Filters;

use Illuminate\Database\Eloquent\Builder;

class SeriesFilters extends QueryFilter
{
    /** The visibility filter's value for "every visibility" */
    public const SHOW_ALL = 'all';

    public function name(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->where('series.name', 'like', '%'.$value.'%');
        } else {
            return $this->builder;
        }
    }

    public function description(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->where('series.description', 'like', '%'.$value.'%');
        } else {
            return $this->builder;
        }
    }

    public function venue(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->whereHas('venue', function ($q) use ($value) {
                $q->where('name', '=', ucfirst($value));
            });
        } else {
            return $this->builder;
        }
    }

    public function promoter(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->whereHas('promoter', function ($q) use ($value) {
                $q->where('name', '=', ucfirst($value));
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

    public function related(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->whereHas('entities', function ($q) use ($value) {
                $q->where('name', '=', ucfirst($value));
            });
        } else {
            return $this->builder;
        }
    }

    public function event_type(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->whereHas('eventType', function ($q) use ($value) {
                $q->where('name', '=', ucfirst($value));
            });
        } else {
            return $this->builder;
        }
    }

    public function occurrence_type(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->whereHas('occurrenceType', function ($q) use ($value) {
                $q->where('name', '=', ucfirst($value));
            });
        } else {
            return $this->builder;
        }
    }

    public function occurrence_week(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->whereHas('occurrenceWeek', function ($q) use ($value) {
                $q->where('name', '=', ucfirst($value));
            });
        } else {
            return $this->builder;
        }
    }

    public function occurrence_day(?string $value = null): Builder
    {
        if (isset($value)) {
            return $this->builder->whereHas('occurrenceDay', function ($q) use ($value) {
                $q->where('name', '=', ucfirst($value));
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

            if (isset($value['start']) && $start = $value['start']) {
                $this->builder->whereDate('start_at', '>=', $start);
            }

            if (isset($value['end']) && $end = $value['end']) {
                $this->builder->whereDate('start_at', '<=', $end);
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
                $this->builder->whereDate('end_at', '>=', $start);
            }

            if (isset($value['end']) && $end = $value['end']) {
                $this->builder->whereDate('end_at', '<=', $end);
            }

            return $this->builder;
        } else {
            return $this->builder;
        }
    }
    public function ages(?string $value = null): Builder
    {
        // digits only: MySQL reads "abc" as 0, which matched every all-ages series
        if (isset($value) && ctype_digit($value)) {
            return $this->builder->where('series.min_age', '=', (int) $value);
        }

        return $this->builder;
    }

    /**
     * A visibility id. Anything else (SHOW_ALL, from the list's "All" option)
     * filters nothing: the series lists default to public, and a value that
     * isn't an id is how that default gets switched off.
     */
    public function visibility(?string $value = null): Builder
    {
        if (isset($value) && ctype_digit($value)) {
            return $this->builder->where('series.visibility_id', '=', (int) $value);
        }

        return $this->builder;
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
            return $this->builder->where('series.is_benefit', '=', $value);
        } else {
            return $this->builder;
        }
    }
}
