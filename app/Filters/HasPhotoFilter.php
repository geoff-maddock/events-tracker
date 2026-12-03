<?php

namespace App\Filters;

use Illuminate\Database\Eloquent\Builder;

/**
 * The "has a photo" filter the event, entity and series lists and the
 * calendar feed share (#2461): with a photo, or (the reason it exists) the
 * ones still missing one. The form's option values are words because a "0"
 * reads as empty and gets dropped along the way; the API also takes 1 and 0.
 */
class HasPhotoFilter
{
    /** @var array<string, string> */
    public const OPTIONS = [
        'yes' => 'Has a photo',
        'no' => 'No photo',
    ];

    /**
     * true for "with a photo", false for "without", null for anything else.
     */
    public static function parse(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (! is_scalar($value)) {
            return null;
        }

        return match (strtolower(trim((string) $value))) {
            '1', 'true', 'yes' => true,
            '0', 'false', 'no' => false,
            default => null,
        };
    }

    /**
     * The form option ("yes" / "no") a filter value stands for, so a list
     * opened with ?filters[has_photo]=0 still shows its choice in the select.
     */
    public static function option(mixed $value): ?string
    {
        return match (self::parse($value)) {
            true => 'yes',
            false => 'no',
            null => null,
        };
    }

    /**
     * Limit $query (on a model with a photos relation) to the records with
     * or without a photo; a value that is neither leaves it alone.
     *
     * @template TBuilder of Builder
     *
     * @param TBuilder $query
     *
     * @return TBuilder
     */
    public static function apply(Builder $query, mixed $value): Builder
    {
        return match (self::parse($value)) {
            true => $query->whereHas('photos'),
            false => $query->whereDoesntHave('photos'),
            null => $query,
        };
    }
}
