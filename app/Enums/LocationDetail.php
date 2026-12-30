<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Optional facts about a location. Each one shows on its public page only
 * when someone has chosen it.
 */
enum LocationDetail: string implements HasLabel
{
    case Description = 'description';
    case Links = 'links';
    case Phone = 'contact_phone';
    case Email = 'contact_email';

    public function getLabel(): string
    {
        return match ($this) {
            self::Description => 'Description',
            self::Links => 'Website and social links',
            self::Phone => 'Contact phone',
            self::Email => 'Contact email',
        };
    }
}
