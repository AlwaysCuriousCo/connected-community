<?php

namespace App\Filament\Member\Resources\Directory\Pages;

use App\Filament\Member\Resources\Directory\DirectoryResource;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;

class ListDirectory extends ListRecords
{
    protected static string $resource = DirectoryResource::class;

    protected static ?string $title = 'Member directory';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('editListing')
                ->label(fn (): string => auth()->user()->directory_visible ? 'Edit my listing' : 'Add me to the directory')
                ->url(Filament::getProfileUrl()),
        ];
    }
}
