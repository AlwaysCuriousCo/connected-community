<?php

namespace App\Filament\Member\Resources\Directory\Tables;

use App\Enums\TaxonomySubject;
use App\Filament\Tables\TaxonomyTable;
use App\Models\Taxonomy;
use Filament\Forms\Components\Select;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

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
        return self::toolbarFilters($table)
            ->defaultSort('name')
            ->contentGrid(['md' => 2, 'xl' => 3])
            ->columns([
                self::card(),
            ])
            ->searchPlaceholder(fn (): string => self::searchPlaceholder('Name', 'town'))
            ->emptyStateHeading('Nobody to show yet')
            ->emptyStateDescription('Members appear here once they turn on "Show me in the member directory" in their profile.');
    }

    /**
     * Filters that sit on the search row instead of in a block of their own.
     * Filament has no such layout, so it is told to hide them and
     * AppServiceProvider renders them in the toolbar.
     */
    public static function toolbarFilters(Table $table): Table
    {
        $filters = array_map(
            fn (SelectFilter $filter): SelectFilter => $filter
                ->placeholder('All '.Str::lcfirst((string) $filter->getLabel()))
                ->modifyFormFieldUsing(fn (Select $field): Select => $field->hiddenLabel()),
            TaxonomyTable::filters(TaxonomySubject::Members),
        );

        return $table
            ->filters($filters, layout: FiltersLayout::Hidden)
            ->filtersFormColumns(['default' => 1, 'sm' => max(1, min(3, count($filters)))])
            ->hiddenFilterIndicators()
            ->deferFilters(false);
    }

    /**
     * One person as a card. Staff lists pass the contact details members
     * never see.
     *
     * @param  array<int, TextColumn>  $contactColumns
     */
    public static function card(array $contactColumns = []): Stack
    {
        return Stack::make([
            Split::make([
                self::photo()->grow(false),
                Stack::make([
                    TextColumn::make('name')
                        ->weight(FontWeight::SemiBold)
                        ->searchable(),
                    TextColumn::make('location')
                        ->icon(Heroicon::OutlinedMapPin)
                        ->color('gray')
                        ->searchable(),
                    ...$contactColumns,
                ]),
            ]),
            ...self::taxonomyColumns(),
            TextColumn::make('bio')
                ->color('gray')
                ->wrap(),
        ])->space(3);
    }

    public static function photo(): SpatieMediaLibraryImageColumn
    {
        return SpatieMediaLibraryImageColumn::make('avatar')
            ->collection('avatar')
            ->conversion('thumb')
            ->defaultImageUrl(self::NO_PHOTO)
            ->circular();
    }

    public static function searchPlaceholder(string ...$fields): string
    {
        return Arr::join([
            ...$fields,
            ...Taxonomy::for(TaxonomySubject::Members)->map(fn (Taxonomy $taxonomy): string => Str::lcfirst($taxonomy->singular_name)),
        ], ', ', ' or ');
    }

    /**
     * With several taxonomies a bare row of badges is ambiguous, so each
     * gets its name above it.
     *
     * @return array<int, TextColumn>
     */
    private static function taxonomyColumns(): array
    {
        $columns = TaxonomyTable::columns(TaxonomySubject::Members);

        if (count($columns) < 2) {
            return $columns;
        }

        return array_map(fn (TextColumn $column): TextColumn => $column->description(
            fn (TextColumn $column): ?string => filled($column->getState()) ? (string) $column->getLabel() : null,
            position: 'above',
        ), $columns);
    }
}
