<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Somebody who said they would do a job at an event.
 */
#[Fillable(['user_id', 'reminded_for', 'informed_of'])]
class HelpOffer extends Model
{
    protected function casts(): array
    {
        return [
            'reminded_for' => 'datetime',
            'informed_of' => 'array',
        ];
    }

    /**
     * @return BelongsTo<HelpSlot, $this>
     */
    public function slot(): BelongsTo
    {
        return $this->belongsTo(HelpSlot::class, 'help_slot_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Those that can be counted on. A suspended person's job is open again.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function standing(Builder $query): void
    {
        $query->whereHas('user', fn (Builder $query) => $query->whereNull('suspended_at'));
    }
}
