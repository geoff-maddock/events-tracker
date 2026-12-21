<?php

namespace App\Services\Integrations;

use App\Models\Photo;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use Throwable;

/**
 * The image an Instagram story is posted with: the whole photo on a 9:16
 * frame. A story fills a 1080×1920 frame, so a flyer sent as it is (square or
 * 4:5, most of them) is zoomed until it fills the frame and its edges are cut
 * off. Here the photo is scaled to fit inside the frame, clear of the bars
 * Instagram draws at the top and bottom, on a dark shade of its own average
 * colour.
 *
 * The result is a JPEG, which is the format Meta documents for publishing
 * (uploads are stored as WebP since #2215). It is written once per photo next
 * to the photo's other files and reused when the photo is posted again.
 */
class InstagramStoryImage
{
    public const WIDTH = 1080;

    public const HEIGHT = 1920;

    /** Kept clear at the top (profile name, progress bar) and bottom (reply bar, link sticker). */
    public const SAFE_MARGIN_Y = 250;

    public const SAFE_MARGIN_X = 40;

    public const JPEG_QUALITY = 88;

    /** How much of the photo's average colour the background keeps (the rest is black). */
    public const BACKGROUND_SHADE = 0.35;

    /** The average colour is taken from a grid of this many points a side. */
    private const COLOUR_SAMPLES = 8;

    /**
     * The public URL of the photo's story image, made if it doesn't exist
     * yet. Null when it can't be made (the photo's file is missing or can't be
     * decoded); the caller then posts the photo as it is.
     */
    public function url(Photo $photo): ?string
    {
        try {
            $disk = Storage::disk('external');
            $path = $this->pathFor($photo);

            if (!$disk->exists($path)) {
                $source = $disk->get($photo->path);
                if ($source === null) {
                    return null;
                }
                $disk->put($path, $this->render($source), 'public');
            }

            return $disk->url($path) ?: null;
        } catch (Throwable $e) {
            Log::warning('No Instagram story image for a photo; posting it as it is', [
                'photo_id' => $photo->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Where the photo's story image is stored: beside the photo, as
     * ig-story-<name>.jpg.
     */
    public function pathFor(Photo $photo): string
    {
        $dir = pathinfo($photo->path, PATHINFO_DIRNAME);
        $name = 'ig-story-'.pathinfo($photo->path, PATHINFO_FILENAME).'.jpg';

        return $dir === '.' || $dir === '' ? $name : $dir.'/'.$name;
    }

    /**
     * The JPEG bytes of the story image for the given image data.
     */
    public function render(string $source): string
    {
        $manager = app(ImageManager::class);
        $image = $manager->read($source);

        [$width, $height] = self::fit($image->width(), $image->height());
        $flyer = (clone $image)->resize($width, $height);

        $frame = $manager->create(self::WIDTH, self::HEIGHT)->fill($this->backgroundColour($image));
        $frame->place($flyer, 'center');

        return (string) $frame->toJpeg(self::JPEG_QUALITY);
    }

    /**
     * A dark shade of the image's average colour, as a hex colour.
     */
    private function backgroundColour(ImageInterface $image): string
    {
        $totals = [0, 0, 0];
        $count = 0;
        $step = self::COLOUR_SAMPLES;
        for ($i = 0; $i < $step; $i++) {
            for ($j = 0; $j < $step; $j++) {
                $x = (int) floor(($i + 0.5) * $image->width() / $step);
                $y = (int) floor(($j + 0.5) * $image->height() / $step);
                $rgb = $image->pickColor($x, $y)->toArray();
                for ($c = 0; $c < 3; $c++) {
                    $totals[$c] += $rgb[$c];
                }
                $count++;
            }
        }

        $shade = array_map(fn (int $total) => (int) round($total / $count * self::BACKGROUND_SHADE), $totals);

        return sprintf('#%02x%02x%02x', ...$shade);
    }

    /**
     * The size a width × height photo is drawn at: as large as fits inside
     * the frame's safe area, keeping its shape. Small photos are scaled up.
     *
     * @return array{0: int, 1: int}
     */
    public static function fit(int $width, int $height): array
    {
        $boxWidth = self::WIDTH - 2 * self::SAFE_MARGIN_X;
        $boxHeight = self::HEIGHT - 2 * self::SAFE_MARGIN_Y;

        $scale = min($boxWidth / max($width, 1), $boxHeight / max($height, 1));

        return [
            max(1, min($boxWidth, (int) round($width * $scale))),
            max(1, min($boxHeight, (int) round($height * $scale))),
        ];
    }
}
