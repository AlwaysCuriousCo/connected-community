<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Someone we asked to answer a question because of what they know. Kept so
 * nobody is asked twice, or too often.
 */
#[Fillable(['user_id'])]
class QuestionInvite extends Model
{
    public const UPDATED_AT = null;
}
