<?php

namespace App\Filament\Admin\Resources\Users\Actions;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

final class RestoreAction
{
    public static function make(): Action
    {
        return Action::make('restore')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => "Restore {$record->name}?")
            ->modalDescription('They can sign in and register for events again.')
            ->modalSubmitActionLabel('Restore')
            ->visible(fn (User $record): bool => $record->isSuspended() && (bool) auth()->user()?->canSuspend($record))
            ->action(fn (User $record) => $record->reinstate())
            ->successNotificationTitle('Member restored');
    }
}
