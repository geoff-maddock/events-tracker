<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * App\Models\SearchLog
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $query
 * @property int $results_count
 * @property string $source
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property-read \App\Models\User|null $user
 */
class SearchLog extends Model
{
    public const UPDATED_AT = null;

    /** Older records are deleted by searches:prune (#2624). The privacy policy says a year. */
    public const RETENTION_DAYS = 365;

    protected $fillable = [
        'user_id',
        'query',
        'results_count',
        'source',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'results_count' => 'integer',
        'created_at'    => 'datetime',
    ];

    /** Records from before this moment are gone, or about to be. */
    public static function retentionCutoff(): Carbon
    {
        return Carbon::today()->subDays(self::RETENTION_DAYS);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
