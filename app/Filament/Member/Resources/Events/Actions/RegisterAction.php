<?php

namespace App\Filament\Member\Resources\Events\Actions;

use App\Filament\Member\Resources\Events\EventResource;
use App\Models\Event;
use App\Models\Registration;
use App\States\Registration\Maybe;
use App\States\Registration\Waitlisted;
use Closure;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * One click to register, join the waitlist or, for a drop-in event, say you
 * are going. Hidden from anyone who cannot, or already did. From the popup it
 * also closes the popup, so the events behind it are up to date.
 */
class RegisterAction
{
    public static function make(): Action
    {
        return Action::make('register')
            ->label(fn (Event $record): string => match (true) {
                $record->asksWhoIsGoing() => "I'm going",
                EventResource::hasSeat($record) => 'Register',
                default => 'Join the waitlist',
            })
            ->tooltip(fn (Action $action): ?string => $action->isIconButton() ? $action->getLabel() : null)
            ->icon(Heroicon::OutlinedPlusCircle)
            ->cancelParentActions()
            ->visible(fn (Event $record): bool => EventResource::statusFor($record) === null && self::isOpen($record))
            ->action(fn (Event $record) => self::attempt($record, fn (): Registration => $record->asksWhoIsGoing()
                ? $record->rsvp(auth()->user())
                : $record->register(auth()->user())));
    }

    /**
     * "I might come", for a drop-in event.
     */
    public static function maybe(): Action
    {
        return Action::make('maybe')
            ->label('Maybe')
            ->color('gray')
            ->cancelParentActions()
            ->visible(fn (Event $record): bool => EventResource::statusFor($record) === null && $record->asksWhoIsGoing() && self::isOpen($record))
            ->action(fn (Event $record) => self::attempt($record, fn (): Registration => $record->rsvp(auth()->user(), maybe: true)));
    }

    /**
     * From "Maybe" to going.
     */
    public static function confirm(): Action
    {
        return self::make()
            ->name('confirm')
            ->visible(fn (Event $record): bool => (bool) EventResource::statusFor($record)?->equals(Maybe::class) && $record->asksWhoIsGoing() && self::isOpen($record));
    }

    private static function isOpen(Event $event): bool
    {
        $user = auth()->user();

        return $event->asksWhoIsGoing()
            ? $event->isExpected() && ! $user->isSuspended() && $event->detailsVisibleTo($user)
            : $event->ineligibilityReason($user) === null;
    }

    /**
     * @param  Closure(): Registration  $signUp
     */
    private static function attempt(Event $event, Closure $signUp): void
    {
        try {
            $registration = $signUp();
        } catch (DomainException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        Notification::make()
            ->success()
            ->title(match (true) {
                $registration->state->equals(Waitlisted::class) => "You're on the waitlist for {$event->title}",
                $registration->state->equals(Maybe::class) => "You might come to {$event->title}",
                $event->isDropIn() => "You're going to {$event->title}",
                default => "You're registered for {$event->title}",
            })
            ->body(match (true) {
                $registration->state->equals(Waitlisted::class) => "We'll email you if a seat opens.",
                $registration->state->holdsSeat() && $event->price_cents > 0 && ! $registration->paid_at => "Payment of {$event->priceLabel()} is due before the event.",
                default => null,
            })
            ->send();
    }
}
