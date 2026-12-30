<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\TaxonomySubject;
use Database\Factories\TaxonomyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * A list a community sorts its members or events by, such as Skills or
 * Event categories. Admins configure taxonomies in the admin panel;
 * community managers keep the terms in the community panel.
 */
#[Fillable(['name', 'singular_name', 'slug', 'applies_to', 'multiple', 'required', 'members_can_add', 'show_in_filters', 'hide_empty', 'sort_order'])]
class Taxonomy extends Model
{
    /** @use HasFactory<TaxonomyFactory> */
    use HasFactory;

    /** Query parameters the public pages already use, so no slug may take them. */
    public const RESERVED_SLUGS = ['page', 'view', 'month'];

    protected $attributes = [
        'multiple' => true,
        'required' => false,
        'members_can_add' => false,
        'show_in_filters' => true,
        'hide_empty' => false,
        'sort_order' => 0,
    ];

    protected function casts(): array
    {
        return [
            'applies_to' => TaxonomySubject::class,
            'multiple' => 'boolean',
            'required' => 'boolean',
            'members_can_add' => 'boolean',
            'show_in_filters' => 'boolean',
            'hide_empty' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return HasMany<Term, $this>
     */
    public function terms(): HasMany
    {
        return $this->hasMany(Term::class)->orderedByPreference();
    }

    /**
     * Dragged rows first in their saved order, the rest by name.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function orderedByPreference(Builder $query): void
    {
        $query->orderByRaw('sort_order = 0')->orderBy('sort_order')->orderBy('name');
    }

    /**
     * @return Collection<int, self>
     */
    public static function for(TaxonomySubject $subject): Collection
    {
        return static::query()->where('applies_to', $subject)->orderedByPreference()->get();
    }

    /** What to call it on a form: "Skills" to pick several, "Category" to pick one. */
    public function fieldLabel(): string
    {
        return $this->multiple ? $this->name : $this->singular_name;
    }

    /** Community managers can always add a term; members only where the taxonomy lets them. */
    public function canBeExtendedBy(?User $user): bool
    {
        return $user !== null && ($this->members_can_add || $user->hasAnyRole(Role::panels()['community']));
    }

    /**
     * The term that matches this name, or a new one. Safe when two people
     * add the same name at once: firstOrCreate() re-reads the row when the
     * unique index refuses the second insert.
     */
    public function termNamed(string $name): Term
    {
        return $this->terms()->firstOrCreate(['normalized_name' => Term::normalize($name)], ['name' => $name]);
    }

    /**
     * The terms to offer when filtering these records. With "hide empty" on,
     * only terms that at least one of the records has, plus any in $keep so
     * a filter in use never loses its label.
     *
     * @param  Builder<covariant Model>  $records
     * @param  array<int|string>  $keep
     * @return Collection<int, Term>
     */
    public function termsToFilter(Builder $records, array $keep = []): Collection
    {
        $model = $records->getModel();

        return $this->terms()
            ->when($this->hide_empty, fn (Builder $terms) => $terms->where(fn (Builder $terms) => $terms
                ->whereKey($keep)
                ->orWhereIn('terms.id', DB::table('termables')
                    ->select('termables.term_id')
                    ->where('termables.termable_type', $model->getMorphClass())
                    ->whereIn('termables.termable_id', $records->clone()->reorder()->toBase()->select($model->getQualifiedKeyName())))))
            ->get();
    }

    /** How many members or events use at least one of its terms. */
    public function usageCount(): int
    {
        return $this->termLinks()->distinct()->count('termables.termable_id');
    }

    /** Whether anyone holds more than one term, which rules out "pick one". */
    public function hasSeveralTermsPerRecord(): bool
    {
        return $this->termLinks()
            ->select('termables.termable_id')
            ->groupBy('termables.termable_type', 'termables.termable_id')
            ->havingRaw('count(*) > 1')
            ->exists();
    }

    private function termLinks(): QueryBuilder
    {
        return DB::table('termables')
            ->join('terms', 'terms.id', '=', 'termables.term_id')
            ->where('terms.taxonomy_id', $this->getKey())
            // Questions borrow the skills of members, and are neither.
            ->where('termables.termable_type', (new ($this->applies_to->model()))->getMorphClass());
    }
}
