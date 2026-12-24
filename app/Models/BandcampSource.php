<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * What one Bandcamp address can play, and how asking Bandcamp about it last went
 * (#1645). OembedExtractor reads and fills these; `bandcamp:refresh` keeps them fresh.
 * A refusal or an error never replaces sources that were found before.
 *
 * @property int                             $id
 * @property string                          $url_hash
 * @property string                          $url
 * @property list<array{provider: string, url: string, raw: string, title: ?string, artist: ?string, artwork: ?string}>|null $sources
 * @property string                          $status
 * @property int|null                        $http_status
 * @property int                             $failures
 * @property \Illuminate\Support\Carbon|null $checked_at
 * @property \Illuminate\Support\Carbon|null $next_check_at
 */
class BandcampSource extends Model
{
    public const STATUS_OK = 'ok';

    /** The page loaded and has no music on it. */
    public const STATUS_EMPTY = 'empty';

    /** The page no longer exists. */
    public const STATUS_GONE = 'gone';

    /** Bandcamp won't serve the page to us (403), or asked us to slow down (429). */
    public const STATUS_REFUSED = 'refused';

    /** No answer, or an error on Bandcamp's side. */
    public const STATUS_FAILED = 'failed';

    private const PAUSE_KEY = 'bandcamp:paused-until';

    private const MIN_PAUSE_SECONDS = 900;

    private const MAX_PAUSE_SECONDS = 86400;

    protected $fillable = ['url_hash', 'url', 'sources', 'status', 'http_status', 'failures', 'checked_at', 'next_check_at'];

    protected $casts = [
        'sources' => 'array',
        'checked_at' => 'datetime',
        'next_check_at' => 'datetime',
    ];

    public static function hashFor(string $url): string
    {
        return sha1(rtrim($url, '/'));
    }

    public static function findFor(string $url): ?self
    {
        return self::where('url_hash', self::hashFor($url))->first();
    }

    /**
     * Keep the outcome of asking Bandcamp about $url.
     *
     * @param list<array{provider: string, url: string, raw: string, title: ?string, artist: ?string, artwork: ?string}> $sources
     * @param int|null $problem the HTTP status that got in the way (0 for no answer), null when nothing did
     */
    public static function record(string $url, array $sources, ?int $problem = null): self
    {
        $row = self::findFor($url);
        $saved = $row->sources ?? [];
        $failures = 0;

        if ($sources !== [] && ($problem === null || count($sources) >= count($saved))) {
            $saved = $sources;
            $status = self::STATUS_OK;
            // spread out, so that links looked up together don't all come due together
            $next = $problem === null ? now()->addDays(random_int(30, 40)) : now()->addDay();
        } elseif ($problem === null) {
            $status = self::STATUS_EMPTY;
            $next = now()->addDays(7);
        } elseif (in_array($problem, [404, 410], true)) {
            $saved = [];
            $status = self::STATUS_GONE;
            $next = now()->addDays(30);
        } else {
            $failures = min(($row->failures ?? 0) + 1, 10);
            $status = in_array($problem, [403, 429], true) ? self::STATUS_REFUSED : self::STATUS_FAILED;
            $next = self::retryAt($status, $failures);
        }

        if ($problem !== null) {
            Log::log(in_array($problem, [403, 429], true) ? 'warning' : 'info', 'Bandcamp lookup had a problem', [
                'url' => $url, 'http_status' => $problem, 'saved_sources' => count($saved),
            ]);
        }

        return self::updateOrCreate(['url_hash' => self::hashFor($url)], [
            'url' => $url,
            'sources' => $saved ?: null,
            'status' => $status,
            'http_status' => $problem ?: null,
            'failures' => $failures,
            'checked_at' => now(),
            'next_check_at' => $next,
        ]);
    }

    /** Keep sources found before this table existed, to be looked up again when their turn comes. */
    public static function import(string $url, array $sources): self
    {
        return self::updateOrCreate(['url_hash' => self::hashFor($url)], [
            'url' => $url,
            'sources' => $sources,
            'status' => self::STATUS_OK,
            'next_check_at' => now(),
        ]);
    }

    private static function retryAt(string $status, int $failures): CarbonInterface
    {
        return $status === self::STATUS_REFUSED
            ? now()->addDays(min(2 ** ($failures - 1), 30))
            : now()->addMinutes(min(15 * 2 ** ($failures - 1), 7 * 24 * 60));
    }

    /** Ask Bandcamp nothing for a while, whatever the link. */
    public static function pause(int $seconds): void
    {
        $seconds = max(self::MIN_PAUSE_SECONDS, min($seconds, self::MAX_PAUSE_SECONDS));

        Cache::put(self::PAUSE_KEY, now()->addSeconds($seconds)->getTimestamp(), $seconds);
    }

    /** @phpstan-impure */
    public static function isPaused(): bool
    {
        return Cache::has(self::PAUSE_KEY);
    }
}
