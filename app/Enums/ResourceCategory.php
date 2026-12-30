<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ResourceCategory: string implements HasLabel
{
    case Slides = 'slides';
    case Reference = 'reference';
    case Links = 'links';

    public function getLabel(): string
    {
        return match ($this) {
            self::Slides => 'Meeting slides',
            self::Reference => 'Reference',
            self::Links => 'Useful links',
        };
    }
}
