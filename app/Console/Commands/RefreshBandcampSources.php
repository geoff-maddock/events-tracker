<?php

namespace App\Console\Commands;

use App\Models\BandcampSource;
use App\Models\Link;
use App\Services\Embeds\OembedExtractor;
use Illuminate\Console\Command;

/**
 * Looks up what the site's Bandcamp links can play, a few at a time, so that the
 * player and the page embeds read it from the database (#1645). New and changed
 * links come first, then those due to be looked up again.
 */
class RefreshBandcampSources extends Command
{
    private const REFUSALS_BEFORE_STOPPING = 3;

    private const STOP_SECONDS = 6 * 3600;

    /**
     * @var string
     */
    protected $signature = 'bandcamp:refresh
                            {--limit=10 : How many links to look up at most}
                            {--pause=2 : Seconds between requests to Bandcamp}
                            {--dry-run : List the links without asking Bandcamp}';

    /**
     * @var string
     */
    protected $description = 'Save what Bandcamp links can play, a few links at a time';

    public function handle(OembedExtractor $extractor): int
    {
        $urls = $this->urls((int) $this->option('limit'), $extractor);

        if ($this->option('dry-run')) {
            foreach ($urls as $url) {
                $this->line($url);
            }

            return self::SUCCESS;
        }

        if (BandcampSource::isPaused()) {
            $this->info('Bandcamp asked for a break. Nothing looked up.');

            return self::SUCCESS;
        }

        $extractor->pauseBetweenRequests((int) $this->option('pause'));
        $refusals = 0;

        foreach ($urls as $url) {
            $row = $extractor->refreshBandcamp($url);
            $this->line(sprintf('%s: %s, %d to play', $url, $row->status, count($row->sources ?? [])));

            $refusals = $row->status === BandcampSource::STATUS_REFUSED ? $refusals + 1 : 0;

            if ($refusals >= self::REFUSALS_BEFORE_STOPPING) {
                BandcampSource::pause(self::STOP_SECONDS);
            }

            if (BandcampSource::isPaused()) {
                $this->warn('Bandcamp is refusing requests. Stopping for now.');
                break;
            }
        }

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function urls(int $limit, OembedExtractor $extractor): array
    {
        $links = Link::query()
            ->where('url', 'like', '%bandcamp.com%')
            ->orderByDesc('id')
            ->pluck('url')
            ->filter(fn (?string $url) => OembedExtractor::bandcampUrl((string) $url) !== null);

        $known = BandcampSource::pluck('url_hash')->flip();
        $new = [];

        foreach ($links as $link) {
            $url = (string) OembedExtractor::bandcampUrl($link);
            $hash = BandcampSource::hashFor($url);

            if ($known->has($hash)) {
                continue;
            }

            // what the cache still holds needs no request now
            if ($this->option('dry-run') || $extractor->importCachedBandcamp($link) === null) {
                $new[$hash] = $url;
            }
        }

        $due = BandcampSource::where('next_check_at', '<=', now())->orderBy('next_check_at')->limit($limit)->pluck('url')->all();

        return array_slice([...array_values($new), ...$due], 0, max(0, $limit));
    }
}
