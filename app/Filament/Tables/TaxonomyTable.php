<?php

namespace App\Filament\Tables;

use App\Enums\TaxonomySubject;
use App\Models\Taxonomy;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Table columns and filters for each taxonomy of a model that uses
 * HasTerms. Eager load "terms" on the table's query.
 */
final class TaxonomyTable
{
    /**
     * @return array<int, TextColumn>
     */
    public static function columns(TaxonomySubject $subject): array
    {
        return Taxonomy::for($subject)
            ->map(fn (Taxonomy $taxonomy): TextColumn => TextColumn::make("taxonomy_{$taxonomy->slug}")
                ->label($taxonomy->fieldLabel())
                ->state(fn (Model $record): array => $record->termsIn($taxonomy)->pluck('name')->all())
                ->badge()
                ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('terms', fn (Builder $query) => $query
                    ->where('terms.taxonomy_id', $taxonomy->getKey())
                    ->whereLike('terms.name', "%{$search}%"))))
            ->values()
            ->all();
    }

    /**
     * Finds records by the name of any of their terms, for tables that do not
     * show the terms: ->searchable([TaxonomyTable::search(...)]).
     *
     * @param  Builder<covariant Model>  $query
     */
    public static function search(Builder $query, string $search): void
    {
        $query->whereHas('terms', fn (Builder $query) => $query->whereLike('terms.name', "%{$search}%"));
    }

    /**
     * Only taxonomies an admin offers as filters. Picking several terms finds
     * records with any of them. A taxonomy that hides empty terms offers only
     * those found in the table's own query, before search and filters.
     *
     * @return array<int, SelectFilter>
     */
    public static function filters(TaxonomySubject $subject): array
    {
        return Taxonomy::for($subject)
            ->where('show_in_filters', true)
            ->map(fn (Taxonomy $taxonomy): SelectFilter => SelectFilter::make("taxonomy_{$taxonomy->slug}")
                ->label($taxonomy->name)
                ->options(fn (SelectFilter $filter): array => $taxonomy
                    ->termsToFilter($filter->getTable()->getQuery(), $filter->getState()['values'] ?? [])
                    ->pluck('name', 'id')
                    ->all())
                ->multiple()
                ->query(fn (Builder $query, array $data): Builder => $query->when(
                    $data['values'] ?? [],
                    fn (Builder $query, array $ids) => $query->withAnyTerm($ids),
                )))
            ->values()
            ->all();
    }
}
