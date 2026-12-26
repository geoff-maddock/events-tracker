<?php

namespace Tests\Feature\Web;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\Photo;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserStatus;
use App\Models\Visibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PagesControllerTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
    }

    public function test_home_page_loads(): void
    {
        $this->get('/')->assertOk();
    }

    public function test_guest_sees_login_and_register_buttons_in_home_hero(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $heroStart = strpos($html, '<!-- Hero Section -->');
        $heroEnd = strpos($html, '<!-- Upcoming Events Section -->');
        $hero = substr($html, $heroStart, $heroEnd - $heroStart);

        $this->assertStringContainsString('href="'.route('login').'"', $hero);
        $this->assertStringContainsString('>Login</span>', $hero);
        $this->assertStringContainsString('href="'.route('register').'"', $hero);
        $this->assertStringContainsString('>Register</span>', $hero);
    }

    public function test_home_page_leads_with_the_days_not_an_intro_panel(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        // the welcome panel is for signed-out visitors (#2511)
        $this->assertStringContainsString('Quick Actions', $html);
        $this->assertStringContainsString('Discover Events', $html);
        // closed until asked for, so the events are on the first screen (#2549);
        // a visitor who opens it gets it open again
        $this->assertMatchesRegularExpression('/id="home-toggle"[^>]*aria-expanded="false"/s', $html);
        $this->assertMatchesRegularExpression('/id="home-content" class="[^"]*\\bhidden\\b/', $html);
        $this->assertStringContainsString('Concerts, club nights and shows in Pittsburgh, day by day.', $html);
        $this->assertStringContainsString('const remember = true;', $html);
        // Tonight / This Week / This Weekend: only where the sidebar is folded away
        $this->assertMatchesRegularExpression('/<div class="lg:hidden[^"]*">\s*<a href="[^"]*"[^>]*>Tonight<\/a>/', $html);

        // the date strip: today first and marked, then the days after it
        $this->assertStringContainsString('<nav aria-label="Days"', $html);
        $this->assertMatchesRegularExpression('/aria-current="date"[^>]*>\s*<span[^>]*>Today<\/span>/', $html);

        // the register page says what an account is for
        $this->get('/register')->assertOk()->assertSee('get their new dates by email');

        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        // signed in: the same panel, closed on every visit, with the link that opens it
        $signedIn = $this->actingAs($user)->get('/')->assertOk()->assertSee(config('app.tagline'))->getContent();
        $this->assertMatchesRegularExpression('/id="home-content" class="[^"]*\\bhidden\\b/', $signedIn);
        $this->assertMatchesRegularExpression('/id="home-toggle"[^>]*aria-expanded="false"/s', $signedIn);
        $this->assertStringContainsString('About<span class="hidden sm:inline"> '.config('app.app_name').'</span>', $signedIn);
        $this->assertStringContainsString('const remember = false;', $signedIn);
    }

    public function test_a_day_with_nothing_listed_is_one_line_across_the_home_page(): void
    {
        // four days from a date with one event on its second day and nothing else
        $start = now('America/New_York')->addDays(40)->startOfDay();
        Event::query()->whereBetween('start_at', [$start->copy()->subDay(), $start->copy()->addDays(6)])->delete();
        \App\Models\Series::query()->update(['cancelled_at' => now()]);
        Event::factory()->create([
            'name' => 'Zzonlyevent',
            'start_at' => $start->copy()->addDay()->setTime(20, 0),
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
        ]);
        // events either side, so the dates in between have a page
        Event::factory()->create(['start_at' => now()->subDay(), 'visibility_id' => Visibility::VISIBILITY_PUBLIC]);
        Event::factory()->create(['start_at' => $start->copy()->addDays(20), 'visibility_id' => Visibility::VISIBILITY_PUBLIC]);
        \App\Services\EventDateRange::forget();

        $html = $this->get('/events/upcoming/'.$start->format('Ymd'))->assertOk()->assertSee('Zzonlyevent')->getContent();

        $this->assertSame(4, preg_match_all('/<section id="day-/', $html));
        $this->assertSame(3, substr_count($html, 'Nothing listed yet.'));
        $this->assertSame(1, substr_count($html, 'day-grid-tw'));
        $this->assertStringContainsString('1 event</span>', $html);
        $this->assertStringContainsString('aria-label="Earlier days"', $html);
        $this->assertStringContainsString('aria-label="Later days"', $html);
        // the strip starts at that date once it is past this week
        $this->assertMatchesRegularExpression('/aria-current="date"[^>]*>\s*<span[^>]*>'.$start->format('D').'<\/span>/', $html);
    }

    public function test_authenticated_user_does_not_see_login_or_register_buttons_in_home_hero(): void
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $html = $this->actingAs($user)->get('/')->assertOk()->getContent();
        $heroStart = strpos($html, '<!-- Hero Section -->');
        $heroEnd = strpos($html, '<!-- Upcoming Events Section -->');
        $hero = substr($html, $heroStart, $heroEnd - $heroStart);

        $this->assertStringNotContainsString('href="'.route('login').'"', $hero);
        $this->assertStringNotContainsString('href="'.route('register').'"', $hero);
    }

    public function test_home_alias_loads(): void
    {
        $this->get('/home')->assertOk();
    }

    public function test_about_page_loads(): void
    {
        $this->get('/about')->assertOk();
    }

    public function test_privacy_page_loads(): void
    {
        $this->get('/privacy')->assertOk();
    }

    public function test_privacy_page_lists_the_outside_services(): void
    {
        $response = $this->get('/privacy')->assertOk();

        foreach ([
            'Google Analytics', 'Google Tag Manager', 'Google reCAPTCHA', 'Google Fonts', 'YouTube',
            'SoundCloud', 'Bandcamp', 'jsDelivr', 'Cloudflare', 'DigitalOcean', 'Mailgun', 'Sentry', 'Anthropic',
        ] as $service) {
            $response->assertSee($service);
        }

        $response->assertDontSee('share your data with any 3rd parties');
    }

    public function test_tos_page_loads(): void
    {
        $this->get('/tos')->assertOk();
    }

    public function test_help_page_loads(): void
    {
        $this->get('/help')->assertOk();
    }

    public function test_popular_page_loads(): void
    {
        $this->get('/popular')->assertOk();
    }

    public function test_popular_page_shows_each_tag_with_its_public_event_count_and_one_thumbnail(): void
    {
        // The tag block is plain data (#2390): it once eager-loaded every
        // visible event of the top 24 tags (13k+ in prod, a php-fpm OOM), then
        // one event per tag through a window query that took a second.
        $tag = Tag::factory()->create();

        $events = [];
        foreach (['older' => 10, 'middle' => 5, 'latest' => 1] as $name => $daysAgo) {
            $events[$name] = Event::factory()->create([
                'visibility_id' => Visibility::VISIBILITY_PUBLIC,
                'start_at' => now()->subDays($daysAgo),
            ]);
            $events[$name]->photos()->attach(Photo::factory()->create([
                'is_primary' => 1,
                'path' => $name.'.jpg',
                'thumbnail' => $name.'_thumb.jpg',
            ])->id);
        }
        // a private event is neither counted nor shown
        $events['private'] = Event::factory()->create([
            'visibility_id' => Visibility::VISIBILITY_PRIVATE,
            'start_at' => now()->addDay(),
        ]);
        $events['private']->photos()->attach(Photo::factory()->create([
            'is_primary' => 1,
            'path' => 'private.jpg',
            'thumbnail' => 'private_thumb.jpg',
        ])->id);
        $tag->events()->attach(array_map(fn ($event) => $event->id, array_values($events)));

        $response = $this->get('/popular')->assertOk();

        $popularTag = collect($response->viewData('popularTags'))->firstWhere('slug', $tag->slug);

        $this->assertNotNull($popularTag, 'Tag with most events should appear in popular tags');
        $this->assertSame(
            ['slug' => $tag->slug, 'name' => $tag->name, 'events_count' => 3, 'thumbnail' => 'latest_thumb.jpg'],
            $popularTag
        );
        $response->assertSee('latest_thumb.jpg')->assertDontSee('private_thumb.jpg');
    }

    public function test_popular_page_loads_its_cards_without_a_query_per_card(): void
    {
        $venue = Entity::factory()->create(['entity_status_id' => EntityStatus::ACTIVE]);
        Event::factory()->count(3)->create([
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
            'start_at' => now()->addDays(2),
            'venue_id' => $venue->id,
        ]);

        $response = $this->get('/popular')->assertOk();

        foreach (['photos', 'threads', 'visibility', 'venue'] as $relation) {
            $this->assertTrue($response->viewData('popularEvents')->first()->relationLoaded($relation), $relation);
        }
        foreach (['photos', 'links', 'aliases', 'entityStatus'] as $relation) {
            $this->assertTrue($response->viewData('popularEntities')->first()->relationLoaded($relation), $relation);
        }
    }

    public function test_radar_page_requires_auth(): void
    {
        $this->get('/radar')->assertRedirect('/login');
    }

    public function test_radar_page_loads_for_authenticated_user(): void
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);

        $this->actingAs($user)->get('/radar')->assertOk();
    }

    public function test_all_modules_page_loads(): void
    {
        $this->get('/all-modules')->assertOk();
    }

    public function test_search_page_loads(): void
    {
        $this->get('/search')->assertOk();
    }

    public function test_tools_page_requires_auth(): void
    {
        $this->get('/tools')->assertRedirect('/login');
    }

    public function test_tools_page_redirects_non_admin_user(): void
    {
        // /tools requires the show_admin permission. A vanilla active user
        // does not have it, so they should be redirected home with a flash
        // (previously this branch called exit() and killed the response).
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);

        $this->actingAs($user)->get('/tools')->assertRedirect(route('home'));
    }
}
