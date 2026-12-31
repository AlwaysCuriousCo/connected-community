<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\ResponsiveImages\ResponsiveImage;
use Spatie\MediaLibrary\Support\PathGenerator\PathGeneratorFactory;
use Spatie\MediaLibrary\Support\UrlGenerator\DefaultUrlGenerator;

/**
 * Signs image links when their bucket has no public address. Laravel would
 * otherwise link to the storage API, which refuses every visitor.
 *
 * This only makes a link work. Whether someone may have it is decided before
 * asking for one, as with public images.
 */
class MediaUrlGenerator extends DefaultUrlGenerator
{
    /** Storage allows 7 at most. Open pages and link previews keep links a while. */
    private const DAYS = 6;

    public function getUrl(): string
    {
        return self::needsSigning($this->getDisk())
            ? $this->getTemporaryUrl(now()->addDays(self::DAYS))
            : parent::getUrl();
    }

    /** In place of $media->getSrcset(), which cannot sign the smaller sizes. */
    public static function srcset(Media $media, string $conversion): string
    {
        $images = $media->responsiveImages($conversion);
        $disk = Storage::disk($media->conversions_disk ?: $media->disk);

        if (! self::needsSigning($disk)) {
            return $images->getSrcset();
        }

        $directory = PathGeneratorFactory::create($media)->getPathForResponsiveImages($media);

        return $images->files
            ->map(fn (ResponsiveImage $image): string => $disk->temporaryUrl($directory.$image->fileName, now()->addDays(self::DAYS))." {$image->width()}w")
            ->implode(', ');
    }

    private static function needsSigning(Filesystem $disk): bool
    {
        return $disk instanceof AwsS3V3Adapter && blank($disk->getConfig()['url'] ?? null);
    }
}
