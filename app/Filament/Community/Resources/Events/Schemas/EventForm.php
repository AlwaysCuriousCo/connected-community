<?php

namespace App\Filament\Community\Resources\Events\Schemas;

use App\Enums\Feature;
use App\Enums\TaxonomySubject;
use App\Filament\Community\Resources\Credentials\CredentialResource;
use App\Filament\Community\Resources\Locations\Schemas\LocationForm;
use App\Filament\Forms\MoneyInput;
use App\Filament\Forms\PollFields;
use App\Filament\Forms\TaxonomyFields;
use App\Models\Event;
use App\Models\Group;
use App\Models\Location;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class EventForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Details')
                    ->description(fn (?Event $record): ?string => $record?->isExpected() ? 'People who signed up get an email if you change the time or place.' : null)
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')
                            ->required()
                            ->columnSpanFull(),
                        ...TaxonomyFields::for(TaxonomySubject::Events),
                        Select::make('location_id')
                            ->relationship('location', 'name', fn (Builder $query) => $query->unless(
                                auth()->user()->managesCommunity(),
                                fn (Builder $query) => $query->whereKey(auth()->user()->managedLocations->modelKeys()),
                            ))
                            ->getOptionLabelFromRecordUsing(fn (Location $record): string => $record->is_public ? $record->name : "{$record->name} (private)")
                            ->required(fn (): bool => ! auth()->user()->managesCommunity())
                            ->searchable()
                            ->preload()
                            ->createOptionForm([
                                TextInput::make('name')->required(),
                                TextInput::make('address'),
                                LocationForm::publicToggle(),
                            ])
                            ->createOptionUsing(function (array $data): int {
                                Gate::authorize('create', Location::class);

                                return Location::create($data)->getKey();
                            })
                            ->createOptionAction(fn (Action $action) => $action->visible(fn (): bool => Gate::allows('create', Location::class))),
                        DateTimePicker::make('starts_at')
                            ->required()
                            ->seconds(false),
                        DateTimePicker::make('ends_at')
                            ->seconds(false)
                            ->after('starts_at'),
                        Select::make('presenter_id')
                            ->label('Presenter')
                            ->relationship('presenter', 'name', fn (Builder $query, ?Event $record) => $query->where(fn (Builder $query) => $query
                                ->where(fn (Builder $query) => $query->reachable()
                                    // As with registering people: only staff see every account.
                                    ->unless(auth()->user()->managesCommunity(), fn (Builder $query) => $query->inDirectory()))
                                ->orWhere($query->qualifyColumn('id'), $record?->presenter_id)))
                            ->searchable()
                            ->helperText('Optional. Their name shows on the event page.'),
                        Select::make('group_id')
                            ->label('Group')
                            ->relationship('group', 'name')
                            ->searchable()
                            ->preload()
                            ->visible(fn (): bool => Feature::Groups->enabled() && auth()->user()->managesCommunity() && Group::query()->exists())
                            ->helperText('Optional. It also shows on the group\'s page. Who can see the event stays the same, also for a private group.'),
                        Textarea::make('summary')
                            ->rows(2)
                            ->columnSpanFull(),
                        RichEditor::make('body')
                            ->columnSpanFull(),
                        SpatieMediaLibraryFileUpload::make('cover')
                            ->collection('cover')
                            ->image()
                            ->columnSpanFull(),
                    ]),
                Section::make('Registration')
                    ->columnSpan(1)
                    ->schema([
                        Toggle::make('registration_open')
                            ->default(true)
                            ->helperText('Turn on for monthly meetings too: only people who register get a reminder email. Off means drop-in.'),
                        TextInput::make('capacity')
                            ->numeric()
                            ->minValue(1)
                            ->helperText('Leave empty for unlimited. Full events take a waitlist, and adding seats moves people up from it.'),
                        MoneyInput::make('price_cents')
                            ->label('Price')
                            ->default(0)
                            ->required(),
                        Toggle::make('members_only'),
                        Toggle::make('requires_safety_class')
                            ->helperText('Only people with a current safety class on record can register.')
                            ->hintAction(
                                Action::make('credentials')
                                    ->label('View records')
                                    ->url(fn (): string => CredentialResource::getUrl())
                                    ->visible(fn (): bool => CredentialResource::canAccess())
                                    ->openUrlInNewTab(),
                            ),
                        TextInput::make('stream_url')
                            ->label('Live stream URL')
                            ->url(),
                        DateTimePicker::make('published_at')
                            ->seconds(false)
                            ->helperText('Hidden from the public site until this time. Empty = draft. To call off an event, use "Cancel event" instead, so people are told.'),
                        TextInput::make('slug')
                            ->helperText('Generated from the title and date when left empty.')
                            ->notIn(Event::RESERVED_SLUGS)
                            ->unique(ignoreRecord: true),
                    ]),
                PollFields::section()->columnSpan(2),
            ]);
    }
}
