<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message prepared for an entity, kept as it was prepared.
 *
 * @property int $id
 * @property int $entity_id
 * @property string $channel
 * @property string $address
 * @property int|null $contact_id
 * @property int|null $outreach_template_id
 * @property string|null $subject
 * @property string $body
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $sent_at
 * @property string|null $sent_via
 * @property string|null $mail_message_id
 * @property \Illuminate\Support\Carbon|null $status_changed_at
 * @property string|null $notes
 * @property int|null $follow_up_of_id
 * @property string|null $claim_token
 * @property \Illuminate\Support\Carbon|null $claim_expires_at
 * @property \Illuminate\Support\Carbon|null $claim_used_at
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Entity $entity
 * @property-read Contact|null $contact
 * @property-read OutreachTemplate|null $template
 * @property-read OutreachMessage|null $followUpOf
 * @property-read User|null $creator
 */
class OutreachMessage extends Model
{
    use HasFactory;

    public const CHANNEL_EMAIL = 'email';

    public const CHANNEL_INSTAGRAM = 'instagram';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SENT = 'sent';

    public const STATUS_REPLIED = 'replied';

    public const STATUS_CLAIMED = 'claimed';

    public const STATUS_UPDATED = 'updated';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_NO_RESPONSE = 'no_response';

    public const SENT_VIA_APP = 'app';

    public const SENT_VIA_MANUAL = 'manual';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SENT,
        self::STATUS_REPLIED,
        self::STATUS_CLAIMED,
        self::STATUS_UPDATED,
        self::STATUS_DECLINED,
        self::STATUS_NO_RESPONSE,
    ];

    protected $fillable = [
        'entity_id',
        'channel',
        'address',
        'contact_id',
        'outreach_template_id',
        'subject',
        'body',
        'status',
        'sent_at',
        'sent_via',
        'mail_message_id',
        'status_changed_at',
        'notes',
        'follow_up_of_id',
        'claim_token',
        'claim_expires_at',
        'claim_used_at',
        'created_by',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'status_changed_at' => 'datetime',
        'claim_expires_at' => 'datetime',
        'claim_used_at' => 'datetime',
    ];

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(OutreachTemplate::class, 'outreach_template_id');
    }

    public function followUpOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'follow_up_of_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeNotDraft(Builder $query): Builder
    {
        return $query->where('status', '!=', self::STATUS_DRAFT);
    }
}
