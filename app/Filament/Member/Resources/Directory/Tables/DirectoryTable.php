<?php

namespace App\Filament\Member\Resources\Directory\Tables;

use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class DirectoryTable
{
    /**
     * Inline, because Filament's default avatars send each person's name
     * to a third-party service.
     */
    private const NO_PHOTO = 'data:image/svg+xml,'
        .'%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 40 40%22%3E'
        .'%3Crect width=%2240%22 height=%2240%22 fill=%22%23e4e4e7%22/%3E'
        .'%3Ccircle cx=%2220%22 cy=%2215%22 r=%227%22 fill=%22%23a1a1aa%22/%3E'
        .'%3Cellipse cx=%2220%22 cy=%2237%22 rx=%2213%22 ry=%2212%22 fill=%22%23a1a1aa%22/%3E'
        .'%3C/svg%3E';

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->contentGrid(['md' => 2, 'xl' => 3])
            ->columns([
                Stack::make([
                    Split::make([
                        SpatieMediaLibraryImageColumn::make('avatar')
                            ->collection('avatar')
                            ->conversion('thumb')
                            ->defaultImageUrl(self::NO_PHOTO)
                            ->circular()
                            ->grow(false),
                        Stack::make([
                            TextColumn::make('name')
                                ->weight(FontWeight::SemiBold)
                                ->searchable(),
                            TextColumn::make('location')
                                ->icon(Heroicon::OutlinedMapPin)
                                ->color('gray')
                                ->searchable(),
                        ]),
                    ]),
                    TextColumn::make('skills.name')
                        ->badge()
                        ->searchable(),
                    TextColumn::make('bio')
                        ->color('gray')
                        ->wrap(),
                ])->space(3),
            ])
            ->filters([
                SelectFilter::make('skills')
                    ->label('Skill')
                    ->relationship('skills', 'name', fn ($query) => $query->orderBy('name'))
                    ->multiple()
                    ->preload(),
            ], layout: FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->searchPlaceholder('Name, town or skill')
            ->emptyStateHeading('Nobody to show yet')
            ->emptyStateDescription('Members appear here once they turn on "Show me in the member directory" in their profile.');
    }
}
