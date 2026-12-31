<?php

namespace App\Filament\Community\Resources\Events\RelationManagers;

use App\Enums\Feature;
use App\Models\HelpOffer;
use App\Models\HelpSlot;
use App\Models\User;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * What an event needs, and who takes care of it.
 */
class HelpSlotsRelationManager extends RelationManager
{
    protected static string $relationship = 'helpSlots';

    protected static ?string $title = 'Help wanted';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Feature::HelpWanted->enabled();
    }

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

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('title')
                ->label('What do you need?')
                ->placeholder('Set-up crew')
                ->required()
                ->maxLength(120),
            Textarea::make('note')
                ->label('What should they know?')
                ->placeholder('Come at 6 PM to put out chairs and the projector.')
                ->rows(2)
                ->maxLength(500),
            TextInput::make('needed')
                ->label('How many people?')
                ->numeric()
                ->integer()
                ->minValue(1)
                ->maxValue(100)
                ->default(1)
                ->required(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel('job')
            ->recordTitleAttribute('title')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('offers.user'))
            ->reorderable('sort_order')
            ->paginated(false)
            ->columns([
                TextColumn::make('title')
                    ->label('Job')
                    ->description(fn (HelpSlot $record): ?string => $record->note)
                    ->wrap(),
                TextColumn::make('filled')
                    ->label('Filled')
                    ->badge()
                    ->state(fn (HelpSlot $record): string => "{$record->offers->count()} of {$record->needed}")
                    ->color(fn (HelpSlot $record): string => $record->isFull() ? 'success' : 'warning'),
                TextColumn::make('helpers')
                    ->state(fn (HelpSlot $record): array => $record->offers->map(fn (HelpOffer $offer): string => $offer->user->name)->all())
                    ->listWithLineBreaks()
                    ->placeholder('Nobody yet'),
            ])
            ->emptyStateHeading('Nothing asked for yet')
            ->emptyStateDescription('List what the event needs. Members take something on from the event page and are reminded two days before.')
            ->headerActions([
                CreateAction::make()
                    ->label('Ask for something')
                    ->modalHeading('Ask for something')
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'sort_order' => 1 + (int) $this->getOwnerRecord()->helpSlots()->max('sort_order')]),
            ])
            ->recordActions([
                Action::make('addHelper')
                    ->label('Add someone')
                    ->icon(Heroicon::OutlinedUserPlus)
                    ->visible(fn (HelpSlot $record): bool => ! $record->isFull())
                    ->modalDescription('For somebody who already told you they would. They get an email about it.')
                    ->schema([
                        Select::make('user_id')
                            ->label('Member')
                            ->options(fn (HelpSlot $record): array => User::query()
                                ->reachable()
                                // Only staff see every account; others pick from people who chose to be listed.
                                ->unless(auth()->user()->managesCommunity(), fn (Builder $query) => $query->inDirectory())
                                ->whereNotIn('id', $record->offers->pluck('user_id'))
                                ->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (HelpSlot $record, array $data): void {
                        try {
                            $record->assign(User::findOrFail($data['user_id']));
                        } catch (DomainException) {
                            Notification::make()->danger()->title('Somebody just took this one.')->send();
                        }
                    }),
                Action::make('removeHelper')
                    ->label('Remove someone')
                    ->icon(Heroicon::OutlinedUserMinus)
                    ->color('gray')
                    ->visible(fn (HelpSlot $record): bool => $record->offers->isNotEmpty())
                    ->modalDescription('They are not told, so let them know yourself.')
                    ->schema([
                        Select::make('user_id')
                            ->label('Member')
                            ->options(fn (HelpSlot $record): array => $record->offers->pluck('user.name', 'user_id')->all())
                            ->required(),
                    ])
                    ->action(fn (HelpSlot $record, array $data) => $record->release(User::findOrFail($data['user_id']))),
                EditAction::make()->modalHeading('Edit'),
                // Not under somebody who counts on it.
                DeleteAction::make()->visible(fn (HelpSlot $record): bool => $record->offers->isEmpty()),
            ]);
    }
}
