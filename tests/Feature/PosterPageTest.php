<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\Photo;
use App\Models\Series;
use App\Models\Tag;
use App\Models\User;
use App\Models\EventResponse;
use App\Models\ResponseType;
use App\Models\Visibility;
use App\Services\Posters\PosterLayouts;
use App\Services\Posters\PosterPalettes;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The poster pages: an admin can open one for a list and pick its layout and
 * palette (no one else, for now); only public events are ever on it.
 */
class PosterPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withExceptionHandling();
        $this->admin = User::factory()->create();
        $this->admin->assignGroup('admin');
        $this->actingAs($this->admin);
        // a Wednesday: this weekend is Friday Dec 18 to Sunday Dec 20
        Carbon::setTestNow(Carbon::parse('2026-12-16 12:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function event(array $attributes = []): Event
    {
        return Event::factory()->create($attributes + ['start_at' => '2026-12-19 20:00:00', 'end_at' => null]);
    }

    private function photo(Event $event, string $card): Photo
    {
        $photo = new Photo(['name' => 'flyer', 'path' => 'photos/flyer.jpg', 'thumbnail' => 'photos/tn-flyer.jpg', 'card' => $card, 'caption' => 'flyer']);
        $photo->is_primary = 1;
        $photo->save();
        $event->addPhoto($photo);

        return $photo;
    }

    public function test_the_weekend_poster_shows_public_events_and_leaves_out_private_ones(): void
    {
        $this->event(['name' => 'Saturday Dance Party']);
        $this->event(['name' => 'Members Only Gathering', 'visibility_id' => Visibility::VISIBILITY_PRIVATE]);

        $response = $this->get('/posters/when/this-weekend');

        $response->assertOk();
        $response->assertSee('viewBox="0 0 1080 1350"', false);
        $response->assertSee('SATURDAY DANCE PARTY');
        $response->assertSee('data-poster-save', false);
        $response->assertSee('data-poster-video', false);
        $response->assertSee('data-poster-motion', false);
        $response->assertDontSee('MEMBERS ONLY GATHERING');
        $response->assertDontSee('Members Only Gathering');
    }

    public function test_an_unknown_window_is_404(): void
    {
        $this->get('/posters/when/next-year')->assertNotFound();
    }

    public function test_a_tag_poster_suggests_the_palette_of_its_scene(): void
    {
        $tag = Tag::factory()->create(['name' => 'Techno', 'slug' => 'techno']);
        $this->event(['name' => 'Warehouse Night'])->tags()->attach($tag->id);

        $response = $this->get('/tags/techno/poster');

        $response->assertOk();
        $response->assertSee('WAREHOUSE NIGHT');
        $response->assertViewHas('paletteKey', 'rave');
        $response->assertViewHas('suggested', 'rave');
    }

    public function test_the_visitor_can_pick_a_layout_and_a_palette(): void
    {
        // every layout in every palette is more requests than the poster pages' rate limit allows a minute
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->event(['name' => 'Saturday Dance Party']);

        foreach (array_keys(PosterLayouts::all()) as $layout) {
            foreach (array_keys(PosterPalettes::all()) as $palette) {
                $response = $this->get('/posters/when/this-weekend?layout='.$layout.'&palette='.$palette);
                $response->assertOk();
                $response->assertViewHas('layout', $layout);
                $response->assertViewHas('paletteKey', $palette);
                $response->assertSee(PosterPalettes::get($palette)['bg'], false);
            }
        }

        $junk = $this->get('/posters/when/this-weekend?layout=../../secret&palette[]=x');
        $junk->assertOk();
        $junk->assertViewHas('layout', PosterLayouts::DEFAULT);
    }

    public function test_extras_are_drawn_on_every_layout_when_turned_on(): void
    {
        $this->event(['name' => 'Saturday Dance Party']);

        $plain = $this->get('/posters/when/this-weekend');
        $plain->assertOk()->assertViewHas('decos', []);
        $plain->assertDontSee('data-extra', false);
        // the picker offers each set, as a link that turns it on
        $plain->assertSee('data-poster-deco="fruit"', false);

        foreach (array_keys(PosterLayouts::all()) as $layout) {
            $response = $this->get('/posters/when/this-weekend?layout='.$layout.'&deco=fruit,animals,bogus');

            $response->assertOk();
            $response->assertViewHas('decos', ['fruit', 'animals']);
            $response->assertSee('data-extra="fruit"', false);
            $response->assertSee('data-extra="animals"', false);
            $response->assertDontSee('data-extra="plants"', false);
        }
    }

    public function test_an_entity_poster_lists_its_events_and_hides_an_unlisted_venue(): void
    {
        $artist = Entity::factory()->create(['name' => 'Night Owl', 'slug' => 'night-owl']);
        $hidden = Entity::factory()->venue()->create(['name' => 'Secret Basement', 'entity_status_id' => EntityStatus::UNLISTED]);
        $this->event(['name' => 'Owl Show', 'venue_id' => $hidden->id])->entities()->attach($artist->id);

        $response = $this->get('/entities/night-owl/poster');

        $response->assertOk();
        $response->assertSee('OWL SHOW');
        $response->assertDontSee('Secret Basement');
    }

    public function test_an_admin_can_open_the_poster_of_an_unlisted_entity(): void
    {
        Entity::factory()->create(['slug' => 'hidden-band', 'entity_status_id' => EntityStatus::UNLISTED]);
        $this->actingAs(tap(User::factory()->create())->assignGroup('admin'));
        // an admin sees unlisted pages; the poster still names no unlisted venue (PosterBuilder)
        $this->get('/entities/hidden-band/poster')->assertOk();
    }

    public function test_a_series_poster_shows_its_public_events_only(): void
    {
        $series = Series::factory()->create(['slug' => 'monthly-jam', 'visibility_id' => Visibility::VISIBILITY_PUBLIC]);
        $this->event(['name' => 'Jam Number Twelve', 'series_id' => $series->id]);
        Series::factory()->create(['slug' => 'secret-jam', 'visibility_id' => Visibility::VISIBILITY_PRIVATE]);

        $this->get('/series/monthly-jam/poster')->assertOk()->assertSee('JAM NUMBER TWELVE');
        // even an admin's poster of a private series leaves its events off: they aren't public
        $this->get('/series/secret-jam/poster')->assertOk()->assertDontSee('viewBox="0 0 1080 1350"', false);
    }

    public function test_a_hand_picked_poster_keeps_only_public_events(): void
    {
        $shown = $this->event(['name' => 'Picked Show']);
        $private = $this->event(['name' => 'Private Pick', 'visibility_id' => Visibility::VISIBILITY_PRIVATE]);

        $response = $this->get('/posters/events?ids='.$shown->id.','.$private->id.',abc');

        $response->assertOk();
        $response->assertSee('PICKED SHOW');
        $response->assertDontSee('PRIVATE PICK');
    }

    public function test_an_empty_list_shows_the_empty_state_and_no_poster(): void
    {
        $response = $this->get('/posters/events?ids=999999');

        $response->assertOk();
        $response->assertDontSee('viewBox="0 0 1080 1350"', false);
        $response->assertSee("there's no poster to make", false);
    }

    public function test_list_pages_link_to_their_poster(): void
    {
        $tag = Tag::factory()->create(['slug' => 'jazz']);
        $artist = Entity::factory()->create(['slug' => 'night-owl']);
        $series = Series::factory()->create(['slug' => 'monthly-jam', 'visibility_id' => Visibility::VISIBILITY_PUBLIC]);

        $this->get('/tags/jazz')->assertOk()->assertSee(route('posters.tag', $tag), false);
        $this->get('/entities/night-owl')->assertOk()->assertSee(route('posters.entity', $artist), false);
        $this->get('/series/monthly-jam')->assertOk()->assertSee(route('posters.series', $series), false);
        $this->get('/events/this-weekend')->assertOk()->assertSee(route('posters.window', ['window' => 'this-weekend']), false);
        $this->get('/events')->assertOk()->assertSee(route('posters.list'), false);
        $this->get('/')->assertOk()->assertSee(route('posters.window', ['window' => 'this-week']), false);
        $event = $this->event();
        $this->get('/events/'.$event->slug)->assertOk()->assertSee(route('posters.events', ['ids' => $event->id]), false);

        // no one else sees a poster link, signed in or not
        $member = User::factory()->create();
        foreach ([null, $member] as $who) {
            $who ? $this->actingAs($who) : auth()->logout();
            foreach (['/tags/jazz', '/entities/night-owl', '/series/monthly-jam', '/events/this-weekend', '/events', '/', '/events/'.$event->slug] as $page) {
                $this->get($page)->assertOk()->assertDontSee('data-poster-link', false);
            }
        }
    }

    public function test_only_admins_can_open_a_poster_or_its_photos(): void
    {
        $event = $this->event();
        $pages = ['/posters/when/this-weekend', '/posters/events?ids='.$event->id, '/posters/following', '/events/poster', '/events/attending/poster', '/posters/photo/'.$event->id];

        auth()->logout();
        foreach ($pages as $page) {
            $this->get($page)->assertRedirect(route('login'));
        }

        $this->actingAs(User::factory()->create());
        foreach ($pages as $page) {
            $this->get($page)->assertForbidden();
        }
    }

    public function test_the_event_list_poster_follows_the_list(): void
    {
        $this->event(['name' => 'Listed Upcoming Show']);
        $this->event(['name' => 'Long Gone Show', 'start_at' => '2026-11-01 20:00:00']);

        $response = $this->get('/events/poster');

        $response->assertOk();
        $response->assertSee('LISTED UPCOMING SHOW');
        $response->assertDontSee('LONG GONE SHOW');
    }

    public function test_the_attending_poster_shows_only_what_the_admin_is_going_to(): void
    {
        $going = $this->event(['name' => 'Going To This']);
        $this->event(['name' => 'Not Going To That']);
        EventResponse::create(['event_id' => $going->id, 'user_id' => $this->admin->id, 'response_type_id' => ResponseType::ATTENDING]);

        $response = $this->get('/events/attending/poster');

        $response->assertOk();
        $response->assertSee('GOING TO THIS');
        $response->assertDontSee('NOT GOING TO THAT');
    }

    public function test_the_following_poster_shows_events_from_followed_tags(): void
    {
        $tag = Tag::factory()->create(['slug' => 'jazz']);
        $this->event(['name' => 'Followed Jazz Night'])->tags()->attach($tag->id);
        $this->event(['name' => 'Unfollowed Night']);
        $this->post(route('tags.follow', ['id' => $tag->id]));

        $response = $this->get('/posters/following');

        $response->assertOk();
        $response->assertSee('FOLLOWED JAZZ NIGHT');
        $response->assertDontSee('UNFOLLOWED NIGHT');
    }

    public function test_one_picked_event_is_a_poster_named_after_it(): void
    {
        $event = $this->event(['name' => 'Solo Spectacular']);

        $this->get('/posters/events?ids='.$event->id)
            ->assertOk()
            ->assertViewHas('poster', fn ($poster) => 'Solo Spectacular' === $poster->title);
    }

    public function test_the_photo_of_a_public_event_is_served_from_the_site(): void
    {
        Storage::fake('external');
        Storage::disk('external')->put('photos/md-flyer.webp', 'image-bytes');
        $event = $this->event();
        $this->photo($event, 'photos/md-flyer.webp');

        $response = $this->get('/posters/photo/'.$event->id);

        $response->assertOk();
        $this->assertSame('image-bytes', $response->getContent());
        $this->assertStringContainsString('public', (string) $response->headers->get('Cache-Control'));
        $this->get('/posters/when/this-weekend')->assertSee(route('posters.photo', ['event' => $event->id]), false);
    }

    public function test_the_photo_falls_back_to_the_main_image_when_the_card_one_is_missing(): void
    {
        Storage::fake('external');
        Storage::disk('external')->put('photos/flyer.jpg', 'main-bytes');
        $event = $this->event();
        $this->photo($event, 'photos/md-gone.webp');

        $response = $this->get('/posters/photo/'.$event->id);

        $response->assertOk();
        $this->assertSame('main-bytes', $response->getContent());
    }

    public function test_a_photo_is_not_served_for_a_private_event_or_an_event_without_one(): void
    {
        Storage::fake('external');
        Storage::disk('external')->put('photos/md-flyer.webp', 'image-bytes');
        $private = $this->event(['visibility_id' => Visibility::VISIBILITY_PRIVATE]);
        $this->photo($private, 'photos/md-flyer.webp');
        $bare = $this->event();

        $this->get('/posters/photo/'.$private->id)->assertNotFound();
        $this->get('/posters/photo/'.$bare->id)->assertNotFound();
        $this->get('/posters/photo/abc')->assertNotFound();
    }
}
