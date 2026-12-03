<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One user's Wrapped for one year (#2507): the computed payload and whether
 * its owner has watched it or dismissed the prompt. Built and stored by
 * App\Services\UserWrappedService, never on a page that only lists things.
 *
 * @property int                             $id
 * @property int                             $user_id
 * @property int                             $year
 * @property array<string, mixed>|null       $payload
 * @property \Illuminate\Support\Carbon|null $generated_at
 * @property \Illuminate\Support\Carbon|null $viewed_at
 * @property \Illuminate\Support\Carbon|null $dismissed_at
 */
class UserWrapped extends Model
{
    protected $table = 'user_wrapped';

    protected $fillable = ['user_id', 'year'];

    protected $casts = [
        'user_id' => 'integer',
        'year' => 'integer',
        'payload' => 'array',
        'generated_at' => 'datetime',
        'viewed_at' => 'datetime',
        'dismissed_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
