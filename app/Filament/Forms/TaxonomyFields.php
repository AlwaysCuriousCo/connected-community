<?php

namespace App\Filament\Forms;

use App\Enums\TaxonomySubject;
use App\Models\Taxonomy;
use App\Models\Term;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One select per taxonomy, for the form of a model that uses HasTerms.
 * People who may extend the list can add a missing term on the spot; a name
 * that already exists selects the existing term.
 */
final class TaxonomyFields
{
    /**
     * @return array<int, Select>
     */
    public static function for(TaxonomySubject $subject, bool $enforceRequired = true): array
    {
        return Taxonomy::for($subject)
            ->load('terms')
            ->filter(fn (Taxonomy $taxonomy): bool => $taxonomy->terms->isNotEmpty() || $taxonomy->canBeExtendedBy(auth()->user()))
            ->map(fn (Taxonomy $taxonomy): Select => self::select($taxonomy)->required($enforceRequired && $taxonomy->required))
            ->values()
            ->all();
    }

    /** Form state is kept under this name. */
    public static function name(Taxonomy $taxonomy): string
    {
        return "taxonomy_{$taxonomy->slug}";
    }

    public static function termName(): TextInput
    {
        return TextInput::make('name')
            ->required()
            ->maxLength(50)
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (Term::normalize((string) $value) === '') {
                    $fail('Use at least one letter or number.');
                }
            });
    }

    private static function select(Taxonomy $taxonomy): Select
    {
        $select = Select::make(self::name($taxonomy))
            ->label($taxonomy->fieldLabel())
            ->multiple($taxonomy->multiple)
            // Queried when needed, so a term added a moment ago is there.
            ->options(fn (): array => $taxonomy->terms()->pluck('name', 'id')->all())
            ->searchable()
            ->dehydrated(false)
            ->loadStateFromRelationshipsUsing(function (Select $component, Model $record) use ($taxonomy): void {
                $ids = $record->termsIn($taxonomy)->modelKeys();

                $component->state($taxonomy->multiple ? $ids : ($ids[0] ?? null));
            })
            ->saveRelationshipsUsing(fn (Model $record, mixed $state) => $record->syncTerms($taxonomy, array_filter((array) $state)));

        if (! $taxonomy->canBeExtendedBy(auth()->user())) {
            return $select;
        }

        return $select
            ->createOptionForm([
                self::termName()->label($taxonomy->singular_name),
            ])
            ->createOptionUsing(fn (array $data): int => $taxonomy->termNamed($data['name'])->getKey())
            ->createOptionModalHeading('Add a missing '.Str::lcfirst($taxonomy->singular_name))
            ->helperText('Pick from the list, or use + to add one that is missing.');
    }
}
