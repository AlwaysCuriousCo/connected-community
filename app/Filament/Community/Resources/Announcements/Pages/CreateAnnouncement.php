<?php

namespace App\Filament\Community\Resources\Announcements\Pages;

use App\Enums\AnnouncementType;
use App\Filament\Community\Resources\Announcements\AnnouncementResource;
use App\Filament\Community\Resources\Announcements\Schemas\AnnouncementForm;
use Filament\Resources\Pages\CreateRecord;

class CreateAnnouncement extends CreateRecord
{
    protected static string $resource = AnnouncementResource::class;

    /** The item and who it is for are saved together, so it is never briefly visible to everyone. */
    protected ?bool $hasDatabaseTransactions = true;

    /** "Send a message" opens the same form, set up for writing to members now. */
    protected function afterFill(): void
    {
        if (request()->boolean('message')) {
            $this->form->fill([
                ...$this->form->getRawState(),
                'type' => AnnouncementType::Message,
                'is_public' => false,
                'everyone' => true,
                'email_members' => true,
                'published_at' => now(),
            ]);
        }
    }

    protected function afterCreate(): void
    {
        AnnouncementForm::saveLists($this->getRecord(), $this->data);
    }
}
