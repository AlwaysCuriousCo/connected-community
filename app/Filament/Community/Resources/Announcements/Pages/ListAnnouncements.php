<?php

namespace App\Filament\Community\Resources\Announcements\Pages;

use App\Filament\Community\Resources\Announcements\AnnouncementResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListAnnouncements extends ListRecords
{
    protected static string $resource = AnnouncementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('message')
                ->label('Send a message')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->url(AnnouncementResource::getUrl('create', ['message' => 1])),
            CreateAction::make()
                ->label('New news item')
                ->color('gray'),
        ];
    }
}
