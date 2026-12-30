<?php

namespace App\Models\Concerns;

use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * One cover image, shown on cards, at the top of the page and in link
 * previews. Eager load `media` when listing.
 */
trait HasCover
{
    use InteractsWithMedia;

    /**
     * Synchronous conversions, like page blocks: the queue may have no
     * worker. Images are only ever shrunk, never cropped or enlarged.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover')
            ->singleFile()
            ->registerMediaConversions(function () {
                $this->addMediaConversion('card')->nonQueued()->keepOriginalImageFormat()->fit(Fit::Max, 800, 800);
                $this->addMediaConversion('large')->nonQueued()->keepOriginalImageFormat()->fit(Fit::Max, 1600, 1600);
            });
    }

    /**
     * Falls back to the original for covers uploaded before conversions existed.
     */
    public function coverUrl(string $conversion = 'large'): ?string
    {
        $media = $this->getFirstMedia('cover');

        return $media?->hasGeneratedConversion($conversion) ? $media->getUrl($conversion) : $media?->getUrl();
    }
}
