<?php

namespace App\Filament\Community\Resources\Announcements\Pages;

use App\Filament\Community\Resources\Announcements\AnnouncementResource;
use App\Filament\Community\Resources\Announcements\Schemas\AnnouncementForm;
use App\Models\Announcement;
use App\Notifications\NewsPreview;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification as FilamentNotification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Notification;

class EditAnnouncement extends EditRecord
{
    protected static string $resource = AnnouncementResource::class;

    /** The item and who it is for are saved together, so it is never briefly visible to everyone. */
    protected ?bool $hasDatabaseTransactions = true;

    protected function afterSave(): void
    {
        AnnouncementForm::saveLists($this->getRecord(), $this->data);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')
                ->label('Send me a preview')
                ->icon(Heroicon::OutlinedEnvelope)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Emails you the last saved version, the way members will get it.')
                ->action(function (Announcement $record): void {
                    Notification::sendNow(auth()->user(), new NewsPreview($record));
                    FilamentNotification::make()->success()->title('Preview sent to '.auth()->user()->email)->send();
                }),
            DeleteAction::make(),
        ];
    }
}
