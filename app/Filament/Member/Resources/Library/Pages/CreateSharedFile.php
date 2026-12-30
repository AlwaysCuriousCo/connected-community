<?php

namespace App\Filament\Member\Resources\Library\Pages;

use App\Filament\Member\Resources\Library\SharedFileResource;
use App\Models\Event;
use Filament\Resources\Pages\CreateRecord;

class CreateSharedFile extends CreateRecord
{
    protected static string $resource = SharedFileResource::class;

    protected static ?string $title = 'Share a file or link';

    protected static bool $canCreateAnother = false;

    /** Emails after an event link here with ?event=, so the event is already picked. */
    protected function afterFill(): void
    {
        $event = Event::query()->published()->find(request()->integer('event'));

        if ($event) {
            $this->form->fill([...$this->form->getRawState(), 'event_id' => $event->getKey()]);
        }
    }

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
