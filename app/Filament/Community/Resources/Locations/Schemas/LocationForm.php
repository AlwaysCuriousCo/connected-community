<?php

namespace App\Filament\Community\Resources\Locations\Schemas;

use App\Enums\LocationDetail;
use App\Enums\LocationLinkType;
use App\Models\Location;
use App\Models\User;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;

class LocationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Details')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('address')
                            ->maxLength(255),
                        Textarea::make('description')
                            ->rows(3)
                            ->maxLength(300)
                            ->columnSpanFull(),
                        TextInput::make('contact_phone')
                            ->tel()
                            ->maxLength(255),
                        TextInput::make('contact_email')
                            ->email()
                            ->maxLength(255),
                        Repeater::make('links')
                            ->label('Website and social links')
                            ->schema([
                                Select::make('type')
                                    ->options(LocationLinkType::class)
                                    ->default(LocationLinkType::Website)
                                    ->required(),
                                TextInput::make('url')
                                    ->label('URL')
                                    ->placeholder('https://')
                                    ->rule('url:http,https')
                                    ->maxLength(2048)
                                    ->required(),
                            ])
                            ->columns(2)
                            ->defaultItems(0)
                            ->maxItems(10)
                            ->addActionLabel('Add a link')
                            ->columnSpanFull(),
                        Textarea::make('notes')
                            ->helperText('For organizers. Never shown on the public site.')
                            ->columnSpanFull(),
                    ]),
                Section::make('Visibility')
                    ->columnSpan(1)
                    ->schema([
                        self::publicToggle()
                            ->live(),
                        CheckboxList::make('public_details')
                            ->label('Also show on the public page')
                            ->options(LocationDetail::class)
                            ->helperText('Anything left unchecked is seen only here, by organizers.')
                            ->visible(fn (Get $get): bool => (bool) $get('is_public')),
                        TextInput::make('slug')
                            ->label('Page address')
                            ->prefix('/locations/')
                            ->helperText('Generated from the name when left empty.')
                            ->alphaDash()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->visible(fn (Get $get): bool => (bool) $get('is_public')),
                    ]),
                Section::make('Managers')
                    ->columnSpanFull()
                    ->visible(fn (): bool => Gate::allows('manageManagers', Location::class))
                    ->schema([
                        Select::make('managers')
                            ->hiddenLabel()
                            ->multiple()
                            ->relationship('managers', 'name')
                            ->getOptionLabelFromRecordUsing(fn (User $record): string => "{$record->name} ({$record->email})")
                            ->searchable(['name', 'email'])
                            ->helperText('They can edit this location and run its events, including who is registered, and nothing else in this panel.'),
                    ]),
            ]);
    }

    public static function publicToggle(): Toggle
    {
        return Toggle::make('is_public')
            ->label('Public')
            ->helperText('On: anyone can open a page with its name, address and upcoming events. Off: only members and people with a seat see where an event is.');
    }
}
