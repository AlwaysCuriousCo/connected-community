<?php

namespace App\Filament\Community\Resources\Events\RelationManagers;

use App\Models\Registration;
use App\Models\User;
use App\States\Registration\Attended;
use App\States\Registration\Cancelled;
use App\States\Registration\Confirmed;
use App\States\Registration\Maybe;
use App\States\Registration\Waitlisted;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class RegistrationsRelationManager extends RelationManager
{
    protected static string $relationship = 'registrations';

    public function mount(): void
    {
        Gate::authorize('update', $this->getOwnerRecord());

        parent::mount();
    }

    /** Recheck on every action: the page may have been open since before they lost the location. */
    public function hydrate(): void
    {
        Gate::authorize('update', $this->getOwnerRecord());
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at')
            ->columns([
                TextColumn::make('user.name')
                    ->searchable()
                    ->description(fn (Registration $record): string => $record->user->email),
                TextColumn::make('state')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state->label())
                    ->color(fn ($state): string => match ($state::class) {
                        Confirmed::class, Attended::class => 'success',
                        Waitlisted::class, Maybe::class => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('created_at')
                    ->label('Registered')
                    ->since(),
                TextColumn::make('paid_at')
                    ->label('Paid')
                    ->date()
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('state')
                    ->options([
                        Confirmed::$name => 'Confirmed',
                        Waitlisted::$name => 'Waitlisted',
                        Maybe::$name => 'Maybe',
                        Attended::$name => 'Attended',
                        Cancelled::$name => 'Cancelled',
                    ])
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'], fn ($query, $state) => $query->where('state', $state))),
            ])
            ->headerActions([
                Action::make('register')
                    ->label('Register a member')
                    ->schema([
                        Select::make('user_id')
                            ->label('Member')
                            ->options(fn (): array => User::query()
                                // Only staff see every account; others pick from people who chose to be listed.
                                ->unless(auth()->user()->managesCommunity(), fn (Builder $query) => $query->inDirectory())
                                ->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        try {
                            $this->getOwnerRecord()->register(User::findOrFail($data['user_id']));
                        } catch (DomainException $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();
                        }
                    }),
            ])
            ->recordActions([
                Action::make('attended')
                    ->icon('heroicon-o-check')
                    ->visible(fn (Registration $record): bool => $record->state->canTransitionTo(Attended::class))
                    ->action(fn (Registration $record) => $record->state->transitionTo(Attended::class)),
                Action::make('paid')
                    ->label('Mark paid')
                    ->icon('heroicon-o-banknotes')
                    ->visible(fn (Registration $record): bool => $record->paid_at === null && $this->getOwnerRecord()->price_cents > 0)
                    ->action(fn (Registration $record) => $record->update(['paid_at' => now()])),
                Action::make('cancel')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Registration $record): bool => $record->state->canTransitionTo(Cancelled::class))
                    ->action(fn (Registration $record) => $record->cancel()),
            ]);
    }
}
