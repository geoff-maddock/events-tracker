<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What outreach knows about one entity: the last contact discovery and any
 * do-not-contact hold. One row per entity, made on first need.
 *
 * @property int $id
 * @property int $entity_id
 * @property \Illuminate\Support\Carbon|null $discovery_checked_at
 * @property string|null $discovery_status
 * @property string|null $discovery_detail
 * @property \Illuminate\Support\Carbon|null $do_not_contact_at
 * @property string|null $do_not_contact_note
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Entity $entity
 */
class EntityOutreach extends Model
{
    public const DISCOVERY_FOUND = 'found';

    public const DISCOVERY_NONE = 'none';

    public const DISCOVERY_BLOCKED = 'blocked';

    public const DISCOVERY_ERROR = 'error';

    public const DISCOVERY_NO_LINKS = 'no_links';

    protected $table = 'entity_outreach';

    protected $fillable = [
        'entity_id',
        'discovery_checked_at',
        'discovery_status',
        'discovery_detail',
        'do_not_contact_at',
        'do_not_contact_note',
    ];

    protected $casts = [
        'discovery_checked_at' => 'datetime',
        'do_not_contact_at' => 'datetime',
    ];

    public static function for(Entity $entity): self
    {
        return static::firstOrCreate(['entity_id' => $entity->id]);
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }
}
