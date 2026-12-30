<?php

namespace App\Filament\Community\Resources\Members\Schemas;

use App\Enums\TaxonomySubject;
use App\Filament\Member\Resources\Directory\Tables\DirectoryTable;
use App\Models\Taxonomy;
use App\Models\User;
use App\Support\MemberProfile;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/**
 * What staff see of one person: the member list's card with room to read it.
 */
class MemberInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'lg' => 3])
            ->components([
                Section::make()
                    ->columnSpan(1)
                    ->schema([
                        ImageEntry::make('avatar')
                            ->hiddenLabel()
                            ->state(fn (User $record): string => $record->getFilamentAvatarUrl() ?? DirectoryTable::NO_PHOTO)
                            ->circular()
                            ->imageSize(96),
                        TextEntry::make('status')
                            ->hiddenLabel()
                            ->state(fn (User $record): array => array_keys(array_filter([
                                'Suspended' => $record->isSuspended(),
                                'Not a member' => ! $record->isSuspended() && ! $record->isMember(),
                                'Not in directory' => ! $record->isInDirectory(),
                            ])))
                            ->badge()
                            ->color(fn (string $state): string => $state === 'Suspended' ? 'danger' : 'warning')
                            ->hidden(fn (User $record): bool => $record->isMember() && $record->isInDirectory()),
                        TextEntry::make('email')
                            ->label('Email address')
                            ->copyable(),
                        TextEntry::make('email_verified_at')
                            ->label('Joined')
                            ->date()
                            ->placeholder('Email not verified yet'),
                    ]),
                Section::make('Profile')
                    ->columnSpan(['lg' => 2])
                    ->schema([
                        TextEntry::make('location')
                            ->placeholder('Not filled in'),
                        ...Taxonomy::for(TaxonomySubject::Members)->map(
                            fn (Taxonomy $taxonomy): TextEntry => TextEntry::make("taxonomy_{$taxonomy->slug}")
                                ->label($taxonomy->fieldLabel())
                                ->state(fn (User $record): array => $record->termsIn($taxonomy)->pluck('name')->all())
                                ->badge()
                                ->placeholder('None'),
                        ),
                        TextEntry::make('bio')
                            ->placeholder('Not filled in'),
                        View::make('filament.member.directory.gallery')
                            ->viewData(fn (User $record): array => ['photos' => MemberProfile::ownPhotos($record)])
                            ->visible(fn (User $record): bool => $record->hasMedia('photos')),
                    ]),
            ]);
    }
}
