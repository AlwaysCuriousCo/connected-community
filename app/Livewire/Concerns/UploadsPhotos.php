<?php

namespace App\Livewire\Concerns;

use App\Models\Comment;
use App\Models\LibraryItem;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Choosing photos in a form, for models with HasPhotos. Show them with
 * <x-photo-picker :photos="$photos" />.
 */
trait UploadsPhotos
{
    use WithFileUploads;

    /** @var array<int, TemporaryUploadedFile> */
    public array $photos = [];

    public function removePhoto(int $index): void
    {
        unset($this->photos[$index]);
        $this->photos = array_values($this->photos);
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function photoRules(int $alreadyThere = 0): array
    {
        return [
            'photos' => ['array', 'max:'.max(0, Comment::MAX_PHOTOS - $alreadyThere), ...(LibraryItem::acceptsFiles() ? [] : ['prohibited'])],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:15360', 'dimensions:max_width='.Comment::MAX_PHOTO_PIXELS.',max_height='.Comment::MAX_PHOTO_PIXELS],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function photoMessages(): array
    {
        return [
            'photos.max' => 'You can add up to '.Comment::MAX_PHOTOS.' photos.',
            'photos.*.dimensions' => 'That photo is too large. Please send one under 6000 pixels wide.',
        ];
    }

    /**
     * Uploads wait on a disk that may not be this machine's.
     *
     * @return array<int, string>
     */
    protected function photoPaths(): array
    {
        return array_map(function (TemporaryUploadedFile $photo): string {
            $path = tempnam(sys_get_temp_dir(), 'photo');
            file_put_contents($path, $photo->get());
            app()->terminating(fn () => @unlink($path));

            return $path;
        }, $this->photos);
    }
}
