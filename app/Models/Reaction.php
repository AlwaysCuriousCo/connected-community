<?php

namespace App\Models;

use App\Enums\ReactionKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One person's tap on something somebody wrote.
 */
#[Fillable(['user_id', 'kind'])]
class Reaction extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['kind' => ReactionKind::class];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
