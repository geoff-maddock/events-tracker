<?php

namespace App\Services;

use App\Models\Photo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use Intervention\Image\Typography\FontFactory;
use Carbon\Carbon;


/**
 * Processes an uploaded image file
 */
class ImageHandler
{
    const CONTAINER_LIMIT = 4;


    /** Longest side of the stored main (webp) image; larger uploads are scaled down. */
    public const MAX_DIMENSION = 2000;

    /** Side of the square thumbnail. */
    public const THUMBNAIL_SIZE = 600;

    public const WEBP_QUALITY = 75;

    /** Longest side of the hero-size variant (#1932). */
    public const LARGE_DIMENSION = 1200;

    /** Longest side of the card variant, which keeps the photo's own shape (#2512). */
    public const CARD_DIMENSION = 600;

    /** Higher than the main image's: heroes are mostly flyers, and small text shows artifacts first. */
    public const LARGE_WEBP_QUALITY = 82;

    /**
     * Most bytes of the uploader's own file name (before its extension) kept in
     * the stored name. The photo's path and its tn-/lg-/md- variants are
     * varchar(255) columns, and the name used to be kept whole, so a long one
     * (a download name of about 240 characters on Dec 14) failed the insert. With this
     * cap the longest path is about 130 characters.
     */
    public const MAX_NAME_STEM_BYTES = 100;

    /** Most characters of the uploader's file extension kept; a longer one is replaced. */
    public const MAX_EXTENSION_LENGTH = 10;

    /**
     * Make a photo from an uploaded file.
     *
     * Stores the untouched original, then builds the main webp image (capped at
     * MAX_DIMENSION) and the square thumbnail from the local upload, so nothing
     * is downloaded back from the external disk (#2174). The photo's name and
     * path point at the webp; the thumbnail is tn-<webp name>. Images larger
     * than LARGE_DIMENSION also get an lg- variant for heroes (#1932), and those
     * larger than CARD_DIMENSION an uncropped md- variant for cards (#2512).
     */
    public function makePhoto(UploadedFile $file): Photo
    {
        // store the file with a unique name based on time
        $fileName = time().'_'.$this->storedNameFor($file);

        // keep the original, publicly, under its unique name and original format
        $file->storePubliclyAs('photos', $fileName, 'external');

        // sets all the photo private name and path values
        $photo = Photo::named(pathinfo($fileName, PATHINFO_FILENAME).'.webp');

        // attribute the photo to the uploader; without this the column keeps
        // its DB default of 1 and photo management breaks for everyone else
        $photo->created_by = auth()->id() ?? 1;

        // decode the upload once; read() applies the EXIF orientation
        $image = app(ImageManager::class)->read($file->getRealPath());
        $image->scaleDown(self::MAX_DIMENSION, self::MAX_DIMENSION);

        $disk = Storage::disk('external');
        $disk->put($photo->path, (string) $image->toWebp(self::WEBP_QUALITY), 'public');

        $this->writeLarge($photo, $image);
        $this->writeCard($photo, $image);

        $image->cover(self::THUMBNAIL_SIZE, self::THUMBNAIL_SIZE);
        $disk->put($photo->thumbnail, (string) $image->toWebp(self::WEBP_QUALITY), 'public');

        return $photo;
    }

    /**
     * The uploader's file name, cut short enough that the photo's path and
     * variant paths fit their columns. A short name is kept exactly as it was,
     * so the stored files keep a recognisable name. The cut is made on a UTF-8
     * character boundary, and a name left empty becomes "photo".
     */
    public function storedNameFor(UploadedFile $file): string
    {
        $original = $file->getClientOriginalName();

        $stem = pathinfo($original, PATHINFO_FILENAME);
        $stem = rtrim(mb_strcut($stem, 0, self::MAX_NAME_STEM_BYTES, 'UTF-8'), ' .');
        if ($stem === '') {
            $stem = 'photo';
        }

        $extension = pathinfo($original, PATHINFO_EXTENSION);
        if ($extension === '' || strlen($extension) > self::MAX_EXTENSION_LENGTH || !ctype_alnum($extension)) {
            $extension = (string) $file->guessExtension();
        }

        return $extension === '' ? $stem : $stem.'.'.$extension;
    }

    /**
     * Write the hero-size variant of a decoded main image and set
     * $photo->large. When the image is no bigger than LARGE_DIMENSION, the
     * main image already serves and no file is written. Scales $image down in
     * place, which is fine for the thumbnail cut from it afterwards.
     */
    public function writeLarge(Photo $photo, ImageInterface $image): void
    {
        if (max($image->width(), $image->height()) <= self::LARGE_DIMENSION) {
            $photo->large = $photo->path;

            return;
        }

        $image->scaleDown(self::LARGE_DIMENSION, self::LARGE_DIMENSION);
        $photo->large = $photo->largeVariantPath();
        Storage::disk('external')->put($photo->large, (string) $image->toWebp(self::LARGE_WEBP_QUALITY), 'public');
    }

    /**
     * Write the card variant of a decoded image and set $photo->card: the whole
     * photo, no longer than CARD_DIMENSION. A smaller image serves as it is.
     * Works on a copy, so the square thumbnail is still cut from $image.
     */
    public function writeCard(Photo $photo, ImageInterface $image): void
    {
        if (max($image->width(), $image->height()) <= self::CARD_DIMENSION) {
            $photo->card = $photo->path;

            return;
        }

        $card = (clone $image)->scaleDown(self::CARD_DIMENSION, self::CARD_DIMENSION);
        $photo->card = $photo->cardVariantPath();
        Storage::disk('external')->put($photo->card, (string) $card->toWebp(self::WEBP_QUALITY), 'public');
    }

    /**
     * Give a stored photo its card variant if it has none, reading the main
     * image back from the disk. A photo whose file can't be read is left as it
     * is: its cards keep showing the larger image.
     */
    public function ensureCard(Photo $photo): void
    {
        if (!empty($photo->card)) {
            return;
        }

        try {
            $source = Storage::disk('external')->get($photo->path);
            if ($source === null) {
                return;
            }
            $this->writeCard($photo, app(ImageManager::class)->read($source));
        } catch (\Throwable $e) {
            Log::warning('No card variant for a photo', ['photo_id' => $photo->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Generate an image to use with posting to instagram.
     * Returns the path of the generated local jpg file.
     */
    public function generateCoverImage($fileName = 'week-image.jpg'): string
    {
        // create an array of 12 hex color strings with a key of the month number
        $colors = [
            1 => '#2980B9',
            2 => '#3498DB',
            3 => '#1ABC9C',
            4 => '#16A085',
            5 => '#27AE60',
            6 => '#2ECC71',
            7 => '#F1C40F',
            8 => '#F39C12',
            9 => '#E67E22',
            10 => '#D35400',
            11 => '#C0392B',
            12 => '#8E44AD',
        ];

        // set a color based on the month of the first day of the week
        $color = $colors[Carbon::now()->month];
        $img = app(ImageManager::class)->create(1080, 1080)->fill($color);

        // use carbon to get a string of the first and last day of the week, using the short weekday, short month, and day
        $start = Carbon::now()->startOfWeek()->format('D M j');
        $end = Carbon::now()->endOfWeek()->format('D M j');
        $week = $start.' - '.$end;

        $img->text('Events for the Week', 200, 400, function (FontFactory $font) {
            $font->filename(public_path('fonts/LEMONMILK-MEDIUM.OTF'));
            $font->size(60);
            $font->color('#000000');
            $font->align('left');
            $font->valign('top');
        });

        $img->text($week, 200, 500, function (FontFactory $font) {
            $font->filename(public_path('fonts/LEMONMILK-MEDIUM.OTF'));
            $font->size(42);
            $font->color('#DEDEDE');
            $font->align('left');
            $font->valign('top');
        });

        // write the generated image to a local scratch file
        $localPath = sys_get_temp_dir().'/'.$fileName;
        $img->toJpeg(75)->save($localPath);

        return $localPath;
    }
}