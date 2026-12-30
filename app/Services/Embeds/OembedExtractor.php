<?php

namespace App\Services\Embeds;

use App\Models\AudioSource;
use App\Models\Entity;
use App\Models\Event;
use App\Models\Series;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

/**
 * Extracts embed data using oEmbed APIs
 */
class OembedExtractor
{
    const CONTAINER_LIMIT = 4;

    const MAX_REDIRECTS = 3;

    // a description with more links than this is a list, not a lineup
    const MAX_DESCRIPTION_LINKS = 20;

    // 7 days — matches the browser-side embed cache TTL in public/js/embed-cache.js.
    const CACHE_TTL_SECONDS = 604800;

    // A page whose links resolved to nothing is retried after an hour rather than a week.
    const FAILED_SOURCES_TTL_SECONDS = 3600;

    protected Provider $provider;

    protected array $config = [];
    protected string $size = "medium";

    // seconds to leave before each request; a visitor doesn't wait for this
    protected int $requestPause = 0;

    // the status that got in the way of the current lookup: 0 for no answer, null for nothing
    protected ?int $problem = null;

    public function __construct(Provider $provider)
    {
        $this->provider = $provider;
    }

    public function setLayout(string $size = "medium"): void
    {
        $this->size = $size;
        $this->config = $this->getLayoutConfig();
    }

    public function getLayoutConfig(?string $size = null): array
    {
        $config = [];

        $css = 'bgcol=333333/linkcol=0f91ff';

        switch ($size ?? $this->size) {
            case "large":
                $config["bandcamp"] = sprintf('/size=large/%s/tracklist=false/transparent=true/', $css);
                $config["bandcamp_layout"] = '<iframe style="border: 0; width: 100%%; height: 300px;" src="%s" allowfullscreen seamless title="Bandcamp audio player"></iframe>';
                $config["soundcloud_layout"] = '<iframe style="border: 0; width: 100%%; height: 300px;" src="%s" allowfullscreen seamless title="SoundCloud audio player"></iframe>';
                break;
            case "small":
                $config["bandcamp"] = sprintf('/size=small/%s/transparent=true/', $css);
                $config["bandcamp_layout"] = '<iframe style="border: 0; width: 100%%; height: 42px; margin-bottom: -7px;" src="%s" allowfullscreen seamless title="Bandcamp audio player"></iframe>';
                $config["soundcloud_layout"] = '<iframe style="border: 0; width: 100%%; height: 24px; margin-bottom: -7px; padding: 2px; background-color: #333333; color: #cccccc;" src="%s" allowfullscreen seamless title="SoundCloud audio player"></iframe>';
                break;
            default:
                $config["bandcamp"] = sprintf('/size=large/%s/tracklist=false/artwork=small/transparent=true/', $css);
                $config["bandcamp_layout"] = '<iframe style="border: 0; width: 100%%; height: 120px;" src="%s" allowfullscreen seamless title="Bandcamp audio player"></iframe>';
                $config["soundcloud_layout"] = '<iframe style="border: 0; width: 100%%; height: 120px;" src="%s" allowfullscreen seamless title="SoundCloud audio player"></iframe>';
        }

        return $config;
    }

    /**
     * Returns an array of embeds for an entity
     */
    public function getEmbedsForEntity(Entity $entity, string $size = "medium"): array
    {
        return $this->rememberEmbeds(
            $this->embedsCacheKey('entity', $entity->slug ?? (string) $entity->id, $this->size, self::versionFor($entity)),
            function () use ($entity, $size): array {
                $urls = [];

                foreach ($entity->links as $link) {
                    if (in_array($link->url, $urls)) {
                        continue;
                    }
                    $urls[] = $link->url;
                }

                return $this->extractEmbedsFromUrls($urls, $size);
            }
        );
    }

    /**
     * Returns an array of embeds for an event
     */
    public function getEmbedsForEvent(Event $event, string $size = "medium"): array
    {
        return $this->rememberEmbeds(
            $this->embedsCacheKey('event', $event->slug ?? (string) $event->id, $this->size, self::versionFor($event)),
            function () use ($event, $size): array {
                $body = $event->description ?? '';

                $urls = self::urlsIn($body);

                foreach ($event->entities as $entity) {
                    foreach ($entity->links as $link) {
                        if (in_array($link->url, $urls)) {
                            continue;
                        }
                        $urls[] = $link->url;
                    }
                }

                return $this->extractEmbedsFromUrls($urls, $size);
            }
        );
    }

    /**
     * Returns an array of embeds for a series
     */
    public function getEmbedsForSeries(Series $series, string $size = "medium"): array
    {
        return $this->rememberEmbeds(
            $this->embedsCacheKey('series', $series->slug ?? (string) $series->id, $this->size, self::versionFor($series)),
            function () use ($series, $size): array {
                $body = $series->description ?? '';

                $urls = self::urlsIn($body);

                foreach ($series->entities as $entity) {
                    foreach ($entity->links as $link) {
                        if (in_array($link->url, $urls)) {
                            continue;
                        }
                        $urls[] = $link->url;
                    }
                }

                return $this->extractEmbedsFromUrls($urls, $size);
            }
        );
    }

    /**
     * A number that changes whenever the embeds for this record could: when it is
     * saved, when an entity is added to or removed from it, or when one of those
     * entities is saved (adding, changing or removing a link touches its entities).
     * The server cache key and the browser cache both carry it, so neither keeps a
     * stale answer, including "no embeds".
     */
    public static function versionFor(Entity|Event|Series $model): int
    {
        $parts = [$model->updated_at?->getTimestamp() ?? 0];

        if (!$model instanceof Entity) {
            foreach ($model->entities->sortBy('id') as $entity) {
                $parts[] = $entity->id.':'.($entity->updated_at?->getTimestamp() ?? 0);
            }
        }

        return count($parts) === 1 ? $parts[0] : crc32(implode('|', $parts));
    }

    /**
     * Whether this record has anything that could become a player: a SoundCloud or
     * Bandcamp URL in its description or among its entities' links. A list card
     * leaves out its player placeholder, and the request it would make, when not.
     *
     * Reads only what is already loaded, so a page of cards adds no queries; when
     * the links are not loaded the answer is "maybe" (true).
     */
    public static function mayHaveEmbeds(Entity|Event|Series $model): bool
    {
        $anyLink = fn (Entity $entity): bool => !$entity->relationLoaded('links')
            || $entity->links->contains(fn ($link) => self::isAudioUrl((string) $link->url));

        if ($model instanceof Entity) {
            return $anyLink($model);
        }

        if (self::audioUrlsIn($model->description) !== []) {
            return true;
        }

        return !$model->relationLoaded('entities') || $model->entities->contains($anyLink);
    }

    /**
     * The URLs in a description.
     *
     * @return list<string>
     */
    protected static function urlsIn(string $body): array
    {
        $regex = "/\b(?:(?:https?|ftp):\/\/|www\.)[-a-z0-9+&@#\/%?=~_|!:,.;]*[-a-z0-9+&@#\/%=~_|]/i";
        preg_match_all($regex, $body, $result, PREG_PATTERN_ORDER);

        return $result[0];
    }

    /**
     * Cache::remember(), except that an empty result is kept for an hour, not a
     * week: it can come from a provider that did not answer, and should be retried.
     *
     * @param \Closure(): array<int, string> $resolve
     * @return array<int, string>
     */
    protected function rememberEmbeds(string $key, \Closure $resolve): array
    {
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        $embeds = $resolve();
        Cache::put($key, $embeds, $embeds === [] ? self::FAILED_SOURCES_TTL_SECONDS : self::CACHE_TTL_SECONDS);

        return $embeds;
    }

    /**
     * Build a cache key keyed by resource + slug + size + updated_at so saves auto-invalidate.
     */
    protected function embedsCacheKey(string $type, string $identifier, string $size, ?int $version): string
    {
        return sprintf('embeds:%s:%s:%s:%s', $type, $identifier, $size, $version ?? '0');
    }

    /**
     * Returns an array of audio embeds based on URLs
     */
    public function extractEmbedsFromUrls(array $urls, string $size = "medium"): array
    {
        $embeds = [];

        if (empty($this->config)) {
            $this->config = $this->getLayoutConfig();
        }

        foreach ($urls as $url) {
            foreach ($this->getRawSourcesForUrl($url) as $source) {
                $embeds[] = $source['provider'] === 'soundcloud'
                    ? sprintf($this->config['soundcloud_layout'], $this->applySoundcloudSizeParams($source['raw']))
                    : sprintf($this->config['bandcamp_layout'], e($this->convertBandcampMetaOgVideo($source['raw'])));
            }
        }

        // a description and an artist's page can link to the same music
        return array_values(array_unique($embeds));
    }

    /**
     * Playable sources for one SoundCloud or Bandcamp URL, for the audio player (#2366).
     *
     * Each source is ['provider' => 'soundcloud'|'bandcamp', 'url' => page URL,
     * 'src' => iframe src at the medium layout, 'title' => ?string, 'artist' => who
     * the page credits, 'artwork' => ?string].
     *
     * @phpstan-impure
     *
     * @return list<array{provider: string, url: string, src: string, title: ?string, artist: ?string, artwork: ?string}>
     */
    public function getSourcesForUrl(string $url): array
    {
        $config = $this->getLayoutConfig('medium');

        return array_map(fn (array $source) => [
            'provider' => $source['provider'],
            'url' => $source['url'],
            'src' => $source['provider'] === 'soundcloud' ? $source['raw'] : $source['raw'].$config['bandcamp'],
            'title' => $source['title'],
            'artist' => $source['artist'],
            'artwork' => $source['artwork'],
        ], $this->getRawSourcesForUrl($url));
    }

    /**
     * What a URL can play, shared by the page embeds and the player, from the
     * database (#1645). The provider is only asked here about an address nobody has
     * looked up before; after that, looking it up again is left to `audio:refresh`,
     * whether or not anything was found.
     *
     * @return list<array{provider: string, url: string, raw: string, title: ?string, artist: ?string, artwork: ?string}>
     */
    protected function getRawSourcesForUrl(string $link): array
    {
        $url = self::audioUrl($link);

        if ($url === null) {
            return [];
        }

        $row = AudioSource::findFor($url);

        if ($row === null || $row->status === AudioSource::STATUS_PENDING) {
            $row = $this->importCached($link);
        }

        if ($row === null) {
            if (AudioSource::isPaused(AudioSource::providerOf($url))) {
                return [];
            }

            $row = $this->refresh($url);
        }

        return $row->sources ?? [];
    }

    /**
     * Save what the cache still holds for a link from before results were kept in
     * the database. Null when it holds nothing.
     */
    public function importCached(string $link): ?AudioSource
    {
        $url = self::audioUrl($link);

        foreach (['audio-sources:v2:', 'audio-sources:'] as $prefix) {
            $cached = Cache::get($prefix.sha1($link));

            if ($url !== null && is_array($cached) && $cached !== []) {
                return AudioSource::import($url, array_map(
                    fn (array $source) => $source + ['title' => null, 'artist' => null, 'artwork' => null],
                    array_values($cached)
                ));
            }
        }

        return null;
    }

    /** Ask what an address (from audioUrl()) can play, and save the answer. */
    public function refresh(string $url): AudioSource
    {
        $this->problem = null;
        $provider = AudioSource::providerOf($url);

        if ($provider === 'soundcloud') {
            $source = $this->resolveSoundcloudSource($url);
            $sources = $source === null ? [] : [$source];
        } else {
            $sources = $this->resolveBandcampSources($url);
        }

        if ($this->problem === 429) {
            AudioSource::pause($provider, $this->provider->getRetryAfter() ?? 3600);
        }

        return AudioSource::record($url, $sources, $this->problem);
    }

    public function pauseBetweenRequests(int $seconds): void
    {
        $this->requestPause = max(0, $seconds);
    }

    private function waitBeforeRequest(): void
    {
        if ($this->requestPause > 0) {
            Sleep::for($this->requestPause)->seconds();
        }
    }

    /**
     * Whether $url is a link the player and embeds can resolve.
     */
    public static function isAudioUrl(string $url): bool
    {
        return self::audioUrl($url) !== null;
    }

    /** $url as it is looked up and saved, or null when it isn't on SoundCloud or Bandcamp. */
    public static function audioUrl(string $url): ?string
    {
        return self::soundcloudUrl($url) ?? self::bandcampUrl($url);
    }

    /**
     * The SoundCloud and Bandcamp addresses in a description, each once.
     *
     * @return list<string>
     */
    public static function audioUrlsIn(?string $text): array
    {
        $urls = [];

        foreach (self::urlsIn((string) $text) as $url) {
            if (($url = self::audioUrl($url)) !== null) {
                $urls[AudioSource::hashFor($url)] ??= $url;
            }
        }

        return array_slice(array_values($urls), 0, self::MAX_DESCRIPTION_LINKS);
    }

    /**
     * Get the widget src for a SoundCloud URL using the oEmbed API
     *
     * @return array{provider: string, url: string, raw: string, title: ?string, artist: ?string, artwork: ?string}|null
     */
    protected function resolveSoundcloudSource(string $url): ?array
    {
        $oembedUrl = 'https://soundcloud.com/oembed?' . http_build_query([
            'format'        => 'json',
            'url'           => $url,
            'maxheight'     => 300,
            'show_comments' => 'false',
            'show_user'     => 'true',
            'hide_related'  => 'true',
            'show_teaser'   => 'false',
        ]);

        $this->waitBeforeRequest();
        $this->provider->setResponse(null);
        $this->provider->request($oembedUrl);
        $response = $this->provider->getResponse();

        if (empty($response)) {
            $this->problem = $this->provider->getStatus() ?? 0;

            return null;
        }

        $data = json_decode($response, true);

        if (!is_array($data) || !isset($data['html']) || !is_string($data['html'])) {
            return null;
        }

        // Extract the src URL from the returned iframe; only SoundCloud's own widget is embedded
        if (!preg_match('/src="([^"]+)"/', $data['html'], $matches)
            || !str_starts_with($matches[1], 'https://w.soundcloud.com/player/')
        ) {
            return null;
        }

        return [
            'provider' => 'soundcloud',
            'url' => $url,
            'raw' => $matches[1],
            'title' => isset($data['title']) && is_string($data['title']) ? $data['title'] : null,
            'artist' => isset($data['author_name']) && is_string($data['author_name']) ? $data['author_name'] : null,
            'artwork' => self::imageUrl($data['thumbnail_url'] ?? null),
        ];
    }

    /** An image address another site gave us, if it is one a page can show. */
    private static function imageUrl(mixed $url): ?string
    {
        return is_string($url) && str_starts_with($url, 'https://') ? $url : null;
    }

    /**
     * SoundCloud's oembed always returns the visual (~300px) player. The "small"
     * layout iframe is only ~24px tall, so the URL must be rewritten to the mini
     * (non-visual) player or it renders squashed/wrong-format. Medium and large
     * iframes are tall enough for the visual player as-is.
     */
    protected function applySoundcloudSizeParams(string $src): string
    {
        if ($this->size !== 'small') {
            return $src;
        }

        return str_replace(
            'visual=true',
            'visual=false&show_artwork=false&inverse=true&color=%23333333',
            $src
        );
    }

    /**
     * Converts the Bandcamp og:video src URL for the target size
     */
    protected function convertBandcampMetaOgVideo(string $content): string
    {
        if ($this->size === "small") {
            $content = str_replace("large", "small", $content);
            $content = str_replace("artwork=small/", "", $content);
        }

        return $content . $this->config["bandcamp"];
    }

    /**
     * The og:video embed URL(s) for a Bandcamp page; an artist/label page with no
     * og:video is treated as a container and up to CONTAINER_LIMIT of its albums
     * and tracks are resolved instead.
     *
     * @return list<array{provider: string, url: string, raw: string, title: ?string, artist: ?string, artwork: ?string}>
     *
     * @phpstan-impure
     */
    protected function resolveBandcampSources(string $url, int $depth = 1): array
    {
        // prevent infinite recursion through container pages
        if ($depth > 2) {
            return [];
        }

        if (($embedded = $this->resolveBandcampEmbed($url)) !== null) {
            return [$embedded];
        }

        $this->provider->setResponse(null);

        $sources = [];
        $containerCount = 1;
        $tried = 0;

        // only https pages on bandcamp.com or a subdomain are fetched, and every redirect hop is re-checked
        if (($url = self::bandcampUrl($url)) && $this->requestBandcampPage(self::bandcampListing($url), $depth)) {
            $content = $this->provider->query('//meta[@property="og:video"]/@content');

            if (null !== $content && self::bandcampUrl($content) !== null) {
                $sources[] = [
                    'provider' => 'bandcamp',
                    'url' => $url,
                    'raw' => $content,
                    'title' => $this->provider->query('//meta[@property="og:title"]/@content'),
                    'artist' => $this->provider->query('//meta[@property="og:site_name"]/@content'),
                    'artwork' => self::imageUrl($this->provider->query('//meta[@property="og:image"]/@content')),
                ];
            } elseif (null === $content) {
                $containerUrls = $this->getUrlsFromContainer($url, (string) $this->provider->getResponse());

                foreach ($containerUrls as $containerUrl) {
                    // once Bandcamp refuses one, asking for the rest would only make it worse
                    if ($containerCount > $this::CONTAINER_LIMIT
                        || $tried++ >= 2 * $this::CONTAINER_LIMIT
                        || in_array($this->problem, [403, 429], true)
                    ) {
                        break;
                    }
                    $temp = $this->resolveBandcampSources($containerUrl, $depth + 1);
                    if (count($temp) > 0) {
                        $sources = array_merge($sources, $temp);
                        $containerCount++;
                    }
                }
            }

            $this->provider->setResponse(null);
        }

        // one source per embed URL, first occurrence wins
        $seen = [];

        return array_values(array_filter($sources, function (array $source) use (&$seen): bool {
            if (isset($seen[$source['raw']])) {
                return false;
            }

            return $seen[$source['raw']] = true;
        }));
    }

    /**
     * The source for the address of Bandcamp's own player, as in the code its
     * "Share / Embed" gives out: it has the release's id in it. This is the way in for
     * artists whose pages Bandcamp redirects to their own domain, which can't be read
     * from here. The title, artist and artwork come from the player when it answers.
     *
     * @return array{provider: string, url: string, raw: string, title: ?string, artist: ?string, artwork: ?string}|null
     */
    protected function resolveBandcampEmbed(string $url): ?array
    {
        if (($src = self::bandcampPlayer($url)) === null) {
            return null;
        }

        // it plays without them; the problem is kept, so that they are asked for again tomorrow
        $json = $this->requestBandcampPage($src) ? $this->provider->query('//@data-player-data') : null;
        $this->provider->setResponse(null);

        $data = json_decode((string) $json, true);
        $data = is_array($data) ? $data : [];
        $text = fn (mixed $value): ?string => is_string($value) && $value !== '' ? $value : null;
        $track = is_array($data['tracks'][0] ?? null) ? $data['tracks'][0] : [];
        $artwork = $data['album_art_id'] ?? $track['art_id'] ?? null;

        return [
            'provider' => 'bandcamp',
            'url' => self::bandcampUrl((string) $text($data['linkback'] ?? null)) ?? $src,
            'raw' => $src.'size=large/tracklist=false/artwork=small/',
            'title' => $text($data['album_title'] ?? null) ?? $text($track['title'] ?? null),
            'artist' => $text($data['artist'] ?? null),
            'artwork' => is_int($artwork) ? 'https://f4.bcbits.com/img/a'.$artwork.'_5.jpg' : null,
        ];
    }

    /**
     * The address of Bandcamp's own player for one release, without the colours and
     * sizes its embed code adds, or null when $url (from audioUrl()) isn't one.
     */
    public static function bandcampPlayer(string $url): ?string
    {
        return preg_match('#^https://bandcamp\.com/EmbeddedPlayer/(?:.*/)?((?:album|track)=\d+)#', $url, $release)
            ? 'https://bandcamp.com/EmbeddedPlayer/v=2/'.$release[1].'/'
            : null;
    }

    /**
     * Normalise $url to an https URL on soundcloud.com (or a subdomain), or null if it is not one.
     */
    public static function soundcloudUrl(string $url): ?string
    {
        $parts = parse_url(trim($url));

        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower($parts['host'] ?? '');

        if ($host !== 'soundcloud.com' && !str_ends_with($host, '.soundcloud.com')) {
            return null;
        }

        return 'https://'.$host.($parts['path'] ?? '');
    }

    /**
     * Normalise $url to an https URL on bandcamp.com or one of its subdomains, or null if it is not one.
     * http links are upgraded; credentials and non-default ports are rejected.
     */
    public static function bandcampUrl(string $url): ?string
    {
        $parts = parse_url(trim($url));

        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && !in_array((int) $parts['port'], [80, 443], true))) {
            return null;
        }

        $host = strtolower($parts['host'] ?? '');

        if ($host !== 'bandcamp.com' && !str_ends_with($host, '.bandcamp.com')) {
            return null;
        }

        return 'https://'.$host.($parts['path'] ?? '').(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    /**
     * The page that lists an artist's releases. Bandcamp answers our requests for an
     * artist's bare address (name.bandcamp.com) with a 403 and serves the same list at
     * /music, so that is the one to ask for. Any other address is returned as it is.
     */
    protected static function bandcampListing(string $url): string
    {
        $parts = parse_url($url);
        $host = (string) ($parts['host'] ?? '');
        $bare = in_array($parts['path'] ?? '', ['', '/'], true);

        return $bare && str_ends_with($host, '.bandcamp.com') ? 'https://'.$host.'/music' : $url;
    }

    /**
     * Load a Bandcamp page into the provider, following up to MAX_REDIRECTS redirects that
     * stay on Bandcamp. What stops it is noted in $problem, except for a release
     * ($depth 2) that is gone, which only means that the list is a little old.
     */
    protected function requestBandcampPage(string $url, int $depth = 1): bool
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $this->waitBeforeRequest();

            $this->provider->setResponse(null);
            $next = $this->provider->requestWithoutRedirects($url);

            if ($next === null) {
                if (!empty($this->provider->getResponse())) {
                    return true;
                }

                $status = $this->provider->getStatus() ?? 0;

                if ($depth === 1 || !in_array($status, [404, 410], true)) {
                    $this->problem = $status;
                }

                return false;
            }

            if (!$url = self::bandcampUrl($next)) {
                break;
            }
        }

        // sent off Bandcamp (artists with their own domain), or round in circles
        $this->problem = $this->provider->getStatus() ?? 302;

        return false;
    }

    /**
     * Album and track links on an already-fetched Bandcamp artist/label page.
     */
    protected function getUrlsFromContainer(string $containerUrl, string $htmlString): array
    {
        $urls = [];

        if ($htmlString === '') {
            return [];
        }

        libxml_use_internal_errors(true);

        $doc = new DOMDocument();
        $doc->loadHTML($htmlString);
        $xpath = new DOMXPath($doc);

        $parsedUrl = parse_url($containerUrl);
        $scheme = $parsedUrl["scheme"] ?? 'https';
        $host = $parsedUrl["host"] ?? '';
        $baseUrl = $scheme . "://" . $host;

        $albumLinks = $xpath->evaluate("//a[contains(@href,'/album')]");

        foreach ($albumLinks as $albumLink) {
            $href = $albumLink->getAttribute("href");
            if (str_starts_with($href, 'https')) {
                if (!in_array($href, $urls)
                    && str_contains($href, $host)
                    && $href !== $containerUrl
                ) {
                    $urls[] = $href;
                }
            } else {
                $full = $baseUrl . $href;
                if (!in_array($full, $urls) && $full !== $containerUrl) {
                    $urls[] = $full;
                }
            }
        }

        $trackLinks = $xpath->evaluate("//a[contains(@href,'/track')]");

        foreach ($trackLinks as $trackLink) {
            $href = $trackLink->getAttribute("href");
            if (str_starts_with($href, 'https')) {
                if (!in_array($href, $urls)
                    && str_contains($href, $host)
                    && $href !== $containerUrl
                ) {
                    $urls[] = $href;
                }
            } else {
                $full = $baseUrl . $href;
                if (!in_array($full, $urls) && $full !== $containerUrl) {
                    $urls[] = $full;
                }
            }
        }

        return array_unique($urls);
    }
}
