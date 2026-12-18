<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\EventResponse;
use App\Models\Series;
use App\Models\SubjectWrapped;
use App\Models\Tag;
use App\Models\User;
use App\Models\Visibility;
use App\Services\EntityWrappedBuilder;
use App\Services\SeriesWrappedBuilder;
use App\Services\SiteWrappedBuilder;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The Wrapped of an entity (#2522), a series (#2524) and the whole site
 * (#2525): which story each tells, and who may watch and publish it.
 * TagWrappedTest covers what they share.
 */
class SubjectWrappedTest extends TestCase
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

    /**
     * $count public events in 2026, a month apart.
     *
     * @return \Illuminate\Support\Collection<int, Event>
     */
    private function year(int $count, array $attributes = []): \Illuminate\Support\Collection
    {
        return collect(range(1, $count))->map(fn (int $month) => Event::factory()->create(
            ['start_at' => sprintf('2026-%02d-10 20:00:00', $month), 'end_at' => null] + $attributes
        ));
    }

    /** A venue with five public shows in 2026 and an owner. */
    private function ownedVenue(User $owner, array $attributes = []): Entity
    {
        $venue = Entity::factory()->venue()->create($attributes);
        $venue->owners()->syncWithoutDetaching([$owner->id]);
        $this->year(5, ['venue_id' => $venue->id]);

        return $venue;
    }

    private function stored(string $type, int $id): SubjectWrapped
    {
        return SubjectWrapped::query()->where('subject_type', $type)->where('subject_id', $id)->where('year', 2026)->firstOrFail();
    }

    public function test_an_entity_is_told_as_what_it_mostly_was(): void
    {
        $venue = Entity::factory()->venue()->create();
        $promoter = Entity::factory()->promoter()->create();
        $act = Entity::factory()->create();
        $other = Entity::factory()->create();
        $this->year(5, ['venue_id' => $venue->id, 'promoter_id' => $promoter->id])
            ->each(fn (Event $event) => $event->entities()->attach([$act->id, $other->id]));
        // a private night is nobody's to count
        Event::factory()->create(['start_at' => '2026-07-10 20:00:00', 'venue_id' => $venue->id, 'promoter_id' => $promoter->id, 'visibility_id' => Visibility::VISIBILITY_PRIVATE]);

        $builder = app(EntityWrappedBuilder::class);
        $asVenue = $builder->build($venue, 2026);
        $asPromoter = $builder->build($promoter, 2026);
        $asAct = $builder->build($act, 2026);

        $this->assertSame(['venue', 5], [$asVenue['subject']['as'], $asVenue['shows']]);
        $this->assertSame(['promoter', 5], [$asPromoter['subject']['as'], $asPromoter['shows']]);
        $this->assertSame(['act', 5], [$asAct['subject']['as'], $asAct['shows']]);

        $labels = fn (array $payload) => array_column($payload['cards'], 'label');
        $this->assertContains('Who played', $labels($asVenue));
        $this->assertNotContains('Rooms played', $labels($asVenue));
        $this->assertContains('Rooms used', $labels($asPromoter));
        $this->assertNotContains('Who they worked with', $labels($asPromoter));
        $this->assertContains('Rooms played', $labels($asAct));

        // an act's shared bills are the others on them, never itself
        $shared = collect($asAct['cards'])->firstWhere('label', 'Shared bills');
        $this->assertSame([$other->name], array_column($shared['venues'], 'name'));
        $this->assertStringContainsString('entities/'.$venue->slug, collect($asVenue['cards'])->firstWhere('type', 'summary')['url']);
    }

    public function test_an_entitys_wrapped_is_its_owners_until_one_makes_it_public(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $venue = $this->ownedVenue($owner);
        $url = route('entities.wrapped', ['entity' => $venue->slug, 'year' => 2026]);
        $page = route('entities.show', ['entity' => $venue->slug]);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($stranger)->get($url)->assertForbidden();
        // the banner, not the address: the page's Back link can hold the address just visited
        $this->actingAs($stranger)->get($page)->assertOk()->assertDontSee('data-wrapped-banner', false);

        $this->actingAs($owner)->get($page)->assertOk()->assertSee('data-wrapped-banner', false)->assertSee($url, false);
        $this->actingAs($owner)->get($url)->assertOk()->assertSee('data-public="0"', false)->assertSee('id="rec"', false);
        $wrapped = $this->stored('entity', $venue->id);
        $switch = route('wrapped.publish', ['wrapped' => $wrapped->id]);

        // the switch is the owners' alone
        $this->actingAs($stranger)->postJson($switch, ['public' => true])->assertForbidden();
        $this->assertFalse($wrapped->fresh()->isPublic());

        $this->actingAs($owner)->postJson($switch, ['public' => true])->assertOk()->assertJson(['public' => true]);
        $this->assertTrue($wrapped->fresh()->isPublic());
        $this->assertTrue(Activity::query()->where('object_table', 'Entity')->where('object_id', $venue->id)->where('message', 'like', '%Wrapped public%')->exists());

        $this->actingAs($stranger)->get($url)->assertOk()->assertDontSee('data-publish', false)->assertSee('id="rec"', false);
        $this->actingAs($stranger)->get($page)->assertOk()->assertSee('data-wrapped-banner', false);
        $this->actingAs($stranger)->get(route('wrapped.image', ['wrapped' => $wrapped->id, 'src' => 'https://example.com/not-in-it.png']))->assertNotFound();

        $this->actingAs($owner)->postJson($switch, ['public' => false])->assertOk()->assertJson(['public' => false]);
        $this->actingAs($stranger)->get($url)->assertForbidden();
        $this->actingAs($stranger)->get(route('wrapped.image', ['wrapped' => $wrapped->id, 'src' => 'https://example.com/not-in-it.png']))->assertForbidden();
    }

    public function test_a_guest_can_watch_a_public_entity_wrapped(): void
    {
        $owner = User::factory()->create();
        $venue = $this->ownedVenue($owner);
        $url = route('entities.wrapped', ['entity' => $venue->slug, 'year' => 2026]);

        $this->actingAs($owner)->get($url)->assertOk();
        $this->actingAs($owner)->postJson(route('wrapped.publish', ['wrapped' => $this->stored('entity', $venue->id)->id]), ['public' => true])->assertOk();
        auth()->logout();

        $this->get($url)->assertOk()->assertDontSee('data-publish', false);
        $this->get(route('entities.show', ['entity' => $venue->slug]))->assertOk()->assertSee('data-wrapped-banner', false);
    }

    public function test_an_unlisted_entitys_wrapped_stays_with_admins(): void
    {
        $admin = User::factory()->create();
        $admin->assignGroup('admin');
        $venue = $this->ownedVenue($admin, ['entity_status_id' => EntityStatus::UNLISTED]);
        $url = route('entities.wrapped', ['entity' => $venue->slug, 'year' => 2026]);

        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();

        $this->actingAs($admin)->get($url)->assertOk()->assertDontSee('data-publish', false);
        $wrapped = $this->stored('entity', $venue->id);
        $this->actingAs($admin)->postJson(route('wrapped.publish', ['wrapped' => $wrapped->id]), ['public' => true])->assertStatus(422);
        $this->assertFalse($wrapped->fresh()->isPublic());
    }

    public function test_a_tags_wrapped_has_no_switch(): void
    {
        $admin = User::factory()->create();
        $admin->assignGroup('admin');
        $tag = Tag::factory()->create();
        $wrapped = SubjectWrapped::query()->create(['subject_type' => 'tag', 'subject_id' => $tag->id, 'year' => 2026]);

        $this->actingAs($admin)->postJson(route('wrapped.publish', ['wrapped' => $wrapped->id]), ['public' => false])->assertNotFound();
        $this->assertTrue($wrapped->fresh()->isPublic());
    }

    public function test_a_series_wrapped_counts_its_editions_and_is_its_owners_to_publish(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $series = Series::factory()->create(['slug' => 'night-'.uniqid(), 'created_by' => $owner->id]);
        $resident = Entity::factory()->create();
        $this->year(4, ['series_id' => $series->id])->each(fn (Event $event) => $event->entities()->attach($resident->id));
        Event::factory()->create(['start_at' => '2025-05-10 20:00:00', 'series_id' => $series->id]);

        $payload = app(SeriesWrappedBuilder::class)->build($series, 2026);
        $cards = collect($payload['cards'])->keyBy('type');
        $this->assertSame(4, $payload['shows']);
        $this->assertSame('editions this year', $cards['shows']['title']);
        $this->assertStringContainsString('Year two', $cards['intro']['lede']);
        $this->assertSame($resident->name, $cards['act']['name']);

        $url = route('series.wrapped', ['series' => $series->slug, 'year' => 2026]);
        $this->actingAs($stranger)->get($url)->assertForbidden();
        $this->actingAs($owner)->get($url)->assertOk()->assertSee('data-public="0"', false);

        $switch = route('wrapped.publish', ['wrapped' => $this->stored('series', $series->id)->id]);
        $this->actingAs($stranger)->postJson($switch, ['public' => true])->assertForbidden();
        $this->actingAs($owner)->postJson($switch, ['public' => true])->assertOk();
        $this->actingAs($stranger)->get($url)->assertOk();

        // public only while the series itself is
        $series->update(['visibility_id' => Visibility::VISIBILITY_PRIVATE]);
        $this->actingAs($stranger)->get(route('wrapped.image', ['wrapped' => $this->stored('series', $series->id)->id, 'src' => 'https://example.com/x.png']))->assertForbidden();
    }

    public function test_a_series_needs_four_editions(): void
    {
        $owner = User::factory()->create();
        $series = Series::factory()->create(['slug' => 'night-'.uniqid(), 'created_by' => $owner->id]);
        $this->year(3, ['series_id' => $series->id]);

        $this->actingAs($owner)->get(route('series.wrapped', ['series' => $series->slug, 'year' => 2026]))
            ->assertRedirect(route('series.show', ['series' => $series->slug]));
        $this->assertSame(0, SubjectWrapped::query()->count());
    }

    public function test_the_sites_wrapped_is_for_anyone_and_names_no_user(): void
    {
        $lister = User::factory()->create();
        $this->actingAs($lister);
        $events = $this->year(5);
        Activity::log($events[0], $lister, 1);
        auth()->logout();
        Event::factory()->create(['start_at' => '2026-08-10 20:00:00', 'visibility_id' => Visibility::VISIBILITY_PRIVATE]);

        $payload = app(SiteWrappedBuilder::class)->build(2026);
        $this->assertSame(5, $payload['shows']);
        $this->assertSame('site', $payload['subject']['type']);
        $built = collect($payload['cards'])->firstWhere('type', 'built');
        $this->assertNotNull($built);
        $this->assertGreaterThanOrEqual(1, $built['people']);
        $this->assertStringNotContainsString($lister->name, (string) json_encode($payload));

        $url = route('wrapped.site', ['year' => 2026]);
        $this->get($url)->assertOk()->assertSee('id="rec"', false)->assertDontSee('data-publish', false);
        $this->get('/')->assertOk()->assertSee('data-wrapped-banner', false)->assertSee($url, false);
    }

    public function test_a_users_wrapped_leads_on_to_the_sites(): void
    {
        $user = User::factory()->create();
        $events = $this->year(5);
        EventResponse::factory()->create(['event_id' => $events[0]->id, 'user_id' => $user->id]);

        $this->actingAs($user)->get(route('users.wrapped', ['user' => $user->id, 'year' => 2026]))
            ->assertOk()
            ->assertSee('data-more="'.route('wrapped.site', ['year' => 2026]).'"', false);
    }

    public function test_the_home_page_survives_a_missing_wrapped_site_route(): void
    {
        // Reproduces EVENTREPO-ZX: a stale compiled route cache during a deploy can
        // leave the wrapped.site route unregistered while the home view still
        // references it. The Route::has() guard must skip the banner rather than
        // let route('wrapped.site') fatal the whole public home page for everyone.
        $this->year(5);
        $this->assertSame(2026, app(\App\Services\SubjectWrappedService::class)->offeredYear(null));

        // Drop the wrapped.site route the way a stale route cache would.
        $router = $this->app['router'];
        $kept = new RouteCollection();
        foreach ($router->getRoutes()->getRoutes() as $route) {
            if ('wrapped.site' !== $route->getName()) {
                $kept->add($route);
            }
        }
        $router->setRoutes($kept);
        $this->assertFalse(Route::has('wrapped.site'));

        $this->get('/')
            ->assertOk()
            ->assertDontSee('data-wrapped-banner', false);
    }
}
