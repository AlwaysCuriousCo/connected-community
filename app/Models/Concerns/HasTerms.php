<?php

namespace App\Models\Concerns;

use App\Models\Taxonomy;
use App\Models\Term;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\DB;

/**
 * For models a taxonomy can sort; see App\Enums\TaxonomySubject.
 */
trait HasTerms
{
    protected static function bootHasTerms(): void
    {
        // The link table is polymorphic, so no foreign key cleans it up.
        static::deleted(fn (self $record) => $record->terms()->detach());
    }

    /**
     * Terms of every taxonomy.
     *
     * @return MorphToMany<Term, $this>
     */
    public function terms(): MorphToMany
    {
        return $this->morphToMany(Term::class, 'termable')->orderBy('terms.taxonomy_id')->orderedByPreference();
    }

    /**
     * Terms of one taxonomy. Reads the loaded relation, so eager load
     * "terms" when showing several records.
     *
     * @return Collection<int, Term>
     */
    public function termsIn(Taxonomy $taxonomy): Collection
    {
        return $this->terms->where('taxonomy_id', $taxonomy->getKey())->values();
    }

    /**
     * Replace the terms of one taxonomy and leave the others alone. Ids from
     * another taxonomy are ignored, and only one is kept where only one is
     * allowed.
     *
     * @param  array<int|string>  $ids
     */
    public function syncTerms(Taxonomy $taxonomy, array $ids): void
    {
        DB::transaction(function () use ($taxonomy, $ids): void {
            $wanted = $taxonomy->terms()->whereKey($ids)->pluck('terms.id');

            if (! $taxonomy->multiple) {
                $wanted = $wanted->take(1);
            }

            $current = $this->terms()->where('terms.taxonomy_id', $taxonomy->getKey())->pluck('terms.id');

            $this->terms()->detach($current->diff($wanted)->all());
            $this->terms()->syncWithoutDetaching($wanted->all());
        });

        $this->unsetRelation('terms');
    }

    /**
     * Records with at least one of these terms.
     *
     * @param  Builder<static>  $query
     * @param  int|array<int|string>  $ids
     */
    #[Scope]
    protected function withAnyTerm(Builder $query, int|array $ids): void
    {
        $query->whereHas('terms', fn (Builder $query) => $query->whereKey($ids));
    }
}
