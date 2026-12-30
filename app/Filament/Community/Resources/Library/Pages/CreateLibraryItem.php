<?php

namespace App\Filament\Community\Resources\Library\Pages;

use App\Filament\Community\Resources\Library\LibraryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateLibraryItem extends CreateRecord
{
    protected static string $resource = LibraryResource::class;

    /** Managers are the reviewers, so what they add needs no review. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'submitted_by' => auth()->id(), 'approved_at' => now()];
    }
}
