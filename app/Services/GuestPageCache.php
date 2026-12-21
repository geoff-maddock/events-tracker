<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The stored pages behind App\Http\Middleware\CacheGuestPages (#1862).
 *
 * A page is one cache entry per address, overwritten in place, so an edit
 * leaves nothing behind on disk. Each entry holds the version it was built
 * from; a page from another version counts as missing.
 *
 * @phpstan-type Page array{version: string, body: string, session: array<string, mixed>, entity: int|null}
 */
class GuestPageCache
{
    private const GENERATION_KEY = 'guest-pages:generation';

    public static function enabled(): bool
    {
        return (bool) config('guest_cache.enabled');
    }

    /**
     * What a page built now is built from: the content (changed by flush()),
     * the day, since pages say "today", and the asset build, since a page from
     * before a deploy names files the deploy removed.
     */
    public function version(): string
    {
        return implode('|', [
            (string) Cache::get(self::GENERATION_KEY, '0'),
            Carbon::today()->toDateString(),
            (string) @filemtime(public_path('build/manifest.json')),
        ]);
    }

    /** @return Page|null */
    public function get(string $address): ?array
    {
        $page = Cache::get($this->key($address));

        return is_array($page) && $page['version'] === $this->version() ? $page : null;
    }

    /** @param Page $page */
    public function put(string $address, array $page): void
    {
        Cache::put($this->key($address), $page, (int) config('guest_cache.ttl'));
    }

    /**
     * Drop every page. Waits for the open transaction, so a page built
     * meanwhile from the old rows isn't stored as current.
     */
    public static function flush(): void
    {
        if (self::enabled()) {
            DB::afterCommit(fn () => Cache::forever(self::GENERATION_KEY, Str::random(16)));
        }
    }

    private function key(string $address): string
    {
        return 'guest-page:'.sha1($address);
    }
}
