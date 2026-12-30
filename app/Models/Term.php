<?php

namespace App\Models;

use Database\Factories\TermFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * One entry in a taxonomy. "CNC", "cnc" and "C N C" are the same entry:
 * uniqueness is on normalized_name, never on the display name. The slug is
 * for links and stays the same when the term is renamed.
 */
#[Fillable(['name', 'normalized_name', 'slug', 'sort_order'])]
class Term extends Model
{
    /** @use HasFactory<TermFactory> */
    use HasFactory;

    protected $attributes = ['sort_order' => 0];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $term): void {
            $term->name = Str::squish($term->name);
            $term->normalized_name = static::normalize($term->name);
        });

        static::creating(function (self $term): void {
            $term->slug ??= $term->uniqueSlug();
        });
    }

    /**
     * Matching key: ignores case, spacing, punctuation and accents. Empty
     * when the name has no letters or numbers. Cut to fit its column, because
     * spelling out accents can make it longer than the name.
     */
    public static function normalize(string $name): string
    {
        return mb_substr(Str::slug($name, ''), 0, 255);
    }

    /** Suffixed -2, -3… when a renamed term still holds the slug. */
    private function uniqueSlug(): string
    {
        $base = mb_substr(Str::slug($this->name), 0, 240);
        $slug = $base;

        for ($i = 2; static::query()->where('taxonomy_id', $this->taxonomy_id)->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /**
     * Dragged rows first in their saved order, the rest by name, ignoring case.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function orderedByPreference(Builder $query): void
    {
        $query->orderByRaw('terms.sort_order = 0')->orderBy('terms.sort_order')->orderBy('terms.normalized_name');
    }

    /**
     * @return BelongsTo<Taxonomy, $this>
     */
    public function taxonomy(): BelongsTo
    {
        return $this->belongsTo(Taxonomy::class);
    }

    /**
     * @return MorphToMany<User, $this>
     */
    public function users(): MorphToMany
    {
        return $this->morphedByMany(User::class, 'termable');
    }

    /**
     * @return MorphToMany<Event, $this>
     */
    public function events(): MorphToMany
    {
        return $this->morphedByMany(Event::class, 'termable');
    }

    /**
     * Move everything with this term to another one, then remove this one.
     */
    public function mergeInto(self $target): void
    {
        if ($this->is($target)) {
            return;
        }

        if ($this->taxonomy_id !== $target->taxonomy_id) {
            throw new InvalidArgumentException('Only terms of the same taxonomy can be merged.');
        }

        DB::transaction(function () use ($target): void {
            DB::table('termables')->insertOrIgnoreUsing(
                ['term_id', 'termable_type', 'termable_id'],
                DB::table('termables')
                    ->where('term_id', $this->getKey())
                    ->selectRaw('? as term_id, termable_type, termable_id', [$target->getKey()]),
            );
            $this->delete();
        });
    }
}
