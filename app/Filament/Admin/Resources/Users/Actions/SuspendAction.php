<?php

namespace App\Filament\Admin\Resources\Users\Actions;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

final class SuspendAction
{
    public static function make(): Action
    {
        return Action::make('suspend')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => "Suspend {$record->name}?")
            ->modalDescription('They are signed out and cannot sign in or register for events. Their registrations, memberships and safety records are kept, and you can restore them at any time.')
            ->modalSubmitActionLabel('Suspend')
            // Suspending yourself would lock you out of the only screen that undoes it.
            ->visible(fn (User $record): bool => ! $record->isSuspended() && ! $record->is(auth()->user()))
            ->action(fn (User $record) => $record->suspend())
            ->successNotificationTitle('Member suspended');
    }
}
