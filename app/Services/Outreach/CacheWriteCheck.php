<?php

namespace App\Services\Outreach;

/**
 * Whether this process can write the file cache that contact discovery keeps
 * its robots.txt answers and per-site locks in. The web server and queue
 * worker create cache folders without group write, so a search run by hand as
 * another user fails on every site whose cache key lands in one of them.
 */
class CacheWriteCheck
{
    private string $driver;

    private string $path;

    public function __construct(?string $driver = null, ?string $path = null)
    {
        $store = ($driver === null || $path === null) ? (string) config('cache.default') : '';
        $this->driver = $driver ?? (string) config("cache.stores.{$store}.driver");
        $this->path = $path ?? (string) config("cache.stores.{$store}.path");
    }

    /**
     * The first file-cache folder this process can't write, or null when the
     * cache isn't a file cache or every folder is writable.
     */
    public function unwritableFolder(): ?string
    {
        if ($this->driver !== 'file' || $this->path === '' || ! is_dir($this->path)) {
            return null;
        }

        if (! is_writable($this->path)) {
            return $this->path;
        }

        // keys land two levels down (ab/cd/<hash>), so those are the folders to check
        foreach (glob($this->path.'/*', GLOB_ONLYDIR) ?: [] as $first) {
            if (! is_writable($first)) {
                return $first;
            }
            foreach (glob($first.'/*', GLOB_ONLYDIR) ?: [] as $second) {
                if (! is_writable($second)) {
                    return $second;
                }
            }
        }

        return null;
    }
}
