<?php

namespace App\Filament\Community\Resources\Members\Tables;

use App\Enums\TaxonomySubject;
use App\Filament\Member\Resources\Directory\Tables\DirectoryTable;
use App\Filament\Tables\TaxonomyTable;
use App\Models\User;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;

class MembersTable
{
    public static function cards(Table $table): Table
    {
        return self::base($table)
            ->contentGrid(['md' => 2, 'xl' => 3])
            ->columns([
                DirectoryTable::card([self::email(), self::directoryStatus()]),
            ]);
    }

    public static function list(Table $table): Table
    {
        return self::base($table)
            ->columns([
                DirectoryTable::photo()
                    ->label(''),
                TextColumn::make('name')
                    ->weight(FontWeight::SemiBold)
                    ->searchable()
                    ->sortable(),
                self::email()
                    ->sortable(),
                TextColumn::make('location')
                    ->searchable()
                    ->sortable(),
                ...TaxonomyTable::columns(TaxonomySubject::Members),
                self::directoryStatus()
                    ->label('Directory'),
            ]);
    }

    private static function base(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->filters(TaxonomyTable::filters(TaxonomySubject::Members), layout: FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->searchPlaceholder(fn (): string => DirectoryTable::searchPlaceholder('Name', 'email', 'town'));
    }

    private static function email(): TextColumn
    {
        return TextColumn::make('email')
            ->label('Email address')
            ->color('gray')
            ->copyable()
            ->searchable();
    }

    /** Marks people other members cannot look up, so staff don't share their details. */
    private static function directoryStatus(): TextColumn
    {
        return TextColumn::make('directory_status')
            ->state(fn (User $record): ?string => $record->directory_visible ? null : 'Not in directory')
            ->badge()
            ->color('warning');
    }
}
