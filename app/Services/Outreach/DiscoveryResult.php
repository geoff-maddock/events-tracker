<?php

namespace App\Services\Outreach;

/**
 * What one contact discovery run for an entity came to.
 */
final readonly class DiscoveryResult
{
    /**
     * @param  string  $status  one of the EntityOutreach::DISCOVERY_* values
     * @param  list<array{email: string, source_url: string, found_via: string, snippet: string}>  $suggested
     *         the suggestions written (or, in a dry run, that would be)
     * @param  int  $pagesFetched  pages fetched successfully
     * @param  string  $detail  short human-readable summary of the per-URL outcomes
     */
    public function __construct(
        public string $status,
        public array $suggested,
        public int $pagesFetched,
        public string $detail,
    ) {
    }
}
