<?php

namespace App\Services\Outreach;

use App\Exceptions\PageFetchException;
use App\Exceptions\UnsafeUrlException;
use App\Services\Http\PublicAddressGuard;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\ResponseInterface;

/**
 * The polite, SSRF-safe GET behind contact discovery. URLs come from
 * user-editable links, so every request (the page, each redirect hop and
 * robots.txt) goes through the same steps:
 *
 *  - the skip-host list (no request at all to a social or streaming host);
 *  - the public-address guard (http or https, standard port, globally
 *    routable addresses only), with the connection pinned to the checked IP
 *    so a DNS rebind between check and connect cannot move it;
 *  - robots.txt for the host (cached a day; a host whose robots.txt cannot
 *    be fetched is skipped for an hour; a crawl-delay over the limit skips
 *    the host);
 *  - the per-host clock in the cache: at least min_delay_ms (or the
 *    crawl-delay) between requests to a host, shared by the command and the
 *    queue worker through a cache lock; a 429 or 503 backs the host off for
 *    an hour;
 *  - connect and total timeouts, and a byte cap enforced while reading.
 *
 * Redirects are followed by hand, each hop checked again.
 */
class PageFetcher
{
    private const ROBOTS_MAX_BYTES = 512 * 1024;
    private const ROBOTS_TTL = 86400;
    private const ROBOTS_UNAVAILABLE_TTL = 3600;
    private const BACKOFF_TTL = 3600;
    private const LOCK_SECONDS = 30;

    /** @var callable(int): mixed */
    private $sleeper = 'usleep';

    private int $minDelayUs;

    private float $maxCrawlDelay;

    private int $connectTimeout;

    private int $timeout;

    private int $maxBytes;

    private int $maxRedirects;

    private string $userAgent;

    public function __construct(
        private readonly PublicAddressGuard $guard,
        private readonly JunkEmailFilter $filter,
    ) {
        $this->minDelayUs = (int) config('outreach.min_delay_ms', 1000) * 1000;
        $this->maxCrawlDelay = (float) config('outreach.max_crawl_delay', 10);
        $this->connectTimeout = (int) config('outreach.connect_timeout', 5);
        $this->timeout = (int) config('outreach.timeout', 10);
        $this->maxBytes = (int) config('outreach.max_bytes', 1048576);
        $this->maxRedirects = (int) config('outreach.max_redirects', 3);
        $this->userAgent = (string) config('outreach.user_agent');
    }

    /** Replace usleep (tests). The callable receives microseconds. */
    public function setSleeper(callable $sleeper): void
    {
        $this->sleeper = $sleeper;
    }

    /**
     * Fetch one HTML page, following up to max_redirects redirects.
     *
     * @throws PageFetchException
     */
    public function fetch(string $url): FetchedPage
    {
        try {
            return $this->follow($url);
        } catch (PageFetchException $e) {
            Log::debug('Outreach page fetch refused', ['url' => $url, 'kind' => $e->kind, 'reason' => $e->getMessage()]);

            throw $e;
        }
    }

    private function follow(string $url): FetchedPage
    {
        $current = $url;

        for ($hop = 0; $hop <= $this->maxRedirects; $hop++) {
            $target = $this->admit($current);
            $response = $this->request($current, $target, $this->maxBytes, false, 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.1');

            if ($response['status'] >= 300 && $response['status'] < 400) {
                $current = $this->redirectTarget($current, $response['location']);

                continue;
            }

            if ($response['status'] < 200 || $response['status'] >= 300) {
                throw new PageFetchException('http', sprintf('HTTP %d', $response['status']));
            }

            $contentType = strtolower(trim($response['contentType']));

            if (!str_starts_with($contentType, 'text/html') && !str_starts_with($contentType, 'application/xhtml')) {
                throw new PageFetchException('not_html', 'Content-Type: '.$response['contentType']);
            }

            if ((int) $response['contentLength'] > $this->maxBytes || strlen($response['body']) > $this->maxBytes) {
                throw new PageFetchException('too_large');
            }

            return new FetchedPage($current, $this->toUtf8($response['body'], $contentType), $response['status'], $response['contentType']);
        }

        throw new PageFetchException('redirects');
    }

    /**
     * Every check that comes before a request to $url: skip list, address
     * guard, robots.txt (and its crawl-delay).
     *
     * @return array{host: string, port: int, ip: string, delay_us: int}
     */
    private function admit(string $url): array
    {
        $host = $this->bareHost($url);

        if ($host !== '' && $this->filter->isSkippedHost($host)) {
            throw new PageFetchException('skipped_host', $host);
        }

        $checked = $this->check($url);
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $rules = $this->robots($scheme, $checked);
        $crawlDelay = $rules->crawlDelay();

        if ($crawlDelay !== null && $crawlDelay > $this->maxCrawlDelay) {
            throw new PageFetchException('crawl_delay', sprintf('Crawl-delay %s', $crawlDelay));
        }

        if (!$rules->allows($this->pathOf($url))) {
            throw new PageFetchException('robots', $this->pathOf($url));
        }

        return $checked + ['delay_us' => $this->delayFor($crawlDelay)];
    }

    /** @return array{host: string, port: int, ip: string} */
    private function check(string $url): array
    {
        try {
            return $this->guard->check($url, ['http', 'https']);
        } catch (UnsafeUrlException $e) {
            throw new PageFetchException('unsafe', $e->reason);
        }
    }

    /** The robots.txt rules for scheme://host, from the cache or fetched. */
    private function robots(string $scheme, array $checked): RobotsRules
    {
        $key = 'outreach:robots:'.$scheme.'://'.$checked['host'];
        $cached = Cache::get($key);

        if (is_array($cached)) {
            if ($cached['unavailable'] ?? false) {
                throw new PageFetchException('robots_unavailable', 'cached');
            }

            return RobotsRules::fromArray($cached);
        }

        try {
            $rules = $this->fetchRobots($scheme, $checked);
        } catch (PageFetchException $e) {
            if ($e->kind === 'robots_unavailable') {
                Cache::put($key, ['unavailable' => true], self::ROBOTS_UNAVAILABLE_TTL);
            }

            throw $e;
        }

        Cache::put($key, $rules->toArray(), self::ROBOTS_TTL);

        return $rules;
    }

    /**
     * Request robots.txt: pinned, spaced and capped like a page (a longer
     * file is parsed up to the cap). 4xx means no rules; 5xx, a timeout or
     * a failed connection means unavailable. Redirects are followed (to
     * another host too, as RFC 9309 expects), each hop through the skip
     * list, the guard and pin, and that host's clock and backoff; the rules
     * found apply to the original host. A hop that is refused, or too many
     * hops, means unavailable.
     */
    private function fetchRobots(string $scheme, array $checked): RobotsRules
    {
        $host = $checked['host'];
        $defaultPort = $scheme === 'https' ? 443 : 80;
        $url = $scheme.'://'.(str_contains($host, ':') ? '['.$host.']' : $host)
            .($checked['port'] !== $defaultPort ? ':'.$checked['port'] : '').'/robots.txt';
        $target = $checked;
        $start = 0;

        for ($hop = 0; $hop <= $this->maxRedirects; $hop++) {
            try {
                $response = $this->request($url, $target + ['delay_us' => $this->minDelayUs], self::ROBOTS_MAX_BYTES, true, 'text/plain,*/*;q=0.5', $start);
            } catch (PageFetchException $e) {
                if (in_array($e->kind, ['timeout', 'http', 'too_large'], true)) {
                    throw new PageFetchException('robots_unavailable', $e->getMessage());
                }

                throw $e;
            }

            $status = $response['status'];

            if ($status >= 200 && $status < 300) {
                $rules = RobotsRules::parse($response['body'], RobotsRules::productToken($this->userAgent));
                $crawlDelay = $rules->crawlDelay();

                if ($crawlDelay !== null && $crawlDelay <= $this->maxCrawlDelay) {
                    // the next request to the host waits the crawl-delay, counted from this one
                    $this->pushNext($host, $start + $this->delayFor($crawlDelay));
                }

                return $rules;
            }

            if ($status >= 300 && $status < 400) {
                try {
                    $next = $this->redirectTarget($url, $response['location']);
                } catch (PageFetchException) {
                    throw new PageFetchException('robots_unavailable', 'bad redirect');
                }

                $nextHost = $this->bareHost($next);

                if ($nextHost !== '' && $this->filter->isSkippedHost($nextHost)) {
                    throw new PageFetchException('robots_unavailable', 'redirect to a skipped host');
                }

                try {
                    $target = $this->check($next);
                } catch (PageFetchException) {
                    throw new PageFetchException('robots_unavailable', 'unsafe redirect');
                }

                $url = $next;

                continue;
            }

            if ($status >= 400 && $status < 500) {
                return RobotsRules::parse('');
            }

            throw new PageFetchException('robots_unavailable', sprintf('HTTP %d', $status));
        }

        throw new PageFetchException('robots_unavailable', 'too many redirects');
    }

    /**
     * One GET, after waiting for the host's clock, pinned to the checked IP,
     * with the body cut off at $cap. With $truncate the cut-off body is
     * returned (robots.txt); without it an overflow is `too_large`.
     *
     * @param  array{host: string, port: int, ip: string, delay_us: int}  $target
     * @param  int  $start  set to the request's start time (microseconds)
     * @return array{status: int, location: string, contentType: string, contentLength: string, body: string}
     */
    private function request(string $url, array $target, int $cap, bool $truncate, string $accept, int &$start = 0): array
    {
        $start = $this->waitForHost($target['host'], $target['delay_us']);

        $sink = new CappedSink($cap);
        $headers = null;
        $announcedTooLarge = false;

        try {
            $response = Http::withOptions([
                    'allow_redirects' => false,
                    'sink' => $sink,
                    'on_headers' => static function (ResponseInterface $head) use (&$headers, &$announcedTooLarge, $cap, $truncate): void {
                        $headers = $head;

                        if (!$truncate && (int) $head->getHeaderLine('Content-Length') > $cap) {
                            $announcedTooLarge = true;

                            throw new \RuntimeException('Content-Length over the cap');
                        }
                    },
                    // pin the connection to the address the guard checked (DNS rebinding);
                    // the Host header and SNI still use the hostname
                    'curl' => [CURLOPT_RESOLVE => [sprintf('%s:%d:%s', $target['host'], $target['port'], $target['ip'])]],
                ])
                ->connectTimeout($this->connectTimeout)
                ->timeout($this->timeout)
                ->withUserAgent($this->userAgent)
                ->accept($accept)
                ->get($url);
        } catch (ConnectionException|RequestException|TransferException $e) {
            // a 429 or 503 backs the host off whatever the size of its body
            if ($headers instanceof ResponseInterface && in_array($headers->getStatusCode(), [429, 503], true)) {
                $this->backOffOn([
                    'status' => $headers->getStatusCode(),
                    'location' => '',
                    'contentType' => $headers->getHeaderLine('Content-Type'),
                    'contentLength' => $headers->getHeaderLine('Content-Length'),
                    'body' => '',
                ], $target['host']);
            }

            if ($announcedTooLarge || ($sink->overflowed() && !$truncate)) {
                throw new PageFetchException('too_large');
            }

            if ($sink->overflowed() && $headers instanceof ResponseInterface) {
                return $this->backOffOn([
                    'status' => $headers->getStatusCode(),
                    'location' => $headers->getHeaderLine('Location'),
                    'contentType' => $headers->getHeaderLine('Content-Type'),
                    'contentLength' => $headers->getHeaderLine('Content-Length'),
                    'body' => $sink->contents(),
                ], $target['host']);
            }

            $message = $e->getMessage();

            if (str_contains($message, 'cURL error 28') || stripos($message, 'timed out') !== false) {
                throw new PageFetchException('timeout');
            }

            throw new PageFetchException('http', 'connection failed');
        }

        // under Http::fake() the sink is not written, so cap the body here as well
        $body = $response->body();

        if ($truncate && strlen($body) > $cap) {
            $body = substr($body, 0, $cap);
        }

        return $this->backOffOn([
            'status' => $response->status(),
            'location' => $response->header('Location'),
            'contentType' => $response->header('Content-Type'),
            'contentLength' => $response->header('Content-Length'),
            'body' => $body,
        ], $target['host']);
    }

    /**
     * A 429 or 503 stops requests to the host for an hour.
     *
     * @param  array{status: int, location: string, contentType: string, contentLength: string, body: string}  $response
     * @return array{status: int, location: string, contentType: string, contentLength: string, body: string}
     */
    private function backOffOn(array $response, string $host): array
    {
        if ($response['status'] === 429 || $response['status'] === 503) {
            Cache::put('outreach:backoff:'.$host, true, self::BACKOFF_TTL);

            throw new PageFetchException('backoff', sprintf('HTTP %d', $response['status']));
        }

        return $response;
    }

    /**
     * Wait until the host's "next allowed" time, then move it on by the
     * delay. The lock keeps the command and a queued job from reading the
     * same time and firing together. Returns the request's start time.
     */
    private function waitForHost(string $host, int $delayUs): int
    {
        $lock = Cache::lock('outreach:host:'.$host, self::LOCK_SECONDS);

        try {
            $lock->block(self::LOCK_SECONDS);
        } catch (LockTimeoutException) {
            throw new PageFetchException('backoff', 'host lock busy');
        }

        try {
            if (Cache::has('outreach:backoff:'.$host)) {
                throw new PageFetchException('backoff', 'backed off');
            }

            $next = (int) Cache::get('outreach:next:'.$host, 0);
            $now = $this->nowUs();

            if ($next > $now) {
                ($this->sleeper)($next - $now);
                $now = max($this->nowUs(), $next);
            }

            Cache::put('outreach:next:'.$host, $now + $delayUs, $this->nextTtl($delayUs));

            return $now;
        } finally {
            $lock->release();
        }
    }

    /** Move the host's "next allowed" time on to $untilUs if it is earlier. */
    private function pushNext(string $host, int $untilUs): void
    {
        $lock = Cache::lock('outreach:host:'.$host, self::LOCK_SECONDS);

        try {
            $lock->block(self::LOCK_SECONDS);
        } catch (LockTimeoutException) {
            throw new PageFetchException('backoff', 'host lock busy');
        }

        try {
            $key = 'outreach:next:'.$host;

            if ((int) Cache::get($key, 0) < $untilUs) {
                Cache::put($key, $untilUs, $this->nextTtl($untilUs - $this->nowUs()));
            }
        } finally {
            $lock->release();
        }
    }

    private function nextTtl(int $delayUs): int
    {
        return (int) ceil(max(0, $delayUs) / 1_000_000) + 60;
    }

    private function delayFor(?float $crawlDelay): int
    {
        return max($this->minDelayUs, (int) round(($crawlDelay ?? 0) * 1_000_000));
    }

    private function nowUs(): int
    {
        return (int) Carbon::now()->format('Uu');
    }

    private function redirectTarget(string $current, string $location): string
    {
        if ($location === '') {
            throw new PageFetchException('http', 'redirect without a location');
        }

        try {
            return (string) UriResolver::resolve(new Uri($current), new Uri($location))->withFragment('');
        } catch (\InvalidArgumentException) {
            throw new PageFetchException('http', 'invalid redirect');
        }
    }

    /** The URL's host, lower-cased, without IPv6 brackets or a trailing dot. */
    private function bareHost(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) ? rtrim(strtolower(trim($host, '[]')), '.') : '';
    }

    /** Path plus query, as robots.txt rules are matched. */
    private function pathOf(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);

        return (is_string($path) && $path !== '' ? $path : '/').(is_string($query) ? '?'.$query : '');
    }

    /** Convert the body to UTF-8 when the Content-Type names another charset. */
    private function toUtf8(string $body, string $contentType): string
    {
        if (preg_match('/charset\s*=\s*["\']?([A-Za-z0-9._:-]+)/', $contentType, $match) !== 1) {
            return $body;
        }

        $charset = strtoupper($match[1]);

        if ($charset === 'UTF-8' || $charset === 'UTF8') {
            return $body;
        }

        try {
            $converted = mb_convert_encoding($body, 'UTF-8', $charset);
        } catch (\ValueError) {
            return $body;
        }

        return is_string($converted) ? $converted : $body;
    }
}
