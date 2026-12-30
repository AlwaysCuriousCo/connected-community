<?php

namespace App\Filament\Admin\Resources\Users\Pages;

use App\Filament\Admin\Resources\Users\Actions\ImpersonateAction;
use App\Filament\Admin\Resources\Users\Actions\RestoreAction;
use App\Filament\Admin\Resources\Users\Actions\SendInvitationAction;
use App\Filament\Admin\Resources\Users\Actions\SuspendAction;
use App\Filament\Admin\Resources\Users\UserResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            ActionGroup::make([
                SendInvitationAction::make(),
                ImpersonateAction::make(),
                SuspendAction::make(),
                RestoreAction::make(),
                DeleteAction::make(),
            ]),
        ];
    }
}
