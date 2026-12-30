<?php

namespace App\Filament\Community\Resources\Members\Tables;

use App\Enums\TaxonomySubject;
use App\Filament\Admin\Resources\Users\Actions\RestoreAction;
use App\Filament\Admin\Resources\Users\Actions\SendInvitationAction;
use App\Filament\Admin\Resources\Users\Actions\SuspendAction;
use App\Filament\Member\Resources\Directory\Tables\DirectoryTable;
use App\Filament\Tables\TaxonomyTable;
use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MembersTable
{
    public static function cards(Table $table): Table
    {
        return self::base($table)
            ->contentGrid(['sm' => 2, 'xl' => 3, '2xl' => 4])
            ->columns([
                DirectoryTable::card([self::email(), self::directoryStatus()]),
            ])
            ->searchable([TaxonomyTable::search(...)]);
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
        return DirectoryTable::toolbarFilters($table)
            ->defaultSort('name')
            // Each action checks for itself who may use it, and on whom.
            ->recordActions([
                ActionGroup::make([
                    SendInvitationAction::make(),
                    SuspendAction::make(),
                    RestoreAction::make(),
                ]),
            ])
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
            ->state(fn (User $record): ?string => $record->isInDirectory() ? null : 'Not in directory')
            ->badge()
            ->color('warning');
    }
}
