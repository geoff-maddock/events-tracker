<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\Follow;
use App\Models\Link;
use App\Models\Series;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserStatus;
use App\Models\Visibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The buttons that open the pop-out audio player (#2366).
 */
class PlayerLaunchTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
    }

    /**
     * The launch link's href for a queue query, as Blade escapes it.
     *
     * @param array<string, mixed> $query
     */
    private function launchHref(array $query): string
    {
        return e(route('player.show').'?'.http_build_query($query));
    }

    private function entityWithLink(string $url): Entity
    {
        $entity = Entity::factory()->create(['slug' => 'entity-'.Str::random(8)]);
        $entity->links()->attach(Link::factory()->create(['url' => $url]));

        return $entity;
    }

    public function test_the_sidebar_has_a_listen_link_and_the_launcher_script(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('href="'.$this->launchHref(['source' => 'upcoming']).'"', $html);
        $this->assertStringContainsString('data-player-launch', $html);
        $this->assertStringContainsString('target="arcane-player"', $html);
        $this->assertStringContainsString('/js/player-launcher.js', $html);
    }

    public function test_tag_page_plays_the_tag(): void
    {
        $tag = Tag::factory()->create(['slug' => 'goth', 'name' => 'goth']);

        $this->get('/tags/goth')
            ->assertOk()
            ->assertSee('Play this tag')
            ->assertSee('href="'.$this->launchHref(['source' => 'upcoming', 'filters' => ['tag' => $tag->slug]]).'"', false);
    }

    public function test_tagged_event_list_plays_the_list_with_its_tag(): void
    {
        $tag = Tag::factory()->create(['slug' => 'goth', 'name' => 'goth']);

        $html = $this->get('/events/tag/'.$tag->slug)->assertOk()->assertSee('Play this list')->getContent();

        $this->assertMatchesRegularExpression('#data-player-query="[^"]*filters%5Btag%5D=goth#', $html);
    }

    public function test_time_window_pages_play_their_shows_when_someone_has_music(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-10-09 12:00')); // a Friday, in all three windows
        $event = Event::factory()->create(['start_at' => '2026-10-09 21:00', 'visibility_id' => Visibility::VISIBILITY_PUBLIC]);

        $this->get('/events/tonight')->assertOk()->assertDontSee('data-player-query="source=window', false);

        $event->entities()->attach($this->entityWithLink('https://soundcloud.com/someone'));
        $tag = Tag::factory()->create(['slug' => 'goth', 'name' => 'goth']);
        $event->tags()->attach($tag);

        foreach (['tonight' => 'Play tonight', 'this-week' => 'Play this week', 'this-weekend' => 'Play this weekend'] as $window => $label) {
            $this->get('/events/'.$window)->assertOk()->assertSee($label)
                ->assertSee('href="'.$this->launchHref(['source' => 'window', 'window' => $window]).'"', false);
        }
        $this->get('/events/tonight?tag=goth')->assertOk()
            ->assertSee('href="'.$this->launchHref(['source' => 'window', 'window' => 'tonight', 'tag' => 'goth']).'"', false);
    }

    public function test_radar_offers_to_play_when_there_is_something_on_it(): void
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);

        $this->actingAs($user)->get('/radar')->assertOk()->assertDontSee('Play my radar');

        Follow::create(['user_id' => $user->id, 'object_type' => 'entity', 'object_id' => Entity::factory()->create()->id]);

        $this->actingAs($user)->get('/radar')
            ->assertOk()
            ->assertSee('Play my radar')
            ->assertSee('href="'.$this->launchHref(['source' => 'radar']).'"', false);
    }

    public function test_entity_page_offers_to_play_only_with_an_audio_link(): void
    {
        $artist = $this->entityWithLink('https://artist.bandcamp.com/');
        $other = $this->entityWithLink('https://example.com/');

        $this->get('/entities/'.$artist->slug)
            ->assertOk()
            ->assertSee('aria-label="Play their music"', false)
            ->assertSee('data-player-mode="play-now"', false)
            ->assertSee('href="'.$this->launchHref(['source' => 'entity', 'slug' => $artist->slug]).'"', false);

        $this->get('/entities/'.$other->slug)->assertOk()->assertDontSee('aria-label="Play their music"', false);
    }

    public function test_event_page_offers_to_play_when_its_lineup_has_audio(): void
    {
        $event = Event::factory()->create([
            'slug' => 'event-'.Str::random(8),
            'start_at' => now()->addDays(2),
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
        ]);

        $this->get('/events/'.$event->slug)->assertOk()->assertDontSee('aria-label="Play this event"', false);

        $event->entities()->attach($this->entityWithLink('https://soundcloud.com/artist'));

        $this->get('/events/'.$event->slug)
            ->assertOk()
            ->assertSee('aria-label="Play this event"', false)
            ->assertSee('href="'.$this->launchHref(['source' => 'event', 'id' => $event->id]).'"', false);
    }

    public function test_event_card_has_a_play_button_and_no_player_of_its_own(): void
    {
        $event = Event::factory()->create([
            'name' => 'Warehouse Night',
            'description' => 'Tickets: https://example.com/tickets',
            'start_at' => now()->addDays(2),
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
        ]);
        $venue = $this->entityWithLink('https://venue.bandcamp.com/');
        $venue->roles()->attach(\App\Models\Role::where('name', 'Venue')->firstOrFail());
        $event->entities()->attach($venue);
        $button = 'data-player-query="'.e(http_build_query(['source' => 'event', 'id' => $event->id])).'"';

        // a venue's own music isn't the show's
        $this->get('/events')->assertOk()->assertSee('Warehouse Night')->assertDontSee($button, false);

        $event->entities()->attach($this->entityWithLink('https://soundcloud.com/artist'));

        $this->get('/events')->assertOk()
            ->assertSee($button, false)
            ->assertSee('title="Play: Warehouse Night"', false)
            // the compact rows have an icon, named for the event
            ->assertSee('aria-label="Play: Warehouse Night"', false)
            ->assertDontSee('id="playlist-events-'.$event->id.'"', false);
    }

    public function test_event_card_plays_a_link_in_the_description(): void
    {
        $event = Event::factory()->create([
            'description' => 'Stream: https://soundcloud.com/example/track-one',
            'start_at' => now()->addDays(2),
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
        ]);

        $this->get('/events')->assertOk()
            ->assertSee('data-player-query="'.e(http_build_query(['source' => 'event', 'id' => $event->id])).'"', false);
    }

    /** The button reads the lineup's links and roles: pages of cards must load them together. */
    #[DataProvider('cardPages')]
    public function test_play_buttons_on_cards_add_no_queries_per_event(string $page): void
    {
        $series = Series::factory()->create(['slug' => 'weekly', 'visibility_id' => Visibility::VISIBILITY_PUBLIC]);
        $add = function () use ($series): void {
            $event = Event::factory()->create(['series_id' => $series->id, 'start_at' => now()->addDay(), 'visibility_id' => Visibility::VISIBILITY_PUBLIC]);
            $event->entities()->attach($this->entityWithLink('https://soundcloud.com/'.Str::random(8)));
        };
        $lookups = function () use ($page): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($page)->assertOk()->assertSee('source=event&amp;id=', false);

            return collect(DB::getQueryLog())->filter(fn (array $query) => preg_match('/^select `(links|roles)`\.\*(?!.*`is_primary` = )/', $query['query']) === 1)->count();
        };

        $add();
        $lookups(); // fills the caches
        $one = $lookups();
        $add();
        $add();

        $this->assertSame($one, $lookups());
    }

    /** @return array<string, array{string}> */
    public static function cardPages(): array
    {
        return ['list' => ['/events'], 'home' => ['/'], 'series' => ['/series/weekly']];
    }

    public function test_series_page_offers_to_play_when_its_entities_have_audio(): void
    {
        $series = Series::factory()->create(['slug' => 'series-'.Str::random(8), 'visibility_id' => Visibility::VISIBILITY_PUBLIC]);
        $series->entities()->attach($this->entityWithLink('https://artist.bandcamp.com/album/x'));

        $this->get('/series/'.$series->slug)
            ->assertOk()
            ->assertSee('aria-label="Play this series"', false)
            ->assertSee('href="'.$this->launchHref(['source' => 'series', 'id' => $series->id]).'"', false);
    }

    public function test_past_events_list_has_no_play_button(): void
    {
        $this->get('/events/past')->assertOk()->assertDontSee('Play this list');
    }

    public function test_attending_and_venue_lists_play_their_own_queues(): void
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $this->actingAs($user)->get('/events/attending')->assertOk()
            ->assertSee('href="'.$this->launchHref(['source' => 'attending']).'"', false);

        $venue = Entity::factory()->create(['slug' => 'some-venue']);
        $this->get('/events/venue/'.$venue->slug)->assertOk()
            ->assertSee('href="'.$this->launchHref(['source' => 'venue', 'slug' => 'some-venue']).'"', false);
    }

    public function test_by_date_list_plays_its_date_range(): void
    {
        $html = $this->get('/events/by-date/2026/11/14')->assertOk()->getContent();

        $this->assertStringContainsString(e(http_build_query(['filters' => ['start_at' => [
            'start' => '2026-11-14 00:00:01',
            'end' => '2026-11-14 23:59:59',
        ]]])), $html);
    }

    public function test_event_whose_only_audio_is_the_venue_has_no_play_button(): void
    {
        $event = Event::factory()->create(['slug' => 'event-'.Str::random(8), 'start_at' => now()->addDays(2), 'visibility_id' => Visibility::VISIBILITY_PUBLIC]);
        $venue = $this->entityWithLink('https://venue.bandcamp.com/');
        $venue->roles()->attach(\App\Models\Role::where('name', 'Venue')->firstOrFail());
        $event->entities()->attach($venue);

        $this->get('/events/'.$event->slug)->assertOk()->assertDontSee('aria-label="Play this event"', false);
    }

    public function test_series_with_audio_only_on_its_upcoming_lineups_offers_to_play(): void
    {
        $series = Series::factory()->create(['slug' => 'series-'.Str::random(8), 'visibility_id' => Visibility::VISIBILITY_PUBLIC]);
        $event = Event::factory()->create(['series_id' => $series->id, 'start_at' => now()->addDays(3), 'visibility_id' => Visibility::VISIBILITY_PUBLIC]);
        $event->entities()->attach($this->entityWithLink('https://soundcloud.com/lineup-artist'));

        $this->get('/series/'.$series->slug)->assertOk()
            ->assertSee('href="'.$this->launchHref(['source' => 'series', 'id' => $series->id]).'"', false);
    }

    public function test_entity_lists_play_their_filtered_list_when_something_is_playable(): void
    {
        $this->get('/entities/role/artist')->assertOk()->assertDontSee('Play this list');

        $artist = $this->entityWithLink('https://soundcloud.com/role-artist');
        $artist->update(['entity_status_id' => EntityStatus::ACTIVE]);
        $artist->roles()->attach(\App\Models\Role::where('name', 'Artist')->firstOrFail());

        $html = $this->get('/entities/role/artist')->assertOk()->assertSee('Play this list')->getContent();
        $this->assertMatchesRegularExpression('#data-player-query="source=entities[^"]*filters%5Brole%5D=artist#', $html);

        $html = $this->get('/entities')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#data-player-query="source=entities[^"]*filters%5Bentity_status%5D=Active[^"]*sort=entities.created_at&amp;direction=desc#', $html);
    }

    public function test_following_list_plays_who_you_follow(): void
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $artist = $this->entityWithLink('https://soundcloud.com/followed-artist');
        Follow::create(['user_id' => $user->id, 'object_type' => 'entity', 'object_id' => $artist->id]);

        $html = $this->actingAs($user)->get('/entities/following')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#data-player-query="source=entities[^"]*filters%5Bdisplay_type%5D=following#', $html);
    }
}
