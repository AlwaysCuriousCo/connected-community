<?php

namespace App\Enums;

use App\Models\Event;
use App\Models\User;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Model;

/**
 * What a taxonomy sorts. To support another model: add a case, use the
 * HasTerms concern on the model, add its relation to Term, and put
 * TaxonomyFields in its form.
 */
enum TaxonomySubject: string implements HasLabel
{
    case Members = 'members';
    case Events = 'events';

    public function getLabel(): string
    {
        return match ($this) {
            self::Members => 'Members',
            self::Events => 'Events',
        };
    }

    /**
     * @return class-string<Model>
     */
    public function model(): string
    {
        return match ($this) {
            self::Members => User::class,
            self::Events => Event::class,
        };
    }

    /** The relation on Term that reaches this subject's records. */
    public function relation(): string
    {
        return match ($this) {
            self::Members => 'users',
            self::Events => 'events',
        };
    }

    /** Where the community panel lists taxonomies of this kind. */
    public function navigationGroup(): string
    {
        return match ($this) {
            self::Members => 'Member profiles',
            self::Events => 'Programs',
        };
    }
}
