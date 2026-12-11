<?php

namespace Tests\Feature\Outreach;

use App\Models\Contact;
use App\Models\EmailOptOut;
use App\Models\EmailSuppression;
use App\Models\Entity;
use App\Models\EntityOutreach;
use App\Models\EntityStatus;
use App\Models\Link;
use App\Models\OutreachSuggestion;
use App\Services\Http\PublicAddressGuard;
use App\Services\Outreach\ContactDiscovery;
use App\Services\Outreach\JunkEmailFilter;
use App\Services\Outreach\PageFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Discovery visits an entity's own linked pages and writes what it finds as
 * pending suggestions. No test touches the network: Http is faked, stray
 * requests are refused, and every host resolves through a fake resolver.
 */
class ContactDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();

        $fetcher = new PageFetcher(
            new PublicAddressGuard(fn (string $host) => ['93.184.216.34']),
            new JunkEmailFilter(),
        );
        $fetcher->setSleeper(function (int $microseconds): void {
        });
        $this->app->instance(PageFetcher::class, $fetcher);

        Http::preventStrayRequests();
    }

    private function discovery(): ContactDiscovery
    {
        return $this->app->make(ContactDiscovery::class);
    }

    /** @param list<string> $urls */
    private function entityWithLinks(array $urls): Entity
    {
        $entity = Entity::factory()->create(['entity_status_id' => EntityStatus::ACTIVE]);

        foreach ($urls as $url) {
            $link = Link::create(['url' => $url, 'text' => $url, 'title' => $url, 'is_primary' => 0]);
            $entity->links()->attach($link->id);
        }

        return $entity;
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/outreach/'.$name));
    }

    private function html(string $body): \GuzzleHttp\Promise\PromiseInterface
    {
        return Http::response($body, 200, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /** Page requests, robots.txt left out. */
    private function pageRequests(): \Illuminate\Support\Collection
    {
        return Http::recorded(fn (Request $request) => ! str_ends_with($request->url(), '/robots.txt'));
    }

    /** @param array<string, mixed> $pages */
    private function fake(array $pages): void
    {
        Http::fake(['*/robots.txt' => Http::response('', 404)] + $pages + ['*' => Http::response('', 404)]);
    }

    #[Test]
    public function writes_pending_suggestions_with_source_and_how_found(): void
    {
        $this->fake(['https://spirit-hall.test/' => $this->html($this->fixture('own-site.html'))]);
        $entity = $this->entityWithLinks(['https://spirit-hall.test/']);

        $result = $this->discovery()->discover($entity);

        $this->assertSame(EntityOutreach::DISCOVERY_FOUND, $result->status);

        $booking = OutreachSuggestion::where('entity_id', $entity->id)->where('email', 'booking@spirit-hall.test')->first();
        $this->assertNotNull($booking);
        $this->assertSame('mailto', $booking->found_via);
        $this->assertSame('https://spirit-hall.test/', $booking->source_url);
        $this->assertSame(OutreachSuggestion::STATUS_PENDING, $booking->status);
        $this->assertNotEmpty($booking->snippet);

        $this->assertSame('jsonld', OutreachSuggestion::where('email', 'press@spirit-hall.test')->value('found_via'));
        $this->assertSame('text', OutreachSuggestion::where('email', 'manager@spirit-hall.test')->value('found_via'));
        $this->assertSame('obfuscated', OutreachSuggestion::where('email', 'door@spirit-hall.test')->value('found_via'));
        $this->assertFalse(OutreachSuggestion::where('email', 'style@hidden.test')->exists());

        $outreach = EntityOutreach::where('entity_id', $entity->id)->first();
        $this->assertNotNull($outreach);
        $this->assertSame(EntityOutreach::DISCOVERY_FOUND, $outreach->discovery_status);
        $this->assertNotNull($outreach->discovery_checked_at);
        $this->assertNotEmpty($outreach->discovery_detail);
        $this->assertLessThanOrEqual(255, mb_strlen((string) $outreach->discovery_detail));
    }

    #[Test]
    public function skips_social_links_without_requesting_them(): void
    {
        $this->fake(['https://mothparade.bandcamp.com/' => $this->html($this->fixture('bandcamp.html'))]);
        $entity = $this->entityWithLinks([
            'https://www.instagram.com/mothparade',
            'https://soundcloud.com/mothparade',
            'https://mothparade.bandcamp.com/',
        ]);

        $result = $this->discovery()->discover($entity);

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'instagram.com'));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'soundcloud.com'));
        $this->assertSame(EntityOutreach::DISCOVERY_FOUND, $result->status);
        $this->assertSame('text', OutreachSuggestion::where('entity_id', $entity->id)->where('email', 'moths@moth-parade.test')->value('found_via'));
    }

    #[Test]
    public function follows_a_contact_page_on_an_own_site(): void
    {
        $this->fake([
            'https://band.test/' => $this->html('<html><body><a href="/contact">Contact</a><a href="/shows">Shows</a></body></html>'),
            'https://band.test/contact' => $this->html('<html><body><p>Write to <a href="mailto:hello@band.test">us</a>.</p></body></html>'),
        ]);
        $entity = $this->entityWithLinks(['https://band.test/']);

        $result = $this->discovery()->discover($entity);

        $this->assertSame(EntityOutreach::DISCOVERY_FOUND, $result->status);
        $this->assertSame(2, $result->pagesFetched);
        $this->assertSame('https://band.test/contact', OutreachSuggestion::where('email', 'hello@band.test')->value('source_url'));
        Http::assertNotSent(fn (Request $request) => $request->url() === 'https://band.test/shows');
    }

    #[Test]
    public function a_better_finding_on_a_later_page_replaces_source_how_found_and_snippet_together(): void
    {
        $this->fake([
            'https://band.test/' => $this->html('<html><body><p>Plain text address hello@band.test here.</p><a href="/contact">Contact</a></body></html>'),
            'https://band.test/contact' => $this->html('<html><body><p>Booking: <a href="mailto:hello@band.test">write to the band</a></p></body></html>'),
        ]);
        $entity = $this->entityWithLinks(['https://band.test/']);

        $this->discovery()->discover($entity);

        $row = OutreachSuggestion::where('entity_id', $entity->id)->where('email', 'hello@band.test')->first();
        $this->assertNotNull($row);
        $this->assertSame('https://band.test/contact', $row->source_url);
        $this->assertSame('mailto', $row->found_via);
        $this->assertStringContainsString('write to the band', (string) $row->snippet);
        $this->assertStringNotContainsString('Plain text address', (string) $row->snippet);
    }

    #[Test]
    public function a_worse_finding_on_a_later_page_keeps_the_first_pages_set(): void
    {
        $this->fake([
            'https://band.test/' => $this->html('<html><body><p>Booking: <a href="mailto:hello@band.test">write to the band</a></p><a href="/contact">Contact</a></body></html>'),
            'https://band.test/contact' => $this->html('<html><body><p>Plain text address hello@band.test here.</p></body></html>'),
        ]);
        $entity = $this->entityWithLinks(['https://band.test/']);

        $this->discovery()->discover($entity);

        $row = OutreachSuggestion::where('entity_id', $entity->id)->where('email', 'hello@band.test')->first();
        $this->assertSame('https://band.test/', $row->source_url);
        $this->assertSame('mailto', $row->found_via);
        $this->assertStringContainsString('write to the band', (string) $row->snippet);
    }

    #[Test]
    public function follows_linktree_outbound_links_but_not_social_ones(): void
    {
        $this->fake([
            'https://linktr.ee/djhollow' => $this->html($this->fixture('linktree.html')),
            'https://hollow-sounds.test/' => $this->html('<html><body><a href="mailto:booking@hollow-sounds.test">Booking</a></body></html>'),
        ]);
        $entity = $this->entityWithLinks(['https://linktr.ee/djhollow']);

        $this->discovery()->discover($entity);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://hollow-sounds.test/');
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'soundcloud.com'));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'instagram.com'));
        $this->assertSame(1, Http::recorded(fn (Request $request) => $request->url() === 'https://hollow-sounds.test/')->count());

        $this->assertSame('https://linktr.ee/djhollow', OutreachSuggestion::where('email', 'hollow@hollow-sounds.test')->value('source_url'));
        $this->assertSame('https://hollow-sounds.test/', OutreachSuggestion::where('email', 'booking@hollow-sounds.test')->value('source_url'));
    }

    #[Test]
    public function never_fetches_more_than_six_pages(): void
    {
        $pages = [];
        $urls = ['https://site1.test/', 'https://site1.test/', 'https://site1.test'];
        for ($i = 1; $i <= 8; $i++) {
            $pages["https://site{$i}.test/"] = $this->html('<html><body><a href="/contact">Contact</a><a href="/about">About</a></body></html>');
            $urls[] = "https://site{$i}.test/";
        }
        $this->fake($pages);
        $entity = $this->entityWithLinks($urls);

        $result = $this->discovery()->discover($entity);

        $this->assertCount(6, $this->pageRequests());
        $this->assertSame(1, Http::recorded(fn (Request $request) => $request->url() === 'https://site1.test/')->count());
        $this->assertSame(EntityOutreach::DISCOVERY_NONE, $result->status);
    }

    #[Test]
    public function does_not_suggest_a_rejected_pair_again(): void
    {
        $this->fake(['https://band.test/' => $this->html('<a href="mailto:booking@band.test">a</a> <a href="mailto:other@band.test">b</a>')]);
        $entity = $this->entityWithLinks(['https://band.test/']);
        OutreachSuggestion::factory()->create([
            'entity_id' => $entity->id,
            'email' => 'booking@band.test',
            'status' => OutreachSuggestion::STATUS_REJECTED,
        ]);

        $result = $this->discovery()->discover($entity);

        $this->assertSame(['other@band.test'], array_column($result->suggested, 'email'));
        $this->assertSame(1, OutreachSuggestion::where('entity_id', $entity->id)->where('email', 'booking@band.test')->count());
        $this->assertSame(OutreachSuggestion::STATUS_REJECTED, OutreachSuggestion::where('email', 'booking@band.test')->value('status'));
    }

    #[Test]
    public function does_not_suggest_an_address_rejected_everywhere(): void
    {
        $this->fake(['https://band.test/' => $this->html('<a href="mailto:Booking@Band.test">a</a> <a href="mailto:other@band.test">b</a>')]);
        $entity = $this->entityWithLinks(['https://band.test/']);
        OutreachSuggestion::factory()->create([
            'email' => 'booking@band.test',
            'status' => OutreachSuggestion::STATUS_REJECTED,
            'rejected_everywhere' => true,
        ]);

        $this->assertTrue(OutreachSuggestion::isRejectedEverywhere('BOOKING@band.test'));

        $result = $this->discovery()->discover($entity);

        $this->assertSame(['other@band.test'], array_column($result->suggested, 'email'));
        $this->assertFalse(OutreachSuggestion::where('entity_id', $entity->id)->where('email', 'booking@band.test')->exists());
    }

    #[Test]
    public function does_not_suggest_an_existing_contact_or_a_suppressed_address(): void
    {
        $this->fake(['https://band.test/' => $this->html(
            '<p>known@band.test bounced@band.test optout@band.test noreply@band.test good@band.test</p>'
        )]);
        $entity = $this->entityWithLinks(['https://band.test/']);
        $entity->contacts()->attach(Contact::create(['name' => 'Known', 'email' => ' Known@Band.test ']));
        EmailSuppression::suppress('bounced@band.test', 'bounce', 'test');
        EmailOptOut::optOut('optout@band.test', EmailOptOut::LIST_ENTITY_CONTACT);

        $result = $this->discovery()->discover($entity);

        $this->assertSame(['good@band.test'], array_column($result->suggested, 'email'));
        $this->assertSame(['good@band.test'], OutreachSuggestion::where('entity_id', $entity->id)->pluck('email')->all());
    }

    #[Test]
    public function links_with_a_malformed_or_non_http_url_are_ignored(): void
    {
        $this->fake([]);
        $entity = $this->entityWithLinks(['mailto:band@band.test', 'ftp://band.test/', 'not a url', 'https://', '']);

        $result = $this->discovery()->discover($entity);

        Http::assertNothingSent();
        $this->assertSame(EntityOutreach::DISCOVERY_NO_LINKS, $result->status);
    }

    #[Test]
    public function a_page_linked_only_to_listing_sites_has_no_links_to_check(): void
    {
        $this->fake([]);
        $entity = $this->entityWithLinks([
            'https://www.discogs.com/artist/99101-Some-Band',
            'https://www.sonicbids.com/band/someband/',
            'https://web.archive.org/web/2009/http://someband.test/',
        ]);

        $result = $this->discovery()->discover($entity);

        Http::assertNothingSent();
        $this->assertSame(EntityOutreach::DISCOVERY_NO_LINKS, $result->status);
    }

    #[Test]
    public function no_links_sets_no_links(): void
    {
        $this->fake([]);
        $entity = $this->entityWithLinks([]);

        $result = $this->discovery()->discover($entity);

        $this->assertSame(EntityOutreach::DISCOVERY_NO_LINKS, $result->status);
        $this->assertSame([], $result->suggested);
        $outreach = EntityOutreach::where('entity_id', $entity->id)->first();
        $this->assertNotNull($outreach);
        $this->assertSame(EntityOutreach::DISCOVERY_NO_LINKS, $outreach->discovery_status);
        $this->assertNotNull($outreach->discovery_checked_at);
        Http::assertNothingSent();
    }

    #[Test]
    public function robots_block_sets_blocked(): void
    {
        Http::fake([
            'https://band.test/robots.txt' => Http::response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain']),
            '*' => Http::response('', 404),
        ]);
        $entity = $this->entityWithLinks(['https://band.test/']);

        $result = $this->discovery()->discover($entity);

        $this->assertSame(EntityOutreach::DISCOVERY_BLOCKED, $result->status);
        $this->assertCount(0, $this->pageRequests());
        $this->assertSame(EntityOutreach::DISCOVERY_BLOCKED, EntityOutreach::where('entity_id', $entity->id)->value('discovery_status'));
        $this->assertStringContainsString('robots', (string) EntityOutreach::where('entity_id', $entity->id)->value('discovery_detail'));
    }

    #[Test]
    public function every_start_url_failing_sets_error(): void
    {
        $this->fake([]);
        $entity = $this->entityWithLinks(['https://band.test/']);

        $result = $this->discovery()->discover($entity);

        $this->assertSame(EntityOutreach::DISCOVERY_ERROR, $result->status);
        $this->assertStringContainsString('http', $result->detail);
    }

    #[Test]
    public function dry_run_writes_nothing(): void
    {
        $this->fake(['https://spirit-hall.test/' => $this->html($this->fixture('own-site.html'))]);
        $entity = $this->entityWithLinks(['https://spirit-hall.test/']);

        $result = $this->discovery()->discover($entity, true);

        $this->assertSame(EntityOutreach::DISCOVERY_FOUND, $result->status);
        $this->assertContains('booking@spirit-hall.test', array_column($result->suggested, 'email'));
        $this->assertSame(0, OutreachSuggestion::count());
        $this->assertFalse(EntityOutreach::where('entity_id', $entity->id)->exists());
    }
}
