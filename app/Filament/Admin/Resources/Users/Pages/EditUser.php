<?php

namespace App\Filament\Admin\Resources\Users\Pages;

use App\Enums\Role;
use App\Filament\Admin\Resources\Users\Actions\ImpersonateAction;
use App\Filament\Admin\Resources\Users\Actions\RestoreAction;
use App\Filament\Admin\Resources\Users\Actions\SuspendAction;
use App\Filament\Admin\Resources\Users\UserResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /** email_verified_at is not mass assignable, so a plain update() would silently drop it. */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->forceFill($data)->save();

        return $record;
    }

    /** The extra rights go with the role, so giving it back later does not quietly return them. */
    protected function afterSave(): void
    {
        $user = $this->getRecord()->refresh();

        if (! $user->hasRole(Role::CommunityManager)) {
            $user->syncPermissions([]);
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            ImpersonateAction::make(),
            SuspendAction::make(),
            RestoreAction::make(),
            DeleteAction::make(),
        ];
    }
}
