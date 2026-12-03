<?php

namespace Tests\Feature;

use App\Models\Action;
use App\Models\Activity;
use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\EventResponse;
use App\Models\EventShowing;
use App\Models\Profile;
use App\Models\User;
use App\Models\UserWrapped;
use App\Models\Visibility;
use App\Services\RemoteImageFetcher;
use App\Services\UserWrappedBuilder;
use App\Services\UserWrappedService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Arcane City Wrapped (#2507): what is counted, who may open it, when the
 * prompt shows, and the admin page.
 */
class UserWrappedTest extends TestCase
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

    private function attend(User $user, string $startAt, array $attributes = []): Event
    {
        $event = Event::factory()->create(['start_at' => $startAt, 'end_at' => null] + $attributes);
        EventResponse::factory()->create(['event_id' => $event->id, 'user_id' => $user->id]);

        return $event;
    }

    /** @return array<string, array<string, mixed>> the cards by type */
    private function cards(User $user, int $year = 2026): array
    {
        return collect(app(UserWrappedBuilder::class)->build($user, $year)['cards'])->keyBy('type')->all();
    }

    /** A user the onboarding modal leaves alone, so the Wrapped prompt can show. */
    private function settledUser(): User
    {
        $user = User::factory()->create();
        Profile::query()->where('user_id', $user->id)->delete();
        Profile::query()->forceCreate(['user_id' => $user->id, 'onboarding_dismissed_at' => now()]);

        return $user->fresh();
    }

    public function test_it_counts_shows_nights_streak_and_new_venues_as_the_owner_sees_them(): void
    {
        $user = User::factory()->create();
        $stranger = User::factory()->create();
        $old = Entity::factory()->venue()->create();
        $new = Entity::factory()->venue()->create();

        $this->attend($user, '2025-06-01 20:00:00', ['venue_id' => $old->id]);
        $this->attend($user, '2026-01-13 20:00:00', ['venue_id' => $old->id]);
        $this->attend($user, '2026-01-14 20:00:00', ['venue_id' => $old->id]);
        // late shows stay on their own night: start_at is local wall-clock time, not UTC
        $this->attend($user, '2026-01-15 19:00:00', ['venue_id' => $new->id]);
        $run = $this->attend($user, '2026-01-15 23:30:00', ['venue_id' => $new->id]);
        EventShowing::factory()->create(['event_id' => $run->id, 'start_at' => '2026-03-02 20:00:00']);
        // a matinee and an evening showing on one date are one show that night
        EventShowing::factory()->create(['event_id' => $run->id, 'start_at' => '2026-03-02 14:00:00']);

        // not theirs to see, and not an "attending" response
        $this->attend($user, '2026-02-01 20:00:00', ['visibility_id' => Visibility::VISIBILITY_PRIVATE, 'created_by' => $stranger->id]);
        $maybe = Event::factory()->create(['start_at' => '2026-02-02 20:00:00']);
        EventResponse::factory()->interested()->create(['event_id' => $maybe->id, 'user_id' => $user->id]);

        $payload = app(UserWrappedBuilder::class)->build($user, 2026);
        $cards = collect($payload['cards'])->keyBy('type');

        $this->assertSame(4, $payload['shows']);
        $this->assertSame(4, $cards['shows']['count']);
        $this->assertSame([[2025, 1], [2026, 4]], $cards['shows']['years']);
        $this->assertTrue($cards['shows']['record']);

        // four nights: the run's second showing is a night of its own
        $this->assertSame(4, $cards['nights']['count']);
        $this->assertSame(['0113' => 1, '0114' => 1, '0115' => 2, '0302' => 1], $cards['nights']['days']);
        $this->assertSame(['0113', '0114', '0115'], $cards['nights']['streak']);

        $this->assertSame('Two shows, one night', $cards['busiest']['title']);
        $this->assertCount(2, $cards['busiest']['events']);

        $venues = collect($cards['venues']['venues'])->keyBy('name');
        $this->assertSame(2, $cards['venues']['count']);
        $this->assertFalse($venues[$old->name]['new']);
        $this->assertTrue($venues[$new->name]['new']);

        // nothing to show for these, so they are not in the story
        foreach (['genres', 'act', 'built', 'spike', 'clock', 'ahead', 'quiet'] as $absent) {
            $this->assertArrayNotHasKey($absent, $cards->all());
        }
        $this->assertSame('summary', collect($payload['cards'])->last()['type']);
    }

    public function test_a_year_with_few_shows_gets_the_short_version(): void
    {
        $user = User::factory()->create();
        $this->attend($user, '2026-05-01 20:00:00');
        $this->attend($user, '2026-12-20 20:00:00');

        $cards = $this->cards($user);

        $this->assertSame(['intro', 'quiet', 'ahead', 'summary'], array_keys($cards));
        $this->assertSame('Two shows', $cards['quiet']['title']);
        $this->assertStringContainsString('coming up', $cards['quiet']['lede']);
        $this->assertCount(1, $cards['ahead']['events']);
    }

    public function test_contributions_come_from_the_users_own_activity(): void
    {
        $user = User::factory()->create();
        foreach (range(1, 3) as $i) {
            $this->attend($user, "2026-04-0{$i} 20:00:00", ['created_by' => $user->id]);
        }
        Activity::factory()->count(2)->create(['user_id' => $user->id, 'object_table' => 'Event', 'action_id' => Action::CREATE, 'created_at' => '2026-04-01 12:00:00']);
        Activity::factory()->create(['user_id' => $user->id, 'object_table' => 'Entity', 'action_id' => Action::CREATE, 'created_at' => '2026-04-01 12:00:00']);
        // last year's, and someone else's
        Activity::factory()->create(['user_id' => $user->id, 'object_table' => 'Event', 'action_id' => Action::CREATE, 'created_at' => '2025-04-01 12:00:00']);
        Activity::factory()->create(['user_id' => User::factory()->create()->id, 'object_table' => 'Event', 'action_id' => Action::CREATE, 'created_at' => '2026-04-01 12:00:00']);

        $built = $this->cards($user)['built'];

        $this->assertSame('You built the map', $built['title']);
        $this->assertSame([[2, 'new listings'], [1, 'artists, venues and crews added']], $built['stats']);
    }

    public function test_an_unlisted_venue_stays_out_even_when_an_admin_builds_it(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create();
        $admin->assignGroup('admin');
        $this->actingAs($admin);

        $unlisted = Entity::factory()->venue()->create(['entity_status_id' => EntityStatus::UNLISTED]);
        foreach (range(1, 3) as $i) {
            $this->attend($user, "2026-04-0{$i} 20:00:00", ['venue_id' => $unlisted->id]);
        }

        $cards = $this->cards($user);

        $this->assertSame(3, $cards['shows']['count']);
        $this->assertArrayNotHasKey('venues', $cards);
        $this->assertStringNotContainsString($unlisted->name, json_encode($cards));
    }

    public function test_only_the_owner_and_admins_can_open_a_wrapped(): void
    {
        $owner = User::factory()->create();
        $this->attend($owner, '2026-05-01 20:00:00');
        $url = route('users.wrapped', ['user' => $owner->id, 'year' => 2026]);

        $this->get($url)->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->assertDatabaseMissing('user_wrapped', ['user_id' => $owner->id]);

        $this->actingAs($owner)->get($url)->assertOk()->assertSee('wrapped-data', false);
        $row = UserWrapped::query()->where('user_id', $owner->id)->where('year', 2026)->firstOrFail();
        $this->assertNotNull($row->generated_at);
        $this->assertNotNull($row->viewed_at);
        $this->assertSame(1, $row->payload['shows']);
    }

    public function test_an_admin_view_is_logged_and_does_not_count_as_watched(): void
    {
        // a % in the name must not trip the activity log's sprintf()
        $owner = User::factory()->create(['name' => '100% Dave']);
        $this->attend($owner, '2026-05-01 20:00:00');
        $admin = User::factory()->create();
        $admin->assignGroup('admin');

        $this->actingAs($admin)->get(route('users.wrapped', ['user' => $owner->id, 'year' => 2026]))->assertOk();

        $this->assertNull(UserWrapped::query()->where('user_id', $owner->id)->firstOrFail()->viewed_at);
        $this->assertDatabaseHas('activities', [
            'user_id' => $admin->id,
            'object_table' => 'User',
            'object_id' => $owner->id,
            'action_id' => Action::VIEW,
        ]);
    }

    public function test_a_wrapped_needs_shows_and_opens_on_december_first(): void
    {
        $owner = User::factory()->create();
        $profile = route('users.show', ['user' => $owner->id]);

        // no shows that year: nothing is stored
        $this->actingAs($owner)->get(route('users.wrapped', ['user' => $owner->id, 'year' => 2026]))->assertRedirect($profile);
        $this->assertDatabaseMissing('user_wrapped', ['user_id' => $owner->id]);

        $this->attend($owner, '2026-05-01 20:00:00');
        $this->attend($owner, '2025-05-01 20:00:00');
        Carbon::setTestNow(Carbon::parse('2026-11-30 12:00:00', 'America/New_York'));

        $this->get(route('users.wrapped', ['user' => $owner->id, 'year' => 2026]))->assertRedirect($profile);
        // earlier years stay open all year, and are what the bare link leads to out of season
        $this->get(route('users.wrapped', ['user' => $owner->id]))->assertOk()->assertSee('2025 Wrapped');
        $this->assertSame([2025], app(UserWrappedService::class)->availableYears($owner));
    }

    public function test_the_prompt_shows_in_season_until_watched_or_dismissed(): void
    {
        $service = app(UserWrappedService::class);
        $user = $this->settledUser();
        $bystander = $this->settledUser();
        $this->attend($user, '2026-05-01 20:00:00');

        $this->assertNull($service->promptFor($bystander), 'no shows, no prompt');
        $this->assertSame(2026, $service->promptFor($user)['year']);
        // the prompt, and the link in the user menu
        $this->actingAs($user)->get('/about')->assertOk()->assertSee('Watch your Arcane City')->assertSee('Your 2026 Wrapped');
        $this->actingAs($bystander)->get('/about')->assertOk()->assertDontSee('Your 2026 Wrapped');

        // a year that can't be one stores nothing
        $this->actingAs($user)->post(route('users.wrapped.dismiss', ['user' => $user->id, 'year' => 99999]))->assertNotFound();

        // someone else can't dismiss it for them, not even an admin
        $admin = User::factory()->create();
        $admin->assignGroup('admin');
        $dismiss = route('users.wrapped.dismiss', ['user' => $user->id, 'year' => 2026]);
        $this->actingAs($admin)->post($dismiss)->assertForbidden();
        $this->assertNotNull($service->promptFor($user));

        $this->actingAs($user)->post($dismiss)->assertOk();
        $this->assertNull($service->promptFor($user));
        // neither comes back, but the profile keeps its banner
        $this->get('/about')->assertOk()->assertDontSee('Watch your Arcane City')->assertDontSee('Your 2026 Wrapped');
        $this->get(route('users.show', ['user' => $user->id]))->assertOk()
            ->assertSee(route('users.wrapped', ['user' => $user->id, 'year' => 2026]), false);
        // dismissing builds nothing
        $this->assertNull(UserWrapped::query()->where('user_id', $user->id)->firstOrFail()->payload);
    }

    public function test_the_prompt_stops_once_watched_and_outside_the_season(): void
    {
        $service = app(UserWrappedService::class);
        $watcher = $this->settledUser();
        $this->attend($watcher, '2026-05-01 20:00:00');
        $other = $this->settledUser();
        $this->attend($other, '2026-05-01 20:00:00');

        $this->actingAs($watcher)->get(route('users.wrapped', ['user' => $watcher->id, 'year' => 2026]))->assertOk();
        $this->assertNull($service->promptFor($watcher));
        $this->get('/about')->assertOk()->assertDontSee('Your 2026 Wrapped');

        Carbon::setTestNow(Carbon::parse('2027-01-07 23:00:00', 'America/New_York'));
        $this->assertSame(2026, $service->promptFor($other)['year']);

        Carbon::setTestNow(Carbon::parse('2027-01-08 00:30:00', 'America/New_York'));
        $this->assertNull($service->promptFor($other));
    }

    public function test_a_stored_wrapped_is_rebuilt_daily_until_its_year_is_over(): void
    {
        $service = app(UserWrappedService::class);
        $user = User::factory()->create();
        $this->attend($user, '2026-05-01 20:00:00');

        $first = $service->get($user, 2026);
        $this->attend($user, '2026-12-20 20:00:00');
        $this->assertSame(1, $service->get($user, 2026)->payload['shows'], 'served as stored within the day');

        Carbon::setTestNow(Carbon::parse('2026-12-05 12:00:00', 'America/New_York'));
        $this->assertSame(2, $service->get($user, 2026)->payload['shows']);
        $this->assertSame($first->id, $service->get($user, 2026)->id);

        // not opened again until the year is over: one last build, with nothing still to come
        $this->attend($user, '2026-12-30 20:00:00');
        Carbon::setTestNow(Carbon::parse('2027-01-10 12:00:00', 'America/New_York'));
        $final = $service->get($user, 2026)->payload;
        $this->assertSame(3, $final['shows']);
        $this->assertNotContains('ahead', array_column($final['cards'], 'type'));

        // and that one is final
        $this->attend($user, '2026-12-31 20:00:00');
        Carbon::setTestNow(Carbon::parse('2027-03-01 12:00:00', 'America/New_York'));
        $this->assertSame(3, $service->get($user, 2026)->payload['shows']);
    }

    public function test_saving_a_video_is_offered_to_the_owner_only(): void
    {
        $owner = User::factory()->create();
        $this->attend($owner, '2026-05-01 20:00:00');
        $admin = User::factory()->create();
        $admin->assignGroup('admin');
        $url = route('users.wrapped', ['user' => $owner->id, 'year' => 2026]);
        $images = route('users.wrapped.image', ['user' => $owner->id, 'year' => 2026]);

        $this->actingAs($owner)->get($url)->assertOk()->assertSee('data-images="' . $images . '"', false)->assertSee('id="rec"', false);
        $this->actingAs($admin)->get($url)->assertOk()->assertDontSee('data-images', false)->assertDontSee('id="rec"', false);
    }

    public function test_the_video_reads_only_the_photos_of_the_owners_own_wrapped(): void
    {
        // no DNS in the sandbox
        $this->app->bind(RemoteImageFetcher::class, fn () => new RemoteImageFetcher(fn (string $host) => $host === 'cdn.example.com' ? ['93.184.216.34'] : []));
        $png = (function (): string {
            ob_start();
            imagepng(imagecreatetruecolor(4, 4));

            return (string) ob_get_clean();
        })();
        Http::fake(['https://cdn.example.com/*' => Http::response($png, 200, ['Content-Type' => 'image/png'])]);

        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $admin->assignGroup('admin');
        $wrapped = new UserWrapped(['user_id' => $owner->id, 'year' => 2026]);
        $wrapped->payload = [
            'year' => 2026,
            'flyers' => ['https://cdn.example.com/flyer.png'],
            'cards' => [
                // a name that is a URL is not a photo
                ['type' => 'act', 'name' => 'https://cdn.example.com/name.png', 'img' => 'https://cdn.example.com/act.png', 'thumb' => 'https://cdn.example.com/tn-act.png',
                    'runners' => [['name' => 'Runner', 'img' => 'https://cdn.example.com/runner.png']]],
                ['type' => 'built', 'flyers' => ['https://cdn.example.com/built.png']],
            ],
        ];
        $wrapped->save();

        $this->assertEqualsCanonicalizing(
            ['flyer.png', 'act.png', 'tn-act.png', 'runner.png', 'built.png'],
            array_map('basename', app(UserWrappedService::class)->imageUrls($wrapped))
        );

        $image = fn (string $src, int $year = 2026) => route('users.wrapped.image', ['user' => $owner->id, 'year' => $year, 'src' => $src]);

        $this->get($image('https://cdn.example.com/act.png'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get($image('https://cdn.example.com/act.png'))->assertForbidden();
        $this->actingAs($admin)->get($image('https://cdn.example.com/act.png'))->assertForbidden();
        Http::assertNothingSent();

        $this->actingAs($owner);
        foreach (['act.png', 'runner.png', 'flyer.png', 'built.png'] as $file) {
            $response = $this->get($image('https://cdn.example.com/' . $file))->assertOk()->assertHeader('Content-Type', 'image/png');
            $this->assertSame($png, $response->getContent());
            $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        }

        // anything that isn't one of its photos is not fetched
        $this->get($image('https://cdn.example.com/name.png'))->assertNotFound();
        $this->get($image('https://cdn.example.com/other.png'))->assertNotFound();
        $this->get($image('https://cdn.example.com/act.png', 2025))->assertNotFound();
        $this->get(route('users.wrapped.image', ['user' => $owner->id, 'year' => 2026]))->assertNotFound();
        $this->get(route('users.wrapped.image', ['user' => $owner->id, 'year' => 2026, 'src' => ['https://cdn.example.com/act.png']]))->assertNotFound();
        Http::assertSentCount(4);
    }

    public function test_the_profile_offers_the_wrapped_to_its_owner_only(): void
    {
        $owner = $this->settledUser();
        $owner->profile->update(['setting_public_profile' => 1]);
        $this->attend($owner, '2026-05-01 20:00:00');
        $link = route('users.wrapped', ['user' => $owner->id, 'year' => 2026]);

        $this->actingAs($owner)->get(route('users.show', ['user' => $owner->id]))->assertOk()->assertSee($link, false);
        $this->actingAs($this->settledUser())->get(route('users.show', ['user' => $owner->id]))->assertOk()->assertDontSee($link, false);
    }

    public function test_the_admin_page_is_admin_only_and_can_regenerate(): void
    {
        $owner = User::factory()->create();
        $this->attend($owner, '2026-05-01 20:00:00');
        $regenerate = route('wrapped.admin.regenerate', ['user' => $owner->id, 'year' => 2026]);

        $this->get(route('wrapped.admin.index'))->assertRedirect(route('login'));
        $this->actingAs($owner)->get(route('wrapped.admin.index'))->assertForbidden();
        $this->actingAs($owner)->post($regenerate)->assertForbidden();
        $this->assertDatabaseMissing('user_wrapped', ['user_id' => $owner->id]);

        $admin = User::factory()->create();
        $admin->assignGroup('admin');

        $this->actingAs($admin)->get(route('wrapped.admin.index', ['year' => 2026, 'q' => $owner->email]))
            ->assertOk()
            ->assertSee($owner->name)
            ->assertSee(route('users.wrapped', ['user' => $owner->id, 'year' => 2026]), false);

        $this->actingAs($admin)->post($regenerate)->assertRedirect();
        $row = UserWrapped::query()->where('user_id', $owner->id)->where('year', 2026)->firstOrFail();
        $this->assertNotNull($row->generated_at);
        $this->assertNull($row->viewed_at);
    }
}
