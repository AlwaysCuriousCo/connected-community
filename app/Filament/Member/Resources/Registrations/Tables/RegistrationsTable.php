<?php

namespace App\Filament\Member\Resources\Registrations\Tables;

use App\Models\Registration;
use App\States\Registration\Attended;
use App\States\Registration\Cancelled;
use App\States\Registration\Confirmed;
use App\States\Registration\Maybe;
use App\States\Registration\Waitlisted;
use App\Support\EventTimes;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RegistrationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->join('events', 'events.id', '=', 'registrations.event_id')
                ->select('registrations.*')
                ->orderBy('events.starts_at'))
            ->stackedOnMobile()
            ->columns([
                TextColumn::make('event.title')
                    ->label('Event')
                    ->wrap()
                    ->description(fn (Registration $record): ?string => $record->event->locationVisibleTo(auth()->user()) ? $record->event->location->name : null),
                TextColumn::make('event.starts_at')
                    ->label('When')
                    ->state(fn (Registration $record): string => EventTimes::for($record->event, auth()->user())->short()),
                TextColumn::make('state')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn ($state, Registration $record): string => $record->event->isCancelled() ? 'Event cancelled' : $state->label())
                    ->color(fn ($state, Registration $record): string => $record->event->isCancelled() ? 'danger' : match ($state::class) {
                        Confirmed::class, Attended::class => 'success',
                        Waitlisted::class, Maybe::class => 'warning',
                        default => 'gray',
                    }),
            ])
            ->filters([
                Filter::make('upcoming')
                    ->query(fn (Builder $query) => $query->where('events.starts_at', '>=', now()))
                    ->default(),
                SelectFilter::make('state')
                    ->label('Status')
                    ->options([
                        Confirmed::$name => 'Confirmed',
                        Waitlisted::$name => 'Waitlisted',
                        Maybe::$name => 'Maybe',
                        Attended::$name => 'Attended',
                        Cancelled::$name => 'Cancelled',
                    ])
                    ->multiple()
                    ->default([Confirmed::$name]),
            ])
            ->recordActions([
                Action::make('view')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Registration $record): string => route('events.show', $record->event)),
                Action::make('cancel')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Registration $record): bool => $record->state->canTransitionTo(Cancelled::class) && $record->event->isExpected())
                    ->action(fn (Registration $record) => $record->cancel()),
            ])
            ->emptyStateHeading('No registrations to show')
            ->emptyStateDescription('Change the filters to see past, waitlisted or cancelled ones, or find something new on the events page.');
    }
}
