<?php

namespace App\Filament\Community\Resources\Library\Pages;

use App\Filament\Community\Resources\Library\LibraryResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditLibraryItem extends EditRecord
{
    protected static string $resource = LibraryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            LibraryResource::openAction(),
            LibraryResource::approveAction(),
            LibraryResource::unpublishAction(),
            DeleteAction::make(),
        ];
    }
}
