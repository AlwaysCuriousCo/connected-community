<?php

namespace App\Filament\Community\Resources\Members\Pages;

use App\Filament\Admin\Resources\Users\Actions\RestoreAction;
use App\Filament\Admin\Resources\Users\Actions\SendInvitationAction;
use App\Filament\Admin\Resources\Users\Actions\SuspendAction;
use App\Filament\Community\Resources\Members\MemberResource;
use Filament\Resources\Pages\ViewRecord;

class ViewMember extends ViewRecord
{
    protected static string $resource = MemberResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->name;
    }

    /** Each action checks for itself who may use it, and on whom. */
    protected function getHeaderActions(): array
    {
        return [
            SendInvitationAction::make(),
            SuspendAction::make(),
            RestoreAction::make(),
        ];
    }
}
