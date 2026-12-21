<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Photo;
use App\Models\User;
use App\Models\UserStatus;
use App\Services\Integrations\Instagram;
use App\Services\Integrations\InstagramEventPoster;
use App\Services\Integrations\InstagramStoryImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Stories are posted with the whole photo framed at 9:16, so Instagram
 * doesn't zoom a square or 4:5 flyer to fill the frame and cut off its edges.
 */
class InstagramStoryImageTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * @return array<string, array{int, int, int, int}>
     */
    public static function shapes(): array
    {
        // the safe area is 1000 × 1420
        return [
            'too wide for a feed post' => [2000, 800, 1000, 400],
            'square' => [1080, 1080, 1000, 1000],
            'small 4:5, scaled up' => [600, 750, 1000, 1250],
            'already 9:16' => [1080, 1920, 799, 1420],
            'very tall' => [1000, 3000, 473, 1420],
        ];
    }

    #[Test]
    #[DataProvider('shapes')]
    public function a_photo_fits_inside_the_safe_area_without_cropping(int $width, int $height, int $fitWidth, int $fitHeight): void
    {
        $this->assertSame([$fitWidth, $fitHeight], InstagramStoryImage::fit($width, $height));
    }

    #[Test]
    public function the_story_image_is_a_9_16_jpeg_with_the_whole_photo_on_a_darker_background(): void
    {
        Storage::fake('external');
        $photo = $this->storedPhoto(2000, 800);

        $url = app(InstagramStoryImage::class)->url($photo);

        $this->assertNotNull($url);
        $this->assertStringEndsWith('photos/ig-story-zz-wide.jpg', $url);

        $bytes = Storage::disk('external')->get('photos/ig-story-zz-wide.jpg');
        $info = getimagesizefromstring($bytes);
        $this->assertSame([1080, 1920, 'image/jpeg'], [$info[0], $info[1], $info['mime']]);

        // the flyer is 1000 × 400, centred: x 40–1039, y 760–1159
        $image = imagecreatefromstring($bytes);
        foreach ([[45, 960], [1034, 960], [540, 765], [540, 1154]] as [$x, $y]) {
            $this->assertGreaterThan(230, $this->red($image, $x, $y), "flyer pixel at {$x},{$y}");
        }
        foreach ([[540, 300], [540, 1600], [10, 960]] as [$x, $y]) {
            $this->assertLessThan(200, $this->red($image, $x, $y), "background pixel at {$x},{$y}");
        }
    }

    #[Test]
    public function a_story_image_already_made_is_reused(): void
    {
        Storage::fake('external');
        $photo = $this->storedPhoto(1080, 1080);
        Storage::disk('external')->put('photos/ig-story-zz-wide.jpg', 'made earlier');

        app(InstagramStoryImage::class)->url($photo);

        $this->assertSame('made earlier', Storage::disk('external')->get('photos/ig-story-zz-wide.jpg'));
    }

    #[Test]
    public function a_photo_whose_file_is_missing_gets_no_story_image(): void
    {
        Storage::fake('external');
        $photo = Photo::named('zz-missing.webp');

        $this->assertNull(app(InstagramStoryImage::class)->url($photo));
        Storage::disk('external')->assertMissing('photos/ig-story-zz-missing.jpg');
    }

    #[Test]
    public function an_event_story_is_posted_with_the_framed_image(): void
    {
        Storage::fake('external');
        $event = $this->eventWithPhoto($this->storedPhoto(1080, 1350));

        $instagram = $this->instagram();
        $instagram->shouldReceive('uploadStoryPhoto')
            ->once()
            ->with(Mockery::on(fn (string $url) => str_ends_with($url, 'photos/ig-story-zz-wide.jpg')), Mockery::type('string'), Mockery::type('string'))
            ->andReturn(41);
        $instagram->shouldReceive('checkStatus')->with(41)->andReturn(true);
        $instagram->shouldReceive('publishStoryMedia')->with(41)->andReturn(557);

        $this->assertSame(557, app(InstagramEventPoster::class)->postStory($event, null));
    }

    #[Test]
    public function an_event_story_falls_back_to_the_photo_when_it_cant_be_framed(): void
    {
        Storage::fake('external');
        $event = $this->eventWithPhoto(Photo::named('zz-missing.webp'));

        $instagram = $this->instagram();
        $instagram->shouldReceive('uploadStoryPhoto')
            ->once()
            ->with(Mockery::on(fn (string $url) => str_ends_with($url, 'photos/zz-missing.webp')), Mockery::type('string'), Mockery::type('string'))
            ->andReturn(41);
        $instagram->shouldReceive('checkStatus')->with(41)->andReturn(true);
        $instagram->shouldReceive('publishStoryMedia')->with(41)->andReturn(557);

        $this->assertSame(557, app(InstagramEventPoster::class)->postStory($event, null));
    }

    private function storedPhoto(int $width, int $height): Photo
    {
        $photo = Photo::named('zz-wide.webp');
        $image = app(ImageManager::class)->create($width, $height)->fill('ff0000');
        Storage::disk('external')->put($photo->path, (string) $image->toWebp(90));

        return $photo;
    }

    private function eventWithPhoto(Photo $photo): Event
    {
        $user = User::factory()->create(['user_status_id' => UserStatus::ACTIVE]);
        $photo->is_primary = 1;
        $photo->created_by = $user->id;
        $photo->save();

        $event = Event::factory()->create(['created_by' => $user->id, 'name' => 'Zz Story Event']);
        $event->photos()->attach($photo->id);

        return $event->fresh();
    }

    private function instagram(): Mockery\MockInterface
    {
        $instagram = Mockery::mock(Instagram::class);
        $instagram->shouldReceive('getIgUserId')->andReturn(123)->byDefault();
        $instagram->shouldReceive('getPageAccessToken')->andReturn('token')->byDefault();
        $instagram->shouldReceive('getLastError')->andReturn(null)->byDefault();
        $this->app->instance(Instagram::class, $instagram);

        return $instagram;
    }

    private function red(\GdImage $image, int $x, int $y): int
    {
        return (imagecolorat($image, $x, $y) >> 16) & 0xFF;
    }
}
