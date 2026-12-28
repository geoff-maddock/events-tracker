<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\Follow;
use App\Models\ResponseType;
use App\Models\Tag;
use App\Models\User;
use App\Models\Visibility;
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Post-signup "Getting To Know You" onboarding (issue #901).
 */
class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        // The web onboarding endpoints sit behind CSRF protection; bypass it so
        // the JSON POST helpers can exercise the controller directly.
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    #[Test]
    public function verified_user_with_no_follows_should_see_onboarding(): void
    {
        $user = User::factory()->create(['user_status_id' => 1]);

        $this->assertTrue($user->shouldSeeOnboarding());
    }

    #[Test]
    public function unverified_user_should_not_see_onboarding(): void
    {
        $user = User::factory()->create(['user_status_id' => 1, 'email_verified_at' => null]);

        $this->assertFalse($user->shouldSeeOnboarding());
    }

    #[Test]
    public function user_who_already_follows_something_should_not_see_onboarding(): void
    {
        $user = User::factory()->create(['user_status_id' => 1]);
        $entity = Entity::factory()->create();

        Follow::create([
            'user_id' => $user->id,
            'object_type' => 'entity',
            'object_id' => $entity->id,
        ]);

        $this->assertFalse($user->fresh()->shouldSeeOnboarding());
    }

    #[Test]
    public function completed_or_dismissed_onboarding_is_not_shown_again(): void
    {
        $completed = User::factory()->create(['user_status_id' => 1]);
        $completed->profile()->create(['user_id' => $completed->id, 'onboarding_completed_at' => now()]);
        $this->assertFalse($completed->fresh()->shouldSeeOnboarding());

        $dismissed = User::factory()->create(['user_status_id' => 1]);
        $dismissed->profile()->create(['user_id' => $dismissed->id, 'onboarding_dismissed_at' => now()]);
        $this->assertFalse($dismissed->fresh()->shouldSeeOnboarding());
    }

    #[Test]
    public function store_creates_follows_and_marks_onboarding_complete(): void
    {
        $user = User::factory()->create(['user_status_id' => 1]);
        $entity = Entity::factory()->create();
        $tag = Tag::factory()->create();

        $response = $this->actingAs($user)->postJson(route('onboarding.store'), [
            'entities' => [$entity->id],
            'tags' => [$tag->id],
        ]);

        $response->assertOk()->assertJson(['success' => true, 'followed' => 2]);

        $this->assertDatabaseHas('follows', [
            'user_id' => $user->id,
            'object_type' => 'entity',
            'object_id' => $entity->id,
        ]);
        $this->assertDatabaseHas('follows', [
            'user_id' => $user->id,
            'object_type' => 'tag',
            'object_id' => $tag->id,
        ]);

        $this->assertNotNull($user->fresh()->profile->onboarding_completed_at);
        $this->assertFalse($user->fresh()->shouldSeeOnboarding());
    }

    #[Test]
    public function store_is_idempotent_and_does_not_duplicate_existing_follows(): void
    {
        $user = User::factory()->create(['user_status_id' => 1]);
        $entity = Entity::factory()->create();

        Follow::create([
            'user_id' => $user->id,
            'object_type' => 'entity',
            'object_id' => $entity->id,
        ]);

        $response = $this->actingAs($user)->postJson(route('onboarding.store'), [
            'entities' => [$entity->id],
        ]);

        $response->assertOk()->assertJson(['followed' => 0]);

        $this->assertSame(1, Follow::where('user_id', $user->id)
            ->where('object_type', 'entity')
            ->where('object_id', $entity->id)
            ->count());
    }

    #[Test]
    public function a_picked_event_is_saved_as_going_and_shows_on_your_radar(): void
    {
        $user = User::factory()->create(['user_status_id' => 1]);
        $event = Event::factory()->create([
            'name' => 'Zq Picked Show',
            'start_at' => now()->addWeek(),
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
        ]);

        // saving twice adds one response
        foreach ([1, 0] as $added) {
            $this->actingAs($user)->postJson(route('onboarding.store'), ['events' => [$event->id]])
                ->assertOk()->assertJson(['success' => true, 'followed' => 0, 'attending' => $added]);
        }

        $this->assertSame(1, $event->eventResponses()
            ->where('user_id', $user->id)
            ->where('response_type_id', ResponseType::ATTENDING)
            ->count());
        $this->assertSame(0, Follow::where('user_id', $user->id)->count());
        $this->assertTrue($user->fresh()->getAttendingFuture()->contains('id', $event->id));
        $this->actingAs($user->fresh())->get(route('radar'))->assertOk()->assertSee('Zq Picked Show');
    }

    #[Test]
    public function an_event_the_member_cannot_see_is_not_saved(): void
    {
        $user = User::factory()->create(['user_status_id' => 1]);
        $event = Event::factory()->create([
            'start_at' => now()->addWeek(),
            'visibility_id' => Visibility::VISIBILITY_PRIVATE,
            'created_by' => User::factory()->create()->id,
        ]);

        $this->actingAs($user)->postJson(route('onboarding.store'), ['events' => [$event->id]])
            ->assertOk()->assertJson(['attending' => 0]);

        $this->assertSame(0, $event->eventResponses()->count());
    }

    #[Test]
    public function dismiss_marks_onboarding_dismissed(): void
    {
        $user = User::factory()->create(['user_status_id' => 1]);

        $response = $this->actingAs($user)->postJson(route('onboarding.dismiss'));

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertNotNull($user->fresh()->profile->onboarding_dismissed_at);
        $this->assertFalse($user->fresh()->shouldSeeOnboarding());
    }

    #[Test]
    public function restart_onboarding_clears_the_completed_and_dismissed_flags(): void
    {
        $user = User::factory()->create(['user_status_id' => 1]);
        $user->profile()->create([
            'user_id' => $user->id,
            'onboarding_completed_at' => now(),
            'onboarding_dismissed_at' => now(),
            'follow_offer_closed_at' => now(),
        ]);

        $this->assertFalse($user->fresh()->shouldSeeOnboarding());

        $response = $this->actingAs($user)
            ->post(route('users.restartOnboarding', ['id' => $user->id]));

        $response->assertRedirect('/');
        $response->assertSessionHas('show_onboarding', true);

        $profile = $user->fresh()->profile;
        $this->assertNull($profile->onboarding_completed_at);
        $this->assertNull($profile->onboarding_dismissed_at);
        $this->assertNull($profile->follow_offer_closed_at);
    }

    #[Test]
    public function a_user_cannot_restart_onboarding_for_another_user(): void
    {
        $user = User::factory()->create(['user_status_id' => 1]);
        $other = User::factory()->create(['user_status_id' => 1]);
        $other->profile()->create(['user_id' => $other->id, 'onboarding_completed_at' => now()]);

        $this->actingAs($user)
            ->post(route('users.restartOnboarding', ['id' => $other->id]));

        // The other user's completed flag is untouched.
        $this->assertNotNull($other->fresh()->profile->onboarding_completed_at);
    }

    #[Test]
    public function data_endpoint_returns_popular_lists(): void
    {
        $user = User::factory()->create(['user_status_id' => 1]);
        Entity::factory()->create();
        Tag::factory()->create();
        Event::factory()->create(['start_at' => now()->addWeek()]);

        $response = $this->actingAs($user)->getJson(route('onboarding.data'));

        $response->assertOk()
            ->assertJsonStructure(['entities', 'tags', 'events']);
    }

    #[Test]
    public function data_endpoint_returns_enough_options_for_multiple_pages(): void
    {
        $user = User::factory()->create(['user_status_id' => 1]);

        $activeStatusId = \App\Models\EntityStatus::where('name', 'Active')->first()->id;
        $entities = Entity::factory()->count(20)->create(['entity_status_id' => $activeStatusId]);
        Tag::factory()->count(20)->create();
        // The factory randomizes visibility_id; pin it to public so all ten
        // events pass the endpoint's visible() scope for this user.
        Event::factory()->count(10)->create([
            'start_at' => now()->addWeek(),
            'visibility_id' => \App\Models\Visibility::VISIBILITY_PUBLIC,
        ])->first()->entities()->syncWithoutDetaching($entities->pluck('id'));

        $response = $this->actingAs($user)->getJson(route('onboarding.data'));
        $response->assertOk();

        // More than one page's worth (8 entities / 12 tags / 6 events per page)
        // must come back so the modal's per-section paging has content, capped
        // at 10 pages per section.
        $data = $response->json();
        $this->assertGreaterThan(8, count($data['entities']));
        $this->assertGreaterThan(12, count($data['tags']));
        $this->assertGreaterThan(6, count($data['events']));
        $this->assertLessThanOrEqual(80, count($data['entities']));
        $this->assertLessThanOrEqual(120, count($data['tags']));
        $this->assertLessThanOrEqual(60, count($data['events']));
    }

    #[Test]
    public function inactive_and_quiet_artists_and_venues_are_not_offered(): void
    {
        $user = User::factory()->create(['user_status_id' => 1]);
        $entity = function (string $name, int $status, ?\DateTimeInterface $eventAt, int $visibility = Visibility::VISIBILITY_PUBLIC): void {
            $entity = Entity::factory()->create(['name' => $name, 'entity_status_id' => $status]);

            if ($eventAt !== null) {
                Event::factory()->create(['start_at' => $eventAt, 'visibility_id' => $visibility])
                    ->entities()->syncWithoutDetaching([$entity->id]);
            }
        };

        $entity('Zq Upcoming', EntityStatus::ACTIVE, now()->addWeek());
        $entity('Zq Recent', EntityStatus::ACTIVE, now()->subMonths(11));
        $entity('Zq Quiet', EntityStatus::ACTIVE, now()->subMonths(13));
        $entity('Zq No Events', EntityStatus::ACTIVE, null);
        $entity('Zq Only Private', EntityStatus::ACTIVE, now()->addWeek(), Visibility::VISIBILITY_PRIVATE);
        $entity('Zq Inactive', EntityStatus::INACTIVE, now()->addWeek());

        $offered = collect($this->actingAs($user)->getJson(route('onboarding.data'))->assertOk()->json('entities'))
            ->pluck('name')->filter(fn (string $name) => str_starts_with($name, 'Zq '))->sort()->values()->all();

        $this->assertSame(['Zq Recent', 'Zq Upcoming'], $offered);
    }

    #[Test]
    public function onboarding_routes_require_authentication(): void
    {
        $this->withExceptionHandling();

        $this->getJson(route('onboarding.data'))->assertUnauthorized();
        $this->postJson(route('onboarding.dismiss'))->assertUnauthorized();
    }

    private function dismisser(int $daysAgo): User
    {
        $user = User::factory()->create(['user_status_id' => 1]);
        $user->profile()->create(['user_id' => $user->id, 'onboarding_dismissed_at' => now()->subDays($daysAgo)]);

        return $user->fresh();
    }

    /** an event this user has just added, with one venue and one tag */
    private function newEvent(User $user, array $attrs = []): Event
    {
        $active = \App\Models\EntityStatus::where('name', 'Active')->first()->id;
        $venue = Entity::factory()->create(['entity_status_id' => $active, 'name' => 'Offer Venue']);
        $event = Event::factory()->create([
            'created_by' => $user->id,
            'visibility_id' => \App\Models\Visibility::VISIBILITY_PUBLIC,
            'venue_id' => $venue->id,
            'promoter_id' => null,
            'start_at' => now()->addWeek(),
            ...$attrs,
        ]);
        $event->entities()->sync([$venue->id]);
        $event->tags()->sync([Tag::factory()->create(['name' => 'Offer Tag'])->id]);

        return $event->fresh();
    }

    #[Test]
    public function a_dismisser_who_follows_nothing_is_offered_the_picker_once_more(): void
    {
        $this->assertFalse($this->dismisser(13)->shouldSeeOnboarding());

        $user = $this->dismisser(15);
        $this->assertTrue($user->shouldSeeOnboarding());
        $this->actingAs($user)->get('/')->assertOk()->assertSee('id="onboarding-title"', false)->assertSee('No thanks');

        $this->actingAs($user)->postJson(route('onboarding.dismiss'))->assertOk();
        $this->assertNotNull($user->fresh()->profile->follow_offer_closed_at);

        $this->travel(60)->days();
        $this->assertFalse($user->fresh()->shouldSeeOnboarding());
    }

    #[Test]
    public function a_dismisser_who_follows_something_is_not_offered_the_picker_again(): void
    {
        $user = $this->dismisser(15);
        Follow::create(['user_id' => $user->id, 'object_type' => 'tag', 'object_id' => Tag::factory()->create()->id]);

        $this->assertFalse($user->fresh()->shouldSeeOnboarding());
    }

    #[Test]
    public function dismissing_again_early_keeps_the_first_date_and_the_second_offer(): void
    {
        $user = $this->dismisser(5);
        $first = $user->profile->onboarding_dismissed_at;

        $this->actingAs($user)->postJson(route('onboarding.dismiss'))->assertOk();

        $profile = $user->fresh()->profile;
        $this->assertTrue($first->equalTo($profile->onboarding_dismissed_at));
        $this->assertNull($profile->follow_offer_closed_at);
    }

    #[Test]
    public function a_new_event_offers_its_venue_and_tags_and_following_them_ends_the_offer(): void
    {
        $user = $this->dismisser(1);
        $event = $this->newEvent($user);

        $this->actingAs($user)->get(route('events.show', $event))
            ->assertOk()->assertSee('data-follow-offer', false)->assertSee('Offer Venue')->assertSee('Offer Tag');

        $this->actingAs($user)->post(route('onboarding.event.follow', ['event' => $event->id]), [
            'entities' => [$event->venue_id],
            'tags' => $event->tags->pluck('id')->all(),
        ])->assertRedirect(route('events.show', $event));

        $this->assertSame(2, Follow::where('user_id', $user->id)->count());
        // picking here isn't finishing the sign-up step
        $this->assertNull($user->fresh()->profile->onboarding_completed_at);
        $this->actingAs($user->fresh())->get(route('events.show', $event))->assertDontSee('data-follow-offer', false);
    }

    #[Test]
    public function the_event_offer_is_not_covered_by_the_picker(): void
    {
        $user = $this->dismisser(15);
        $event = $this->newEvent($user);

        $this->actingAs($user)->get(route('events.show', $event))
            ->assertSee('data-follow-offer', false)->assertDontSee('id="onboarding-title"', false);
    }

    #[Test]
    public function no_thanks_on_an_event_is_the_last_offer(): void
    {
        $user = $this->dismisser(1);
        $event = $this->newEvent($user);

        $this->actingAs($user)->post(route('onboarding.event.close', ['event' => $event->id]))
            ->assertRedirect(route('events.show', $event));

        $this->assertSame(0, Follow::where('user_id', $user->id)->count());
        $this->actingAs($user->fresh())->get(route('events.show', $event))->assertDontSee('data-follow-offer', false);
        $this->travel(60)->days();
        $this->assertFalse($user->fresh()->shouldSeeOnboarding());
    }

    #[Test]
    public function ticking_nothing_keeps_the_event_offer(): void
    {
        $user = $this->dismisser(1);
        $event = $this->newEvent($user);

        $this->actingAs($user)->post(route('onboarding.event.follow', ['event' => $event->id]))->assertRedirect();

        $this->assertNull($user->fresh()->profile->follow_offer_closed_at);
    }

    #[Test]
    public function the_event_offer_is_only_for_its_creator_and_only_while_new(): void
    {
        $user = $this->dismisser(1);
        $other = $this->dismisser(1);
        $event = $this->newEvent($user);

        $this->actingAs($other)->get(route('events.show', $event))->assertOk()->assertDontSee('data-follow-offer', false);
        $this->withExceptionHandling();
        $this->actingAs($other)->post(route('onboarding.event.follow', ['event' => $event->id]), ['entities' => [$event->venue_id]])->assertNotFound();
        $this->actingAs($other)->post(route('onboarding.event.close', ['event' => $event->id]))->assertNotFound();

        $this->travel(2)->days();
        $this->actingAs($user)->get(route('events.show', $event))->assertDontSee('data-follow-offer', false);
    }

    #[Test]
    public function a_member_who_follows_things_gets_the_offer_on_their_first_event_only(): void
    {
        $user = User::factory()->create(['user_status_id' => 1]);
        Follow::create(['user_id' => $user->id, 'object_type' => 'tag', 'object_id' => Tag::factory()->create()->id]);

        $first = $this->newEvent($user);
        $offer = app(\App\Services\FollowOffer::class);
        $this->assertNotNull($offer->forEvent($first, $user));

        // what they already follow isn't offered
        Follow::create(['user_id' => $user->id, 'object_type' => 'entity', 'object_id' => $first->venue_id]);
        $this->assertCount(0, $offer->forEvent($first, $user)['entities']);

        $second = Event::factory()->create(['created_by' => $user->id, 'venue_id' => $first->venue_id]);
        $second->tags()->sync([Tag::factory()->create()->id]);
        $this->assertNull($offer->forEvent($second->fresh(), $user));
    }

    #[Test]
    public function empty_following_lists_link_to_the_picker_for_their_owner_only(): void
    {
        $user = $this->dismisser(1);
        $other = $this->dismisser(1);

        foreach (['tags', 'entities', 'series'] as $tab) {
            $url = '/users/'.$user->id.'?tabs[events]=created&tabs[following]='.$tab;
            $this->actingAs($user)->get($url)->assertOk()->assertSee('Pick what to follow');
            $this->actingAs($other)->get($url)->assertOk()->assertDontSee('Pick what to follow');
        }

        $this->actingAs($user)->get(route('entities.following'))->assertOk()->assertSee('Pick what to follow');
        $this->actingAs($user)->get(route('series.following'))->assertOk()->assertSee('Pick what to follow');
    }
}
