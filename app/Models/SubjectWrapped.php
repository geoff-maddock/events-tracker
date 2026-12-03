<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The Wrapped of an entity, a tag, a series or the whole site for one year
 * (#2521): the computed payload, the same whoever opens it. Built and stored
 * by App\Services\SubjectWrappedService.
 *
 * @property int                             $id
 * @property string                          $subject_type
 * @property int                             $subject_id
 * @property int                             $year
 * @property array<string, mixed>|null       $payload
 * @property \Illuminate\Support\Carbon|null $generated_at
 * @property \Illuminate\Support\Carbon|null $public_at
 */
class SubjectWrapped extends Model
{
    public const ENTITY = 'entity';

    public const TAG = 'tag';

    public const SERIES = 'series';

    public const SITE = 'site';

    protected $table = 'subject_wrapped';

    protected $fillable = ['subject_type', 'subject_id', 'year'];

    protected $casts = [
        'subject_id' => 'integer',
        'year' => 'integer',
        'payload' => 'array',
        'generated_at' => 'datetime',
        'public_at' => 'datetime',
    ];

    /**
     * Whether anyone may watch it: a tag's and the site's always, an entity's
     * or a series' once an owner has said so.
     */
    public function isPublic(): bool
    {
        return $this->isAlwaysPublic() || null !== $this->public_at;
    }

    /**
     * A tag's and the site's are nobody's to keep private.
     */
    public function isAlwaysPublic(): bool
    {
        return in_array($this->subject_type, [self::TAG, self::SITE], true);
    }

    /**
     * What it is the Wrapped of. Null for the site, or when the subject is
     * gone or hidden from whoever is asking (an unlisted entity).
     */
    public function subject(): Entity|Tag|Series|null
    {
        return match ($this->subject_type) {
            self::ENTITY => Entity::query()->find($this->subject_id),
            self::TAG => Tag::query()->find($this->subject_id),
            self::SERIES => Series::query()->find($this->subject_id),
            default => null,
        };
    }
}
