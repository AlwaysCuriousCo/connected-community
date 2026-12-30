<?php

namespace App\Filament\Member\Resources\Events;

use App\Filament\Member\Resources\Events\Pages\ListEvents;
use App\Models\Event;
use App\Models\Registration;
use App\States\Registration\Attended;
use App\States\Registration\Cancelled;
use App\States\Registration\Confirmed;
use App\States\Registration\Maybe;
use App\States\Registration\RegistrationState;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Published events, to register for from the list or from a popup with the
 * details. Staff manage events in the community panel.
 */
class EventResource extends Resource
{
    protected static ?string $model = Event::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static bool $shouldSkipAuthorization = true;

    /**
     * Only the viewer's own registration is loaded with each event.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->published()
            ->with([
                'location',
                'media',
                'terms',
                'registrations' => fn (HasMany $query) => $query->whereBelongsTo(auth()->user()),
            ])
            ->withCount([
                'registrations as seats_taken_count' => fn (Builder $query) => $query->whereState('state', [Confirmed::class, Attended::class]),
                'registrations as waiting_count' => fn (Builder $query) => $query->waitingInLine(),
            ]);
    }

    /**
     * The viewer's registration for an event from getEloquentQuery().
     */
    public static function registrationFor(Event $event): ?Registration
    {
        return $event->registrations->first();
    }

    /**
     * Where the viewer stands with an event from getEloquentQuery(), or null
     * when they are not signed up. "Maybe" only counts for a drop-in event:
     * once the event takes registrations, that person still has to register.
     */
    public static function statusFor(Event $event): ?RegistrationState
    {
        $state = self::registrationFor($event)?->state;

        return match (true) {
            $state === null, $state->equals(Cancelled::class) => null,
            $state->equals(Maybe::class) && ! $event->isDropIn() => null,
            default => $state,
        };
    }

    /**
     * Event::hasSeatForNewcomer() from the counts getEloquentQuery() loads,
     * so a list does not count seats event by event.
     */
    public static function hasSeat(Event $event): bool
    {
        return $event->capacity === null || $event->capacity - $event->seats_taken_count > $event->waiting_count;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEvents::route('/'),
        ];
    }
}
