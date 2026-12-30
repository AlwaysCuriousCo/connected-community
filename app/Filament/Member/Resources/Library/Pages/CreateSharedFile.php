<?php

namespace App\Filament\Member\Resources\Library\Pages;

use App\Filament\Member\Resources\Library\SharedFileResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSharedFile extends CreateRecord
{
    protected static string $resource = SharedFileResource::class;

    protected static ?string $title = 'Share a file or link';

    protected static bool $canCreateAnother = false;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'submitted_by' => auth()->id()];
    }

    protected function getRedirectUrl(): string
    {
        return SharedFileResource::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): string
    {
        return 'Thanks! A community manager will review it soon.';
    }
}
