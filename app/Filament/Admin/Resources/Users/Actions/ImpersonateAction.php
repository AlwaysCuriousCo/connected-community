<?php

namespace App\Filament\Admin\Resources\Users\Actions;

use App\Models\User;
use App\Support\Impersonation;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;

final class ImpersonateAction
{
    public static function make(): Action
    {
        return Action::make('impersonate')
            ->icon(Heroicon::OutlinedUserCircle)
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => "Use the site as {$record->name}?")
            ->modalDescription('You see what they see. Anything you change is saved as if they did it, and may email them. Use the bar at the bottom of the page to return to your own account.')
            ->modalSubmitActionLabel('Impersonate')
            ->visible(fn (User $record): bool => (bool) auth()->user()?->canImpersonate($record))
            ->action(function (User $record, Action $action): void {
                Impersonation::start($record);

                $action->redirect(Filament::getPanel('member')->getUrl());
            });
    }
}
