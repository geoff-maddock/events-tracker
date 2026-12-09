<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An editable message the send helper fills in for one entity. Placeholders
 * are plain `{{name}}` tokens, replaced by string substitution, never Blade.
 *
 * @property int $id
 * @property string $name
 * @property string $channel
 * @property string|null $subject
 * @property string $body
 * @property bool $is_follow_up
 * @property int $sort
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class OutreachTemplate extends Model
{
    use HasFactory;

    public const PLACEHOLDERS = ['name', 'url', 'claim_link', 'contact_name', 'sender_name'];

    protected $fillable = ['name', 'channel', 'subject', 'body', 'is_follow_up', 'sort'];

    protected $casts = [
        'is_follow_up' => 'boolean',
        'sort' => 'integer',
    ];

    /**
     * The placeholder names in the text that aren't known, once each, in
     * order of appearance.
     *
     * @return list<string>
     */
    public static function unknownPlaceholders(string $text): array
    {
        preg_match_all('/\{\{\s*([a-z_]+)\s*\}\}/', $text, $matches);

        return array_values(array_unique(array_diff($matches[1], self::PLACEHOLDERS)));
    }

    public function scopeForChannel(Builder $query, string $channel): Builder
    {
        return $query->where('channel', $channel);
    }
}
