<?php

namespace Tests\Feature\Services;

use App\Services\ImageHandler;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Mockery;
use Tests\TestCase;

/**
 * Exercises the real Intervention Image v3 pipeline (GD driver) against the
 * faked external disk: makePhoto() stores the original, then encodes the webp
 * and thumbnail variants from the local upload and writes them alongside.
 */
class ImageHandlerTest extends TestCase
{
    public function test_make_photo_stores_uploaded_file_on_external_disk(): void
    {
        Storage::fake('external');

        $file = UploadedFile::fake()->image('event.png');
        (new ImageHandler())->makePhoto($file);

        // The original upload lands on the external disk under photos/ with a
        // timestamp_event.png filename, next to its webp and thumbnail variants.
        $stored = Storage::disk('external')->allFiles('photos');
        $original = array_filter($stored, fn ($p) => (bool) preg_match('#^photos/\d+_event\.png$#', $p));

        $this->assertNotEmpty($original, 'Expected the timestamped original upload to be on the external disk.');
    }

    public function test_make_photo_returns_photo_with_path_and_thumbnail_set(): void
    {
        Storage::fake('external');

        // The Photo's name is the .webp variant. Assert the final shape.
        $file = UploadedFile::fake()->image('promo.png');
        $photo = (new ImageHandler())->makePhoto($file);

        $this->assertStringEndsWith('.webp', $photo->name);
        $this->assertSame('photos/'.$photo->name, $photo->path);
        $this->assertStringStartsWith('photos/tn-', $photo->thumbnail);
    }

    /**
     * Decoding every frame of an animated GIF ran past PHP's 30 seconds
     * (Sentry EVENTREPO-YS), and only the first frame was ever stored.
     */
    public function test_an_animated_gif_is_read_as_its_first_frame(): void
    {
        Storage::fake('external');

        $gif = (string) (new ImageManager(new Driver()))->animate(function ($animation) {
            foreach (['ff0000', '00ff00', '0000ff'] as $colour) {
                $animation->add((new ImageManager(new Driver()))->create(40, 30)->fill($colour), .1);
            }
        })->toGif();

        $this->assertCount(1, app(ImageManager::class)->read($gif)->core());

        $photo = (new ImageHandler())->makePhoto(UploadedFile::fake()->createWithContent('party.gif', $gif));
        $stored = (new ImageManager(new Driver()))->read(Storage::disk('external')->get($photo->path));

        $this->assertSame([40, 30], [$stored->width(), $stored->height()]);
        [$red, $green, $blue] = $stored->pickColor(20, 15)->toArray();
        $this->assertTrue($red > 200 && $green < 60 && $blue < 60, 'Expected the first, red frame.');
    }

    public function test_make_photo_uploads_webp_and_thumbnail_variants(): void
    {
        Storage::fake('external');

        $file = UploadedFile::fake()->image('flyer.jpg', 800, 600);
        $photo = (new ImageHandler())->makePhoto($file);

        Storage::disk('external')->assertExists($photo->path);
        Storage::disk('external')->assertExists($photo->thumbnail);

        // The webp variant should hold genuinely re-encoded webp bytes.
        $webpBytes = Storage::disk('external')->get($photo->path);
        $this->assertSame('RIFF', substr($webpBytes, 0, 4), 'Expected the .webp variant to be RIFF/WEBP encoded.');
    }

    public function test_make_photo_preserves_original_extension_in_uploaded_file(): void
    {
        Storage::fake('external');

        $file = UploadedFile::fake()->image('flyer.jpg');
        (new ImageHandler())->makePhoto($file);

        // Find what was originally uploaded; the original is kept as-is.
        $stored = Storage::disk('external')->allFiles('photos');
        $jpgs = array_filter($stored, fn ($p) => str_ends_with($p, '_flyer.jpg'));

        $this->assertNotEmpty($jpgs, 'Expected the original .jpg upload to be stored.');
    }

    public function test_make_photo_caps_the_main_image_and_squares_the_thumbnail(): void
    {
        Storage::fake('external');

        $file = UploadedFile::fake()->image('poster.jpg', 3000, 1500);
        $photo = (new ImageHandler())->makePhoto($file);

        $main = getimagesizefromstring(Storage::disk('external')->get($photo->path));
        $this->assertSame([ImageHandler::MAX_DIMENSION, ImageHandler::MAX_DIMENSION / 2], [$main[0], $main[1]]);

        $thumb = getimagesizefromstring(Storage::disk('external')->get($photo->thumbnail));
        $this->assertSame([ImageHandler::THUMBNAIL_SIZE, ImageHandler::THUMBNAIL_SIZE], [$thumb[0], $thumb[1]]);
        $this->assertSame('image/webp', $thumb['mime']);
    }

    public function test_make_photo_does_not_enlarge_small_images(): void
    {
        Storage::fake('external');

        $photo = (new ImageHandler())->makePhoto(UploadedFile::fake()->image('small.png', 400, 300));

        $main = getimagesizefromstring(Storage::disk('external')->get($photo->path));
        $this->assertSame([400, 300], [$main[0], $main[1]]);
    }

    public function test_make_photo_writes_its_files_and_reads_nothing_back(): void
    {
        Storage::fake('external');

        // the variants are built from the local upload; reading the stored
        // original back from the external disk was two downloads per upload
        $disk = Mockery::mock(Storage::disk('external'))->makePartial();
        $disk->shouldNotReceive('get', 'readStream');
        Storage::set('external', $disk);

        (new ImageHandler())->makePhoto(UploadedFile::fake()->image('flyer.jpg', 800, 600));

        // the original, the main image, the card variant (#2512) and the thumbnail
        $this->assertCount(4, Storage::disk('external')->allFiles('photos'));
    }

    public function test_a_long_upload_name_is_cut_so_every_path_fits_its_column(): void
    {
        Storage::fake('external');

        // the Dec 14 upload was named with an encoded string of about 240 characters;
        // kept whole, its path and variant paths ran past varchar(255) and the
        // photo insert failed (EVENTREPO-105)
        $longStem = str_repeat('eyJ2MiI6MiwiayI6ImV2ZW50Ii', 12);
        $file = UploadedFile::fake()->image($longStem.'.png', 3000, 1500);

        $photo = (new ImageHandler())->makePhoto($file);

        // large enough that the lg- and md- variants are real files too
        $this->assertStringContainsString('/lg-', $photo->large);
        $this->assertStringContainsString('/md-', $photo->card);
        foreach (['name', 'path', 'thumbnail', 'large', 'card', 'caption'] as $column) {
            $this->assertLessThanOrEqual(255, mb_strlen($photo->{$column}), "{$column} is too long for its column");
        }

        $keptStem = substr($longStem, 0, ImageHandler::MAX_NAME_STEM_BYTES);
        $this->assertMatchesRegularExpression('#^photos/\d+_'.preg_quote($keptStem, '#').'\.webp$#', $photo->path);

        $originals = array_filter(
            Storage::disk('external')->allFiles('photos'),
            fn ($p) => (bool) preg_match('#^photos/\d+_'.preg_quote($keptStem, '#').'\.png$#', $p)
        );
        $this->assertCount(1, $originals, 'Expected the original under the shortened name, extension kept.');
    }

    public function test_stored_name_keeps_short_names_and_cuts_long_ones_on_a_character_boundary(): void
    {
        $handler = new ImageHandler();

        $this->assertSame('flyer.jpg', $handler->storedNameFor(UploadedFile::fake()->create('flyer.jpg')));

        // 60 three-byte characters are 180 bytes; the cut must not split one
        $name = $handler->storedNameFor(UploadedFile::fake()->create(str_repeat('音', 60).'.png'));
        $this->assertSame(str_repeat('音', 33).'.png', $name);
        $this->assertTrue(mb_check_encoding($name, 'UTF-8'));

        // an absurd extension is replaced by one guessed from the file's content
        $name = $handler->storedNameFor(UploadedFile::fake()->image('flyer.'.str_repeat('x', 40)));
        $this->assertMatchesRegularExpression('/^flyer\.[a-z]{3,4}$/', $name);
    }

    public function test_the_cover_image_can_be_generated_in_every_month(): void
    {
        // each month has its own fill colour; October's had a trailing space
        // that the image library couldn't parse, so the cover failed all month
        foreach (range(1, 12) as $month) {
            $this->travelTo(\Carbon\Carbon::create(2026, $month, 15, 12));
            $path = (new ImageHandler())->generateCoverImage('test-month-cover.jpg');
            $this->assertSame('image/jpeg', getimagesize($path)['mime'], "month {$month}");
            unlink($path);
        }
    }

    public function test_generate_cover_image_writes_local_jpeg(): void
    {
        $path = (new ImageHandler())->generateCoverImage('test-week-image.jpg');

        $this->assertFileExists($path);
        $info = getimagesize($path);
        $this->assertSame(1080, $info[0]);
        $this->assertSame(1080, $info[1]);
        $this->assertSame('image/jpeg', $info['mime']);

        unlink($path);
    }
}
