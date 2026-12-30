<?php

namespace App\Models;

use App\Enums\CaseReason;
use App\Models\Concerns\Moderated;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One reason for an organizer to look at something a member wrote. Deciding
 * about the thing closes all of its cases, and they are kept as a record.
 *
 * @see Moderated
 */
#[Fillable(['reason', 'note', 'excerpt', 'reported_by'])]
class ModerationCase extends Model
{
    protected function casts(): array
    {
        return ['reason' => CaseReason::class, 'resolved_at' => 'datetime'];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }
}
