<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a member post can be, such as "I made this". Admins keep the list.
 */
#[Fillable(['name', 'prompt', 'is_question', 'is_exchange', 'done_label', 'is_active', 'sort_order'])]
class PostType extends Model
{
    protected $attributes = ['is_question' => false, 'is_exchange' => false, 'is_active' => true, 'sort_order' => 0];

    protected function casts(): array
    {
        return ['is_question' => 'boolean', 'is_exchange' => 'boolean', 'is_active' => 'boolean', 'is_greeting' => 'boolean', 'sort_order' => 'integer'];
    }

    /**
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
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
}
