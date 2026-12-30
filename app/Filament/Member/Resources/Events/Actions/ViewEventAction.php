<?php

namespace App\Filament\Member\Resources\Events\Actions;

use App\Filament\Member\Resources\Events\EventResource;
use App\Models\Event;
use App\States\Registration\Attended;
use App\States\Registration\Cancelled;
use App\States\Registration\Confirmed;
use App\States\Registration\Maybe;
use App\States\Registration\Waitlisted;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

/**
 * An event's details in a popup, with the buttons to sign up or cancel.
 * Conversations, files and who is going stay on the event's full page.
 */
class ViewEventAction
{
    public const NAME = 'details';

    public static function make(string $name = self::NAME): Action
    {
        return Action::make($name)
            ->label('Details')
            ->modalHeading(fn (Event $record): string => $record->title)
            ->modalContent(fn (Event $record) => view('filament.member.events.details', ['event' => $record]))
            ->modalWidth(Width::TwoExtraLarge)
            ->modalAutofocus(false)
            ->modalSubmitAction(false)
            ->modalCancelAction(false)
            ->extraModalFooterActions([
                RegisterAction::make(),
                RegisterAction::confirm(),
                RegisterAction::maybe(),
                self::cancel(),
                Action::make('page')
                    ->label('Open full page')
                    ->color('gray')
                    ->link()
                    ->url(fn (Event $record): string => route('events.show', $record)),
            ]);
    }

    /**
     * The same popup behind an icon that says where the member stands, for
     * events they cannot register for with one click.
     */
    public static function status(): Action
    {
        return self::make('status')
            ->iconButton()
            ->label(fn (Event $record): ?string => self::describe($record)[0] ?? null)
            ->tooltip(fn (Event $record): ?string => self::describe($record)[0] ?? null)
            ->icon(fn (Event $record): ?Heroicon => self::describe($record)[1] ?? null)
            ->color(fn (Event $record): ?string => self::describe($record)[2] ?? null)
            ->visible(fn (Event $record): bool => self::describe($record) !== null);
    }

    /**
     * @return array{string, Heroicon, string}|null
     */
    private static function describe(Event $event): ?array
    {
        if ($event->isCancelled()) {
            return ['Event cancelled', Heroicon::OutlinedXCircle, 'danger'];
        }

        if ($state = EventResource::statusFor($event)) {
            return match ($state::class) {
                Confirmed::class => [$event->isDropIn() ? "You're going" : "You're registered", Heroicon::CheckCircle, 'success'],
                Attended::class => ['You attended', Heroicon::CheckCircle, 'success'],
                Waitlisted::class => ["You're on the waitlist", Heroicon::Clock, 'warning'],
                Maybe::class => ['You might come', Heroicon::QuestionMarkCircle, 'warning'],
            };
        }

        // Nothing to sign up for, so nothing is locked.
        if ($event->isDropIn()) {
            return null;
        }

        $reason = $event->ineligibilityReason(auth()->user());

        return $reason === null ? null : [$reason, Heroicon::OutlinedLockClosed, 'gray'];
    }

    private static function cancel(): Action
    {
        return Action::make('cancel')
            ->label(fn (Event $record): string => match (true) {
                $record->isDropIn() => "I can't make it",
                (bool) EventResource::statusFor($record)?->equals(Waitlisted::class) => 'Leave the waitlist',
                default => 'Cancel registration',
            })
            ->color('danger')
            ->outlined()
            ->requiresConfirmation()
            ->cancelParentActions()
            ->visible(fn (Event $record): bool => (bool) EventResource::statusFor($record)?->canTransitionTo(Cancelled::class) && $record->isExpected())
            ->action(function (Event $record): void {
                EventResource::registrationFor($record)?->cancel();

                Notification::make()->success()->title("You're no longer signed up for {$record->title}")->send();
            });
    }
}
