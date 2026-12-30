<?php

namespace App\Filament\Community\Resources\Events\Tables;

use App\Enums\TaxonomySubject;
use App\Filament\Community\Resources\Events\EventResource;
use App\Filament\Tables\TaxonomyTable;
use App\Models\Event;
use App\States\Registration\Attended;
use App\States\Registration\Confirmed;
use App\States\Registration\Waitlisted;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;

class EventsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('terms')->withCount([
                'registrations as seats_taken' => fn (Builder $query) => $query->whereState('state', [Confirmed::class, Attended::class]),
                'registrations as waitlisted' => fn (Builder $query) => $query->whereState('state', Waitlisted::class),
            ]))
            ->defaultSort('starts_at', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->searchable()
                    ->description(fn ($record): ?string => $record->location?->name),
                ...TaxonomyTable::columns(TaxonomySubject::Events),
                TextColumn::make('starts_at')
                    ->dateTime('M j, Y g:i A')
                    ->sortable(),
                TextColumn::make('seats_taken')
                    ->label('Seats')
                    ->formatStateUsing(fn ($state, $record): string => $record->capacity ? "{$state} / {$record->capacity}" : (string) $state),
                TextColumn::make('waitlisted')
                    ->badge()
                    ->color('warning')
                    ->toggleable(),
                TextColumn::make('price_cents')
                    ->label('Price')
                    ->money('USD', divideBy: 100),
                IconColumn::make('members_only')
                    ->boolean()
                    ->toggleable(),
                TextColumn::make('published_at')
                    ->label('Published')
                    ->dateTime('M j, Y')
                    ->placeholder('Draft')
                    ->sortable(),
                TextColumn::make('cancelled_at')
                    ->label('Cancelled')
                    ->date('M j, Y')
                    ->color('danger')
                    ->toggleable(),
            ])
            ->filters([
                ...TaxonomyTable::filters(TaxonomySubject::Events),
                Filter::make('upcoming')
                    ->query(fn (Builder $query) => $query->where('starts_at', '>=', now()))
                    ->default(),
            ])
            ->recordActions([
                Action::make('view')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn ($record): string => route('events.show', $record))
                    ->openUrlInNewTab()
                    ->visible(fn ($record): bool => (bool) $record->published_at),
                Action::make('duplicate')
                    ->icon(Heroicon::OutlinedSquare2Stack)
                    ->modalDescription('Copies everything except who signed up. The copy stays a draft until you publish it.')
                    ->modalSubmitActionLabel('Create draft')
                    ->modalWidth('md')
                    ->fillForm(fn (Event $record): array => [
                        'title' => $record->title,
                        'starts_at' => $record->nextMonthlyDate(),
                    ])
                    ->schema([
                        TextInput::make('title')
                            ->required(),
                        DateTimePicker::make('starts_at')
                            ->required()
                            ->seconds(false)
                            ->helperText('Suggested from the same weekday next month.'),
                    ])
                    ->action(function (Event $record, array $data): void {
                        $copy = $record->duplicate(Date::parse($data['starts_at']), $data['title']);

                        Notification::make()
                            ->success()
                            ->title('Draft created for '.$copy->starts_at->format('l, F j, Y'))
                            ->actions([
                                Action::make('edit')
                                    ->label('Open draft')
                                    ->url(EventResource::getUrl('edit', ['record' => $copy])),
                            ])
                            ->send();
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorizeIndividualRecords(fn (Event $record): bool => $record->canBeDeleted())
                        ->modalDescription('Events that people are signed up for are kept. To call one off, open it and use "Cancel event", which tells them.'),
                ]),
            ]);
    }
}
