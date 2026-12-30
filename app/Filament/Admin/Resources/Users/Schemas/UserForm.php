<?php

namespace App\Filament\Admin\Resources\Users\Schemas;

use App\Enums\TaxonomySubject;
use App\Filament\Forms\TaxonomyFields;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Account')
                    ->description(fn (string $operation): ?string => $operation === 'create' ? 'They get an email with a link to choose their own password.' : null)
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->required(),
                        TextInput::make('email')
                            ->label('Email address')
                            ->email()
                            ->required()
                            ->unique(ignoreRecord: true),
                        TextInput::make('password')
                            ->password()
                            ->revealable()
                            ->hiddenOn('create')
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->helperText('Leave empty to keep the current password.'),
                        DateTimePicker::make('email_verified_at')
                            ->label('Email verified')
                            ->hiddenOn('create'),
                        Select::make('roles')
                            ->relationship('roles', 'name')
                            ->getOptionLabelFromRecordUsing(fn ($record): string => Str::headline($record->name))
                            ->multiple()
                            ->preload()
                            ->helperText('Staff roles only. Members need no role.')
                            ->columnSpanFull(),
                    ]),
                Section::make('Profile')
                    ->columnSpan(1)
                    ->schema([
                        SpatieMediaLibraryFileUpload::make('avatar')
                            ->collection('avatar')
                            ->avatar(),
                        Textarea::make('bio')
                            ->rows(3),
                        TextInput::make('location'),
                        // Optional here, so an admin can invite someone before knowing the answers.
                        ...TaxonomyFields::for(TaxonomySubject::Members, enforceRequired: false),
                        Toggle::make('directory_visible')
                            ->label('Show in member directory'),
                    ]),
            ]);
    }
}
