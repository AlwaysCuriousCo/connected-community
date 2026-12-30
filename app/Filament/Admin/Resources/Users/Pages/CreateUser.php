<?php

namespace App\Filament\Admin\Resources\Users\Pages;

use App\Filament\Admin\Resources\Users\Actions\SendInvitationAction;
use App\Filament\Admin\Resources\Users\UserResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Str;

/**
 * Inviting someone: staff never choose or see their password.
 */
class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected static ?string $title = 'Invite user';

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'password' => Str::password(40)];
    }

    /** Sent by getCreatedNotification() rather than here so it runs after the account is committed. */
    protected function getCreatedNotification(): ?Notification
    {
        SendInvitationAction::send($this->getRecord());

        return null;
    }
}
