<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An address contact discovery found for an entity, waiting for review.
 * Rejected rows stay, so the pair (or, with rejected_everywhere, the
 * address) is never suggested again.
 *
 * @property int $id
 * @property int $entity_id
 * @property string $email
 * @property string $source_url
 * @property string $found_via
 * @property string|null $snippet
 * @property string $status
 * @property bool $rejected_everywhere
 * @property int|null $contact_id
 * @property int|null $reviewed_by
 * @property \Illuminate\Support\Carbon|null $reviewed_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Entity $entity
 * @property-read Contact|null $contact
 * @property-read User|null $reviewer
 */
class OutreachSuggestion extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'entity_id',
        'email',
        'source_url',
        'found_via',
        'snippet',
        'status',
        'rejected_everywhere',
        'contact_id',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'rejected_everywhere' => 'boolean',
        'reviewed_at' => 'datetime',
    ];

    /** Has an admin rejected this address for every entity? */
    public static function isRejectedEverywhere(string $email): bool
    {
        return static::query()
            ->where('email', EmailSuppression::normalize($email))
            ->where('rejected_everywhere', true)
            ->exists();
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }
}
