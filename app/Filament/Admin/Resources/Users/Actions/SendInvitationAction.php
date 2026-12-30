<?php

namespace App\Filament\Admin\Resources\Users\Actions;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Password;
use Throwable;

/**
 * "Resend invitation", for people who have not confirmed their account yet.
 */
class SendInvitationAction
{
    public static function make(): Action
    {
        return Action::make('sendInvitation')
            ->label('Resend invitation')
            ->icon('heroicon-o-envelope')
            ->requiresConfirmation()
            ->modalDescription(fn (User $record): string => "Email {$record->email} a new link to choose their password. Earlier links stop working.")
            ->visible(fn (User $record): bool => ! $record->hasVerifiedEmail() && ! $record->isSuspended() && (bool) auth()->user()?->managesMembers())
            ->action(fn (User $record) => self::send($record));
    }

    /**
     * Send the invitation and tell whoever is signed in how it went.
     */
    public static function send(User $user): void
    {
        try {
            $status = $user->sendInvitation();
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->danger()
                ->title('The invitation could not be sent')
                ->body('The account exists. Check the mail settings, then choose "Resend invitation".')
                ->persistent()
                ->send();

            return;
        }

        $status === Password::RESET_THROTTLED
            ? Notification::make()->warning()->title('An invitation was just sent')->body('Wait a minute before sending another.')->send()
            : Notification::make()->success()->title("Invitation sent to {$user->email}")->send();
    }
}
