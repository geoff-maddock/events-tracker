<?php

namespace App\Models;

use App\Helpers\BotDetector;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * App\Models\ClickTrack
 *
 * @property int $id
 * @property int|null $event_id
 * @property int|null $user_id
 * @property int|null $venue_id
 * @property int|null $promoter_id
 * @property string|null $tags
 * @property string|null $user_agent
 * @property string|null $referrer
 * @property string|null $ip_address
 * @property string|null $country_code
 * @property string|null $city
 * @property \Illuminate\Support\Carbon|null $clicked_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Event|null $event
 * @property-read \App\Models\User|null $user
 */
class ClickTrack extends Model
{
    use HasFactory;

    /**
     * Clicks older than this are deleted by clicks:prune (#2392). The daily
     * rollup keeps the totals; the stats pages look back 180 days at most.
     */
    public const RETENTION_DAYS = 365;

    protected $fillable = [
        'event_id',
        'user_id',
        'venue_id',
        'promoter_id',
        'tags',
        'user_agent',
        'referrer',
        'ip_address',
        'country_code',
        'city',
        'clicked_at',
    ];

    protected $casts = [
        'clicked_at' => 'datetime',
    ];

    /**
     * Clicks from before this moment are gone, or about to be.
     */
    public static function retentionCutoff(): Carbon
    {
        return Carbon::today()->subDays(self::RETENTION_DAYS);
    }

    /**
     * Why a stored click is left out of entity stats, or null when it counts
     * (#2293). Bots are mostly not recorded at all, but older rows predate the
     * current bot list and the rule that a click is sent by the page it was made
     * on (#2584), so both are applied again here. Keep in step with
     * applyCountable(), which is the same rules in SQL.
     */
    public function exclusionReason(): ?string
    {
        if (empty($this->user_agent)) {
            return 'No user agent';
        }

        if (BotDetector::isBot($this->user_agent)) {
            return 'Bot or AI agent';
        }

        if (!in_array(strtolower(explode('/', (string) $this->referrer)[2] ?? ''), self::ownHosts(), true)) {
            return 'Not from a page here';
        }

        if ($this->event && $this->clicked_at && $this->clicked_at->gte(self::countableUntil($this->event))) {
            return 'Event was over';
        }

        return null;
    }

    /**
     * The hosts a click's referrer can have when it was made on this site.
     *
     * @return array<int, string>
     */
    private static function ownHosts(): array
    {
        $host = strtolower(explode('/', (string) config('app.url'))[2] ?? '');
        $bare = (string) preg_replace('/^www\./', '', $host);

        return [$bare, 'www.'.$bare];
    }

    /**
     * Clicks on an event's ticket link count until the event ends: its end
     * time or the end of its start day, whichever is later. An end time equal
     * to the start (allowed by the form) doesn't cut off door sales that night.
     */
    public static function countableUntil(Event $event): Carbon
    {
        $endOfStartDay = Carbon::parse($event->start_at)->addDay()->startOfDay();

        return $event->end_at ? Carbon::parse($event->end_at)->max($endOfStartDay) : $endOfStartDay;
    }

    /**
     * Limit a click_tracks query (aliased $alias) to the clicks that count in
     * entity stats: a user agent that isn't a bot, made on a page of this site, and
     * not after the event ended.
     */
    public static function applyCountable(Builder $query, string $alias = 'click_tracks'): Builder
    {
        $userAgent = "LOWER({$alias}.user_agent)";

        return $query
            ->whereNotNull("{$alias}.user_agent")
            ->where("{$alias}.user_agent", '!=', '')
            ->where(function (Builder $query) use ($userAgent) {
                foreach (BotDetector::patterns() as $pattern) {
                    $query->whereRaw("{$userAgent} NOT LIKE ?", ['%'.$pattern.'%']);
                }
            })
            // the host of the referrer: what stands between the second and third slash
            ->whereIn(DB::raw("LOWER(SUBSTRING_INDEX(SUBSTRING_INDEX({$alias}.referrer, '/', 3), '/', -1))"), self::ownHosts())
            ->whereNotExists(function (Builder $query) use ($alias) {
                $query->selectRaw('1')
                    ->from('events as past_event')
                    ->whereColumn('past_event.id', "{$alias}.event_id")
                    ->whereRaw("{$alias}.clicked_at >= GREATEST(COALESCE(past_event.end_at, past_event.start_at), DATE_ADD(DATE(past_event.start_at), INTERVAL 1 DAY))");
            });
    }

    /**
     * Get the event that owns this click track.
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Get the venue that owns this click track.
     */
    public function venue(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'venue_id');
    }

    /**
     * Get the promoter that owns this click track.
     */
    public function promoter(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'promoter_id');
    }

    /**
     * Get the user that owns this click track.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
