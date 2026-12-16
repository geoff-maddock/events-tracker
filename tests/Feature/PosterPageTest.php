<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\Photo;
use App\Models\Series;
use App\Models\Tag;
use App\Models\Visibility;
use App\Services\Posters\PosterLayouts;
use App\Services\Posters\PosterPalettes;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The poster pages: any visitor can open one for a list and pick its layout
 * and palette; only public events are ever on it.
 */
class PosterPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withExceptionHandling();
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

    public function test_an_entity_poster_lists_its_events_and_hides_an_unlisted_venue(): void
    {
        $artist = Entity::factory()->create(['name' => 'Night Owl', 'slug' => 'night-owl']);
        $hidden = Entity::factory()->venue()->create(['name' => 'Secret Basement', 'entity_status_id' => EntityStatus::UNLISTED]);
        $this->event(['name' => 'Owl Show', 'venue_id' => $hidden->id])->entities()->attach($artist->id);

        $response = $this->get('/entities/night-owl/poster');

        $response->assertOk();
        $response->assertSee('OWL SHOW');
        $response->assertDontSee('Secret Basement');
        $response->assertDontSee('entity', false);
    }

    public function test_a_poster_of_an_unlisted_entity_is_404_for_a_guest(): void
    {
        Entity::factory()->create(['slug' => 'hidden-band', 'entity_status_id' => EntityStatus::UNLISTED]);

        $this->get('/entities/hidden-band/poster')->assertNotFound();
    }

    public function test_a_series_poster_shows_its_events_and_a_private_series_is_404(): void
    {
        $series = Series::factory()->create(['slug' => 'monthly-jam', 'visibility_id' => Visibility::VISIBILITY_PUBLIC]);
        $this->event(['name' => 'Jam Number Twelve', 'series_id' => $series->id]);
        Series::factory()->create(['slug' => 'secret-jam', 'visibility_id' => Visibility::VISIBILITY_PRIVATE]);

        $this->get('/series/monthly-jam/poster')->assertOk()->assertSee('JAM NUMBER TWELVE');
        $this->get('/series/secret-jam/poster')->assertNotFound();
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
