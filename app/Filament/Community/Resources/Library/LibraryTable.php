<?php

namespace App\Filament\Community\Resources\Library;

use App\Enums\ResourceCategory;
use App\Models\LibraryItem;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LibraryTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['media', 'event', 'submitter']))
            // Items waiting for review first, then newest.
            ->defaultSort(fn (Builder $query) => $query->orderByRaw('approved_at is not null')->latest('id'))
            ->columns([
                TextColumn::make('title')
                    ->searchable()
                    ->wrap()
                    ->description(fn (LibraryItem $record): string => $record->sourceLabel()),
                TextColumn::make('status')
                    ->badge()
                    ->state(fn (LibraryItem $record): string => $record->isApproved() ? 'In the library' : 'Needs review')
                    ->color(fn (LibraryItem $record): string => $record->isApproved() ? 'success' : 'warning'),
                TextColumn::make('category')
                    ->badge(),
                TextColumn::make('is_public')
                    ->label('Visible to')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Everyone' : 'Members'),
                TextColumn::make('submitter.name')
                    ->label('Submitted by')
                    ->placeholder('Unknown')
                    ->description(fn (LibraryItem $record): string => $record->created_at->format('M j, Y'))
                    ->searchable(),
                TextColumn::make('event.title')
                    ->placeholder('None')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('approved_at')
                    ->label('Status')
                    ->nullable()
                    ->trueLabel('In the library')
                    ->falseLabel('Needs review'),
                SelectFilter::make('category')
                    ->options(ResourceCategory::class),
            ])
            ->recordActions([
                LibraryResource::openAction(),
                LibraryResource::approveAction(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
