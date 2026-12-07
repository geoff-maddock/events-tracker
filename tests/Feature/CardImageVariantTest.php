<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\Event;
use App\Models\Photo;
use App\Models\Visibility;
use App\Services\ImageHandler;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Cards show the whole flyer (#2512): an uncropped card-size variant of each
 * photo, in a frame that falls back to an icon, with a short date and chips
 * that are one link each.
 */
class CardImageVariantTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
        Storage::fake('external');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{int, int} */
    private function dimensions(string $path): array
    {
        $size = getimagesizefromstring((string) Storage::disk('external')->get($path));

        return [$size[0], $size[1]];
    }

    private function storedPhoto(string $name, int $width, int $height, bool $primary = true): Photo
    {
        $photo = Photo::factory()->create([
            'name' => "{$name}.webp",
            'path' => "photos/{$name}.webp",
            'thumbnail' => "photos/tn-{$name}.webp",
            'large' => null,
            'card' => null,
            'is_primary' => $primary ? 1 : 0,
        ]);
        $gd = imagecreatetruecolor($width, $height);
        ob_start();
        imagewebp($gd);
        Storage::disk('external')->put($photo->path, (string) ob_get_clean());

        return $photo;
    }

    private function event(array $attrs = []): Event
    {
        $venue = Entity::factory()->create(['entity_status_id' => EntityStatus::ACTIVE, 'name' => 'ZZ Card Hall']);

        return Event::factory()->create(array_merge([
            'visibility_id' => Visibility::VISIBILITY_PUBLIC,
            'venue_id' => $venue->id,
            'start_at' => Carbon::now()->addDays(3)->setTime(20, 0),
        ], $attrs));
    }

    // --- the variant ---

    public function test_an_upload_gets_an_uncropped_card_variant(): void
    {
        $photo = (new ImageHandler())->makePhoto(UploadedFile::fake()->image('flyer.jpg', 1600, 2000));

        $this->assertSame(sprintf('photos/md-%s', $photo->name), $photo->card);
        // the flyer's own 4:5 shape, not a square
        $this->assertSame([480, 600], $this->dimensions($photo->card));
        // the square thumbnail is still cut from the full-size image
        $this->assertSame([ImageHandler::THUMBNAIL_SIZE, ImageHandler::THUMBNAIL_SIZE], $this->dimensions($photo->thumbnail));
        $this->assertSame([1600, 2000], $this->dimensions($photo->path));
    }

    public function test_a_small_upload_is_its_own_card_image(): void
    {
        $photo = (new ImageHandler())->makePhoto(UploadedFile::fake()->image('logo.jpg', 400, 300));

        $this->assertSame($photo->path, $photo->card);
        Storage::disk('external')->assertMissing($photo->cardVariantPath());
    }

    public function test_a_photo_without_the_variant_shows_the_hero_image(): void
    {
        $this->assertSame('photos/lg-old.webp', (new Photo(['path' => 'photos/old.jpg', 'large' => 'photos/lg-old.webp']))->getStorageCard());
        $this->assertSame('photos/old.jpg', (new Photo(['path' => 'photos/old.jpg']))->getStorageCard());
        $this->assertSame('photos/md-old.webp', (new Photo(['path' => 'photos/old.jpg', 'card' => 'photos/md-old.webp']))->getStorageCard());
    }

    public function test_deleting_a_photo_removes_its_card_variant(): void
    {
        $photo = (new ImageHandler())->makePhoto(UploadedFile::fake()->image('flyer.jpg', 1200, 1500));
        $photo->save();
        $card = $photo->card;
        Storage::disk('external')->assertExists($card);

        $photo->delete();

        Storage::disk('external')->assertMissing($card);
    }

    public function test_the_backfill_writes_card_variants_for_primary_photos(): void
    {
        $flyer = $this->storedPhoto('flyer', 1200, 1500);
        $small = $this->storedPhoto('small', 300, 300);
        $gallery = $this->storedPhoto('gallery', 1200, 1500, primary: false);

        $this->artisan('photos:generate-variants', ['--cards' => true, '--dry-run' => true])
            ->expectsOutputToContain('DRY RUN: would write 1 card variant(s), 1 already small enough')
            ->assertExitCode(0);
        $this->assertNull($flyer->fresh()->card);

        $this->artisan('photos:generate-variants', ['--cards' => true])
            ->expectsOutputToContain('Wrote 1 card variant(s), 1 already small enough, 0 failed')
            ->assertExitCode(0);

        $this->assertSame('photos/md-flyer.webp', $flyer->fresh()->card);
        $this->assertSame([480, 600], $this->dimensions('photos/md-flyer.webp'));
        $this->assertSame($small->path, $small->fresh()->card);
        $this->assertNull($gallery->fresh()->card);
        // the hero pass is a separate run
        $this->assertNull($flyer->fresh()->large);

        $this->artisan('photos:generate-variants', ['--cards' => true])
            ->expectsOutputToContain('0 primary photo(s) without a card variant')
            ->assertExitCode(0);
    }

    public function test_the_backfill_walks_past_photos_it_cannot_read(): void
    {
        $older = $this->storedPhoto('older', 1200, 1500);
        $gone = $this->storedPhoto('gone', 1200, 1500);
        Storage::disk('external')->delete($gone->path);

        // the unreadable photo is the newest: a limit of one must still reach the older one
        $this->artisan('photos:generate-variants', ['--cards' => true, '--limit' => 1])
            ->expectsOutputToContain('Wrote 1 card variant(s), 0 already small enough, 1 failed')
            ->assertExitCode(0);

        $this->assertNull($gone->fresh()->card);
        $this->assertSame('photos/md-older.webp', $older->fresh()->card);
    }

    public function test_a_gallery_photo_made_primary_gets_its_card_variant(): void
    {
        $photo = $this->storedPhoto('gallery', 1200, 1500, primary: false);
        $handler = new ImageHandler();

        $handler->ensureCard($photo);

        $this->assertSame('photos/md-gallery.webp', $photo->card);
        Storage::disk('external')->assertExists('photos/md-gallery.webp');

        // a photo whose file is gone is left alone
        $gone = new Photo(['path' => 'photos/nowhere.webp']);
        $handler->ensureCard($gone);
        $this->assertNull($gone->card);
    }

    // --- the card ---

    public function test_a_card_shows_the_whole_photo_and_no_square_crop(): void
    {
        $event = $this->event();
        $photo = $this->storedPhoto('flyer', 1200, 1500);
        $photo->update(['card' => 'photos/md-flyer.webp']);
        $event->photos()->attach($photo->id);

        $html = $this->get('/events')->assertOk()->getContent();
        $card = substr($html, (int) strpos($html, 'id="event-card-'.$event->id.'"'));
        $card = substr($card, 0, (int) strpos($card, '</article>'));

        $this->assertStringContainsString('src="'.Storage::disk('external')->url('photos/md-flyer.webp').'"', $card);
        $this->assertStringContainsString('data-card-image', $card);
        $this->assertStringNotContainsString('object-cover', $card);
        $this->assertStringNotContainsString('tn-flyer.webp', $card);
        // where a photo that fails to load sends its link
        $this->assertStringContainsString('data-fallback-href="'.route('events.show', [$event->slug]).'"', $card);
    }

    public function test_the_lightbox_caption_is_escaped_twice(): void
    {
        // lightbox2 writes data-title with .html(), so one escape is undone by the browser
        $event = $this->event(['name' => 'ZZ <img src=x onerror=alert(1)> Night']);
        $photo = $this->storedPhoto('flyer', 1200, 1500);
        $event->photos()->attach($photo->id);

        $html = $this->get('/events')->assertOk()->getContent();
        preg_match('/data-title="([^"]*ZZ[^"]*)"/', $html, $match);

        $this->assertNotEmpty($match);
        $this->assertStringNotContainsString('<img', html_entity_decode($match[1]));
        $this->assertStringContainsString('&amp;lt;img', $match[1]);
    }

    public function test_a_card_without_a_photo_shows_the_icon_frame(): void
    {
        $event = $this->event();

        $html = $this->get('/events')->assertOk()->getContent();
        $card = substr($html, (int) strpos($html, 'id="event-card-'.$event->id.'"'));
        $card = substr($card, 0, (int) strpos($card, '</article>'));

        $this->assertMatchesRegularExpression('/class="[^"]*card-media-tw[^"]*is-missing/', $card);
        $this->assertStringNotContainsString('<img', $card);
    }

    public function test_card_chips_are_one_link_each_and_leave_out_the_venue(): void
    {
        $event = $this->event();
        $performers = Entity::factory()->count(6)->create(['entity_status_id' => EntityStatus::ACTIVE]);
        $event->entities()->sync($performers->pluck('id')->push($event->venue_id)->all());

        $html = $this->get('/events')->assertOk()->getContent();
        $card = substr($html, (int) strpos($html, 'id="event-card-'.$event->id.'"'));
        $card = substr($card, 0, (int) strpos($card, '</article>'));
        $chips = substr($card, (int) strpos($card, 'card-chips-tw'));

        // no second filter link inside a chip
        $this->assertStringNotContainsString('bi-funnel', $chips);
        // four of the six performers, then the rest as a count; the venue is on its own line
        $this->assertSame(4, substr_count($chips, 'badge-primary-tw'));
        $this->assertStringContainsString('+2</span>', $chips);
        $this->assertStringNotContainsString('ZZ Card Hall', $chips);
    }

    public function test_the_card_date_is_short_and_names_the_year_only_when_it_differs(): void
    {
        Carbon::setTestNow('2026-12-01 12:00:00');

        $this->assertSame('Thu Dec 3 · 8 PM', (new Event(['start_at' => '2026-12-03 20:00:00']))->cardDateLabel());
        $this->assertSame('Thu Dec 3 · 8:30 PM', (new Event(['start_at' => '2026-12-03 20:30:00']))->cardDateLabel());
        $this->assertSame('Sun Jan 17, 2027 · 2 AM', (new Event(['start_at' => '2027-01-17 02:00:00']))->cardDateLabel());
        // a date with no known time
        $this->assertSame('Thu Dec 3', (new Event(['start_at' => '2026-12-03 00:00:00']))->cardDateLabel(false));
    }

    public function test_card_lists_offer_the_list_and_grid_switch(): void
    {
        // each list draws its toolbar only when it has something to list
        $this->event();
        \App\Models\Series::factory()->create(['visibility_id' => Visibility::VISIBILITY_PUBLIC]);

        foreach (['/events', '/entities', '/series'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();

            $this->assertSame(1, substr_count($html, 'data-card-view-set="list"'), $path);
            $this->assertSame(1, substr_count($html, 'data-card-view-set="grid"'), $path);
        }

        // pages of cards without a toolbar carry the switch on its own
        foreach (['/popular', '/search?keyword=ZZ+Card+Hall', route('entities.show', Entity::where('name', 'ZZ Card Hall')->firstOrFail())] as $path) {
            $this->get($path)->assertOk()->assertSee('data-card-view-set="list"', false);
        }
    }
}
