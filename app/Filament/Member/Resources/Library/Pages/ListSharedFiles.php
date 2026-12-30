<?php

namespace App\Filament\Member\Resources\Library\Pages;

use App\Filament\Member\Resources\Library\SharedFileResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSharedFiles extends ListRecords
{
    protected static string $resource = SharedFileResource::class;

    protected static ?string $title = 'Files and links I shared';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('browse')
                ->label('Browse the library')
                ->color('gray')
                ->url(route('resources.index')),
            CreateAction::make()
                ->label('Share a file or link'),
        ];
    }
}
