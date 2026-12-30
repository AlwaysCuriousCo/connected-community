<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** One list a private item is sent to or hidden from; see App\Support\MemberLists. */
#[Fillable(['list', 'hidden'])]
class AnnouncementList extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['hidden' => 'boolean'];
    }
}
