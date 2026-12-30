<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model as Eloquent;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\File;
use Illuminate\Http\File as HttpFile;
use Intervention\Image\ImageManager;
use Storage;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * App\Models\Photo.
 *
 * @property int                                                           $id
 * @property string                                                        $name
 * @property string                                                        $thumbnail
 * @property string|null                                                   $large
 * @property string|null                                                   $card
 * @property string                                                        $path
 * @property string                                                        $caption
 * @property int                                                           $is_public
 * @property int                                                           $is_primary
 * @property int                                                           $is_event
 * @property int                                                           $is_approved
 * @property int                                                           $created_by
 * @property int|null                                                      $updated_by
 * @property \Illuminate\Support\Carbon|null                               $created_at
 * @property \Illuminate\Support\Carbon|null                               $updated_at
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\Entity[] $entities
 * @property int|null                                                      $entities_count
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\Event[]  $events
 * @property int|null                                                      $events_count
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\Series[] $series
 * @property int|null                                                      $series_count
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\User[]   $users
 * @property int|null                                                      $users_count
 *
 * @method static \Illuminate\Database\Eloquent\Builder|Photo newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Photo newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Photo query()
 * @method static \Illuminate\Database\Eloquent\Builder|Photo whereCaption($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Photo whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Photo whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Photo whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Photo whereIsApproved($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Photo whereIsPrimary($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Photo whereIsPublic($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Photo whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Photo wherePath($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Photo whereThumbnail($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Photo whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Photo whereUpdatedBy($value)
 * @mixin \Eloquent
 */
class Photo extends Eloquent
{
    use HasFactory;

    const BASEDIR = 'photos';

    const STORAGEDIR = 'storage';

    private string $thumbName = '';

    protected $fillable = [
        'name', 'path', 'thumbnail', 'large', 'card', 'caption',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected string $baseDir = 'photos';

    /**
     * Get the entity that the photo belogs to.
     */
    public function entities(): BelongsToMany
    {
        return $this->belongsToMany(Entity::class)->withTimestamps();
    }

    /**
     * Get the event that the photo belongs to.
     *
     * @return BelongsToMany<Event, $this>
     */
    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class)->withTimestamps();
    }

    /**
     * Get the user that the photo belongs to.
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * Get the event series that the photo belongs to.
     */
    public function series(): BelongsToMany
    {
        return $this->belongsToMany(Series::class)->withTimestamps();
    }

    /**
     * Get the blogs that the photo belongs to.
     */
    public function blogs(): BelongsToMany
    {
        return $this->belongsToMany(Blog::class)->withTimestamps();
    }

    public function move(UploadedFile $file): Photo
    {
        try {
            rename(public_path().'/'.$this->baseDir.'/temp.jpg', public_path().'/'.$this->baseDir.'/'.$this->name);
        } catch (FileException $fileException) {
            // do nothing
        }

        $this->makeThumbnail();

        return $this;
    }


    public static function named(string $name): Photo
    {
        return (new static())->saveAs($name);
    }

    // Sets properies on the photo
    protected function saveAs(string $name): Photo
    {
        $this->name = sprintf('%s', $name);
        $this->path = sprintf('%s/%s', $this->baseDir, $name);
        $this->thumbnail = sprintf('%s/tn-%s', $this->baseDir, $name);
        $this->thumbName = sprintf('tn-%s', $name);
        $this->caption = $name;

        return $this;
    }


    public function makeThumbnail(?int $size = 600): Photo
    {
        // read the original from the external disk, square-crop it, and write a local scratch file
        $localPath = sys_get_temp_dir().'/'.uniqid('photo-', true).'-'.$this->thumbName;
        app(ImageManager::class)
            ->read(Storage::disk('external')->get($this->path))
            ->cover($size, $size)
            ->save($localPath);

        Storage::disk('external')->putFileAs('photos', new HttpFile($localPath), $this->thumbName, 'public');

        // clean up local files
        unlink($localPath);

        return $this;
    }

    public function delete()
    {
        // large and card are the main image's own path when no separate variant was needed
        Storage::disk('external')->delete(array_values(array_unique(array_filter([$this->path, $this->thumbnail, $this->large, $this->card]))));

        return parent::delete();
    }

    public function getStoragePath(): string
    {
        // changed for external / s3 storage
        return $this->path;
    }

    public function getStorageThumbnail(): string
    {
        // changed for external / s3 storage
        return $this->thumbnail;
    }

    /**
     * The hero-size image (#1932): the 1200px variant, or the main image when
     * the photo has none (not generated yet, or the main is already small).
     */
    public function getStorageLarge(): string
    {
        return $this->large ?: $this->path;
    }

    /** Whether there is a separate, smaller hero image than the main one. */
    public function hasLargeVariant(): bool
    {
        return !empty($this->large) && $this->large !== $this->path;
    }

    /** Where the 1200px variant of this photo is stored: lg-<main name>.webp. */
    public function largeVariantPath(): string
    {
        return sprintf('%s/lg-%s.webp', dirname($this->path), pathinfo($this->path, PATHINFO_FILENAME));
    }

    /**
     * The image a card shows (#2512): the photo at its own shape, no longer
     * than 600px. Until that variant exists, the hero image stands in, which
     * is the right shape but heavier.
     */
    public function getStorageCard(): string
    {
        return $this->card ?: $this->getStorageLarge();
    }

    /** Where the card variant of this photo is stored: md-<main name>.webp. */
    public function cardVariantPath(): string
    {
        return sprintf('%s/md-%s.webp', dirname($this->path), pathinfo($this->path, PATHINFO_FILENAME));
    }

    public function getPath(): string
    {
        return Storage::disk('external')->url($this->getStoragePath());
    }
    
    public function getThumbnailPath(): string
    {
        return Storage::disk('external')->url($this->getStorageThumbnail());
    }

    /**
     * Get the photo data formatted for API responses.
     */
    public function getApiResponse($direct = true): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'path' => Storage::disk('external')->url($this->getStoragePath()),
            'thumbnail_path' => Storage::disk('external')->url($this->getStorageThumbnail()),
            'is_primary' => $this->is_primary,
            'created_by' => $this->created_by,
            'caption' => $this->caption,
            'is_public' => $this->is_public,
            'is_approved' => $this->is_approved,
            'direct' => $direct
        ];
    }
}
