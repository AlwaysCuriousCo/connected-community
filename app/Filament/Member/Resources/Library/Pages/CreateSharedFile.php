<?php

namespace App\Filament\Member\Resources\Library\Pages;

use App\Enums\Feature;
use App\Filament\Member\Resources\Library\SharedFileResource;
use App\Models\Event;
use App\Models\Group;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Builder;

class CreateSharedFile extends CreateRecord
{
    protected static string $resource = SharedFileResource::class;

    protected static ?string $title = 'Share a file or link';

    protected static bool $canCreateAnother = false;

    /** Emails after an event link here with ?event=, and groups with ?group=, so that is already picked. */
    protected function afterFill(): void
    {
        $event = Event::query()->published()->find(request()->integer('event'));

        $group = Feature::Groups->enabled() ? Group::query()->whereHas('members', fn (Builder $query) => $query->whereKey(auth()->user()))->find(request()->integer('group')) : null;

        if ($event || $group) {
            $this->form->fill([...$this->form->getRawState(), 'event_id' => $event?->getKey(), 'group_id' => $group?->getKey()]);
        }
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // A private group is not the library: people there need no organizer to share a cut list.
        $isForPrivateGroup = auth()->user()->isTrusted() && Group::query()->whereKey($data['group_id'] ?? null)->where('is_private', true)->exists();

        return [...$data, 'submitted_by' => auth()->id(), 'approved_at' => $isForPrivateGroup ? now() : null];
    }

    protected function getRedirectUrl(): string
    {
        return $this->record->isApproved() ? route('groups.show', $this->record->group) : SharedFileResource::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): string
    {
        return $this->record->isApproved() ? 'Shared with the group.' : 'Thanks! A community manager will review it soon.';
    }
}
