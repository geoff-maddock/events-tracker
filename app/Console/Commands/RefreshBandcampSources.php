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

            $this->info($urls === [] ? 'No Bandcamp links need looking up.' : count($urls).' to look up.');
            $this->summarise();

            return self::SUCCESS;
        }

        if (BandcampSource::isPaused()) {
            $this->warn('Lookups are stopped for a while, because Bandcamp was refusing them. Nothing looked up.');
            $this->summarise();

            return self::SUCCESS;
        }

        $extractor->pauseBetweenRequests((int) $this->option('pause'));
        $refusals = 0;
        $lookedUp = 0;

        foreach ($urls as $url) {
            $row = $extractor->refreshBandcamp($url);
            $this->line(sprintf('%s: %s, %d to play', $url, $row->status, count($row->sources ?? [])));

            $lookedUp++;

            $refusals = $row->status === BandcampSource::STATUS_REFUSED ? $refusals + 1 : 0;

            if ($refusals >= self::REFUSALS_BEFORE_STOPPING) {
                BandcampSource::pause(self::STOP_SECONDS);
            }

            if (BandcampSource::isPaused()) {
                $this->warn('Bandcamp is refusing requests. Stopping for now.');
                break;
            }
        }

        $this->info($urls === [] ? 'No Bandcamp links needed looking up.' : sprintf('Looked up %d of %d.', $lookedUp, count($urls)));
        $this->summarise();

        return self::SUCCESS;
    }

    /** What is saved for all the links, whether or not this run looked any up. */
    private function summarise(): void
    {
        $total = BandcampSource::count();
        $playable = BandcampSource::whereNotNull('sources')->count();

        $this->line(sprintf('Saved: %d Bandcamp %s, %d with music to play, %d without.', $total, $total === 1 ? 'link' : 'links', $playable, $total - $playable));

        // refused or unanswered last time, whatever was saved before
        $problems = BandcampSource::whereIn('status', [BandcampSource::STATUS_REFUSED, BandcampSource::STATUS_FAILED])->count();

        if ($problems > 0) {
            $this->line(sprintf('Bandcamp refused or did not answer for %d of them last time. They are tried again later.', $problems));
        }

        $next = BandcampSource::where('next_check_at', '>', now())->orderBy('next_check_at')->first()?->next_check_at;

        if ($next !== null) {
            $this->line('Next check due '.$next->format('M j, Y g:i A').'.');
        }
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
