<?php

namespace App\Models;

use Database\Factories\SkillFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One entry in the shared skills list. "CNC", "cnc" and "C N C" are the
 * same skill: uniqueness is on normalized_name, never on the display name.
 */
#[Fillable(['name', 'normalized_name'])]
class Skill extends Model
{
    /** @use HasFactory<SkillFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (self $skill): void {
            $skill->name = Str::squish($skill->name);
            $skill->normalized_name = static::normalize($skill->name);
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

    /**
     * The existing skill that matches this name, or a new one. Safe when two
     * people add the same name at once: firstOrCreate() re-reads the row when
     * the unique index refuses the second insert.
     */
    public static function named(string $name): self
    {
        return static::firstOrCreate(['normalized_name' => static::normalize($name)], ['name' => $name]);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * Move everyone with this skill to another one, then remove this one.
     */
    public function mergeInto(self $target): void
    {
        if ($this->is($target)) {
            return;
        }

        DB::transaction(function () use ($target): void {
            $target->users()->syncWithoutDetaching($this->users()->pluck('users.id'));
            $this->delete();
        });
    }
}
