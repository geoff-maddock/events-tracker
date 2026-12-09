<?php

namespace App\Services\Outreach;

/** An HTML page PageFetcher fetched: the final URL after redirects, and its body in UTF-8. */
final readonly class FetchedPage
{
    public function __construct(
        public string $url,
        public string $html,
        public int $status,
        public string $contentType,
    ) {
    }
}
