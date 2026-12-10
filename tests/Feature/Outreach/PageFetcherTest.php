<?php

namespace Tests\Feature\Outreach;

use App\Exceptions\PageFetchException;
use App\Services\Http\PublicAddressGuard;
use App\Services\Outreach\CappedSink;
use App\Services\Outreach\JunkEmailFilter;
use App\Services\Outreach\PageFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PageFetcher makes server-side requests to URLs taken from user-editable
 * links, so it is an SSRF sink, and it must be polite to small sites. No
 * test touches the network (Http::fake and a fake resolver) or waits (the
 * sleeper only records, and moves the frozen clock on).
 */
class PageFetcherTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    /** Hostnames the fake resolver knows; anything else resolves to nothing. */
    private array $hosts = [
        'band.example' => ['93.184.216.34'],
        'www.band.example' => ['93.184.216.34'],
        'venue.example' => ['93.184.216.35'],
        'internal.example' => ['127.0.0.1'],
    ];

    /** @var list<int> microseconds the fetcher asked to sleep, in order */
    private array $slept = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
        $this->freezeTime();
    }

    private function fetcher(): PageFetcher
    {
        $fetcher = new PageFetcher(
            new PublicAddressGuard(fn (string $host) => $this->hosts[$host] ?? []),
            new JunkEmailFilter(),
        );

        $fetcher->setSleeper(function (int $microseconds): void {
            $this->slept[] = $microseconds;
            Carbon::setTestNow(Carbon::now()->addMicroseconds($microseconds));
        });

        return $fetcher;
    }

    private function html(string $body = '<html><body><a href="mailto:band@band.example">mail</a></body></html>', int $status = 200, array $headers = []): \GuzzleHttp\Promise\PromiseInterface
    {
        return Http::response($body, $status, $headers + ['Content-Type' => 'text/html; charset=utf-8']);
    }

    private function assertKind(string $kind, callable $call): void
    {
        try {
            $call();
        } catch (PageFetchException $e) {
            $this->assertSame($kind, $e->kind, $e->getMessage());

            return;
        }

        $this->fail("Expected a PageFetchException of kind {$kind}.");
    }

    private function sentTo(string $url): int
    {
        return Http::recorded(fn (Request $request) => $request->url() === $url)->count();
    }

    #[Test]
    public function returns_html_for_an_allowed_page(): void
    {
        Http::fake([
            'https://band.example/robots.txt' => Http::response("User-agent: *\nDisallow: /private\n", 200, ['Content-Type' => 'text/plain']),
            'https://band.example/contact' => $this->html(),
        ]);

        $page = $this->fetcher()->fetch('https://band.example/contact');

        $this->assertSame('https://band.example/contact', $page->url);
        $this->assertStringContainsString('mailto:band@band.example', $page->html);
        $this->assertSame(200, $page->status);
        $this->assertStringStartsWith('text/html', $page->contentType);
        Http::assertSentCount(2);
    }

    #[Test]
    public function decodes_the_body_to_utf8(): void
    {
        Http::fake([
            'http://band.example/robots.txt' => Http::response('', 404),
            'http://band.example/' => Http::response(mb_convert_encoding('<p>Caf&eacute; café</p>', 'ISO-8859-1', 'UTF-8'), 200, ['Content-Type' => 'text/html; charset=ISO-8859-1']),
        ]);

        $page = $this->fetcher()->fetch('http://band.example/');

        $this->assertStringContainsString('café', $page->html);
        $this->assertTrue(mb_check_encoding($page->html, 'UTF-8'));
    }

    #[Test]
    public function refuses_a_private_address(): void
    {
        Http::fake();

        $this->assertKind('unsafe', fn () => $this->fetcher()->fetch('http://internal.example/'));
        $this->assertKind('unsafe', fn () => $this->fetcher()->fetch('https://127.0.0.1/'));
        $this->assertKind('unsafe', fn () => $this->fetcher()->fetch('https://band.example:8443/'));
        $this->assertKind('unsafe', fn () => $this->fetcher()->fetch('ftp://band.example/'));
        $this->assertKind('unsafe', fn () => $this->fetcher()->fetch('https://unknown.example/'));

        Http::assertNothingSent();
    }

    #[Test]
    public function a_redirect_to_a_private_address_is_refused(): void
    {
        Http::fake([
            'https://band.example/robots.txt' => Http::response('', 404),
            'https://band.example/go' => Http::response('', 302, ['Location' => 'http://internal.example/admin']),
        ]);

        $this->assertKind('unsafe', fn () => $this->fetcher()->fetch('https://band.example/go'));

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'internal.example'));
    }

    #[Test]
    public function refuses_a_skipped_host_and_a_redirect_to_one(): void
    {
        Http::fake([
            'https://band.example/robots.txt' => Http::response('', 404),
            'https://band.example/insta' => Http::response('', 301, ['Location' => 'https://www.instagram.com/band/']),
        ]);

        $this->assertKind('skipped_host', fn () => $this->fetcher()->fetch('https://www.instagram.com/band/'));
        Http::assertNothingSent();

        $this->assertKind('skipped_host', fn () => $this->fetcher()->fetch('https://band.example/insta'));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'instagram.com'));
    }

    #[Test]
    public function refuses_a_robots_disallowed_path(): void
    {
        Http::fake([
            'https://band.example/robots.txt' => Http::response("User-agent: *\nDisallow: /private\n"),
            'https://band.example/go' => Http::response('', 302, ['Location' => '/private/contact']),
            'https://band.example/*' => $this->html(),
        ]);

        $this->assertKind('robots', fn () => $this->fetcher()->fetch('https://band.example/private/contact'));
        $this->assertKind('robots', fn () => $this->fetcher()->fetch('https://band.example/go'));

        $this->assertSame(0, $this->sentTo('https://band.example/private/contact'));
        $this->assertSame(1, $this->sentTo('https://band.example/robots.txt'), 'robots.txt is cached per host');
    }

    #[Test]
    public function robots_404_means_allowed(): void
    {
        Http::fake([
            'https://band.example/robots.txt' => Http::response('Not found', 404),
            'https://band.example/*' => $this->html(),
        ]);

        $this->assertSame('https://band.example/about', $this->fetcher()->fetch('https://band.example/about')->url);
    }

    #[Test]
    public function robots_500_skips_the_host(): void
    {
        Http::fake([
            'https://band.example/robots.txt' => Http::response('oops', 500),
            'https://band.example/*' => $this->html(),
        ]);

        $this->assertKind('robots_unavailable', fn () => $this->fetcher()->fetch('https://band.example/about'));
        $this->assertKind('robots_unavailable', fn () => $this->fetcher()->fetch('https://band.example/contact'));

        // the failure is cached, so the host is not asked again and no page is fetched
        Http::assertSentCount(1);
    }

    #[Test]
    public function a_robots_timeout_skips_the_host(): void
    {
        Http::fake([
            'https://band.example/robots.txt' => fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
            'https://band.example/*' => $this->html(),
        ]);

        $this->assertKind('robots_unavailable', fn () => $this->fetcher()->fetch('https://band.example/about'));
        $this->assertSame(0, $this->sentTo('https://band.example/about'));
    }

    #[Test]
    public function follows_a_robots_redirect_to_another_host_and_applies_its_rules(): void
    {
        Http::fake([
            'https://band.example/robots.txt' => Http::response('', 301, ['Location' => 'https://www.band.example/robots.txt']),
            'https://www.band.example/robots.txt' => Http::response("User-agent: *\nDisallow: /private\n"),
            'https://band.example/*' => $this->html(),
        ]);

        $fetcher = $this->fetcher();

        // the rules from www apply to band.example, which serves its pages directly
        $this->assertKind('robots', fn () => $fetcher->fetch('https://band.example/private/contact'));
        $this->assertSame('https://band.example/contact', $fetcher->fetch('https://band.example/contact')->url);

        $this->assertSame(0, $this->sentTo('https://band.example/private/contact'));
        // cached under the original host: robots.txt is asked once
        $this->assertSame(1, $this->sentTo('https://band.example/robots.txt'));
        $this->assertSame(1, $this->sentTo('https://www.band.example/robots.txt'));
    }

    #[Test]
    public function robots_redirect_to_a_skipped_host_is_unavailable(): void
    {
        Http::fake([
            'https://band.example/robots.txt' => Http::response('', 302, ['Location' => 'https://www.instagram.com/robots.txt']),
            'https://venue.example/robots.txt' => Http::response('', 302, ['Location' => 'https://internal.example/robots.txt']),
            '*' => $this->html(),
        ]);

        $this->assertKind('robots_unavailable', fn () => $this->fetcher()->fetch('https://band.example/contact'));
        // a redirect to a private address is refused the same way
        $this->assertKind('robots_unavailable', fn () => $this->fetcher()->fetch('https://venue.example/contact'));

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'instagram.com') || str_contains($request->url(), 'internal.example'));
        $this->assertSame(0, $this->sentTo('https://band.example/contact'));
        $this->assertSame(0, $this->sentTo('https://venue.example/contact'));
    }

    #[Test]
    public function too_many_robots_redirects_is_unavailable(): void
    {
        Http::fake([
            'https://band.example/robots.txt' => Http::response('', 301, ['Location' => 'https://www.band.example/r1']),
            'https://www.band.example/r1' => Http::response('', 301, ['Location' => '/r2']),
            'https://www.band.example/r2' => Http::response('', 301, ['Location' => '/r3']),
            'https://www.band.example/r3' => Http::response('', 301, ['Location' => '/r4']),
            'https://www.band.example/r4' => Http::response("User-agent: *\nDisallow:\n"),
            '*' => $this->html(),
        ]);

        $this->assertKind('robots_unavailable', fn () => $this->fetcher()->fetch('https://band.example/contact'));
        $this->assertKind('robots_unavailable', fn () => $this->fetcher()->fetch('https://band.example/about'));

        $this->assertSame(0, $this->sentTo('https://www.band.example/r4'));
        // cached for the hour: the chain is not walked again
        $this->assertSame(1, $this->sentTo('https://band.example/robots.txt'));
    }

    #[Test]
    public function crawl_delay_over_ten_skips_the_host(): void
    {
        Http::fake([
            'https://band.example/robots.txt' => Http::response("User-agent: *\nCrawl-delay: 11\n"),
            'https://venue.example/robots.txt' => Http::response("User-agent: *\nCrawl-delay: 5\n"),
            '*' => $this->html(),
        ]);

        $this->assertKind('crawl_delay', fn () => $this->fetcher()->fetch('https://band.example/contact'));
        $this->assertSame(0, $this->sentTo('https://band.example/contact'));

        // a crawl-delay up to ten seconds is honoured instead of the one-second minimum
        $this->fetcher()->fetch('https://venue.example/contact');
        $this->assertSame([5_000_000], $this->slept);
    }

    #[Test]
    public function waits_at_least_one_second_between_requests_to_a_host(): void
    {
        Http::fake([
            'https://band.example/robots.txt' => Http::response('', 404),
            'https://band.example/*' => $this->html(),
        ]);

        $fetcher = $this->fetcher();
        $fetcher->fetch('https://band.example/');
        $before = count($this->slept);

        $fetcher->fetch('https://band.example/contact');
        $second = array_slice($this->slept, $before);

        $this->assertNotEmpty($second);
        $this->assertGreaterThanOrEqual(1_000_000, array_sum($second));
        // robots.txt, page, page: robots.txt is fetched once per host
        Http::assertSentCount(3);
    }

    #[Test]
    public function no_wait_between_different_hosts(): void
    {
        Http::fake([
            'https://band.example/robots.txt' => Http::response('', 404),
            'https://venue.example/robots.txt' => Http::response('', 404),
            '*' => $this->html(),
        ]);

        $fetcher = $this->fetcher();
        $fetcher->fetch('https://band.example/');
        $fetcher->fetch('https://venue.example/');

        // one wait per host, between its own robots.txt and its page; switching host adds none
        $this->assertSame([1_000_000, 1_000_000], $this->slept);
    }

    #[Test]
    public function redirect_hops_to_the_same_host_are_spaced_too(): void
    {
        Http::fake([
            'https://band.example/robots.txt' => Http::response('', 404),
            'https://band.example/old' => Http::response('', 301, ['Location' => '/new']),
            'https://band.example/new' => $this->html(),
        ]);

        $page = $this->fetcher()->fetch('https://band.example/old');

        $this->assertSame('https://band.example/new', $page->url);
        $this->assertSame([1_000_000, 1_000_000], $this->slept);
    }

    #[Test]
    public function gives_up_after_three_redirects(): void
    {
        Http::fake([
            'https://band.example/robots.txt' => Http::response('', 404),
            'https://band.example/1' => Http::response('', 302, ['Location' => '/2']),
            'https://band.example/2' => Http::response('', 302, ['Location' => '/3']),
            'https://band.example/3' => Http::response('', 302, ['Location' => '/4']),
            'https://band.example/4' => Http::response('', 302, ['Location' => '/5']),
            'https://band.example/5' => $this->html(),
        ]);

        $this->assertKind('redirects', fn () => $this->fetcher()->fetch('https://band.example/1'));
        $this->assertSame(0, $this->sentTo('https://band.example/5'));
    }

    #[Test]
    public function a_429_backs_the_host_off_for_later_calls(): void
    {
        Http::fake([
            'https://band.example/robots.txt' => Http::response('', 404),
            'https://band.example/busy' => Http::response('slow down', 429),
            'https://venue.example/robots.txt' => Http::response('', 404),
            'https://venue.example/busy' => Http::response('down', 503),
            '*' => $this->html(),
        ]);

        $this->assertKind('backoff', fn () => $this->fetcher()->fetch('https://band.example/busy'));
        $this->assertKind('backoff', fn () => $this->fetcher()->fetch('https://band.example/contact'));
        $this->assertSame(0, $this->sentTo('https://band.example/contact'));

        $this->assertKind('backoff', fn () => $this->fetcher()->fetch('https://venue.example/busy'));
        $this->assertKind('backoff', fn () => $this->fetcher()->fetch('https://venue.example/contact'));
        $this->assertSame(0, $this->sentTo('https://venue.example/contact'));

        // after an hour the host is tried again
        $this->travel(61)->minutes();
        $this->assertSame('https://band.example/contact', $this->fetcher()->fetch('https://band.example/contact')->url);
    }

    #[Test]
    public function other_http_errors_and_timeouts_are_reported(): void
    {
        Http::fake([
            'https://band.example/robots.txt' => Http::response('', 404),
            'https://band.example/gone' => Http::response('gone', 404),
            'https://band.example/slow' => fn () => throw new ConnectionException('cURL error 28: Operation timed out after 10001 milliseconds'),
        ]);

        $this->assertKind('http', fn () => $this->fetcher()->fetch('https://band.example/gone'));
        $this->assertKind('timeout', fn () => $this->fetcher()->fetch('https://band.example/slow'));
    }

    #[Test]
    public function rejects_non_html_and_oversized_bodies(): void
    {
        config(['outreach.max_bytes' => 2048]);

        Http::fake([
            'https://band.example/robots.txt' => Http::response('', 404),
            'https://band.example/flyer.pdf' => Http::response('%PDF-1.4', 200, ['Content-Type' => 'application/pdf']),
            'https://band.example/untyped' => Http::response('<html></html>', 200, ['Content-Type' => '']),
            'https://band.example/huge' => $this->html(str_repeat('x', 2049)),
            'https://band.example/announced' => $this->html('<html></html>', 200, ['Content-Length' => '5000000']),
            'https://band.example/xhtml' => Http::response('<html></html>', 200, ['Content-Type' => 'application/xhtml+xml']),
        ]);

        $this->assertKind('not_html', fn () => $this->fetcher()->fetch('https://band.example/flyer.pdf'));
        $this->assertKind('not_html', fn () => $this->fetcher()->fetch('https://band.example/untyped'));
        $this->assertKind('too_large', fn () => $this->fetcher()->fetch('https://band.example/huge'));
        $this->assertKind('too_large', fn () => $this->fetcher()->fetch('https://band.example/announced'));
        $this->assertSame('<html></html>', $this->fetcher()->fetch('https://band.example/xhtml')->html);
    }

    #[Test]
    public function sends_the_configured_user_agent(): void
    {
        Http::fake([
            'https://band.example/robots.txt' => Http::response('', 404),
            'https://band.example/*' => $this->html(),
        ]);

        $this->fetcher()->fetch('https://band.example/contact');

        $agent = config('outreach.user_agent');
        $this->assertSame('ArcaneCityBot/1.0 (+https://arcane.city/about)', $agent);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://band.example/robots.txt' && $request->hasHeader('User-Agent', $agent));
        Http::assertSent(fn (Request $request) => $request->url() === 'https://band.example/contact' && $request->hasHeader('User-Agent', $agent));
    }

    #[Test]
    public function every_request_is_pinned_and_capped_and_never_streamed(): void
    {
        // Guzzle's StreamHandler (used for 'stream' => true) ignores both the curl
        // options and the sink, so the pin and the byte cap rely on these options.
        $seen = [];
        Http::fake(function (Request $request, array $options) use (&$seen) {
            $seen[$request->url()] = $options;

            return str_ends_with($request->url(), '/robots.txt') ? Http::response('', 404) : $this->html();
        });

        $this->fetcher()->fetch('https://band.example/contact');

        $this->assertSame(['https://band.example/robots.txt', 'https://band.example/contact'], array_keys($seen));
        foreach ($seen as $url => $options) {
            $this->assertSame(['band.example:443:93.184.216.34'], $options['curl'][CURLOPT_RESOLVE] ?? null, $url);
            $this->assertInstanceOf(CappedSink::class, $options['sink'] ?? null, $url);
            $this->assertEmpty($options['stream'] ?? false, $url);
            $this->assertFalse($options['allow_redirects'] ?? null, $url);
        }
    }

    /**
     * A fake transfer that behaves as curl does with a body over the cap: the
     * headers callback runs, then the body goes to the sink, and an exception from
     * either aborts the transfer as a RequestException.
     */
    private function oversized(int $status, array $headers, int $bytes): \Closure
    {
        return function (Request $request, array $options) use ($status, $headers, $bytes) {
            try {
                $options['on_headers'](new PsrResponse($status, $headers));
                if ($options['sink']->write(str_repeat('x', $bytes)) < $bytes) {
                    throw new \RuntimeException('Failed writing body');
                }
            } catch (\RuntimeException $e) {
                throw new RequestException($e->getMessage(), $request->toPsrRequest(), null, $e);
            }

            return Http::response(str_repeat('x', $bytes), $status, $headers);
        };
    }

    #[Test]
    public function an_oversized_429_or_503_still_backs_the_host_off(): void
    {
        config(['outreach.max_bytes' => 2048]);

        Http::fake([
            'https://band.example/robots.txt' => Http::response('', 404),
            'https://band.example/busy' => $this->oversized(429, ['Content-Length' => '5000000'], 10),
            'https://venue.example/robots.txt' => Http::response('', 404),
            'https://venue.example/busy' => $this->oversized(503, ['Content-Type' => 'text/html'], 4096),
            '*' => $this->html(),
        ]);

        $this->assertKind('backoff', fn () => $this->fetcher()->fetch('https://band.example/busy'));
        $this->assertKind('backoff', fn () => $this->fetcher()->fetch('https://band.example/contact'));
        $this->assertSame(0, $this->sentTo('https://band.example/contact'));

        $this->assertKind('backoff', fn () => $this->fetcher()->fetch('https://venue.example/busy'));
        $this->assertKind('backoff', fn () => $this->fetcher()->fetch('https://venue.example/contact'));
        $this->assertSame(0, $this->sentTo('https://venue.example/contact'));
    }

    #[Test]
    public function an_oversized_200_is_still_too_large_through_the_transfer(): void
    {
        config(['outreach.max_bytes' => 2048]);

        Http::fake([
            'https://band.example/robots.txt' => Http::response('', 404),
            'https://band.example/announced' => $this->oversized(200, ['Content-Type' => 'text/html', 'Content-Length' => '5000000'], 10),
            'https://band.example/unannounced' => $this->oversized(200, ['Content-Type' => 'text/html'], 4096),
        ]);

        $this->assertKind('too_large', fn () => $this->fetcher()->fetch('https://band.example/announced'));
        $this->assertKind('too_large', fn () => $this->fetcher()->fetch('https://band.example/unannounced'));
    }
}
