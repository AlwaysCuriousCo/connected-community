<?php

namespace App\Filament\Admin\Resources\Users\Schemas;

use App\Enums\Permission;
use App\Enums\TaxonomySubject;
use App\Models\Taxonomy;
use App\Models\User;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class UserInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Account')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('name'),
                        TextEntry::make('email')
                            ->label('Email address')
                            ->copyable(),
                        TextEntry::make('email_verified_at')
                            ->label('Email verified')
                            ->dateTime('M j, Y g:i A')
                            ->placeholder('Unverified'),
                        TextEntry::make('created_at')
                            ->label('Joined')
                            ->dateTime('M j, Y g:i A'),
                        TextEntry::make('roles.name')
                            ->label('Roles')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => Str::headline($state))
                            ->placeholder('No staff role'),
                        TextEntry::make('permissions.name')
                            ->label('Also allowed to')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => Permission::tryFrom($state)?->getLabel() ?? Str::headline($state))
                            ->visible(fn (User $record): bool => $record->managesCommunity() && $record->permissions->isNotEmpty()),
                        TextEntry::make('suspended_at')
                            ->label('Suspended')
                            ->dateTime('M j, Y g:i A')
                            ->badge()
                            ->color('danger')
                            ->visible(fn (User $record): bool => $record->isSuspended()),
                    ]),
                Section::make('Profile')
                    ->columnSpan(1)
                    ->schema([
                        ImageEntry::make('avatar')
                            ->state(fn (User $record): ?string => $record->getFilamentAvatarUrl())
                            ->circular()
                            ->placeholder('No photo'),
                        TextEntry::make('bio')
                            ->placeholder('Not filled in'),
                        TextEntry::make('location')
                            ->placeholder('Not filled in'),
                        ...Taxonomy::for(TaxonomySubject::Members)->map(
                            fn (Taxonomy $taxonomy): TextEntry => TextEntry::make("taxonomy_{$taxonomy->slug}")
                                ->label($taxonomy->fieldLabel())
                                ->state(fn (User $record): array => $record->termsIn($taxonomy)->pluck('name')->all())
                                ->badge()
                                ->placeholder('None'),
                        ),
                        IconEntry::make('directory_visible')
                            ->label('Shown in member directory')
                            ->boolean(),
                    ]),
            ]);
    }
}
