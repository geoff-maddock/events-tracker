<?php

namespace App\Console\Commands;

use App\Models\AudioSource;
use App\Models\Event;
use App\Models\Link;
use App\Services\Embeds\OembedExtractor;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Looks up what the site's Bandcamp and SoundCloud links can play, a few at a time,
 * so that the player and the page embeds read it from the database (#1645): links on
 * artists' pages and in the descriptions of events. New and changed links come first,
 * then those due to be looked up again.
 */
class RefreshAudioSources extends Command
{
    private const REFUSALS_BEFORE_STOPPING = 3;

    private const STOP_SECONDS = 6 * 3600;

    private const PROVIDERS = ['bandcamp' => 'Bandcamp', 'soundcloud' => 'SoundCloud'];

    /**
     * @var string
     */
    protected $signature = 'audio:refresh
                            {--limit=10 : How many links to look up at most}
                            {--pause=2 : Seconds between requests}
                            {--problems : List the links that could not be read, and look nothing up}
                            {--dry-run : List the links that would be looked up}';

    /**
     * Its name before it covered SoundCloud.
     *
     * @var list<string>
     */
    protected $aliases = ['bandcamp:refresh'];

    /**
     * @var string
     */
    protected $description = 'Save what Bandcamp and SoundCloud links can play, a few links at a time';

    public function handle(OembedExtractor $extractor): int
    {
        if ($this->option('problems')) {
            $this->listProblems();
            $this->summarise();

            return self::SUCCESS;
        }

        $urls = $this->urls((int) $this->option('limit'), $extractor);

        if ($this->option('dry-run')) {
            foreach ($urls as $url) {
                $this->line($url);
            }

            $this->info($urls === [] ? 'No links need looking up.' : count($urls).' to look up.');
            $this->summarise();

            return self::SUCCESS;
        }

        $extractor->pauseBetweenRequests((int) $this->option('pause'));
        $refusals = 0;
        $lookedUp = 0;

        foreach ($urls as $url) {
            $provider = AudioSource::providerOf($url);

            if (AudioSource::isPaused($provider)) {
                continue;
            }

            $row = $extractor->refresh($url);
            $this->line(sprintf('%s: %s, %d to play', $url, $row->status, count($row->sources ?? [])));
            $lookedUp++;

            // SoundCloud also answers 403 for a page whose owner turned embedding off
            if ($provider === 'bandcamp') {
                $refusals = $row->status === AudioSource::STATUS_REFUSED ? $refusals + 1 : 0;

                if ($refusals >= self::REFUSALS_BEFORE_STOPPING) {
                    AudioSource::pause($provider, self::STOP_SECONDS);
                }
            }
        }

        $this->info($urls === [] ? 'No links needed looking up.' : sprintf('Looked up %d of %d.', $lookedUp, count($urls)));
        $this->summarise();

        return self::SUCCESS;
    }

    /** What is saved for all the links, whether or not this run looked any up. */
    private function summarise(): void
    {
        foreach (self::PROVIDERS as $provider => $name) {
            if (AudioSource::isPaused($provider)) {
                $this->warn("{$name} is refusing requests, so its lookups are stopped for a while.");
            }
        }

        foreach (self::PROVIDERS as $provider => $name) {
            $links = fn () => AudioSource::where('provider', $provider);
            $total = $links()->count();
            $playable = $links()->whereNotNull('sources')->count();

            $this->line(sprintf('Saved: %d %s %s, %d with music to play, %d without.', $total, $name, $total === 1 ? 'link' : 'links', $playable, $total - $playable));
        }

        $offsite = AudioSource::where('status', AudioSource::STATUS_OFFSITE)->count();

        if ($offsite > 0) {
            $this->line(sprintf('Bandcamp redirects %d of them to the artist\'s own website, which can\'t be read from here. Link to the address in Bandcamp\'s embed code instead.', $offsite));
        }

        // refused or unanswered last time, whatever was saved before
        $problems = AudioSource::whereIn('status', [AudioSource::STATUS_REFUSED, AudioSource::STATUS_FAILED])->count();

        if ($problems > 0) {
            $this->line(sprintf('Refused or not answered last time: %d. They are tried again later.', $problems));
        }

        if ($offsite + $problems > 0 && !$this->option('problems')) {
            $this->line('Add --problems to list them.');
        }

        $next = AudioSource::where('next_check_at', '>', now())->orderBy('next_check_at')->first()?->next_check_at;

        if ($next !== null) {
            $this->line('Next check due '.$next->format('M j, Y g:i A').'.');
        }
    }

    private function listProblems(): void
    {
        $rows = AudioSource::whereIn('status', [AudioSource::STATUS_OFFSITE, AudioSource::STATUS_REFUSED, AudioSource::STATUS_FAILED])
            ->orderBy('status')->orderBy('url')->get();

        $this->table(['Link', 'Status', 'HTTP', 'Next check'], $rows->map(fn (AudioSource $row) => [
            $row->url, $row->status, $row->http_status ?? '-', $row->next_check_at?->format('M j, Y'),
        ])->all());
    }

    /**
     * Links that nobody has looked up yet, then those whose turn it is again.
     *
     * @return list<string>
     */
    private function urls(int $limit, OembedExtractor $extractor): array
    {
        $links = Link::query()
            ->where(fn (Builder $q) => $q->where('url', 'like', '%bandcamp.com%')->orWhere('url', 'like', '%soundcloud.com%'))
            ->orderByDesc('id')
            ->pluck('url');

        // events saved since then have noted theirs themselves
        $described = Event::query()
            ->where('last_start_at', '>=', today())
            ->where(fn (Builder $q) => $q->where('description', 'like', '%bandcamp.com%')->orWhere('description', 'like', '%soundcloud.com%'))
            ->orderBy('start_at')
            ->pluck('description')
            ->flatMap(fn (?string $text) => OembedExtractor::audioUrlsIn($text));

        $pending = AudioSource::where('status', AudioSource::STATUS_PENDING)->orderByDesc('id')->pluck('url');
        $known = AudioSource::where('status', '<>', AudioSource::STATUS_PENDING)->pluck('url_hash')->flip();
        // a provider that is refusing requests must not use up the run's places
        $paused = array_values(array_filter(array_keys(self::PROVIDERS), AudioSource::isPaused(...)));
        $new = [];

        foreach ($pending->concat($described)->concat($links) as $link) {
            $url = OembedExtractor::audioUrl((string) $link);

            if ($url === null || in_array(AudioSource::providerOf($url), $paused, true) || $known->has($hash = AudioSource::hashFor($url)) || isset($new[$hash])) {
                continue;
            }

            // what the cache still holds needs no request now
            if ($this->option('dry-run') || $extractor->importCached((string) $link) === null) {
                $new[$hash] = $url;
            }
        }

        $due = AudioSource::where('next_check_at', '<=', now())
            ->where('status', '<>', AudioSource::STATUS_PENDING)
            ->whereNotIn('provider', $paused)
            ->orderBy('next_check_at')->limit($limit)->pluck('url')->all();

        return array_slice([...array_values($new), ...$due], 0, max(0, $limit));
    }
}
