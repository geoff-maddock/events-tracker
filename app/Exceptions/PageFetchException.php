<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * PageFetcher did not fetch a page. `kind` says why, as a short code the
 * caller can record: unsafe, skipped_host, robots, robots_unavailable,
 * crawl_delay, backoff, http, not_html, too_large, timeout or redirects.
 */
class PageFetchException extends RuntimeException
{
    public function __construct(public readonly string $kind, string $message = '')
    {
        parent::__construct($message !== '' ? $message : $kind);
    }
}
