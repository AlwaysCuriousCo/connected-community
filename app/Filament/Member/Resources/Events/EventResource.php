<?php

namespace App\Filament\Member\Resources\Events;

use App\Filament\Member\Resources\Events\Pages\ListEvents;
use App\Models\Event;
use App\Models\Registration;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Read-only list of published events. Each one opens its public page, where
 * members register. Staff manage events in the community panel.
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
        return parent::getEloquentQuery()->published()->with([
            'location',
            'media',
            'terms',
            'registrations' => fn (HasMany $query) => $query->whereBelongsTo(auth()->user()),
        ]);
    }

    /**
     * The viewer's registration for an event from getEloquentQuery().
     */
    public static function registrationFor(Event $event): ?Registration
    {
        return $event->registrations->first();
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
