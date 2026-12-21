<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\User;
use App\Models\UserStatus;
use App\Models\Visibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Pages kept for visitors with no session (#1862). Each request here starts a
 * new session, as a cookieless one does.
 */
class GuestPageCacheTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Event $event;

    private Entity $entity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
        config(['guest_cache.enabled' => true]);

        $this->event = Event::factory()->create([
            'name' => 'Zz Cached Night',
            'slug' => 'zz-cached-night',
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
            'start_at' => now()->addDays(3),
        ]);
        $this->entity = Entity::factory()->create([
            'name' => 'Zz Cached Artist',
            'slug' => 'zz-cached-artist',
            'entity_status_id' => EntityStatus::where('name', 'Active')->value('id'),
        ]);
    }

    /** @param array<string, string> $headers */
    private function visit(string $url, array $headers = []): TestResponse
    {
        $this->app['session']->flush();
        $this->app['session']->regenerate(true);
        $this->app['auth']->forgetGuards();

        return $this->get($url, $headers + ['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) Firefox/145.0']);
    }

    private function assertCache(?string $expected, TestResponse $response): TestResponse
    {
        $response->assertOk();
        $this->assertSame($expected, $response->headers->get('X-Guest-Cache'));

        return $response;
    }

    public function test_the_second_visitor_gets_the_kept_page(): void
    {
        foreach (['/', '/events', '/events/zz-cached-night', '/entities/zz-cached-artist', '/series', '/tags', '/popular', '/venue'] as $url) {
            $first = $this->assertCache('miss', $this->visit($url));
            $firstToken = session()->token();
            $second = $this->assertCache('hit', $this->visit($url));

            $this->assertSame(
                str_replace($firstToken, '', (string) $first->getContent()),
                str_replace(session()->token(), '', (string) $second->getContent()),
                $url
            );
        }
    }

    public function test_it_does_nothing_unless_turned_on(): void
    {
        config(['guest_cache.enabled' => false]);

        $this->assertCache(null, $this->visit('/events'));
        $this->assertCache(null, $this->visit('/events'));
    }

    public function test_each_visitor_gets_their_own_csrf_token(): void
    {
        $this->visit('/events');
        $first = session()->token();
        $page = $this->assertCache('hit', $this->visit('/events'));

        $this->assertNotSame($first, session()->token());
        $page->assertSee('<meta name="csrf-token" content="'.session()->token().'">', false)
            ->assertDontSee($first)
            ->assertDontSee('guest-page-csrf-token');
    }

    public function test_a_referring_page_is_never_kept(): void
    {
        $this->visit('/events/zz-cached-night', ['Referer' => 'https://evil.example/trap']);

        $this->assertCache('hit', $this->visit('/events/zz-cached-night'))->assertDontSee('evil.example');
    }

    public function test_signing_in_still_returns_to_the_entity_page(): void
    {
        $this->visit('/entities/zz-cached-artist');
        $expected = session('url.intended');
        $this->assertCache('hit', $this->visit('/entities/zz-cached-artist'));

        $this->assertNotNull($expected);
        $this->assertSame($expected, session('url.intended'));
    }

    public function test_an_entity_page_view_is_counted_on_a_hit(): void
    {
        $views = fn () => (int) DB::table('entity_stats_daily')->where('entity_id', $this->entity->id)->value('views');

        $this->visit('/entities/zz-cached-artist');
        $this->assertSame(1, $views());
        $this->assertCache('hit', $this->visit('/entities/zz-cached-artist'));
        $this->assertSame(2, $views());

        $this->assertCache('hit', $this->visit('/entities/zz-cached-artist', ['User-Agent' => 'Googlebot/2.1']));
        $this->assertSame(2, $views());
    }

    public function test_an_event_made_private_is_gone_at_once(): void
    {
        $this->visit('/events/zz-cached-night');
        $this->assertCache('hit', $this->visit('/events/zz-cached-night'));

        $this->event->update(['visibility_id' => Visibility::VISIBILITY_PRIVATE]);

        $this->visit('/events/zz-cached-night')->assertNotFound();
    }

    public function test_an_edit_shows_at_once(): void
    {
        $this->visit('/entities/zz-cached-artist');
        $this->entity->update(['name' => 'Zz Renamed Artist']);

        $this->assertCache('miss', $this->visit('/entities/zz-cached-artist'))->assertSee('Zz Renamed Artist');
    }

    public function test_a_page_is_built_again_after_midnight(): void
    {
        $this->visit('/events');
        config(['guest_cache.ttl' => 172800]);
        $this->travelTo(now()->addDay());

        $this->assertCache('miss', $this->visit('/events'));
    }

    public function test_members_and_anyone_with_a_session_are_left_alone(): void
    {
        $this->visit('/events');

        $this->withUnencryptedCookie(config('session.cookie'), 'x');
        $this->assertCache(null, $this->visit('/events'));

        $this->unencryptedCookies = [];
        $member = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $this->assertCache(null, $this->actingAs($member)->get('/events'));
    }

    public function test_analytics_cookies_do_not_matter_but_others_do(): void
    {
        $this->visit('/events');
        $this->withUnencryptedCookie('_ga', 'GA1.1.1.1');
        $this->assertCache('hit', $this->visit('/events'));

        $this->withUnencryptedCookie('wrapped_closed', '2026');
        $this->assertCache(null, $this->visit('/events'));
    }

    public function test_tracking_parameters_get_the_plain_page_and_are_not_kept(): void
    {
        $this->assertCache('miss', $this->visit('/events?utm_source=ig'));
        $this->assertCache('miss', $this->visit('/events'))->assertDontSee('utm_source');
        $this->assertCache('hit', $this->visit('/events?utm_source=ig&fbclid=abc'))->assertDontSee('fbclid');
    }

    public function test_filters_sorts_and_deep_pages_are_not_kept(): void
    {
        foreach (['/events?filters[name]=x', '/events?sort=events.name&direction=asc', '/events?page=21', '/events?limit=5'] as $url) {
            $this->assertCache(null, $this->visit($url));
        }
        $this->assertCache('miss', $this->visit('/events?page=2'));
        $this->assertCache('hit', $this->visit('/events?page=2'));
        $this->assertCache('miss', $this->visit('/events'));
    }

    public function test_other_pages_and_missing_ones_are_not_kept(): void
    {
        $this->assertCache(null, $this->visit('/login'));
        $this->visit('/events/zz-no-such-event')->assertNotFound();
        $this->visit('/events/zz-no-such-event')->assertNotFound();
    }
}
