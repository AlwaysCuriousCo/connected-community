<?php

namespace App\Filament\Forms;

use App\Models\Concerns\HasPhotos;
use App\Models\LibraryItem;
use App\Models\User;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Photos of a member's work, for their profile. They are kept the way post
 * photos are: private, smaller, and without the place they were taken.
 *
 * @see HasPhotos
 */
final class GalleryUpload
{
    public static function make(): SpatieMediaLibraryFileUpload
    {
        return SpatieMediaLibraryFileUpload::make('photos')
            ->label('Photos of your work')
            ->helperText('Up to '.User::MAX_GALLERY_PHOTOS.'. The first one is the cover of your card. Drag to change the order.')
            ->collection('photos')
            ->multiple()
            ->maxFiles(User::MAX_GALLERY_PHOTOS)
            ->maxSize(15360)
            ->image()
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->rule('dimensions:max_width='.User::MAX_PHOTO_PIXELS.',max_height='.User::MAX_PHOTO_PIXELS)
            ->validationMessages(['dimensions' => 'That photo is too large. Please choose one under '.User::MAX_PHOTO_PIXELS.' pixels wide.'])
            ->reorderable()
            ->appendFiles()
            ->panelLayout('grid')
            ->visible(fn (): bool => LibraryItem::acceptsFiles())
            ->getUploadedFileUsing(function (User $record, string $file): ?array {
                $photo = $record->getMedia('photos')->firstWhere('uuid', $file);

                return $photo === null ? null : [
                    'name' => $photo->file_name,
                    'size' => $photo->size,
                    'type' => $photo->mime_type,
                    'url' => route('members.photo', [$record, $photo->id, 'small' => 1]),
                ];
            })
            ->saveUploadedFileUsing(function (User $record, TemporaryUploadedFile $file): string {
                // Uploads wait on a disk that may not be this machine's.
                $path = tempnam(sys_get_temp_dir(), 'photo');

                try {
                    file_put_contents($path, $file->get());

                    return $record->addPhoto($path)->uuid;
                } finally {
                    @unlink($path);
                }
            });
    }
}
