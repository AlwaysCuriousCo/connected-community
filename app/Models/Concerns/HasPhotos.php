<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\Storage;
use Spatie\Image\Enums\Fit;
use Spatie\Image\Image;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\TemporaryDirectory\TemporaryDirectory;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Photos members add, on the private disk. Their addresses go through a
 * route that checks who is asking, so call photoResponse() from there.
 */
trait HasPhotos
{
    use InteractsWithMedia;

    public const MAX_PHOTOS = 4;

    /** On the longest side. Drawing a larger one again takes too much memory. */
    public const MAX_PHOTO_PIXELS = 6000;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photos')
            ->useDisk(config('filesystems.resources') ?? 'local')
            ->registerMediaConversions(function (): void {
                $this->addMediaConversion('card')->nonQueued()->fit(Fit::Max, 640, 640);
            });
    }

    /**
     * Drawn again before it is kept, which shrinks it and drops what phones
     * add, such as where it was taken.
     */
    public function addPhoto(string $path): Media
    {
        $directory = TemporaryDirectory::make();

        try {
            $copy = $directory->path('photo.jpg');
            Image::load($path)->fit(Fit::Max, 1600, 1600)->save($copy);

            return $this->addMedia($copy)->toMediaCollection('photos');
        } finally {
            $directory->delete();
        }
    }

    public function photoResponse(int $id, bool $small = false): StreamedResponse
    {
        $photo = $this->getMedia('photos')->firstWhere('id', $id) ?? abort(404);
        $conversion = $small && $photo->hasGeneratedConversion('card') ? 'card' : '';

        return Storage::disk($conversion ? $photo->conversions_disk : $photo->disk)->response($photo->getPathRelativeToRoot($conversion), $photo->file_name, [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
