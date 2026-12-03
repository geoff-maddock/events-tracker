<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\Follow;
use App\Models\SubjectWrapped;
use App\Models\Tag;
use App\Models\User;
use App\Models\Visibility;
use App\Services\RemoteImageFetcher;
use App\Services\SubjectWrappedService;
use App\Services\TagWrappedBuilder;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * A tag's Wrapped (#2521, #2523): what is counted, that it is the same for
 * everyone, who may open it and when the tag page offers it.
 */
class TagWrappedTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withExceptionHandling();
        // in the season: the 2026 Wrapped is open and being offered
        Carbon::setTestNow(Carbon::parse('2026-12-03 12:00:00', 'America/New_York'));
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** An event under the tag. */
    private function tagged(Tag $tag, string $startAt, array $attributes = []): Event
    {
        $event = Event::factory()->create(['start_at' => $startAt, 'end_at' => null] + $attributes);
        $event->tags()->attach($tag->id);

        return $event;
    }

    /** A tag with $count public events in 2026, a month apart. */
    private function busyTag(int $count = 5, array $attributes = []): Tag
    {
        $tag = Tag::factory()->create();
        for ($i = 1; $i <= $count; ++$i) {
            $this->tagged($tag, sprintf('2026-%02d-10 20:00:00', $i), $attributes);
        }

        return $tag;
    }

    /** @return array<string, mixed> */
    private function build(Tag $tag, int $year = 2026): array
    {
        return app(TagWrappedBuilder::class)->build($tag, $year);
    }

    public function test_it_counts_the_tags_public_events_of_the_year(): void
    {
        $venue = Entity::factory()->venue()->create();
        $tag = $this->busyTag(5, ['venue_id' => $venue->id]);
        $this->tagged($tag, '2025-06-01 20:00:00');
        $this->tagged($tag, '2026-03-01 20:00:00', ['visibility_id' => Visibility::VISIBILITY_PRIVATE]);
        // not this tag's
        Event::factory()->create(['start_at' => '2026-04-01 20:00:00']);

        $payload = $this->build($tag);
        $cards = collect($payload['cards'])->keyBy('type');
        // the ranked picture is used twice, for rooms and for promoters
        $rooms = collect($payload['cards'])->firstWhere('label', 'Where it lives');

        $this->assertSame(5, $payload['shows']);
        $this->assertSame(5, $cards['shows']['count']);
        $this->assertSame([[2025, 1], [2026, 5]], $cards['shows']['years']);
        $this->assertTrue($cards['shows']['record']);
        $this->assertSame(5, $cards['nights']['count']);
        $this->assertSame($venue->name, $rooms['venues'][0]['name']);
        $this->assertSame(5, $rooms['venues'][0]['count']);
        $this->assertSame('tag', $payload['subject']['type']);
        $this->assertSame('summary', $payload['cards'][count($payload['cards']) - 1]['type']);
        $this->assertStringContainsString('tags/'.$tag->slug, $cards['summary']['url']);
    }

    public function test_an_unlisted_entity_is_never_named_whoever_builds_it(): void
    {
        $unlisted = Entity::factory()->venue()->create(['entity_status_id' => EntityStatus::UNLISTED]);
        $act = Entity::factory()->create(['entity_status_id' => EntityStatus::UNLISTED]);
        $tag = $this->busyTag(5, ['venue_id' => $unlisted->id]);
        $tag->events()->get()->each(fn (Event $event) => $event->entities()->attach($act->id));

        $asGuest = $this->build($tag);

        $admin = User::factory()->create();
        $admin->assignGroup('admin');
        $this->actingAs($admin);
        $asAdmin = $this->build($tag);

        $this->assertSame($asGuest, $asAdmin);
        $json = (string) json_encode($asAdmin);
        $this->assertStringNotContainsString($unlisted->name, $json);
        $this->assertStringNotContainsString($act->name, $json);
        $this->assertNotContains('Where it lives', array_column($asAdmin['cards'], 'label'));
    }

    public function test_who_played_and_who_is_new(): void
    {
        $tag = Tag::factory()->create();
        $regular = Entity::factory()->create();
        $newcomers = Entity::factory()->count(3)->create();

        $this->tagged($tag, '2025-06-01 20:00:00')->entities()->attach($regular->id);
        foreach (range(1, 5) as $month) {
            $event = $this->tagged($tag, sprintf('2026-%02d-10 20:00:00', $month));
            $event->entities()->attach($regular->id);
            if ($month <= 3) {
                $event->entities()->attach($newcomers[$month - 1]->id);
            }
            // an event's own venue is not on its bill
            $event->entities()->attach($event->venue_id);
        }

        $cards = collect($this->build($tag)['cards'])->keyBy('type');

        $this->assertSame($regular->name, $cards['act']['name']);
        $this->assertSame(5, $cards['act']['count']);
        $this->assertSame(3, $cards['roll']['count']);
        $this->assertEqualsCanonicalizing($newcomers->pluck('name')->all(), $cards['roll']['names']);
    }

    public function test_followers_are_a_count_and_never_names(): void
    {
        $tag = $this->busyTag();
        $fans = User::factory()->count(3)->create();
        foreach ($fans as $i => $fan) {
            Follow::query()->forceCreate([
                'user_id' => $fan->id,
                'object_type' => 'tag',
                'object_id' => $tag->id,
                'created_at' => 0 === $i ? '2025-03-01 12:00:00' : '2026-03-01 12:00:00',
            ]);
        }

        $payload = $this->build($tag);
        $followers = collect($payload['cards'])->first(fn (array $card) => 'New followers' === ($card['label'] ?? null));

        $this->assertSame(2, $followers['count']);
        $this->assertSame(['M', 2], $followers['months'][2]);
        foreach ($fans as $fan) {
            $this->assertStringNotContainsString($fan->name, (string) json_encode($payload));
        }
    }

    public function test_anyone_can_watch_it_and_save_the_video(): void
    {
        $tag = $this->busyTag();
        $url = route('tags.wrapped', ['tag' => $tag->slug, 'year' => 2026]);

        $response = $this->get($url)->assertOk();

        $wrapped = SubjectWrapped::query()->where('subject_type', 'tag')->where('subject_id', $tag->id)->where('year', 2026)->firstOrFail();
        $response->assertSee('data-images="'.route('wrapped.image', ['wrapped' => $wrapped->id]).'"', false)
            ->assertSee('id="rec"', false)
            ->assertSee('noindex', false)
            ->assertSee('og:title', false);

        $this->actingAs(User::factory()->create())->get($url)->assertOk();
        $this->assertSame(1, SubjectWrapped::query()->count());
    }

    public function test_a_tag_with_too_little_has_no_wrapped(): void
    {
        $tag = $this->busyTag(4);
        $page = route('tags.show', ['tag' => $tag->slug]);

        $this->get(route('tags.wrapped', ['tag' => $tag->slug, 'year' => 2026]))->assertRedirect($page);
        $this->assertSame(0, SubjectWrapped::query()->count());
        $this->get($page)->assertOk()->assertDontSee('data-wrapped-banner', false);
    }

    public function test_a_percent_sign_in_a_tags_name_is_only_a_character(): void
    {
        $tag = $this->busyTag();
        $tag->update(['name' => '100% vinyl']);
        $other = Tag::factory()->create();
        $tag->events()->get()->each(fn ($event) => $event->tags()->attach($other->id));

        $payload = $this->build($tag->fresh());

        $this->assertStringContainsString('shared a bill with 100% vinyl', (string) json_encode($payload));
    }

    public function test_the_tag_page_offers_it_in_season_only(): void
    {
        $tag = $this->busyTag();
        $page = route('tags.show', ['tag' => $tag->slug]);
        $url = route('tags.wrapped', ['tag' => $tag->slug, 'year' => 2026]);

        $this->get($page)->assertOk()->assertSee('data-wrapped-banner', false)->assertSee($url, false);

        // closed with its ×: gone for that year, on every page that has one
        $this->withUnencryptedCookie('wrapped_closed', '2026')->get($page)->assertOk()->assertDontSee('data-wrapped-banner', false);
        $this->withUnencryptedCookie('wrapped_closed', '2026')->get('/')->assertOk()->assertDontSee('data-wrapped-banner', false);
        // a year ago's × says nothing about this year's
        $this->withUnencryptedCookie('wrapped_closed', '2025')->get($page)->assertOk()->assertSee('data-wrapped-banner', false);

        // offered through the first week of January
        Carbon::setTestNow(Carbon::parse('2027-01-07 22:00:00', 'America/New_York'));
        Cache::flush();
        $this->get($page)->assertOk()->assertSee('data-wrapped-banner', false);

        Carbon::setTestNow(Carbon::parse('2027-01-08 00:30:00', 'America/New_York'));
        Cache::flush();
        $this->get($page)->assertOk()->assertDontSee('data-wrapped-banner', false);
        // still there for whoever has the link
        $this->get($url)->assertOk();
    }

    public function test_it_is_not_open_before_december(): void
    {
        $tag = $this->busyTag();
        Carbon::setTestNow(Carbon::parse('2026-11-20 12:00:00', 'America/New_York'));

        $this->get(route('tags.wrapped', ['tag' => $tag->slug, 'year' => 2026]))->assertRedirect(route('tags.show', ['tag' => $tag->slug]));
        $this->get(route('tags.wrapped', ['tag' => $tag->slug, 'year' => 2031]))->assertNotFound();
    }

    public function test_it_is_rebuilt_daily_until_the_year_is_over(): void
    {
        $tag = $this->busyTag();
        $service = app(SubjectWrappedService::class);

        $this->assertSame(5, $service->get($tag, 2026)->payload['shows']);

        // within the day the stored one is served
        $this->tagged($tag, '2026-12-20 20:00:00');
        $this->assertSame(5, $service->get($tag, 2026)->payload['shows']);

        Carbon::setTestNow(Carbon::parse('2026-12-05 12:00:00', 'America/New_York'));
        $this->assertSame(6, $service->get($tag, 2026)->payload['shows']);

        // the build after the year ended is the final one
        $this->tagged($tag, '2026-12-30 20:00:00');
        Carbon::setTestNow(Carbon::parse('2027-01-10 12:00:00', 'America/New_York'));
        $this->assertSame(7, $service->get($tag, 2026)->payload['shows']);

        $this->tagged($tag, '2026-12-31 20:00:00');
        Carbon::setTestNow(Carbon::parse('2027-03-01 12:00:00', 'America/New_York'));
        $this->assertSame(7, $service->get($tag, 2026)->payload['shows']);
    }

    public function test_the_video_reads_only_the_photos_of_that_wrapped(): void
    {
        // no DNS in the sandbox
        $this->app->bind(RemoteImageFetcher::class, fn () => new RemoteImageFetcher(fn (string $host) => $host === 'cdn.example.com' ? ['93.184.216.34'] : []));
        $png = (function (): string {
            ob_start();
            imagepng(imagecreatetruecolor(4, 4));

            return (string) ob_get_clean();
        })();
        Http::fake(['https://cdn.example.com/*' => Http::response($png, 200, ['Content-Type' => 'image/png'])]);

        $tag = Tag::factory()->create();
        $wrapped = new SubjectWrapped(['subject_type' => 'tag', 'subject_id' => $tag->id, 'year' => 2026]);
        $wrapped->payload = [
            'year' => 2026,
            'flyers' => ['https://cdn.example.com/flyer.png'],
            'cards' => [['type' => 'venues', 'venues' => [['name' => 'https://cdn.example.com/name.png', 'img' => 'https://cdn.example.com/venue.png']]]],
        ];
        $wrapped->save();

        $image = fn (string $src) => route('wrapped.image', ['wrapped' => $wrapped->id, 'src' => $src]);

        $this->get($image('https://cdn.example.com/venue.png'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get($image('https://cdn.example.com/flyer.png'))->assertOk();
        $this->get($image('https://cdn.example.com/name.png'))->assertNotFound();
        $this->get($image('https://cdn.example.com/other.png'))->assertNotFound();
        $this->get(route('wrapped.image', ['wrapped' => $wrapped->id]))->assertNotFound();
        Http::assertSentCount(2);
    }
}
