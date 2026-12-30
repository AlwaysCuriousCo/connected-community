<?php

namespace App\Filament\Admin\Resources\Users\Tables;

use App\Filament\Admin\Resources\Users\Actions\ImpersonateAction;
use App\Filament\Admin\Resources\Users\Actions\RestoreAction;
use App\Filament\Admin\Resources\Users\Actions\SendInvitationAction;
use App\Filament\Admin\Resources\Users\Actions\SuspendAction;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('email')
                    ->label('Email address')
                    ->searchable(),
                TextColumn::make('roles.name')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => str($state)->headline()),
                TextColumn::make('email_verified_at')
                    ->label('Verified')
                    ->date()
                    ->placeholder('Unverified')
                    ->sortable(),
                TextColumn::make('suspended_at')
                    ->label('Suspended')
                    ->date()
                    ->badge()
                    ->color('danger')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('location')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('skills.name')
                    ->label('Skills')
                    ->badge()
                    ->limitList(3)
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->searchable(),
                IconColumn::make('directory_visible')
                    ->label('In directory')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('roles')
                    ->relationship('roles', 'name')
                    ->multiple(),
                TernaryFilter::make('suspended_at')
                    ->label('Suspended')
                    ->nullable(),
            ])
            ->recordActions([
                // Clicking a row opens the view page: Filament's default once a resource has one.
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    SendInvitationAction::make(),
                    ImpersonateAction::make(),
                    SuspendAction::make(),
                    RestoreAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
