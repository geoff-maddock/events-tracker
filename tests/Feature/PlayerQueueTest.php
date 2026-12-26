<?php

namespace Tests\Feature;

use App\Models\AudioSource;
use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\EventResponse;
use App\Models\Follow;
use App\Models\Link;
use App\Models\ResponseType;
use App\Models\Role;
use App\Models\Series;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserStatus;
use App\Models\Visibility;
use App\Services\Embeds\Provider;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The audio player's queue and per-entity source endpoints (#2366).
 */
class PlayerQueueTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
    }

    private function artist(string $url = 'https://soundcloud.com/some-artist', ?string $role = 'Artist'): Entity
    {
        $entity = Entity::factory()->create(['slug' => 'artist-'.Str::random(8)]);
        $entity->links()->attach(Link::factory()->create(['url' => $url]));

        if ($role !== null) {
            $entity->roles()->attach(Role::where('name', $role)->firstOrFail());
        }

        return $entity;
    }

    private function eventWith(array $entities, array $attributes = []): Event
    {
        $event = Event::factory()->create(array_merge([
            'slug' => 'event-'.Str::random(8),
            'start_at' => now()->addDays(3),
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
        ], $attributes));
        $event->entities()->attach(collect($entities)->pluck('id'));

        return $event;
    }

    /**
     * @return list<int>
     */
    private function queueEntityIds(string $query = '', ?User $user = null): array
    {
        $request = $user ? $this->actingAs($user) : $this;
        $response = $request->getJson('/player/queue'.$query)->assertOk();

        return array_map(fn (array $item) => $item['entity']['id'], $response->json('items'));
    }

    public function test_a_queue_item_names_the_venue_of_its_event(): void
    {
        $venue = Entity::factory()->create(['name' => 'Zzvenue Hall', 'slug' => 'zzvenue-'.Str::random(6)]);
        $this->eventWith([$this->artist('https://soundcloud.com/withvenue')], ['start_at' => now()->addDays(1), 'venue_id' => $venue->id]);
        $this->eventWith([$this->artist('https://soundcloud.com/novenue')], ['start_at' => now()->addDays(2), 'venue_id' => null]);

        $this->getJson('/player/queue')->assertOk()
            ->assertJsonPath('items.0.event.venue', 'Zzvenue Hall')
            ->assertJsonPath('items.1.event.venue', null);
    }

    public function test_upcoming_queue_lists_artists_with_audio_links_in_event_order(): void
    {
        $later = $this->artist('https://later.bandcamp.com/');
        $sooner = $this->artist('https://soundcloud.com/sooner');
        $noAudio = Entity::factory()->create(['slug' => 'no-audio-'.Str::random(6)]);
        $noAudio->links()->attach(Link::factory()->create(['url' => 'https://example.com/']));

        $this->eventWith([$later], ['start_at' => now()->addDays(10)]);
        $soonEvent = $this->eventWith([$sooner, $noAudio], ['start_at' => now()->addDays(2)]);

        $response = $this->getJson('/player/queue')->assertOk();

        $this->assertSame([$sooner->id, $later->id], array_column(array_column($response->json('items'), 'entity'), 'id'));
        $response->assertJsonPath('items.0.event.id', $soonEvent->id)
            ->assertJsonPath('items.0.providers', ['soundcloud'])
            ->assertJsonPath('items.1.providers', ['bandcamp'])
            ->assertJsonPath('items.0.entity.followed', false)
            ->assertJsonPath('items.0.sources_url', route('player.sources', ['entity' => $sooner->slug]));
    }

    public function test_an_entity_on_several_events_is_queued_once_for_its_next_event(): void
    {
        $artist = $this->artist();
        $first = $this->eventWith([$artist], ['start_at' => now()->addDays(1)]);
        $this->eventWith([$artist], ['start_at' => now()->addDays(5)]);

        $response = $this->getJson('/player/queue')->assertOk();

        $this->assertCount(1, $response->json('items'));
        $response->assertJsonPath('items.0.event.id', $first->id);
    }

    public function test_events_the_viewer_cannot_see_and_past_events_do_not_contribute(): void
    {
        $owner = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $private = $this->artist();
        $past = $this->artist();
        $public = $this->artist();

        $this->eventWith([$private], ['visibility_id' => Visibility::VISIBILITY_PRIVATE, 'created_by' => $owner->id]);
        $this->eventWith([$past], ['start_at' => now()->subDays(3)]);
        $this->eventWith([$public]);

        $this->assertSame([$public->id], $this->queueEntityIds());
        $this->assertEqualsCanonicalizing([$private->id, $public->id], $this->queueEntityIds('', $owner));
    }

    public function test_venue_only_entities_are_skipped_but_venues_that_perform_are_kept(): void
    {
        $venue = $this->artist('https://venue.bandcamp.com/', 'Venue');
        $performingVenue = $this->artist('https://venue-band.bandcamp.com/', 'Venue');
        $performingVenue->roles()->attach(Role::where('name', 'Band')->firstOrFail());
        $noRoles = $this->artist('https://soundcloud.com/no-roles', null);

        $this->eventWith([$venue, $performingVenue, $noRoles]);

        $this->assertEqualsCanonicalizing([$performingVenue->id, $noRoles->id], $this->queueEntityIds());
    }

    public function test_event_list_filters_narrow_the_queue(): void
    {
        $tag = Tag::factory()->create(['slug' => 'goth']);
        $goth = $this->artist();
        $other = $this->artist();

        $this->eventWith([$goth])->tags()->attach($tag);
        $this->eventWith([$other]);

        $this->assertSame([$goth->id], $this->queueEntityIds('?filters[tag]=goth'));
    }

    public function test_filtered_queue_mirrors_the_list_with_upcoming_then_recent_past(): void
    {
        $tag = Tag::factory()->create(['slug' => 'goth']);
        $upcoming = $this->artist();
        $recentPast = $this->artist();
        $olderPast = $this->artist();
        $untagged = $this->artist();

        $this->eventWith([$olderPast], ['start_at' => now()->subMonths(6)])->tags()->attach($tag);
        $this->eventWith([$upcoming], ['start_at' => now()->addDays(4)])->tags()->attach($tag);
        $recentEvent = $this->eventWith([$recentPast], ['start_at' => now()->subWeek()]);
        $recentEvent->tags()->attach($tag);
        $this->eventWith([$untagged], ['start_at' => now()->subDays(2)]);

        $response = $this->getJson('/player/queue?filters[tag]=goth')->assertOk();

        $this->assertSame(
            [$upcoming->id, $recentPast->id, $olderPast->id],
            array_column(array_column($response->json('items'), 'entity'), 'id')
        );
        $response->assertJsonPath('items.0.event.past', false)
            ->assertJsonPath('items.1.event.past', true)
            ->assertJsonPath('items.1.event.id', $recentEvent->id);
    }

    public function test_queue_is_served_in_pages(): void
    {
        $artists = collect(range(1, 25))->map(function (int $day) {
            $artist = $this->artist('https://soundcloud.com/artist-'.$day);
            $this->eventWith([$artist], ['start_at' => now()->addDays($day)]);

            return $artist;
        });

        $first = $this->getJson('/player/queue')->assertOk()
            ->assertJsonCount(20, 'items')
            ->assertJsonPath('offset', 0)
            ->assertJsonPath('next_offset', 20)
            ->assertJsonPath('total', 25);

        $second = $this->getJson('/player/queue?offset=20')->assertOk()
            ->assertJsonCount(5, 'items')
            ->assertJsonPath('next_offset', null);

        $this->assertSame(
            $artists->pluck('id')->all(),
            array_merge(
                array_column(array_column($first->json('items'), 'entity'), 'id'),
                array_column(array_column($second->json('items'), 'entity'), 'id')
            )
        );

        $this->getJson('/player/queue?offset=-1')->assertStatus(422);
    }

    public function test_attending_source_mirrors_the_attending_list(): void
    {
        $this->getJson('/player/queue?source=attending')->assertStatus(401);

        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $upcoming = $this->artist();
        $past = $this->artist();
        $notAttending = $this->artist();
        foreach ([[$upcoming, 3], [$past, -3]] as [$artist, $days]) {
            $event = $this->eventWith([$artist], ['start_at' => now()->addDays($days)]);
            EventResponse::create(['event_id' => $event->id, 'user_id' => $user->id, 'response_type_id' => ResponseType::ATTENDING]);
        }
        $this->eventWith([$notAttending]);

        $this->assertSame([$upcoming->id, $past->id], $this->queueEntityIds('?source=attending', $user));
    }

    public function test_venue_source_plays_the_venue_upcoming_then_past(): void
    {
        $venue = Entity::factory()->create(['slug' => 'the-venue']);
        $upcoming = $this->artist();
        $past = $this->artist();
        $elsewhere = $this->artist();
        $this->eventWith([$past], ['venue_id' => $venue->id, 'start_at' => now()->subWeek()]);
        $this->eventWith([$upcoming], ['venue_id' => $venue->id, 'start_at' => now()->addWeek()]);
        $this->eventWith([$elsewhere]);

        $this->assertSame([$upcoming->id, $past->id], $this->queueEntityIds('?source=venue&slug=the-venue'));
        $this->getJson('/player/queue?source=venue&slug=no-such-venue')->assertNotFound();
    }

    public function test_pages_of_a_queue_stay_consistent_while_events_change(): void
    {
        foreach (range(1, 25) as $day) {
            $this->eventWith([$this->artist('https://soundcloud.com/artist-'.$day)], ['start_at' => now()->addDays($day + 1)]);
        }

        $first = $this->getJson('/player/queue')->assertOk();
        $lastOfFirstPage = $first->json('items.19.entity.id');

        // a new show sorting first would shift every later position if each page rebuilt the queue
        $this->eventWith([$this->artist()], ['start_at' => now()->addHours(2)]);

        $second = $this->getJson('/player/queue?offset=20')->assertOk()->assertJsonCount(5, 'items');
        $this->assertNotContains($lastOfFirstPage, array_column(array_column($second->json('items'), 'entity'), 'id'));
    }

    public function test_cached_queue_marks_follows_for_each_viewer(): void
    {
        $artist = $this->artist();
        $this->eventWith([$artist]);
        $follower = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        Follow::create(['user_id' => $follower->id, 'object_type' => 'entity', 'object_id' => $artist->id]);

        $this->actingAs($follower)->getJson('/player/queue')->assertJsonPath('items.0.entity.followed', true);
        $this->actingAs(User::factory()->create(['user_status_id' => UserStatus::ACTIVE]))
            ->getJson('/player/queue')->assertJsonPath('items.0.entity.followed', false);
    }

    public function test_radar_requires_sign_in(): void
    {
        $this->getJson('/player/queue?source=radar')->assertStatus(401);
    }

    public function test_radar_queue_uses_attending_and_followed_events(): void
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);

        $attended = $this->artist();
        $attendedEvent = $this->eventWith([$attended]);
        EventResponse::create(['event_id' => $attendedEvent->id, 'user_id' => $user->id, 'response_type_id' => ResponseType::ATTENDING]);

        $followed = $this->artist();
        $this->eventWith([$followed]);
        Follow::create(['user_id' => $user->id, 'object_type' => 'entity', 'object_id' => $followed->id]);

        $unrelated = $this->artist();
        $this->eventWith([$unrelated]);

        $response = $this->actingAs($user)->getJson('/player/queue?source=radar')->assertOk();
        $items = collect($response->json('items'))->keyBy('entity.id');

        $this->assertEqualsCanonicalizing([$attended->id, $followed->id], $items->keys()->all());
        $this->assertTrue($items[$followed->id]['entity']['followed']);
        $this->assertFalse($items[$attended->id]['entity']['followed']);
    }

    public function test_radar_queue_puts_attending_before_recommended_like_the_radar_page(): void
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);

        // recommended shows are sooner, so date order alone would put them first
        $followedSoon = $this->artist();
        $followedSoon->update(['name' => 'Zz Followed']);
        $this->eventWith([$followedSoon], ['start_at' => now()->addDays(1)]);
        Follow::create(['user_id' => $user->id, 'object_type' => 'entity', 'object_id' => $followedSoon->id]);

        $attendedLater = $this->artist();
        $attendedLatest = $this->artist();
        // artists within one event are ordered by name; pin it so the order is fixed
        $attendedLatest->update(['name' => 'Aa Attended']);
        $later = $this->eventWith([$attendedLater], ['start_at' => now()->addDays(5)]);
        $latest = $this->eventWith([$attendedLatest, $followedSoon], ['start_at' => now()->addDays(9)]);
        foreach ([$later, $latest] as $event) {
            EventResponse::create(['event_id' => $event->id, 'user_id' => $user->id, 'response_type_id' => ResponseType::ATTENDING]);
        }

        $response = $this->actingAs($user)->getJson('/player/queue?source=radar')->assertOk();

        // attending in date order, then recommended; the followed artist also on an
        // attended show is queued once, in the attending group, with that show
        $this->assertSame(
            [$attendedLater->id, $attendedLatest->id, $followedSoon->id],
            array_column(array_column($response->json('items'), 'entity'), 'id')
        );
        $response->assertJsonPath('items.2.event.id', $latest->id);
    }

    public function test_event_source_plays_a_lineup_even_after_the_event(): void
    {
        $artist = $this->artist();
        $event = $this->eventWith([$artist], ['start_at' => now()->subWeek()]);

        $this->assertSame([$artist->id], $this->queueEntityIds('?source=event&id='.$event->id));
    }

    public function test_event_source_hides_events_the_viewer_cannot_see(): void
    {
        $event = $this->eventWith([$this->artist()], [
            'visibility_id' => Visibility::VISIBILITY_PRIVATE,
            'created_by' => User::factory()->create(['user_status_id' => UserStatus::ACTIVE])->id,
        ]);

        $this->getJson('/player/queue?source=event&id='.$event->id)->assertNotFound();
    }

    public function test_series_source_lists_series_entities_then_upcoming_lineups(): void
    {
        $resident = $this->artist();
        $guest = $this->artist();
        $series = Series::factory()->create(['visibility_id' => Visibility::VISIBILITY_PUBLIC]);
        $series->entities()->attach($resident);
        $this->eventWith([$guest, $resident], ['series_id' => $series->id]);

        $response = $this->getJson('/player/queue?source=series&id='.$series->id)->assertOk();

        $this->assertSame([$resident->id, $guest->id], array_column(array_column($response->json('items'), 'entity'), 'id'));
        $response->assertJsonPath('items.0.event', null);
    }

    public function test_entity_source_includes_the_entity_with_its_next_event(): void
    {
        $artist = $this->artist();
        $event = $this->eventWith([$artist]);

        $this->getJson('/player/queue?source=entity&slug='.$artist->slug)
            ->assertOk()
            ->assertJsonPath('items.0.entity.id', $artist->id)
            ->assertJsonPath('items.0.event.id', $event->id);

        $this->getJson('/player/queue?source=entity&slug=nobody-here')->assertNotFound();
    }

    public function test_entities_source_plays_an_entity_list_with_its_filters_and_sort(): void
    {
        $tag = Tag::factory()->create(['slug' => 'noise', 'name' => 'noise']);
        $zed = $this->artist('https://soundcloud.com/zed');
        $zed->update(['name' => 'Zed', 'entity_status_id' => EntityStatus::ACTIVE]);
        $abe = $this->artist('https://abe.bandcamp.com/');
        $abe->update(['name' => 'Abe', 'entity_status_id' => EntityStatus::ACTIVE]);
        $untagged = $this->artist('https://soundcloud.com/untagged');
        $untagged->update(['entity_status_id' => EntityStatus::ACTIVE]);
        $silent = Entity::factory()->create(['slug' => 'silent-'.Str::random(6), 'entity_status_id' => EntityStatus::ACTIVE]);
        $venue = $this->artist('https://venue.bandcamp.com/', 'Venue');
        $venue->update(['entity_status_id' => EntityStatus::ACTIVE]);

        foreach ([$zed, $abe, $silent, $venue] as $entity) {
            $entity->tags()->attach($tag);
        }

        $query = '?'.http_build_query(['source' => 'entities', 'filters' => ['tag' => 'noise', 'entity_status' => 'Active']]);
        $this->assertSame([$abe->id, $zed->id], $this->queueEntityIds($query));

        $query = '?'.http_build_query(['source' => 'entities', 'filters' => ['tag' => 'noise'], 'sort' => 'entities.name', 'direction' => 'desc']);
        $this->assertSame([$zed->id, $abe->id], $this->queueEntityIds($query));
    }

    public function test_entities_source_carries_each_entitys_next_visible_show(): void
    {
        $artist = $this->artist('https://soundcloud.com/next-show');
        $artist->update(['name' => 'Next Show Artist']);
        $later = $this->eventWith([$artist], ['start_at' => now()->addDays(9)]);
        $this->eventWith([$artist], ['start_at' => now()->addDays(4), 'visibility_id' => Visibility::VISIBILITY_PRIVATE]);
        $this->eventWith([$artist], ['start_at' => now()->subDays(4)]);

        $this->getJson('/player/queue?'.http_build_query(['source' => 'entities', 'filters' => ['name' => 'Next Show Artist']]))
            ->assertOk()
            ->assertJsonPath('items.0.entity.id', $artist->id)
            ->assertJsonPath('items.0.event.id', $later->id);
    }

    public function test_entities_source_hides_unlisted_entities_from_non_admins_and_ignores_unknown_sorts(): void
    {
        $artist = $this->artist('https://soundcloud.com/unlisted-artist');
        $artist->update(['name' => 'Unlisted Artist', 'entity_status_id' => EntityStatus::UNLISTED]);
        $query = '?'.http_build_query(['source' => 'entities', 'filters' => ['name' => 'Unlisted Artist'], 'sort' => 'password']);

        $admin = User::factory()->create();
        $admin->groups()->attach(\App\Models\Group::firstOrCreate(['name' => 'admin'])->id);

        $this->assertSame([], $this->queueEntityIds($query));
        $this->assertSame([], $this->queueEntityIds($query, User::factory()->create()));
        $this->assertSame([$artist->id], $this->queueEntityIds($query, $admin));
    }

    public function test_links_in_an_events_description_are_queued_after_its_artists(): void
    {
        $artist = $this->artist('https://known.bandcamp.com/');
        $event = $this->eventWith([$artist], ['description' => 'https://known.bandcamp.com/album/new https://jon.bandcamp.com/album/x https://soundcloud.com/nick https://silent.bandcamp.com/']);
        // the same link on the next date of the night
        $this->eventWith([], ['start_at' => $event->start_at->copy()->addWeek(), 'description' => 'https://jon.bandcamp.com/album/x']);
        $source = ['provider' => 'bandcamp', 'url' => 'https://jon.bandcamp.com/album/x', 'raw' => 'https://bandcamp.com/EmbeddedPlayer/v=2/album=5/', 'title' => 'X', 'artist' => 'Jon', 'artwork' => null];
        AudioSource::record('https://jon.bandcamp.com/album/x', [$source]);
        AudioSource::record('https://silent.bandcamp.com/', []);

        $response = $this->actingAs(User::factory()->create())->getJson('/player/queue?source=event&id='.$event->id)->assertOk()->assertJsonCount(3, 'items')
            ->assertJsonPath('items.0.entity.id', $artist->id)
            ->assertJsonPath('items.1.entity.name', 'Jon')
            ->assertJsonPath('items.1.entity.kind', 'link')
            ->assertJsonPath('items.1.providers', ['bandcamp'])
            ->assertJsonPath('items.2.entity.name', $event->name)
            ->assertJsonPath('items.2.providers', ['soundcloud']);
        $this->getJson('/player/queue')->assertOk()->assertJsonCount(3, 'items');

        $this->getJson($response->json('items.1.sources_url'))->assertOk()
            ->assertJsonPath('sources.0.title', 'X')
            ->assertJsonPath('sources.0.buy_url', 'https://jon.bandcamp.com/album/x');
        $this->get('/events/'.$event->slug)->assertOk()->assertSee('Play this event');
    }

    public function test_addresses_that_do_not_name_an_artist_are_not_taken_for_one_already_queued(): void
    {
        $artist = $this->artist('https://bandcamp.com/EmbeddedPlayer/album=1/');
        $event = $this->eventWith([$artist], ['description' => 'https://bandcamp.com/EmbeddedPlayer/album=1/size=small/ https://bandcamp.com/EmbeddedPlayer/album=2/']);

        $this->getJson('/player/queue?source=event&id='.$event->id)->assertOk()->assertJsonCount(2, 'items');
    }

    public function test_description_links_are_only_served_for_an_event_the_viewer_can_see_and_that_has_them(): void
    {
        $url = 'https://jon.bandcamp.com/album/x';
        AudioSource::record($url, []);
        $hash = AudioSource::hashFor($url);
        $event = $this->eventWith([], ['description' => $url]);
        $private = $this->eventWith([], ['description' => $url, 'visibility_id' => Visibility::VISIBILITY_PRIVATE]);

        $this->getJson("/player/events/{$event->slug}/links/{$hash}")->assertOk()
            ->assertJsonPath('sources', [])
            ->assertJsonPath('page', ['provider' => 'bandcamp', 'url' => $url]);
        $this->getJson("/player/events/{$event->slug}/links/".sha1('other'))->assertNotFound();
        $this->getJson("/player/events/{$private->slug}/links/{$hash}")->assertNotFound();
    }

    public function test_window_source_plays_the_shows_of_its_page(): void
    {
        $this->travelTo(Carbon::parse('2026-10-07 12:00')); // a Wednesday
        $tag = Tag::factory()->create(['slug' => 'goth-'.Str::random(6)]);
        [$tonight, $weekend, $later] = [$this->artist('https://soundcloud.com/a'), $this->artist('https://soundcloud.com/b'), $this->artist('https://soundcloud.com/c')];
        $this->eventWith([$tonight], ['start_at' => '2026-10-07 21:00']);
        $this->eventWith([$weekend], ['start_at' => '2026-10-09 21:00'])->tags()->attach($tag);
        $this->eventWith([$later], ['start_at' => '2026-10-20 21:00']);

        $this->assertSame([$tonight->id], $this->queueEntityIds('?source=window&window=tonight'));
        $this->assertSame([$weekend->id], $this->queueEntityIds('?source=window&window=this-weekend'));
        $this->assertSame([$tonight->id, $weekend->id], $this->queueEntityIds('?source=window&window=this-week'));
        $this->assertSame([$weekend->id], $this->queueEntityIds('?source=window&window=this-week&tag='.$tag->slug));

        $this->getJson('/player/queue?source=window&window=this-week&tag=no-such-tag')->assertNotFound();
        $this->getJson('/player/queue?source=window')->assertUnprocessable();
        $this->getJson('/player/queue?source=window&window=someday')->assertUnprocessable();
    }

    public function test_a_run_already_under_way_is_dated_by_its_next_showing(): void
    {
        $run = $this->artist('https://soundcloud.com/run');
        $soon = $this->artist('https://soundcloud.com/soon');
        $event = $this->eventWith([$run], ['start_at' => now()->subDays(2)->setTime(20, 0)]);
        $next = now()->addDays(2)->setTime(20, 0);
        $event->syncShowings([['start_at' => $next->toDateTimeString()]]);
        $this->eventWith([$soon], ['start_at' => now()->addDay()]);

        $this->assertSame([$soon->id, $run->id], $this->queueEntityIds());
        $item = $this->getJson('/player/queue')->json('items.1.event');
        $this->assertFalse($item['past']);
        $this->assertStringStartsWith($next->toDateString(), $item['start_at']);
    }

    public function test_invalid_sources_are_rejected(): void
    {
        $this->getJson('/player/queue?source=everything')->assertStatus(422);
        $this->getJson('/player/queue?source=event')->assertStatus(422);
    }

    public function test_sources_endpoint_resolves_and_caches_an_entitys_links(): void
    {
        $provider = new FakePlayerProvider();
        $this->app->instance(Provider::class, $provider);

        $artist = $this->artist('https://soundcloud.com/some-artist');
        $artist->links()->attach(Link::factory()->create(['url' => 'https://example.com/not-audio']));

        $this->getJson('/player/entities/'.$artist->slug.'/sources')
            ->assertOk()
            ->assertJsonPath('entity.id', $artist->id)
            ->assertJsonCount(1, 'sources')
            ->assertJsonPath('sources.0.provider', 'soundcloud')
            ->assertJsonPath('sources.0.url', 'https://soundcloud.com/some-artist')
            ->assertJsonPath('sources.0.title', 'Some Track')
            ->assertJsonPath('sources.0.src', 'https://w.soundcloud.com/player/?url=https%3A//api.soundcloud.com/users/1&visual=true');

        $this->assertSame(1, $provider->requestCount);

        $this->getJson('/player/entities/'.$artist->slug.'/sources')->assertOk()->assertJsonCount(1, 'sources');
        $this->assertSame(1, $provider->requestCount, 'second request is served from the per-link cache');
    }

    public function test_soundcloud_sources_come_before_bandcamp(): void
    {
        $provider = new FakePlayerProvider();
        $this->app->instance(Provider::class, $provider);

        // the Bandcamp link is older, so link order alone would play it first
        $artist = $this->artist('https://artist.bandcamp.com/album/x');
        $artist->links()->attach(Link::factory()->create(['url' => 'https://soundcloud.com/some-artist', 'created_at' => now()->addMinute()]));

        $this->getJson('/player/entities/'.$artist->slug.'/sources')
            ->assertOk()
            ->assertJsonPath('sources.0.provider', 'soundcloud')
            ->assertJsonPath('sources.1.provider', 'bandcamp');

        $this->eventWith([$artist]);
        $this->getJson('/player/queue')->assertOk()->assertJsonPath('items.0.providers', ['soundcloud', 'bandcamp']);
    }
}

/**
 * Serves a canned SoundCloud oEmbed response and counts requests.
 */
class FakePlayerProvider extends Provider
{
    public int $requestCount = 0;

    public function request(string $url): void
    {
        $this->requestCount++;

        $this->setResponse(str_contains($url, 'soundcloud.com/oembed') ? (string) json_encode([
            'title' => 'Some Track',
            'html' => '<iframe src="https://w.soundcloud.com/player/?url=https%3A//api.soundcloud.com/users/1&visual=true"></iframe>',
        ]) : '');
    }

    public function requestWithoutRedirects(string $url): ?string
    {
        $this->requestCount++;
        $this->setResponse($url === 'https://artist.bandcamp.com/album/x'
            ? '<meta property="og:video" content="https://bandcamp.com/EmbeddedPlayer/v=2/album=1/">'
            : '');

        return null;
    }
}
